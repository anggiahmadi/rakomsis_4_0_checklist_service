<?php

namespace App\Http\Requests;

use App\Models\Checklist;
use App\Models\ChecklistResult;
use App\Traits\ConsumesExternalService;
use Carbon\Carbon;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ChecklistResultRequest extends FormRequest
{
    use ConsumesExternalService;

    public string $baseUri, $secret;
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'tenant_id' => 'required|integer',
            'checklist_id' => ['required', 'integer', Rule::exists('checklists', 'id')->where('tenant_id', $this->tenant_id)],
            'custom_form_id' => 'required|integer',
            'employee_id' => 'nullable|integer',
            'asset_id' => 'nullable|integer',
            'room_id' => 'nullable|integer',
            'floor_id' => 'nullable|integer',
            'location_id' => 'nullable|integer',
            'checklist_name' => 'nullable|string|max:255',
            'checklist_desc' => 'nullable|string|max:255',
            'employee_name' => 'nullable|string|max:255',
            'allotment_code' => 'nullable|string|max:255',
            'allotment_name' => 'nullable|string|max:255',
            'asset_name' => 'nullable|string|max:255',
            'room_name' => 'nullable|string|max:255',
            'floor_name' => 'nullable|string|max:255',
            'location_code' => 'nullable|string|max:255',
            'location_name' => 'nullable|string|max:255',
            'allotment' => 'required|in:location,floor,room,asset',
            'is_checked' => 'required|boolean',
            'period' => 'required|in:hour,day,week,two weeks,month,two months,quarter,half year,year',
            'started_at' => 'required|date',
            'ended_at' => 'required|date|after:started_at',
            'filled_at' => 'nullable|date',
            'has_geolocation' => 'required|boolean',
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
            'has_abnormal_answer' => 'required|boolean',
            'is_overdue' => 'required|boolean',
            'need_approval' => 'required|boolean',
            'has_save_to_draft' => 'required|boolean',
            'total_reject' => 'required|integer',
            'reject_reason' => 'nullable|string|max:255',
            'approved_by' => 'nullable|string|max:255',
            'timezone' => 'nullable|string|max:255',
            'is_finished' => 'required|boolean',
            'status' => 'required|in:draft,posted',
            'back_to_draft_by' => 'nullable|string|max:255',
            'deleted_by' => 'nullable|string|max:255',
        ];
    }

    private function mergePeriod(Carbon $start, Carbon $end): void
    {
        $this->merge([
            'started_at' => $start->copy()->startOfDay()->toDateTimeString(),
            'ended_at' => $end->copy()->endOfDay()->toDateTimeString(),
        ]);
    }

    /**
     * Move the start to the day after any similar result that already covers it,
     * so a new result never overlaps an existing one.
     */
    private function nextFreeStart(Carbon $start): Carbon
    {
        $allotmentColumn = $this->input('allotment') . '_id';

        while (true) {
            $existing = ChecklistResult::query()
                ->where('tenant_id', $this->input('tenant_id'))
                ->where('checklist_id', $this->input('checklist_id'))
                ->where('period', $this->input('period'))
                ->where('allotment', $this->input('allotment'))
                ->where('location_id', $this->input('location_id'))
                ->where($allotmentColumn, $this->input($allotmentColumn))
                ->where('started_at', '<=', $start->copy()->endOfDay())
                ->where('ended_at', '>=', $start->copy()->startOfDay())
                ->orderByDesc('ended_at')
                ->first();

            if (! $existing) {
                return $start;
            }

            $start = Carbon::parse($existing->ended_at)->addDay()->startOfDay();
        }
    }

    public function store()
    {
        $checklist = Checklist::findOrFail($this->checklist_id);

        switch ($this->input('period')) {
            case 'hour':
                $this->merge([
                    'started_at' => date('Y-m-d ' . $checklist->started_time_at, strtotime($this->input('started_at'))),
                    'ended_at' => date('Y-m-d ' . $checklist->ended_time_at, strtotime($this->input('ended_at')))
                ]);
                break;
            case 'day':
                $this->merge([
                    'started_at' => date('Y-m-d 00:00:00', strtotime($this->input('started_at'))),
                    'ended_at' => date('Y-m-d 23:59:59', strtotime($this->input('ended_at')))
                ]);
                break;
            case 'week':
                $start = Carbon::parse($this->input('started_at'))->startOfWeek(Carbon::MONDAY);
                $this->mergePeriod($start, $start->copy()->addWeek()->subDay());
                break;
            case 'two weeks':
                $start = $this->nextFreeStart(Carbon::parse($this->input('started_at'))->startOfWeek(Carbon::MONDAY));
                $this->mergePeriod($start, $start->copy()->addWeeks(2)->subDay());
                break;
            case 'month':
                $this->merge([
                    'started_at' => date('Y-m-01 00:00:00', strtotime($this->input('started_at'))),
                    'ended_at' => date('Y-m-t 23:59:59', strtotime($this->input('ended_at')))
                ]);
                break;
            case 'two months':
                $start = $this->nextFreeStart(Carbon::parse($this->input('started_at'))->startOfMonth());
                $this->mergePeriod($start, $start->copy()->addMonthsNoOverflow(2)->subDay());
                break;
            case 'quarter':
                $start = $this->nextFreeStart(Carbon::parse($this->input('started_at'))->startOfMonth());
                $this->mergePeriod($start, $start->copy()->addMonthsNoOverflow(3)->subDay());
                break;
            case 'half year':
                $startedAt = Carbon::parse($this->input('started_at'));
                $firstHalf = $startedAt->month <= 6;
                $this->mergePeriod(
                    Carbon::create($startedAt->year, $firstHalf ? 1 : 7, 1),
                    Carbon::create($startedAt->year, $firstHalf ? 6 : 12, $firstHalf ? 30 : 31)
                );
                break;
            case 'year':
                $this->merge([
                    'started_at' => date('Y-01-01 00:00:00', strtotime($this->input('started_at'))),
                    'ended_at' => date('Y-12-31 23:59:59', strtotime($this->input('ended_at')))
                ]);
                break;
        }

        $checklistResult = ChecklistResult::create($this->all());

        // Start : Update Custom Form ID

        $this->baseUri = config('services.files.base_uri');

        $this->secret = config('services.files.secret');

        $data = [
            'tenant_id' => $checklistResult->tenant_id,
            'source' => 'checklist_results',
            'source_id' => $checklistResult->id
        ];

        try {
            $response = (object) $this->performRequest('PUT', '/api/custom_forms/' . $this->custom_form_id, $data);

            $checklistResult->is_checked = true;

            if ($checklistResult->need_approval && $checklistResult->status == 'posted') {
                $checklistResult->is_finished = false;

                $approvalResponse = (object) $this->performRequest('POST', '/api/document_workflow_activities', [
                    'tenant_id' => $checklistResult->tenant_id,
                    'type' => 'approval',
                    'source' => 'checklist_results',
                    'source_id' => $checklistResult->id
                ]);

                if ($approvalResponse->status_code !== 200) {
                    $checklistResult->is_finished = true;

                    Log::error('Approval request failed.', [
                        'tenant_id' => $checklistResult->tenant_id,
                        'checklist_result_id' => $checklistResult->id,
                        'custom_form_id' => $checklistResult->custom_form_id,
                        'status' => $approvalResponse->status_code,
                    ]);

                    throw new HttpException(502, 'The approval request failed.');
                }
            } else {
                $checklistResult->is_finished = ($checklistResult->status == 'posted') ? true : false;
            }

            $checklistResult->save();
        } catch (GuzzleException $exception) {
            Log::error('Custom form link could not be confirmed.', [
                'tenant_id' => $checklistResult->tenant_id,
                'checklist_result_id' => $checklistResult->id,
                'custom_form_id' => $checklistResult->custom_form_id,
                'exception' => $exception,
            ]);
            throw new HttpException(502, 'The checklist result was created, but its custom form link could not be confirmed.', $exception);
        }

        if ($response->status_code !== 200) {
            Log::error('Custom form link failed.', [
                'tenant_id' => $checklistResult->tenant_id,
                'checklist_result_id' => $checklistResult->id,
                'custom_form_id' => $checklistResult->custom_form_id,
                'status' => $response->status_code,
            ]);

            throw new HttpException(502, 'The checklist result was created, but its custom form link failed.');
        }

        // End : Update Custom Form ID

        return $checklistResult;
    }

    public function update(ChecklistResult $checklistResult)
    {
        $checklistResult->update($this->all());

        $this->baseUri = config('services.files.base_uri');

        $this->secret = config('services.files.secret');

        $this->merge([
            'source' => 'checklist_results',
            'source_id' => $checklistResult->id
        ]);

        try {
            $response = (object) $this->performRequest('PUT', '/api/custom_forms/' . $checklistResult->custom_form_id, $this->all());

            $checklistResult->is_checked = true;

            if ($checklistResult->need_approval && $checklistResult->status == 'posted') {
                $checklistResult->is_finished = false;

                $approvalResponse = (object) $this->performRequest('POST', '/api/document_workflow_activities', [
                    'tenant_id' => $checklistResult->tenant_id,
                    'type' => 'approval',
                    'source' => 'checklist_results',
                    'source_id' => $checklistResult->id
                ]);

                if ($approvalResponse->status_code !== 200) {
                    $checklistResult->is_finished = true;

                    Log::error('Approval request failed.', [
                        'tenant_id' => $checklistResult->tenant_id,
                        'checklist_result_id' => $checklistResult->id,
                        'custom_form_id' => $checklistResult->custom_form_id,
                        'status' => $approvalResponse->status_code,
                    ]);

                    throw new HttpException(502, 'The approval request failed.');
                }
            } else {
                $checklistResult->is_finished = ($checklistResult->status == 'posted') ? true : false;
            }

            $checklistResult->save();
        } catch (GuzzleException $exception) {
            Log::error('Custom form link could not be confirmed.', [
                'tenant_id' => $checklistResult->tenant_id,
                'checklist_result_id' => $checklistResult->id,
                'custom_form_id' => $checklistResult->custom_form_id,
                'exception' => $exception,
            ]);
            throw new HttpException(502, 'The checklist result was created, but its custom form link could not be confirmed.', $exception);
        }

        if ($response->status_code !== 200) {
            Log::error('Custom form link failed.', [
                'tenant_id' => $checklistResult->tenant_id,
                'checklist_result_id' => $checklistResult->id,
                'custom_form_id' => $checklistResult->custom_form_id,
                'status' => $response->status_code,
            ]);

            throw new HttpException(502, 'The checklist result was created, but its custom form link failed.');
        }

        return $checklistResult;
    }
}
