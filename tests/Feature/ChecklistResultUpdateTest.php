<?php

use App\Http\Middleware\AuthenticateAccess;
use App\Http\Requests\ChecklistResultRequest;
use App\Models\Checklist;
use App\Models\ChecklistResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ChecklistResultLinkRequest extends ChecklistResultRequest
{
    public int $linkStatus = 200;

    public function performRequest($method, $requestUrl, $formParams = [], $headers = [])
    {
        return ['status_code' => $this->linkStatus];
    }
}

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutMiddleware(AuthenticateAccess::class);
});

test('a failed custom form link is reported without deleting the created result', function () {
    config(['services.files.base_uri' => 'https://files.test', 'services.files.secret' => 'test']);
    $checklist = Checklist::create([
        'tenant_id' => 1, 'form_template_id' => 1, 'code' => 'C1', 'name' => 'Checklist',
    ]);
    $data = [
        'tenant_id' => 1, 'checklist_id' => $checklist->id, 'custom_form_id' => 4,
        'allotment' => 'location', 'allotment_code' => 'L1', 'period' => 'two months',
        'started_at' => '2026-01-01 08:00:00', 'ended_at' => '2026-03-01 08:00:00',
        'is_checked' => false, 'has_geolocation' => false, 'has_abnormal_answer' => false,
        'is_overdue' => false, 'need_approval' => false, 'has_save_to_draft' => true,
        'total_reject' => 0, 'is_finished' => false, 'status' => 'draft',
    ];
    $request = new ChecklistResultLinkRequest;
    $request->replace($data);
    $request->setValidator(Validator::make($data, $request->rules()));
    $request->linkStatus = 422;

    try {
        $request->store();
        $this->fail('A failed link must be reported.');
    } catch (HttpException $exception) {
        expect($exception->getStatusCode())->toBe(502);
    }

    $this->assertDatabaseHas('checklist_results', [
        'tenant_id' => 1, 'custom_form_id' => 4, 'period' => 'two months',
    ]);
});

test('a checklist result can be updated with a two month period', function () {
    $checklist = Checklist::create([
        'tenant_id' => 1, 'form_template_id' => 1, 'code' => 'C1', 'name' => 'Checklist',
    ]);
    $payload = [
        'tenant_id' => 1, 'checklist_id' => $checklist->id, 'custom_form_id' => 4,
        'allotment' => 'location', 'allotment_code' => 'L1', 'period' => 'day',
        'started_at' => '2026-01-01 08:00:00', 'ended_at' => '2026-03-01 08:00:00',
        'is_checked' => false, 'has_geolocation' => false, 'has_abnormal_answer' => false,
        'is_overdue' => false, 'need_approval' => false, 'has_save_to_draft' => true,
        'total_reject' => 0, 'is_finished' => false, 'status' => 'draft',
    ];
    $result = ChecklistResult::create($payload);

    $this->putJson("/api/checklist_results/{$result->id}", array_replace($payload, [
        'period' => 'two months', 'status' => 'posted',
    ]))->assertOk()->assertJsonPath('data.period', 'two months');
    $this->assertDatabaseHas('checklist_results', [
        'id' => $result->id, 'period' => 'two months', 'status' => 'posted',
    ]);

    $otherChecklist = Checklist::create([
        'tenant_id' => 2, 'form_template_id' => 1, 'code' => 'C2', 'name' => 'Other',
    ]);
    $this->putJson("/api/checklist_results/{$result->id}", array_replace($payload, [
        'tenant_id' => 2, 'checklist_id' => $otherChecklist->id,
    ]))->assertNotFound();
    $this->putJson("/api/checklist_results/{$result->id}", array_replace($payload, [
        'custom_form_id' => 5,
    ]))->assertUnprocessable();
    $this->putJson("/api/checklist_results/{$result->id}", array_replace($payload, [
        'checklist_id' => $otherChecklist->id,
    ]))->assertUnprocessable()->assertJsonValidationErrors('checklist_id');
});
