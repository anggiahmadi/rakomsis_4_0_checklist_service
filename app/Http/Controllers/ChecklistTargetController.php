<?php

namespace App\Http\Controllers;

use App\Traits\ApiResponser;
use App\Http\Requests\ChecklistTargetRequest;
use App\Models\ChecklistTarget;
use App\Models\ChecklistTargetDetail;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\Cursor;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Yajra\DataTables\Facades\DataTables;

class ChecklistTargetController extends Controller
{
    use ApiResponser;

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $query = $this->getData($request);

        $result = $request->has('page')
            ? $query->paginate($this->getPerPage($request->total_per_page))
            : $query->get();

        return $this->successResponse($result);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(ChecklistTargetRequest $request)
    {
        return $this->successResponse($request->store(), Response::HTTP_CREATED);
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, string $id)
    {
        $checklistTarget = ChecklistTarget::findOrFail($id);

        $this->attachDetails($checklistTarget, $request);

        return $this->successResponse($checklistTarget);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(ChecklistTargetRequest $request, int $id)
    {
        return $this->successResponse($request->update($id), Response::HTTP_CREATED);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, string $id)
    {
        if ($request->is_permanent_delete) {
            DB::beginTransaction();

            $data = ChecklistTarget::withTrashed()->findOrFail($id);

            $data->forceDelete();

            DB::commit();
        } else {
            $data = ChecklistTarget::findOrFail($id);

            $data->delete();
        }

        return $this->successResponse('deleted data is successfull');
    }

    public function restore(Request $request, string $id)
    {
        $request->validate(['tenant_id' => 'required|integer']);

        $checklistTarget = ChecklistTarget::onlyTrashed()
            ->where('tenant_id', $request->tenant_id)
            ->findOrFail($id);

        $checklistTarget->restore();

        return $this->successResponse($checklistTarget);
    }

    public function getByCode(Request $request)
    {
        $request->validate([
            'tenant_id' => 'required',
            'code' => 'required'
        ]);

        $data = ChecklistTarget::query()
            ->where('tenant_id', $request->tenant_id)
            ->where('code', $request->code)
            ->first();

        if ($data) $this->attachDetails($data, $request);

        return $this->successResponse($data);
    }

    public function getCode(Request $request)
    {
        $request->validate(['tenant_id' => 'required|integer']);

        return $this->successResponse(
            Controller::getMasterCode('checklist_targets', 'CT', $request->tenant_id, $request)
        );
    }

    public function getData(object $request)
    {
        $query = ChecklistTarget::query()->where('tenant_id', $request->tenant_id);

        if ($request->data_type == 'softdelete') $query->onlyTrashed();

        if ($request->has('get_active') && $request->get_active) {
            $query->where('started_at', '<=', now())->where('ended_at', '>=', now());
        }

        $keyword = $request->input('search.value');

        if ($keyword) {
            $query->where(function ($q) use ($keyword) {
                $q->where('code', 'like', "%{$keyword}%")
                    ->orWhere('name', 'like', "%{$keyword}%")
                    ->orWhere('started_at', 'like', "%{$keyword}%")
                    ->orWhere('ended_at', 'like', "%{$keyword}%");
            });
        }

        if ($request->filled('order_by') && $request->filled('sort_by')) {
            $query->orderBy($request->order_by, $request->sort_by);
        } else {
            $query->orderBy('created_at', 'desc');
        }

        return $query;
    }

    public function getDetail(Request $request, ChecklistTarget $checklistTarget)
    {
        $dailyPeriod = in_array($request->period, ['day', 'hour'], true);
        $request->validate([
            'location_id' => 'required|integer',
            'period' => 'required|in:hour,day,week,two weeks,month,two months,quarter,half year,year',
            'started_at' => 'required|date',
            'ended_at' => 'required|date|gte:started_at',
            'per_page' => 'sometimes|required|integer|min:1|max:100',
            'total_per_page' => 'sometimes|required|integer|min:1|max:100',
            'page' => 'sometimes|required|integer|min:1|prohibits:cursor',
            'cursor' => $this->detailCursorRules('checklist_target_details.id'),
            'holiday_dates' => $dailyPeriod ? 'sometimes|array' : 'exclude',
            'holiday_dates.*' => $dailyPeriod ? 'required|date_format:Y-m-d' : 'exclude',
        ]);

        $paginated = $request->hasAny(['page', 'per_page', 'total_per_page', 'cursor']);
        $perPage = $request->integer('per_page', $request->integer('total_per_page', 50));
        $startedAt = Carbon::parse(date('Y-m-d 00:00:00', strtotime($request->started_at)));

        $endedAt = Carbon::parse(date('Y-m-d 23:59:59', strtotime($request->ended_at)));

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $request->ended_at)) {
            $endedAt->endOfDay();
        }

        $resultCount = DB::table('checklist_results as cr')
            ->selectRaw('count(*)')
            ->whereColumn('cr.tenant_id', 'checklist_target_details.tenant_id')
            ->whereColumn('cr.checklist_id', 'checklist_target_details.checklist_id')
            ->whereColumn('cr.location_id', 'checklist_target_details.location_id')
            ->whereColumn('cr.allotment', 'checklist_target_details.allotment')
            ->where('cr.period', $request->period)
            ->where('cr.started_at', '<=', $endedAt)
            ->where('cr.ended_at', '>=', $startedAt)
            ->whereNull('cr.deleted_at')
            ->where(function ($query) {
                foreach (['location', 'floor', 'room', 'asset'] as $allotment) {
                    $column = $allotment . '_id';
                    $query->orWhere(function ($query) use ($allotment, $column) {
                        $query->where('checklist_target_details.allotment', $allotment)
                            ->whereColumn("cr.$column", "checklist_target_details.$column");
                    });
                }
            });

        $query = ChecklistTargetDetail::query()
            ->join('checklists', 'checklist_target_details.checklist_id', 'checklists.id')
            ->select([
                'checklist_target_details.checklist_id',
                'checklists.form_template_id',
                'checklist_target_details.asset_id',
                'checklist_target_details.room_id',
                'checklist_target_details.floor_id',
                'checklist_target_details.location_id',
                'checklist_target_details.allotment',
                'checklist_target_details.allotment_code',
                'checklist_target_details.allotment_name',
                'checklist_target_details.timezone',
                'checklists.code',
                'checklists.name',
                'checklists.period',
                'checklists.need_approval',
                'checklists.quantity',
            ])
            ->selectSub(
                (clone $resultCount)->select(DB::raw('checklists.quantity - count(*)')),
                'remaining_quantity'
            )
            ->where('checklist_target_details.checklist_target_id', $checklistTarget->id)
            ->where('checklist_target_details.location_id', $request->location_id)
            ->where('checklists.period', $request->period)
            ->where($resultCount, '<', DB::raw('checklists.quantity'))
            ->orderBy('checklist_target_details.id');

        if ($dailyPeriod) {
            $weekdays = $this->eligibleChecklistWeekdays($startedAt, $endedAt, $request->input('holiday_dates', []));
            $query->where(function ($query) use ($weekdays) {
                if ($weekdays === []) {
                    $query->whereRaw('1 = 0');
                } else {
                    foreach ($weekdays as $weekday) {
                        $query->orWhere("checklists.$weekday", true);
                    }
                }
            });
        }

        if (!$paginated) {
            return $this->successResponse($query->get());
        }

        $query->addSelect('checklist_target_details.id');
        $parameters = array_merge($request->only(['location_id', 'period', 'started_at', 'ended_at', 'total_per_page']), [
            'per_page' => $perPage,
        ]);
        $path = rtrim($request->getPathInfo(), '/');

        if ($request->has('page')) {
            $query = $query->paginate($perPage, ['*'], 'page', $request->integer('page'));
        } else {
            $query = $query->toBase()->cursorPaginate($perPage, ['*'], 'cursor', $request->input('cursor'));
        }

        return $this->successResponse($query->withPath($path)->appends($parameters));
    }

    private function eligibleChecklistWeekdays(Carbon $startedAt, Carbon $endedAt, array $holidayDates): array
    {
        $holidays = array_fill_keys($holidayDates, true);
        $weekdays = [];
        $date = $startedAt->copy()->startOfDay();

        while ($date->lte($endedAt)) {
            if (!isset($holidays[$date->toDateString()])) {
                $weekdays[strtolower($date->format('D'))] = true;
            }

            if (count($weekdays) === 7) {
                break;
            }

            $date->addDay();
        }

        return array_keys($weekdays);
    }

    public function datatables(Request $request)
    {
        $length = (int) $request->input('length', 20);

        $request->merge([
            'start' => max((int) $request->input('start', 0), 0),
            'length' => $length > 0 ? min($length, 100) : 20,
        ]);

        return DataTables::eloquent($this->getData($request))
            ->filterColumn('code', fn($q, $k) => $q->where('code', 'like', "%{$k}%"))
            ->filterColumn('name', fn($q, $k) => $q->where('name', 'like', "%{$k}%"))
            ->filterColumn('started_at', fn($q, $k) => $q->where('started_at', 'like', "%{$k}%"))
            ->filterColumn('ended_at', fn($q, $k) => $q->where('ended_at', 'like', "%{$k}%"))
            ->toJson();
    }

    public function getCountTargetResults(Request $request)
    {
        $batch = $request->has('regionals') || $request->has('data');

        $request->validate([
            'tenant_id' => 'required|integer',
            'checklist_target_id' => 'required|integer',
            'started_at' => 'required|date',
            'ended_at' => 'required|date|gte:started_at',
            'location_ids' => [Rule::requiredIf(!$batch), 'array'],
            'checklist_ids' => 'nullable|array',
            'allotment_code' => 'nullable|string',
            'total_holiday' => 'nullable|integer|min:0',
            'regionals' => 'sometimes|array',
            'regionals.*.id' => 'required|integer',
            'regionals.*.location_ids' => 'present|array',
            'regionals.*.location_ids.*' => 'integer',
            'data' => 'sometimes|array',
            'data.*.id' => 'required|integer',
            'data.*.location_ids' => 'present|array',
            'data.*.location_ids.*' => 'integer',
        ]);

        $startedAt = Carbon::parse($request->started_at)->startOfDay()->toDateTimeString();
        $endedAt = Carbon::parse($request->ended_at)->endOfDay()->toDateTimeString();
        $occurrences = $this->checklistPeriodOccurrences($startedAt, $endedAt, $request->total_holiday);
        $entries = $batch ? $request->input($request->has('regionals') ? 'regionals' : 'data') : null;
        $locationIds = $batch
            ? collect($entries)->pluck('location_ids')->flatten()->filter(fn($id) => $id !== null)->unique()->values()->all()
            : $request->location_ids;

        if ($batch && $locationIds === []) {
            return $this->successResponse(collect($entries)->map(fn($entry) => array_replace($entry, $this->checklistCountSummary(0, null)))->values()->all());
        }

        $targets = DB::table('checklist_target_details as ctd')
            ->join('checklist_targets as ct', 'ctd.checklist_target_id', 'ct.id')
            ->join('checklists as c', 'c.id', 'ctd.checklist_id')
            ->where('ctd.tenant_id', $request->tenant_id)
            ->whereIn('ctd.location_id', $locationIds)
            ->where('ct.id', $request->checklist_target_id)
            ->where('ct.started_at', '<=', $endedAt)
            ->where('ct.ended_at', '>=', Carbon::parse($startedAt)->toDateString())
            ->whereNull('ct.deleted_at')
            ->whereNull('c.deleted_at');

        $results = DB::table('checklist_results as cr')
            ->where('cr.tenant_id', $request->tenant_id)
            ->whereIn('cr.location_id', $locationIds)
            ->where('cr.started_at', '<=', $endedAt)
            ->where('cr.ended_at', '>=', Carbon::parse($startedAt)->toDateString())
            ->whereNull('cr.deleted_at');

        if ($request->filled('checklist_ids')) {
            $targets->whereIn('ctd.checklist_id', $request->checklist_ids);
            $results->whereIn('cr.checklist_id', $request->checklist_ids);
        }

        if ($request->filled('allotment_code')) {
            $targets->where('ctd.allotment_code', $request->allotment_code);
            $results->where('cr.allotment_code', $request->allotment_code);
        }

        $targets->selectRaw($this->checklistTargetSum($occurrences));
        $results->selectRaw('
            COUNT(cr.id) as total_checklist,
            COALESCE(SUM(CASE WHEN cr.is_finished = 1 THEN 1 ELSE 0 END), 0) as total_finish,
            COALESCE(SUM(CASE WHEN cr.is_checked = 0 THEN 1 ELSE 0 END), 0) as total_not_finish,
            COALESCE(SUM(CASE WHEN cr.is_checked = 1 AND cr.need_approval = 1 AND cr.approved_by IS NULL THEN 1 ELSE 0 END), 0) as total_need_approval
        ');

        if (!$batch) {
            return $this->successResponse($this->checklistCountSummary(
                $targets->first()->total_target_checklist,
                $results->first()
            ));
        }

        $targetsByLocation = $targets->addSelect('ctd.location_id')->groupBy('ctd.location_id')->get()->keyBy('location_id');
        $resultsByLocation = $results->addSelect('cr.location_id')->groupBy('cr.location_id')->get()->keyBy('location_id');

        $data = collect($entries)->map(function ($entry) use ($targetsByLocation, $resultsByLocation) {
            $ids = collect($entry['location_ids'])->unique();
            $target = $ids->sum(fn($id) => (int) data_get($targetsByLocation->get($id), 'total_target_checklist', 0));
            $result = (object) [
                'total_checklist' => $ids->sum(fn($id) => (int) data_get($resultsByLocation->get($id), 'total_checklist', 0)),
                'total_finish' => $ids->sum(fn($id) => (int) data_get($resultsByLocation->get($id), 'total_finish', 0)),
                'total_not_finish' => $ids->sum(fn($id) => (int) data_get($resultsByLocation->get($id), 'total_not_finish', 0)),
                'total_need_approval' => $ids->sum(fn($id) => (int) data_get($resultsByLocation->get($id), 'total_need_approval', 0)),
            ];

            return array_replace($entry, $this->checklistCountSummary($target, $result));
        })->values()->all();

        return $this->successResponse($data);
    }

    private function checklistCountSummary($target, $result): array
    {
        $target = (int) $target;
        $finished = (int) data_get($result, 'total_finish', 0);
        $notFinished = (int) data_get($result, 'total_not_finish', 0);

        return [
            'total_targets' => $target,
            'total_finished' => $finished,
            'total_not_finished' => $notFinished,
            'total_target_checklist' => $target,
            'total_finish' => $finished,
            'total_not_finish' => $notFinished,
            'total_need_approval' => (int) data_get($result, 'total_need_approval', 0),
            'total_checklist' => (int) data_get($result, 'total_checklist', 0),
            'total_remaining_target' => max($target - $finished, 0),
            'achievement_percentage' => $target > 0 ? round($finished / $target * 100, 2) : 0,
        ];
    }

    public function resumePerPeriod(Request $request)
    {
        $request->validate([
            'tenant_id' => 'required|integer',
            'checklist_target_id' => 'required|integer',
            'started_at' => 'required|date',
            'ended_at' => 'required|date|gte:started_at',
            'total_holiday' => 'nullable|integer',
            'location_ids' => 'present|array',
            'checklist_ids' => 'nullable|array',
            'allotment_code' => 'nullable|string',
        ]);

        if ($request->location_ids === []) {
            return $this->successResponse([]);
        }

        $startedAt = date('Y-m-d 00:00:00', strtotime($request->started_at));
        $endedAt = date('Y-m-d 23:59:59', strtotime($request->ended_at));
        $occurrences = $this->checklistPeriodOccurrences($startedAt, $endedAt, $request->total_holiday);

        // Target: sum of every checklist_target_details row x checklist quantity x occurrences in the period
        $targets = DB::table('checklist_target_details as ctd')
            ->join('checklist_targets as ct', 'ct.id', 'ctd.checklist_target_id')
            ->join('checklists as c', 'c.id', 'ctd.checklist_id')
            ->where('ctd.tenant_id', $request->tenant_id)
            ->where('ct.id', $request->checklist_target_id)
            ->whereNull('ct.deleted_at')
            ->whereNull('c.deleted_at')
            ->whereIn('ctd.location_id', $request->location_ids)
            ->groupBy('c.period')
            ->select([
                'c.period',
                DB::raw($this->checklistTargetSum($occurrences)),
            ]);

        // Result: checklist_results generated inside the requested period
        $results = DB::table('checklist_results as cr')
            ->where('cr.tenant_id', $request->tenant_id)
            ->where('cr.started_at', '<=', $endedAt)
            ->where('cr.ended_at', '>=', $startedAt)
            ->whereNull('cr.deleted_at')
            ->whereIn('cr.location_id', $request->location_ids)
            ->groupBy('cr.period')
            ->select([
                'cr.period',
                DB::raw('SUM(CASE WHEN cr.is_finished = 1 THEN 1 ELSE 0 END) as total_finish'),
                DB::raw('SUM(CASE WHEN cr.is_checked = 0 THEN 1 ELSE 0 END) as total_not_finish'),
                DB::raw('SUM(CASE WHEN cr.is_checked = 1 AND cr.need_approval = 1 AND cr.approved_by IS NULL THEN 1 ELSE 0 END) as total_need_approval'),
                DB::raw('COUNT(cr.id) as total_checklist'),
            ]);

        if ($request->filled('allotment_code')) {
            $targets->where('ctd.allotment_code', $request->allotment_code);
            $results->where('cr.allotment_code', $request->allotment_code);
        }

        if ($request->filled('checklist_ids')) {
            $targets->whereIn('ctd.checklist_id', $request->checklist_ids);
            $results->whereIn('cr.checklist_id', $request->checklist_ids);
        }

        $targets = $targets->get()->keyBy('period');
        $results = $results->get()->keyBy('period');

        // Merge by period so periods with a target but no result (or the opposite) are still listed
        $data = $targets->keys()->merge($results->keys())->unique()->values()->map(function ($period) use ($targets, $results) {
            $target = (int) ($targets[$period]->total_target_checklist ?? 0);
            $finish = (int) ($results[$period]->total_finish ?? 0);

            return [
                'period' => $period,
                'total_finish' => $finish,
                'total_not_finish' => (int) ($results[$period]->total_not_finish ?? 0),
                'total_need_approval' => (int) ($results[$period]->total_need_approval ?? 0),
                'total_checklist' => (int) ($results[$period]->total_checklist ?? 0),
                'total_target_checklist' => $target,
                'total_remaining_target' => max($target - $finish, 0),
                'achievement_percentage' => $target > 0 ? round($finish / $target * 100, 2) : 0,
            ];
        });

        return $this->successResponse($data);
    }

    private function checklistPeriodOccurrences(string $startedAt, string $endedAt, ?int $totalHoliday = 0): array
    {
        $periodStart = Carbon::parse($startedAt);
        $periodEnd = Carbon::parse($endedAt);
        $totalDays = (int) $periodStart->copy()->startOfDay()->diffInDays($periodEnd->copy()->startOfDay()) + 1;
        $totalMonths = ($totalDays < $periodStart->daysInMonth) ? 1 : round($totalDays / $periodStart->daysInMonth);
        $weekdays = array_fill(0, 7, 0);
        $weekends = 0;

        foreach (CarbonPeriod::create($periodStart, $periodEnd) as $date) {
            $weekdays[$date->dayOfWeek]++;

            if ($date->isWeekend()) {
                $weekends++;
            }
        }

        $weeks = max($weekdays);

        return [
            'weekdays' => max($totalDays - $weekends - ($totalHoliday ?? 0), 0),
            'weeks' => $weeks,
            'two_weeks' => $weeks === 0 ? 0 : ceil($weeks / 2),
            'months' => $totalMonths,
            'two_months' => ceil($totalMonths / 2),
            'quarters' => $totalDays < 90 ? 1 : round($totalDays / 90),
            'half_years' => $totalDays < 182 ? 1 : round($totalDays / 182),
            'years' => $totalDays < 365 ? 1 : round($totalDays / 365),
        ];
    }

    private function checklistTargetSum(array $occurrences): string
    {
        return "
            COALESCE(SUM(
                c.quantity *
                CASE c.period
                    WHEN 'hour'       THEN {$occurrences['weekdays']}
                    WHEN 'day'        THEN {$occurrences['weekdays']}
                    WHEN 'week'       THEN {$occurrences['weeks']}
                    WHEN 'two weeks'  THEN {$occurrences['two_weeks']}
                    WHEN 'month'      THEN {$occurrences['months']}
                    WHEN 'two months' THEN {$occurrences['two_months']}
                    WHEN 'quarter'    THEN {$occurrences['quarters']}
                    WHEN 'half year'  THEN {$occurrences['half_years']}
                    WHEN 'year'       THEN {$occurrences['years']}
                    ELSE 1
                END
            ), 0) as total_target_checklist
        ";
    }

    private function attachDetails(ChecklistTarget $target, Request $request): void
    {
        $request->validate([
            'per_page' => 'sometimes|required|integer|min:1|max:100',
            'total_per_page' => 'sometimes|required|integer|min:1|max:100',
            'include_location_ids' => 'sometimes|required|boolean',
            'cursor' => $this->detailCursorRules(),
        ]);

        $perPage = $request->integer('per_page', $request->integer('total_per_page', 50));
        $detailsQuery = ChecklistTargetDetail::query()->where('checklist_target_id', $target->id);

        $details = (clone $detailsQuery)->orderBy('id')
            ->toBase()
            ->cursorPaginate($perPage, ['*'], 'cursor', $request->input('cursor'))
            ->withPath(rtrim($request->getPathInfo(), '/'))
            ->appends(array_merge($request->only(['tenant_id', 'code', 'include_location_ids']), ['per_page' => $perPage]));

        $checklists = DB::table('checklists')
            ->whereIn('id', $details->getCollection()->pluck('checklist_id')->unique()->values())
            ->whereNull('deleted_at')
            ->select('id', 'code', 'name', 'period', 'quantity', 'form_template_id')
            ->get()
            ->keyBy('id');

        $details->getCollection()->each(fn($detail) => $detail->checklist = $checklists->get($detail->checklist_id));

        $pagination = $details->toArray();
        unset($pagination['data']);

        $target->setAttribute('checklist_target_details', $details->getCollection());
        $target->setAttribute('pagination', $pagination);
        if ($request->boolean('include_location_ids', true)) {
            $target->setAttribute('location_ids', (clone $detailsQuery)->whereNotNull('location_id')
                ->distinct()->orderBy('location_id')->pluck('location_id')->all());
        }
    }

    private function detailCursorRules(string $key = 'id'): array
    {
        return ['sometimes', 'required', 'string', 'max:255', function ($attribute, $value, $fail) use ($key) {
            $cursor = Cursor::fromEncoded($value);
            $parameters = $cursor?->toArray();
            $id = $parameters[$key] ?? null;

            if (!$cursor || !(is_int($id) || (is_string($id) && ctype_digit($id))) || $id <= 0
                || !is_bool($parameters['_pointsToNextItems'] ?? null)) {
                $fail('The :attribute must be a valid detail cursor.');
            }
        }];
    }
}
