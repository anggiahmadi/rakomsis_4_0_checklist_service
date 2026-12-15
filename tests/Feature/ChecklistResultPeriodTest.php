<?php

use App\Http\Requests\ChecklistResultRequest;
use App\Models\Checklist;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;

class PeriodLinkRequest extends ChecklistResultRequest
{
    public function performRequest($method, $requestUrl, $formParams = [], $headers = [])
    {
        return ['status_code' => 200];
    }
}

uses(RefreshDatabase::class);

function storePeriodResult(Checklist $checklist, string $period, string $startedAt)
{
    config(['services.files.base_uri' => 'https://files.test', 'services.files.secret' => 'test']);
    $data = [
        'tenant_id' => 1, 'checklist_id' => $checklist->id, 'custom_form_id' => 4,
        'allotment' => 'location', 'allotment_code' => 'L1', 'location_id' => 5, 'period' => $period,
        'started_at' => $startedAt, 'ended_at' => $startedAt,
        'is_checked' => false, 'has_geolocation' => false, 'has_abnormal_answer' => false,
        'is_overdue' => false, 'need_approval' => false, 'has_save_to_draft' => true,
        'total_reject' => 0, 'is_finished' => false, 'status' => 'draft',
    ];
    $request = new PeriodLinkRequest;
    $request->replace($data);
    $request->setValidator(Validator::make($data, $request->rules()));

    return $request->store();
}

beforeEach(function () {
    $this->checklist = Checklist::create(['tenant_id' => 1, 'form_template_id' => 1, 'code' => 'C1', 'name' => 'C']);
});

test('period windows follow the configured boundaries', function (string $period, string $given, string $start, string $end) {
    $result = storePeriodResult($this->checklist, $period, $given);

    expect(substr($result->started_at, 0, 10))->toBe($start)
        ->and(substr($result->ended_at, 0, 10))->toBe($end);
})->with([
    'week' => ['week', '2026-05-13', '2026-05-11', '2026-05-17'],
    'two weeks' => ['two weeks', '2026-05-13', '2026-05-11', '2026-05-24'],
    'two months' => ['two months', '2026-05-13', '2026-05-01', '2026-06-30'],
    'quarter' => ['quarter', '2026-05-13', '2026-05-01', '2026-07-31'],
    'half year first half' => ['half year', '2026-06-30', '2026-01-01', '2026-06-30'],
    'half year second half' => ['half year', '2026-07-01', '2026-07-01', '2026-12-31'],
]);

test('a similar existing result moves the next window forward', function () {
    storePeriodResult($this->checklist, 'two weeks', '2026-05-13');
    $second = storePeriodResult($this->checklist, 'two weeks', '2026-05-13');

    expect(substr($second->started_at, 0, 10))->toBe('2026-05-25')
        ->and(substr($second->ended_at, 0, 10))->toBe('2026-06-07');
});
