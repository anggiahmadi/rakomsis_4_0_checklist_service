<?php

use App\Services\CustomFormStatusUpdater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;

uses(RefreshDatabase::class);

beforeEach(function () {
    $checklist = DB::table('checklists')->insertGetId([
        'tenant_id' => 1, 'form_template_id' => 42, 'code' => 'C1', 'name' => 'Checklist',
    ]);
    $this->resultId = DB::table('checklist_results')->insertGetId([
        'tenant_id' => 1, 'checklist_id' => $checklist, 'custom_form_id' => 91,
        'allotment' => 'location', 'started_at' => '2026-01-01 08:00:00',
        'ended_at' => '2026-01-01 09:00:00', 'status' => 'draft',
    ]);
    $this->event = [
        'custom_form_id' => 91,
        'data' => [
            'id' => 91, 'tenant_id' => 1, 'source' => 'checklist_results',
            'source_id' => $this->resultId, 'form_template_id' => 42, 'status' => 'posted',
        ],
    ];
});

test('synchronizes the linked checklist result status', function () {
    $updater = app(CustomFormStatusUpdater::class);
    $updater->handle(json_encode($this->event, JSON_THROW_ON_ERROR));
    $this->assertDatabaseHas('checklist_results', ['id' => $this->resultId, 'status' => 'posted']);

    $this->event['data']['status'] = 'draft';
    $updater->handle(json_encode($this->event, JSON_THROW_ON_ERROR));
    $this->assertDatabaseHas('checklist_results', ['id' => $this->resultId, 'status' => 'draft']);
});

test('rejects invalid and mismatched messages without updating the result', function () {
    Log::spy();
    $updater = app(CustomFormStatusUpdater::class);
    $updater->handle('{invalid');

    foreach ([
        ['custom_form_id', 92],
        ['data.id', 92],
        ['data.tenant_id', 2],
        ['data.source_id', 999],
        ['data.form_template_id', 0],
        ['data.status', 'invalid'],
        ['data.source', 'project_steps'],
    ] as [$key, $value]) {
        $event = $this->event;
        data_set($event, $key, $value);
        $updater->handle(json_encode($event, JSON_THROW_ON_ERROR));
    }

    $this->assertDatabaseHas('checklist_results', ['id' => $this->resultId, 'status' => 'draft']);
    Log::shouldHaveReceived('warning')->atLeast()->once();
});

test('updates only the targeted tenant and does not update deleted results', function () {
    $otherChecklist = DB::table('checklists')->insertGetId([
        'tenant_id' => 2, 'form_template_id' => 42, 'code' => 'C2', 'name' => 'Other checklist',
    ]);
    $otherResult = DB::table('checklist_results')->insertGetId([
        'tenant_id' => 2, 'checklist_id' => $otherChecklist, 'custom_form_id' => 91,
        'allotment' => 'location', 'started_at' => '2026-01-01 08:00:00',
        'ended_at' => '2026-01-01 09:00:00', 'status' => 'draft',
    ]);

    $updater = app(CustomFormStatusUpdater::class);
    $updater->handle(json_encode($this->event, JSON_THROW_ON_ERROR));
    $this->assertDatabaseHas('checklist_results', ['id' => $this->resultId, 'status' => 'posted']);
    $this->assertDatabaseHas('checklist_results', ['id' => $otherResult, 'status' => 'draft']);

    DB::table('checklist_results')->where('id', $this->resultId)
        ->update(['status' => 'draft', 'deleted_at' => now()]);
    $updater->handle(json_encode($this->event, JSON_THROW_ON_ERROR));
    $this->assertDatabaseHas('checklist_results', ['id' => $this->resultId, 'status' => 'draft']);
});

test('the command subscribes to the file service channel and processes messages', function () {
    $connection = Mockery::mock();
    Redis::shouldReceive('connection')->once()->with('custom_form_events')->andReturn($connection);
    $connection->shouldReceive('subscribe')->once()->withArgs(function ($channels, $callback) {
        expect($channels)->toBe(['custom form update']);
        $callback(json_encode($this->event, JSON_THROW_ON_ERROR));

        return true;
    });

    expect(Artisan::call('custom-forms:subscribe'))->toBe(1);
    $this->assertDatabaseHas('checklist_results', ['id' => $this->resultId, 'status' => 'posted']);
});
