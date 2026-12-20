<?php

use App\Http\Middleware\AuthenticateAccess;
use App\Models\Checklist;
use App\Models\ChecklistTarget;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutMiddleware(AuthenticateAccess::class);
});

function countTargetChecklist(string $code, string $period, int $quantity = 1): Checklist
{
    return Checklist::create([
        'tenant_id' => 1, 'form_template_id' => 1, 'code' => $code,
        'name' => $code, 'period' => $period, 'quantity' => $quantity,
    ]);
}

function countTargetDetail(ChecklistTarget $target, Checklist $checklist, string $allotment = 'L3', int $location = 3): void
{
    $target->checklistTargetDetails()->create([
        'tenant_id' => 1, 'checklist_id' => $checklist->id, 'location_id' => $location,
        'allotment' => 'location', 'allotment_code' => $allotment,
    ]);
}

function countTargetResult(Checklist $checklist, array $overrides = []): void
{
    DB::table('checklist_results')->insert(array_replace([
        'tenant_id' => 1, 'checklist_id' => $checklist->id, 'custom_form_id' => 1,
        'location_id' => 3, 'allotment' => 'location', 'allotment_code' => 'L3',
        'period' => $checklist->period, 'started_at' => '2026-01-06 08:00:00',
        'ended_at' => '2026-01-06 09:00:00',
    ], $overrides));
}

function countTargetQuery(ChecklistTarget $target, array $filters = []): array
{
    return array_merge([
        'tenant_id' => 1, 'checklist_target_id' => $target->id,
        'started_at' => '2026-01-05', 'ended_at' => '2026-01-09',
        'location_ids' => [3],
    ], $filters);
}

test('count target results aggregates quantities and result states without grouping by period', function () {
    $target = ChecklistTarget::create([
        'tenant_id' => 1, 'code' => 'T1', 'name' => 'Target',
        'started_at' => '2026-01-05', 'ended_at' => '2026-01-09',
    ]);
    $daily = countTargetChecklist('C1', 'day', 2);
    $weekly = countTargetChecklist('C2', 'week', 3);
    $monthly = countTargetChecklist('C3', 'month', 4);
    countTargetDetail($target, $daily);
    countTargetDetail($target, $weekly);
    countTargetDetail($target, $monthly);

    countTargetResult($daily, ['is_checked' => true, 'is_finished' => true]);
    countTargetResult($weekly, ['is_checked' => false]);
    countTargetResult($monthly, ['is_checked' => true, 'need_approval' => true]);
    countTargetResult($daily, ['is_checked' => true, 'is_finished' => true, 'need_approval' => true, 'approved_by' => 'Manager']);
    countTargetResult($daily, ['deleted_at' => '2026-01-06 10:00:00']);
    countTargetResult($daily, ['tenant_id' => 2]);
    countTargetResult($daily, ['location_id' => 4]);
    countTargetResult($daily, ['started_at' => '2026-01-10 08:00:00', 'ended_at' => '2026-01-10 09:00:00']);

    $this->getJson('/api/checklist_targets_count_results?' . http_build_query(countTargetQuery($target)))
        ->assertOk()
        ->assertJsonPath('data', [
            'total_targets' => 17,
            'total_finished' => 2,
            'total_not_finished' => 1,
            'total_target_checklist' => 17,
            'total_finish' => 2,
            'total_not_finish' => 1,
            'total_need_approval' => 1,
            'total_checklist' => 4,
            'total_remaining_target' => 15,
            'achievement_percentage' => 11.76,
        ]);
});

test('count target results applies checklist and allotment filters to targets and results', function () {
    $target = ChecklistTarget::create([
        'tenant_id' => 1, 'code' => 'T1', 'name' => 'Target',
        'started_at' => '2026-01-05', 'ended_at' => '2026-01-09',
    ]);
    $daily = countTargetChecklist('C1', 'day', 2);
    $weekly = countTargetChecklist('C2', 'week', 3);
    countTargetDetail($target, $daily);
    countTargetDetail($target, $daily, 'L4');
    countTargetDetail($target, $weekly);

    countTargetResult($daily, ['is_checked' => false]);
    countTargetResult($daily, ['allotment_code' => 'L4', 'is_checked' => false]);
    countTargetResult($weekly, ['is_checked' => true, 'is_finished' => true]);

    $this->getJson('/api/checklist_targets_count_results?' . http_build_query(countTargetQuery($target, [
        'checklist_ids' => [$daily->id], 'allotment_code' => 'L3',
    ])))->assertOk()
        ->assertJsonPath('data.total_targets', 10)
        ->assertJsonPath('data.total_checklist', 1)
        ->assertJsonPath('data.total_not_finished', 1);
});

test('same-day targets count once and zero targets still return results', function () {
    $target = ChecklistTarget::create([
        'tenant_id' => 1, 'code' => 'T1', 'name' => 'Target',
        'started_at' => '2026-01-06', 'ended_at' => '2026-01-06',
    ]);
    $daily = countTargetChecklist('C1', 'day', 2);
    countTargetDetail($target, $daily);
    countTargetResult($daily, ['is_checked' => true, 'is_finished' => true]);
    countTargetResult($daily, ['location_id' => 4, 'is_checked' => true, 'is_finished' => true]);

    $query = countTargetQuery($target, ['started_at' => '2026-01-06', 'ended_at' => '2026-01-06']);
    $this->getJson('/api/checklist_targets_count_results?' . http_build_query($query))
        ->assertOk()
        ->assertJsonPath('data.total_targets', 2)
        ->assertJsonPath('data.total_remaining_target', 1)
        ->assertJsonPath('data.achievement_percentage', 50);

    $this->getJson('/api/checklist_targets_resume_per_period?' . http_build_query($query))
        ->assertOk()
        ->assertJsonPath('data.0.total_target_checklist', 2);

    $this->getJson('/api/checklist_targets_count_results?' . http_build_query(countTargetQuery($target, [
        'location_ids' => [4],
    ])))->assertOk()
        ->assertJsonPath('data.total_targets', 0)
        ->assertJsonPath('data.total_checklist', 1)
        ->assertJsonPath('data.total_finished', 1)
        ->assertJsonPath('data.achievement_percentage', 0);
});
