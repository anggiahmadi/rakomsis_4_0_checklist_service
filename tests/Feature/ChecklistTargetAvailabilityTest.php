<?php

use App\Http\Middleware\AuthenticateAccess;
use App\Models\Checklist;
use App\Models\ChecklistTarget;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutMiddleware(AuthenticateAccess::class);
});

function availabilityTarget(): ChecklistTarget
{
    return ChecklistTarget::create([
        'tenant_id' => 1, 'code' => 'T1', 'name' => 'Target',
        'started_at' => '2026-01-01', 'ended_at' => '2026-01-31',
    ]);
}

function availabilityChecklist(ChecklistTarget $target, string $code, string $period, array $days): void
{
    $weekdays = array_fill_keys(['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'], false);
    $checklist = Checklist::create(array_merge($weekdays, array_fill_keys($days, true), [
        'tenant_id' => 1, 'form_template_id' => 1, 'code' => $code, 'name' => $code, 'period' => $period,
    ]));
    $target->checklistTargetDetails()->create([
        'tenant_id' => 1, 'checklist_id' => $checklist->id, 'location_id' => 3,
        'allotment' => 'location', 'allotment_code' => $code,
    ]);
}

function availabilityUrl(ChecklistTarget $target, string $period, string $start, string $end): string
{
    return "/api/checklist_targets/{$target->id}/detail?".http_build_query([
        'location_id' => 3, 'period' => $period, 'started_at' => $start, 'ended_at' => $end,
    ]);
}

test('day and hour checklists only appear on their enabled weekdays', function () {
    $target = availabilityTarget();
    foreach (['day', 'hour'] as $period) {
        availabilityChecklist($target, "$period-saturday", $period, ['sat']);
        availabilityChecklist($target, "$period-monday", $period, ['mon']);
        availabilityChecklist($target, "$period-disabled", $period, []);
    }

    foreach (['day', 'hour'] as $period) {
        $this->getJson(availabilityUrl($target, $period, '2026-01-10', '2026-01-10'))->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.code', "$period-saturday");
        $this->getJson(availabilityUrl($target, $period, '2026-01-11', '2026-01-11'))->assertOk()
            ->assertJsonPath('data', []);
        $this->getJson(availabilityUrl($target, $period, '2026-01-12', '2026-01-12'))->assertOk()
            ->assertJsonPath('data.0.code', "$period-monday");
    }
});

test('holidays exclude exact days but an eligible day in a range keeps a checklist', function () {
    $target = availabilityTarget();
    availabilityChecklist($target, 'saturday', 'day', ['sat']);
    availabilityChecklist($target, 'monday', 'day', ['mon']);

    $url = availabilityUrl($target, 'day', '2026-01-10', '2026-01-10');
    $this->getJson($url.'&'.http_build_query(['holiday_dates' => ['2026-01-10']]))->assertOk()
        ->assertJsonPath('data', []);
    $this->getJson($url.'&'.http_build_query(['holiday_dates' => ['2026-01-11']]))->assertOk()
        ->assertJsonPath('data.0.code', 'saturday');

    $range = availabilityUrl($target, 'day', '2026-01-10', '2026-01-12');
    $this->getJson($range.'&'.http_build_query(['holiday_dates' => ['2026-01-10']]))->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.code', 'monday');
    $this->getJson($range.'&'.http_build_query(['holiday_dates' => ['2026-01-10', '2026-01-12']]))->assertOk()
        ->assertJsonPath('data', []);
    $this->getJson($range.'&'.http_build_query(['holiday_dates' => ['2026-01-10', '2026-01-12'], 'per_page' => 2]))->assertOk()
        ->assertJsonPath('data.data', [])
        ->assertJsonPath('data.next_cursor', null);
});

test('hour holidays and other period weekday flags are handled separately', function () {
    $target = availabilityTarget();
    availabilityChecklist($target, 'hourly', 'hour', ['sat']);
    availabilityChecklist($target, 'weekly', 'week', []);
    availabilityChecklist($target, 'monthly', 'month', []);

    $this->getJson(availabilityUrl($target, 'hour', '2026-01-10', '2026-01-10').'&'.http_build_query([
        'holiday_dates' => ['2026-01-10'],
    ]))->assertOk()->assertJsonPath('data', []);

    foreach (['week' => 'weekly', 'month' => 'monthly'] as $period => $code) {
        $this->getJson(availabilityUrl($target, $period, '2026-01-10', '2026-01-10').'&'.http_build_query([
            'holiday_dates' => ['2026-01-10'],
        ]))->assertOk()->assertJsonPath('data.0.code', $code);
    }

    $this->getJson(availabilityUrl($target, 'week', '2026-01-10', '2026-01-10').'&'.http_build_query([
        'holiday_dates' => ['invalid'],
    ]))->assertOk()->assertJsonPath('data.0.code', 'weekly');
});

test('invalid holiday dates are rejected', function () {
    $target = availabilityTarget();
    $this->getJson(availabilityUrl($target, 'day', '2026-01-10', '2026-01-10').'&'.http_build_query([
        'holiday_dates' => ['2026-01-99'],
    ]))->assertUnprocessable()->assertJsonValidationErrors('holiday_dates.0');
});
