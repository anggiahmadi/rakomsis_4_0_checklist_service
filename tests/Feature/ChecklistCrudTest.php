<?php

use App\Http\Middleware\AuthenticateAccess;
use App\Models\Checklist;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutMiddleware(AuthenticateAccess::class);
});

test('checklists save draft settings and divisions and can be restored', function () {
    $payload = [
        'tenant_id' => 1,
        'form_template_id' => 1,
        'code' => 'C1',
        'name' => 'Checklist',
        'quantity' => 1,
        'period' => 'day',
        'mon' => true, 'tue' => true, 'wed' => true, 'thu' => true,
        'fri' => true, 'sat' => false, 'sun' => false,
        'need_approval' => false,
        'has_save_to_draft' => true,
        'has_unfinish_notification' => false,
        'divisions' => [['division_id' => 12]],
    ];

    $id = $this->postJson('/api/checklists', $payload)->assertCreated()->json('data.id');
    $this->assertDatabaseHas('checklists', ['id' => $id, 'has_save_to_draft' => true]);
    $this->assertDatabaseHas('checklist_division', ['checklist_id' => $id, 'division_id' => 12]);

    $this->deleteJson("/api/checklists/{$id}")->assertOk();
    $this->assertSoftDeleted('checklists', ['id' => $id]);
    $this->putJson("/api/checklists/{$id}/restore", ['tenant_id' => 2])->assertNotFound();
    $this->putJson("/api/checklists/{$id}/restore", ['tenant_id' => 1])->assertOk();
    $this->assertDatabaseHas('checklists', ['id' => $id, 'deleted_at' => null]);
});

test('checklist targets can be deleted and restored within their tenant', function () {
    $checklistId = Checklist::create([
        'tenant_id' => 1, 'form_template_id' => 1, 'code' => 'C1', 'name' => 'Checklist',
    ])->id;
    $target = [
        'tenant_id' => 1, 'code' => 'CT1', 'name' => 'Target',
        'started_at' => '2026-01-01 08:00:00', 'ended_at' => '2026-01-02 08:00:00',
        'checklist_target_details' => [[
            'tenant_id' => 1, 'checklist_id' => $checklistId,
            'location_id' => 3, 'allotment' => 'location',
            'allotment_code' => 'L1', 'allotment_name' => 'Location',
            'timezone' => 'Asia/Jakarta',
        ]],
    ];
    $id = $this->postJson('/api/checklist_targets', $target)->assertCreated()->json('data.id');
    $this->assertDatabaseHas('checklist_target_details', ['checklist_target_id' => $id, 'checklist_id' => $checklistId]);
    $this->deleteJson("/api/checklist_targets/{$id}")->assertOk();
    $this->assertSoftDeleted('checklist_targets', ['id' => $id]);
    $this->putJson("/api/checklist_targets/{$id}/restore", ['tenant_id' => 2])->assertNotFound();
    $this->putJson("/api/checklist_targets/{$id}/restore", ['tenant_id' => 1])->assertOk();
    $this->assertDatabaseHas('checklist_targets', ['id' => $id, 'deleted_at' => null]);
});
