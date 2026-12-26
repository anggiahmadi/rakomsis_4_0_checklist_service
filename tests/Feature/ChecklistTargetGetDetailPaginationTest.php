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

function getDetailPaginationFixtures(): array
{
    $checklist = Checklist::create([
        'tenant_id' => 1, 'form_template_id' => 1, 'code' => 'C1',
        'name' => 'Checklist', 'quantity' => 2, 'period' => 'day',
    ]);
    $weekly = Checklist::create([
        'tenant_id' => 1, 'form_template_id' => 1, 'code' => 'C2',
        'name' => 'Weekly', 'quantity' => 2, 'period' => 'week',
    ]);
    $target = ChecklistTarget::create([
        'tenant_id' => 1, 'code' => 'T1', 'name' => 'Target',
        'started_at' => '2026-01-01', 'ended_at' => '2026-01-31',
    ]);
    $otherTarget = ChecklistTarget::create([
        'tenant_id' => 1, 'code' => 'T2', 'name' => 'Other',
        'started_at' => '2026-01-01', 'ended_at' => '2026-01-31',
    ]);
    $ids = [];
    foreach ([10, 11, 12, 13, 14] as $roomId) {
        $ids[] = $target->checklistTargetDetails()->create([
            'tenant_id' => 1, 'checklist_id' => $checklist->id, 'location_id' => 3,
            'room_id' => $roomId, 'allotment' => 'room', 'allotment_code' => "R$roomId",
        ])->id;
    }
    $target->checklistTargetDetails()->create([
        'tenant_id' => 1, 'checklist_id' => $weekly->id, 'location_id' => 3,
        'room_id' => 15, 'allotment' => 'room', 'allotment_code' => 'R15',
    ]);
    $target->checklistTargetDetails()->create([
        'tenant_id' => 1, 'checklist_id' => $checklist->id, 'location_id' => 4,
        'room_id' => 16, 'allotment' => 'room', 'allotment_code' => 'R16',
    ]);
    $otherTarget->checklistTargetDetails()->create([
        'tenant_id' => 1, 'checklist_id' => $checklist->id, 'location_id' => 3,
        'room_id' => 17, 'allotment' => 'room', 'allotment_code' => 'R17',
    ]);

    return [$target, $checklist, $ids];
}

function getDetailPaginationUrl(ChecklistTarget $target, array $parameters = []): string
{
    return "/api/checklist_targets/{$target->id}/detail?".http_build_query(array_merge([
        'location_id' => 3, 'period' => 'day', 'started_at' => '2026-01-10', 'ended_at' => '2026-01-10',
    ], $parameters));
}

test('get detail keeps its original array response without pagination parameters', function () {
    [$target] = getDetailPaginationFixtures();
    $response = $this->getJson(getDetailPaginationUrl($target))->assertOk()->assertJsonCount(5, 'data');

    $this->assertArrayNotHasKey('id', $response->json('data.0'));
    $response->assertJsonPath('data.0.allotment_code', 'R10')
        ->assertJsonPath('data.0.remaining_quantity', 2);
});

test('get detail cursor pagination preserves filters and remaining quantities in both directions', function () {
    [$target, $checklist, $ids] = getDetailPaginationFixtures();
    DB::table('checklist_results')->insert([
        'tenant_id' => 1, 'checklist_id' => $checklist->id, 'custom_form_id' => 1, 'location_id' => 3,
        'room_id' => 11, 'allotment' => 'room', 'period' => 'day',
        'started_at' => '2026-01-10 08:00:00', 'ended_at' => '2026-01-10 09:00:00',
    ]);
    $url = getDetailPaginationUrl($target, ['per_page' => 2]);

    $first = $this->getJson($url)->assertOk()
        ->assertJsonPath('data.per_page', 2)
        ->assertJsonPath('data.data.0.id', $ids[0])
        ->assertJsonPath('data.data.1.id', $ids[1])
        ->assertJsonPath('data.data.1.remaining_quantity', 1)
        ->assertJsonPath('data.prev_page_url', null);

    $next = $first->json('data.next_page_url');
    parse_str(parse_url($next, PHP_URL_QUERY), $query);
    expect($query)->toMatchArray([
        'location_id' => '3', 'period' => 'day', 'started_at' => '2026-01-10',
        'ended_at' => '2026-01-10', 'per_page' => '2',
    ])->and($next)->toStartWith("/api/checklist_targets/{$target->id}/detail?");

    $second = $this->getJson($next)->assertOk()
        ->assertJsonPath('data.data.0.id', $ids[2])
        ->assertJsonPath('data.data.1.id', $ids[3]);
    $last = $this->getJson($second->json('data.next_page_url'))->assertOk()
        ->assertJsonCount(1, 'data.data')
        ->assertJsonPath('data.data.0.id', $ids[4])
        ->assertJsonPath('data.next_cursor', null);
    $this->getJson($last->json('data.prev_page_url'))->assertOk()
        ->assertJsonPath('data.data.0.id', $ids[2])
        ->assertJsonPath('data.data.1.id', $ids[3]);
});

test('get detail supports standard page numbers with a bounded size and exact total', function () {
    [$target, $checklist, $ids] = getDetailPaginationFixtures();
    DB::table('checklist_results')->insert(array_map(fn ($index) => [
        'tenant_id' => 1, 'checklist_id' => $checklist->id, 'custom_form_id' => 1, 'location_id' => 3,
        'room_id' => 10, 'allotment' => 'room', 'period' => 'day',
        'started_at' => '2026-01-10 08:00:00', 'ended_at' => '2026-01-10 09:00:00',
    ], [1, 2]));

    $first = $this->getJson(getDetailPaginationUrl($target, ['page' => 1, 'total_per_page' => 2]))->assertOk()
        ->assertJsonPath('data.current_page', 1)
        ->assertJsonPath('data.per_page', 2)
        ->assertJsonPath('data.total', 4)
        ->assertJsonPath('data.data.0.id', $ids[1]);
    $this->getJson($first->json('data.next_page_url'))->assertOk()
        ->assertJsonPath('data.current_page', 2)
        ->assertJsonPath('data.total', 4)
        ->assertJsonPath('data.data.0.id', $ids[3])
        ->assertJsonPath('data.data.1.id', $ids[4]);
    $this->getJson(getDetailPaginationUrl($target, ['page' => 99]))->assertOk()
        ->assertJsonPath('data.data', [])
        ->assertJsonPath('data.total', 4);
    $this->getJson(getDetailPaginationUrl($target, ['location_id' => 99, 'per_page' => 2]))->assertOk()
        ->assertJsonPath('data.data', [])
        ->assertJsonPath('data.next_cursor', null);
});

test('get detail preserves parameters forwarded as a GET JSON body by the gateway', function () {
    [$target] = getDetailPaginationFixtures();
    $parameters = [
        'location_id' => 3, 'period' => 'day', 'started_at' => '2026-01-10', 'ended_at' => '2026-01-10',
        'per_page' => 2,
    ];

    $first = $this->json('GET', "/api/checklist_targets/{$target->id}/detail", $parameters)->assertOk();
    $next = $first->json('data.next_page_url');
    parse_str(parse_url($next, PHP_URL_QUERY), $query);
    expect($query)->toMatchArray([
        'location_id' => '3', 'period' => 'day', 'started_at' => '2026-01-10',
        'ended_at' => '2026-01-10', 'per_page' => '2',
    ]);
    $this->getJson($next)->assertOk()->assertJsonPath('data.data.0.allotment_code', 'R12');
});

test('get detail validates pagination options and limits the SQL rows read', function () {
    [$target] = getDetailPaginationFixtures();
    foreach ([
        ['per_page' => 0], ['per_page' => 101], ['page' => 0], ['cursor' => 'invalid'],
        ['cursor' => base64_encode('{"_pointsToNextItems":true}')], ['page' => 1, 'cursor' => 'invalid'],
    ] as $parameters) {
        $this->getJson(getDetailPaginationUrl($target, $parameters))->assertUnprocessable();
    }

    $queries = [];
    DB::listen(function ($query) use (&$queries) {
        $queries[] = $query;
    });
    $this->getJson(getDetailPaginationUrl($target, ['per_page' => 2]))->assertOk();

    $detailQueries = collect($queries)->filter(fn ($query) => str_contains($query->sql, 'from "checklist_target_details"'));
    expect($detailQueries)->toHaveCount(1)
        ->and($detailQueries->first()->sql)->toContain('limit 3', 'order by "checklist_target_details"."id" asc');
});
