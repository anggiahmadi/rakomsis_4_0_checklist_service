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

test('target details remain available until matching results reach the checklist quantity', function () {
    $checklist = Checklist::create([
        'tenant_id' => 1, 'form_template_id' => 1, 'code' => 'C1',
        'name' => 'Checklist', 'quantity' => 2, 'period' => 'day',
    ]);
    $target = ChecklistTarget::create([
        'tenant_id' => 1, 'code' => 'T1', 'name' => 'Target',
        'started_at' => '2026-01-01', 'ended_at' => '2026-01-31',
    ]);
    foreach ([10, 11] as $roomId) {
        $target->checklistTargetDetails()->create([
            'tenant_id' => 1, 'checklist_id' => $checklist->id,
            'location_id' => 3, 'room_id' => $roomId, 'allotment' => 'room',
            'allotment_code' => "R$roomId", 'allotment_name' => "Room $roomId",
        ]);
    }

    $result = [
        'tenant_id' => 1, 'checklist_id' => $checklist->id, 'custom_form_id' => 1,
        'location_id' => 3, 'room_id' => 10, 'allotment' => 'room', 'period' => 'day',
        'started_at' => '2026-01-10 08:00:00', 'ended_at' => '2026-01-10 09:00:00',
    ];
    $url = "/api/checklist_targets/{$target->id}/detail?location_id=3&period=day&started_at=2026-01-10&ended_at=2026-01-10";

    $response = $this->getJson($url)->assertOk()->assertJsonCount(2, 'data');
    expect(array_keys($response->json('data.0')))->toBe([
        'checklist_id', 'form_template_id', 'location_id', 'allotment', 'allotment_code',
        'allotment_name', 'timezone', 'code', 'name', 'period', 'need_approval',
        'quantity', 'remining_quantity',
    ]);
    $response->assertJsonPath('data.0.remining_quantity', 2);
    DB::table('checklist_results')->insert($result);
    $this->getJson($url)->assertOk()->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.remining_quantity', 1)
        ->assertJsonPath('data.1.remining_quantity', 2);

    DB::table('checklist_results')->insert(array_replace($result, [
        'started_at' => '2026-01-09 08:00:00', 'ended_at' => '2026-01-09 09:00:00',
    ]));
    DB::table('checklist_results')->insert(array_replace($result, ['tenant_id' => 2]));
    DB::table('checklist_results')->insert(array_replace($result, ['location_id' => 4]));
    DB::table('checklist_results')->insert(array_replace($result, ['allotment' => 'asset']));
    DB::table('checklist_results')->insert(array_replace($result, ['period' => 'week']));
    DB::table('checklist_results')->insert(array_replace($result, ['deleted_at' => '2026-01-10 10:00:00']));
    $this->getJson($url)->assertOk()->assertJsonCount(2, 'data');

    DB::table('checklist_results')->insert(array_replace($result, [
        'started_at' => '2026-01-09 23:00:00', 'ended_at' => '2026-01-10 01:00:00',
    ]));
    $response = $this->getJson($url)->assertOk()->assertJsonCount(1, 'data');
    $response->assertJsonPath('data.0.allotment_code', 'R11')
        ->assertJsonPath('data.0.remining_quantity', 2);
});

test('result counts are specific to each checklist detail', function () {
    $target = ChecklistTarget::create([
        'tenant_id' => 1, 'code' => 'T1', 'name' => 'Target',
        'started_at' => '2026-01-01', 'ended_at' => '2026-01-31',
    ]);

    $checklists = collect(['C1', 'C2'])->map(function ($code) use ($target) {
        $checklist = Checklist::create([
            'tenant_id' => 1, 'form_template_id' => 1, 'code' => $code,
            'name' => $code, 'quantity' => 2, 'period' => 'day',
        ]);
        $target->checklistTargetDetails()->create([
            'tenant_id' => 1, 'checklist_id' => $checklist->id,
            'location_id' => 3, 'allotment' => 'location',
            'allotment_code' => 'L3', 'allotment_name' => 'Location 3',
        ]);

        return $checklist;
    });

    $result = [
        'tenant_id' => 1, 'custom_form_id' => 1, 'location_id' => 3,
        'allotment' => 'location', 'period' => 'day',
        'started_at' => '2026-01-10 08:00:00', 'ended_at' => '2026-01-10 09:00:00',
    ];
    DB::table('checklist_results')->insert($result + ['checklist_id' => $checklists[0]->id]);
    DB::table('checklist_results')->insert($result + ['checklist_id' => $checklists[1]->id]);
    DB::table('checklist_results')->insert($result + ['checklist_id' => $checklists[1]->id]);

    $url = "/api/checklist_targets/{$target->id}/detail?location_id=3&period=day&started_at=2026-01-10&ended_at=2026-01-10";
    $this->getJson($url)->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.checklist_id', $checklists[0]->id)
        ->assertJsonPath('data.0.remining_quantity', 1);
});
