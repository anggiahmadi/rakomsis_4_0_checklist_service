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

function paginatedTargetFixtures(): array
{
    $checklist = Checklist::create([
        'tenant_id' => 1, 'form_template_id' => 1, 'code' => 'C1', 'name' => 'Checklist',
    ]);
    $target = ChecklistTarget::create([
        'tenant_id' => 1, 'code' => 'T1', 'name' => 'Target',
        'started_at' => '2026-01-01', 'ended_at' => '2026-01-31',
    ]);
    $otherTarget = ChecklistTarget::create([
        'tenant_id' => 2, 'code' => 'T1', 'name' => 'Other',
        'started_at' => '2026-01-01', 'ended_at' => '2026-01-31',
    ]);
    foreach ([10, 11, 12, 13, 14] as $id) {
        $target->checklistTargetDetails()->create([
            'tenant_id' => 1, 'checklist_id' => $checklist->id, 'location_id' => $id <= 12 ? 3 : 4,
            'allotment' => 'location', 'allotment_code' => "L$id",
        ]);
    }
    $otherTarget->checklistTargetDetails()->create([
        'tenant_id' => 2, 'checklist_id' => $checklist->id, 'location_id' => 99,
        'allotment' => 'location', 'allotment_code' => 'L99',
    ]);

    return [$target, $otherTarget, $checklist];
}

test('show paginates details with stable cursors and keeps checklist and target locations', function () {
    [$target, $otherTarget, $checklist] = paginatedTargetFixtures();
    $ids = $target->checklistTargetDetails()->orderBy('id')->pluck('id')->all();
    $url = "/api/checklist_targets/{$target->id}";

    $first = $this->getJson($url.'?per_page=2')->assertOk()
        ->assertJsonPath('data.id', $target->id)
        ->assertJsonPath('data.checklist_target_details.per_page', 2)
        ->assertJsonPath('data.checklist_target_details.data.0.id', $ids[0])
        ->assertJsonPath('data.checklist_target_details.data.1.id', $ids[1])
        ->assertJsonPath('data.checklist_target_details.data.0.checklist.id', $checklist->id)
        ->assertJsonPath('data.checklist_target_details.data.0.checklist.name', 'Checklist')
        ->assertJsonPath('data.checklist_target_details.prev_page_url', null)
        ->assertJsonPath('data.location_ids', [3, 4]);

    $next = $first->json('data.checklist_target_details.next_page_url');
    expect($next)->toStartWith($url.'?')->toContain('per_page=2', 'cursor=');

    $second = $this->getJson($next)->assertOk()
        ->assertJsonPath('data.checklist_target_details.data.0.id', $ids[2])
        ->assertJsonPath('data.checklist_target_details.data.1.id', $ids[3])
        ->assertJsonPath('data.location_ids', [3, 4]);

    $last = $this->getJson($second->json('data.checklist_target_details.next_page_url'))->assertOk()
        ->assertJsonCount(1, 'data.checklist_target_details.data')
        ->assertJsonPath('data.checklist_target_details.data.0.id', $ids[4])
        ->assertJsonPath('data.checklist_target_details.next_cursor', null)
        ->assertJsonPath('data.checklist_target_details.next_page_url', null);

    $this->getJson($last->json('data.checklist_target_details.prev_page_url'))->assertOk()
        ->assertJsonPath('data.checklist_target_details.data.0.id', $ids[2])
        ->assertJsonPath('data.checklist_target_details.data.1.id', $ids[3]);

    $this->getJson("/api/checklist_targets/{$otherTarget->id}?per_page=2")->assertOk()
        ->assertJsonCount(1, 'data.checklist_target_details.data')
        ->assertJsonPath('data.location_ids', [99]);
});

test('get by code uses the same pagination and preserves its lookup parameters', function () {
    [$target, $otherTarget] = paginatedTargetFixtures();
    $ids = $target->checklistTargetDetails()->orderBy('id')->pluck('id')->all();
    $url = '/api/checklist_targets-get-by-code?tenant_id=1&code=T1&total_per_page=2';

    $first = $this->getJson($url)->assertOk()
        ->assertJsonPath('data.id', $target->id)
        ->assertJsonPath('data.checklist_target_details.per_page', 2)
        ->assertJsonPath('data.checklist_target_details.data.0.id', $ids[0])
        ->assertJsonPath('data.checklist_target_details.data.0.checklist.code', 'C1')
        ->assertJsonPath('data.location_ids', [3, 4]);

    $next = $first->json('data.checklist_target_details.next_page_url');
    parse_str(parse_url($next, PHP_URL_QUERY), $query);
    expect($query)->toMatchArray(['tenant_id' => '1', 'code' => 'T1', 'per_page' => '2']);
    $this->getJson($next)->assertOk()
        ->assertJsonPath('data.checklist_target_details.data.0.id', $ids[2]);

    $this->getJson('/api/checklist_targets-get-by-code?tenant_id=2&code=T1')->assertOk()
        ->assertJsonPath('data.id', $otherTarget->id)
        ->assertJsonPath('data.location_ids', [99]);
    $this->getJson('/api/checklist_targets-get-by-code?tenant_id=1&code=MISSING')->assertOk()
        ->assertJsonPath('data', null);
});

test('detail pagination defaults to 50, caps at 100 and handles empty targets', function () {
    [$target] = paginatedTargetFixtures();
    $empty = ChecklistTarget::create([
        'tenant_id' => 1, 'code' => 'EMPTY', 'name' => 'Empty',
        'started_at' => '2026-01-01', 'ended_at' => '2026-01-31',
    ]);
    $this->getJson("/api/checklist_targets/{$target->id}")->assertOk()
        ->assertJsonPath('data.checklist_target_details.per_page', 50)
        ->assertJsonCount(5, 'data.checklist_target_details.data');

    $this->getJson("/api/checklist_targets/{$empty->id}")->assertOk()
        ->assertJsonPath('data.checklist_target_details.data', [])
        ->assertJsonPath('data.checklist_target_details.next_cursor', null)
        ->assertJsonPath('data.location_ids', []);

    foreach (['per_page=0', 'per_page=101', 'total_per_page=-1', 'cursor=invalid'] as $query) {
        $this->getJson("/api/checklist_targets/{$target->id}?{$query}")->assertUnprocessable();
    }

    $this->getJson('/api/checklist_targets-get-by-code?tenant_id=1&code=T1&per_page=101')
        ->assertUnprocessable();
    $this->getJson("/api/checklist_targets/{$target->id}?per_page=100")->assertOk()
        ->assertJsonPath('data.checklist_target_details.per_page', 100);
    $this->getJson("/api/checklist_targets/{$target->id}?cursor=".base64_encode('{"_pointsToNextItems":true}'))
        ->assertUnprocessable();
});

test('clients can omit distinct location IDs when they do not need them', function () {
    [$target] = paginatedTargetFixtures();
    $response = $this->getJson("/api/checklist_targets/{$target->id}?per_page=2&include_location_ids=0")->assertOk()
        ->assertJsonMissingPath('data.location_ids');

    $next = $response->json('data.checklist_target_details.next_page_url');
    parse_str(parse_url($next, PHP_URL_QUERY), $query);
    expect($query)->toMatchArray(['include_location_ids' => '0']);
    $this->getJson($next)->assertOk()->assertJsonMissingPath('data.location_ids');
});

test('pagination is bounded and checklist lookups only use the current page', function () {
    [$target] = paginatedTargetFixtures();
    $queries = [];
    DB::listen(function ($query) use (&$queries) {
        $queries[] = $query;
    });

    $this->getJson("/api/checklist_targets/{$target->id}?per_page=2")->assertOk();

    $detailQuery = collect($queries)->first(fn ($query) => str_contains($query->sql, 'from "checklist_target_details"')
        && str_contains($query->sql, 'limit'));
    expect($detailQuery)->not->toBeNull()
        ->and($detailQuery->sql)->toContain('order by "id" asc', 'limit 3');

    $checklistQuery = collect($queries)->first(fn ($query) => str_contains($query->sql, 'from "checklists"'));
    expect($checklistQuery)->not->toBeNull()
        ->and($checklistQuery->bindings)->toBe([1]);
});

test('a target with more than 100000 details still returns only the requested page', function () {
    [$target, $otherTarget, $checklist] = paginatedTargetFixtures();
    for ($start = 1; $start <= 100000; $start += 500) {
        $rows = array_map(fn ($id) => [
            'tenant_id' => 1, 'checklist_target_id' => $target->id, 'checklist_id' => $checklist->id,
            'location_id' => 3, 'allotment' => 'location', 'allotment_code' => "L$id",
        ], range($start, $start + 499));
        DB::table('checklist_target_details')->insert($rows);
    }

    $queries = [];
    DB::listen(function ($query) use (&$queries) {
        $queries[] = $query;
    });

    $first = $this->getJson("/api/checklist_targets/{$target->id}?per_page=100")->assertOk()
        ->assertJsonCount(100, 'data.checklist_target_details.data')
        ->assertJsonPath('data.location_ids', [3, 4]);
    $firstIds = array_column($first->json('data.checklist_target_details.data'), 'id');

    $this->getJson($first->json('data.checklist_target_details.next_page_url'))->assertOk()
        ->assertJsonCount(100, 'data.checklist_target_details.data')
        ->assertJsonPath('data.checklist_target_details.data.0.id', $firstIds[99] + 1);

    $detailQueries = collect($queries)->filter(fn ($query) => str_contains($query->sql, 'from "checklist_target_details"')
        && str_contains($query->sql, 'limit'));
    expect($detailQueries)->toHaveCount(2);
    foreach ($detailQueries as $query) {
        expect($query->sql)->toContain('limit 101');
    }
});
