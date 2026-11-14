<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Checklist;
use App\Models\Task;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

function presentationContext(string $role = 'owner'): array
{
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->create(['user_id' => $user->id, 'wedding_id' => $wedding->id, 'role' => $role]);

    return [$user, $wedding];
}

test('inertia JSON negotiation retains the checklist page and revoked JSON access returns 403', function () {
    [$user, $wedding] = presentationContext();
    $checklist = Checklist::factory()->for($wedding)->create();
    $url = route('weddings.checklists.show', [$wedding, $checklist]);

    $version = app(HandleInertiaRequests::class)->version(Request::create($url));
    $this->actingAs($user)->get($url, ['Accept' => 'application/json', 'X-Inertia' => 'true', 'X-Inertia-Version' => $version])
        ->assertOk()->assertHeader('X-Inertia', 'true')
        ->assertJsonPath('component', 'project/checklist/checklist-manage')
        ->assertJsonPath('props.page_context.kind', 'checklists.show')
        ->assertJsonMissingPath('props.tasks');

    WeddingMember::query()->where('wedding_id', $wedding->id)->where('user_id', $user->id)->delete();
    $this->getJson($url)->assertForbidden();
});

test('checklist payload measurements keep query counts bounded for full collections', function () {
    [$user, $wedding] = presentationContext();
    $this->travelTo('2026-11-01 17:00:00 UTC');
    $checklist = Checklist::factory()->for($wedding)->create();
    $this->actingAs($user);
    $measurements = [];
    $measure = function (string $scenario, string $url, bool $json) use (&$measurements) {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $start = hrtime(true);
        try {
            $response = $json ? $this->getJson($url) : $this->get($url);
            $duration = (hrtime(true) - $start) / 1_000_000;
            $queries = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
        }
        $response->assertOk();
        $measurements[] = ['scenario' => $scenario, 'queries' => count($queries), 'bytes' => strlen($response->getContent()), 'duration_ms' => round($duration, 3)];

        return $response;
    };

    $index = route('weddings.checklists.index', $wedding);
    $children = route('weddings.checklists.show', [$wedding, $checklist]);
    $measure('index_1', $index, false);
    Checklist::factory()->for($wedding)->count(19)->create();
    $measure('index_20', $index, false);
    Task::factory()->grouped($checklist)->count(10)->create();
    $measure('children_10', $children, true)->assertJsonCount(10, 'tasks');
    Task::factory()->grouped($checklist)->count(990)->create();
    $measure('children_1000', $children, true)->assertJsonCount(1000, 'tasks');

    expect($measurements[1]['queries'])->toBeLessThanOrEqual($measurements[0]['queries']);
    expect($measurements[3]['queries'])->toBeLessThanOrEqual($measurements[2]['queries']);
    fwrite(STDOUT, "\nCTM_MEASUREMENTS ".json_encode($measurements)."\n");
});

test('checklist summaries are authoritative without initial child collections', function () {
    [$user, $wedding] = presentationContext();
    $this->travelTo(now()->setTimezone('Asia/Jakarta')->setDate(2026, 11, 1)->startOfDay());
    $checklist = Checklist::factory()->for($wedding)->create();
    Task::factory()->grouped($checklist)->create(['status' => 'todo', 'priority' => 'high', 'due_date' => '2026-11-03']);
    Task::factory()->grouped($checklist)->create(['status' => 'in_progress', 'priority' => 'low', 'due_date' => '2026-10-31']);
    Task::factory()->grouped($checklist)->create(['status' => 'cancelled', 'priority' => 'high', 'due_date' => '2020-01-01']);
    Task::factory()->create(['checklist_id' => $checklist->id, 'status' => 'completed']);
    $this->actingAs($user)->get(route('weddings.checklists.index', $wedding))
        ->assertInertia(fn (Assert $page) => $page->component('project/checklist/checklist-manage')
            ->where('wedding.id', (string) $wedding->id)->where('business_timezone', 'Asia/Jakarta')
            ->where('business_date', '2026-11-01')->where('page_context.kind', 'checklists.index')
            ->where('checklists.0.id', (string) $checklist->id)->where('checklists.0.tasks_count', 3)
            ->where('checklists.0.summary.status', 'in_progress')
            ->where('checklists.0.summary.active_priority', 'high')->where('checklists.0.summary.active_due_date', '2026-10-31')
            ->where('checklists.0.summary.priority_matches.low', true)->where('checklists.0.summary.has_overdue', true)
            ->missing('checklists.0.tasks'));
});

test('summary status handles empty terminal and mixed tasks', function (array $statuses, string $expected) {
    [$user, $wedding] = presentationContext();
    $checklist = Checklist::factory()->for($wedding)->create();
    foreach ($statuses as $status) {
        Task::factory()->grouped($checklist)->create(['status' => $status]);
    }
    $response = $this->actingAs($user)->getJson(route('weddings.checklists.show', [$wedding, $checklist]));
    $response->assertOk()->assertJsonPath('checklist.summary.status', $expected)
        ->assertJsonPath('checklist.tasks_count', count($statuses))->assertJsonCount(count($statuses), 'tasks');
    if (! array_intersect($statuses, ['todo', 'in_progress'])) {
        $response->assertJsonPath('checklist.summary.active_priority', null)->assertJsonPath('checklist.summary.active_due_date', null);
    }
})->with([[[], 'todo'], [['cancelled'], 'cancelled'], [['completed', 'completed', 'cancelled'], 'completed'], [['completed', 'todo'], 'in_progress'], [['todo', 'cancelled'], 'todo']]);

test('full child JSON preserves exact IDs and excludes foreign relationships', function () {
    [$user, $wedding] = presentationContext();
    $checklist = Checklist::factory()->for($wedding)->create(['id' => 9007199254740993]);
    Task::factory()->grouped($checklist)->count(51)->create();
    $task = Task::factory()->grouped($checklist)->create(['id' => 9007199254740993]);
    $foreign = Task::factory()->create(['checklist_id' => $checklist->id]);
    $response = $this->actingAs($user)->getJson(route('weddings.checklists.show', [$wedding, $checklist]));
    $response->assertOk()->assertJsonPath('checklist_id', '9007199254740993')->assertJsonCount(52, 'tasks')
        ->assertJsonPath('tasks.51.id', '9007199254740993');
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
    expect(array_column($response->json('tasks'), 'id'))->not->toContain((string) $foreign->id);
    $this->get(route('weddings.checklists.show', [$wedding, $checklist]))
        ->assertInertia(fn (Assert $page) => $page->component('project/checklist/checklist-manage')
            ->where('page_context.kind', 'checklists.show')->where('page_context.resource_id', '9007199254740993')->missing('tasks'));
});

test('child JSON denies nonmembers and cross wedding parents', function () {
    [$user, $wedding] = presentationContext();
    $foreign = Checklist::factory()->create();
    $this->actingAs($user)->getJson(route('weddings.checklists.show', [$foreign->wedding, $foreign]))->assertForbidden();
    $this->getJson(route('weddings.checklists.show', [$wedding, $foreign]))->assertNotFound();
});

test('task show authorizes before redirecting to the original collection', function () {
    [$user, $wedding] = presentationContext('member');
    $task = Task::factory()->for($wedding)->create();
    $this->actingAs($user)->get(route('weddings.tasks.show', [$wedding, $task]))->assertRedirect(route('weddings.tasks.index', $wedding));
    $this->get(route('weddings.tasks.index', $wedding))->assertInertia(fn (Assert $page) => $page->component('project/checklist/task-manage')
        ->where('tasks.0.id', (string) $task->id)->where('tasks.0.permissions.update', false)->where('page_context.kind', 'tasks.index'));
    WeddingMember::query()->where('wedding_id', $wedding->id)->where('user_id', $user->id)->delete();
    $this->get(route('weddings.tasks.show', [$wedding, $task]))->assertForbidden();
});

test('authorized ready CTM reads seed the current wedding navigation target', function () {
    [$user, $wedding] = presentationContext();
    $wedding->forceFill(['onboarding_status' => 'completed'])->save();
    $this->actingAs($user)->get(route('weddings.checklists.index', $wedding))->assertInertia(fn (Assert $page) => $page
        ->where('navigationContext.weddingId', (string) $wedding->id)
        ->where('navigationContext.checklistTarget', route('weddings.checklists.index', $wedding, false)));
});

test('initial summary query count does not grow with parent rows', function () {
    [$user, $wedding] = presentationContext();
    Checklist::factory()->for($wedding)->create();
    $this->actingAs($user);
    DB::enableQueryLog();
    $this->get(route('weddings.checklists.index', $wedding))->assertOk();
    $one = count(DB::getQueryLog());
    DB::disableQueryLog();
    Checklist::factory()->for($wedding)->count(19)->create();
    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->get(route('weddings.checklists.index', $wedding))->assertOk();
    $many = count(DB::getQueryLog());
    DB::disableQueryLog();
    expect($many)->toBeLessThanOrEqual($one);
});

test('legacy thousand child tasks remain complete and due today is not overdue', function () {
    [$user, $wedding] = presentationContext();
    $this->travelTo('2026-11-01 17:00:00 UTC');
    $checklist = Checklist::factory()->for($wedding)->create();
    Task::factory()->grouped($checklist)->count(1000)->create(['status' => 'todo', 'due_date' => '2026-11-02']);
    $this->actingAs($user)->getJson(route('weddings.checklists.show', [$wedding, $checklist]))->assertOk()
        ->assertJsonCount(1000, 'tasks')->assertJsonPath('checklist.tasks_count', 1000)->assertJsonPath('checklist.summary.has_overdue', false);
    $this->get(route('weddings.checklists.index', $wedding))->assertInertia(fn (Assert $page) => $page->where('business_date', '2026-11-02')->where('checklists.0.summary.has_overdue', false));
});

test('task reassignment refreshes both derived parents on the next read', function () {
    [$user,$wedding] = presentationContext();
    $old = Checklist::factory()->for($wedding)->create();
    $new = Checklist::factory()->for($wedding)->create();
    $task = Task::factory()->grouped($old)->create(['status' => 'completed']);
    $this->actingAs($user)->patch(route('weddings.tasks.update', [$wedding, $task]), ['expected_cycle' => '1', 'checklist_id' => (string) $new->id])->assertSessionHasNoErrors();
    $this->getJson(route('weddings.checklists.show', [$wedding, $old]))->assertJsonPath('checklist.tasks_count', 0)->assertJsonPath('checklist.summary.status', 'todo');
    $this->getJson(route('weddings.checklists.show', [$wedding, $new]))->assertJsonPath('checklist.tasks_count', 1)->assertJsonPath('checklist.summary.status', 'completed');
});
