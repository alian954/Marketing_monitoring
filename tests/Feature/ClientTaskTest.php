<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientAdDeliveryIssue;
use App\Models\ClientMarketingInsight;
use App\Models\ClientTask;
use App\Models\ClientTaskActivity;
use App\Models\Incident;
use App\Models\MarketingAlertEvent;
use App\Models\MarketingAlertRule;
use App\Models\Monitor;
use App\Models\User;
use App\Models\WorkspaceMembership;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClientTaskTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-10 04:00:00');
    }

    public function test_owner_creates_updates_comments_on_and_deletes_a_task_with_history(): void
    {
        $owner = User::factory()->create(['name' => '老闆']);
        $client = $owner->clients()->create(['name' => '任務客戶']);
        $editor = $this->member($owner, WorkspaceMembership::ROLE_EDITOR, name: '優化師');

        $this->actingAs($owner)
            ->post(route('tasks.store'), [
                'client_id' => $client->id,
                'title' => '  更換疲乏素材  ',
                'description' => '   ',
                'priority' => ClientTask::PRIORITY_HIGH,
                'due_on' => '2026-11-12',
                'assignee_user_id' => $editor->id,
            ])
            ->assertRedirect();

        $task = $client->tasks()->sole();
        $this->assertSame('更換疲乏素材', $task->title);
        $this->assertNull($task->description);
        $this->assertSame(ClientTask::STATUS_TODO, $task->status);
        $this->assertSame($editor->id, $task->assignee_user_id);
        $this->assertSame($owner->id, $task->created_by_user_id);

        foreach (['board', 'list', 'calendar'] as $view) {
            $this->get(route('tasks.index', ['view' => $view]))
                ->assertOk()
                ->assertSee('更換疲乏素材');
        }

        $this->patch(route('tasks.update', $task), [
            'title' => '更換疲乏素材',
            'description' => '換成新的影片素材',
            'status' => ClientTask::STATUS_DONE,
            'priority' => ClientTask::PRIORITY_URGENT,
            'due_on' => '2026-11-11',
            'assignee_user_id' => $owner->id,
        ])->assertRedirect(route('tasks.show', $task));

        $task->refresh();
        $this->assertSame(ClientTask::STATUS_DONE, $task->status);
        $this->assertNotNull($task->completed_at);
        $this->assertSame($owner->id, $task->assignee_user_id);

        $this->post(route('tasks.comments.store', $task), ['body' => '已和客戶確認'])
            ->assertRedirect(route('tasks.show', $task));

        $this->assertEqualsCanonicalizing(
            [
                ClientTaskActivity::TYPE_CREATED,
                ClientTaskActivity::TYPE_DETAILS,
                ClientTaskActivity::TYPE_PRIORITY,
                ClientTaskActivity::TYPE_DUE_DATE,
                ClientTaskActivity::TYPE_ASSIGNEE,
                ClientTaskActivity::TYPE_STATUS,
                ClientTaskActivity::TYPE_COMMENT,
            ],
            $task->activities()->pluck('type')->all(),
        );

        $this->get(route('tasks.show', $task))
            ->assertOk()
            ->assertSee('已和客戶確認')
            ->assertSee('負責人：優化師 → 老闆')
            ->assertSee('狀態：待處理 → 已完成');

        $this->patch(route('tasks.status.update', $task), ['status' => ClientTask::STATUS_IN_PROGRESS])->assertRedirect();
        $this->assertNull($task->refresh()->completed_at);

        $this->delete(route('tasks.destroy', $task))->assertRedirect(route('tasks.index'));
        $this->assertSoftDeleted($task);

        $this->delete(route('trash.destroy', ['tasks', $task->id]))->assertRedirect(route('trash.index'));
        $this->assertDatabaseCount('client_tasks', 0);
        $this->assertDatabaseCount('client_task_activities', 0);
    }

    public function test_invalid_tasks_and_ineligible_assignees_are_rejected(): void
    {
        $owner = User::factory()->create();
        $client = $owner->clients()->create(['name' => '任務客戶']);
        $otherClient = $owner->clients()->create(['name' => '其他客戶']);
        $outsider = User::factory()->create();
        $readOnly = $this->member($owner, WorkspaceMembership::ROLE_READ_ONLY);
        $scopedEditor = $this->member($owner, WorkspaceMembership::ROLE_EDITOR, [$otherClient->id]);

        $this->actingAs($owner)
            ->post(route('tasks.store'), [
                'client_id' => $client->id,
                'title' => str_repeat('長', 161),
                'priority' => 'whenever',
                'due_on' => '2026/11/12',
            ])
            ->assertSessionHasErrors(['title', 'priority', 'due_on']);

        foreach ([$outsider, $readOnly, $scopedEditor] as $ineligibleAssignee) {
            $this->post(route('tasks.store'), [
                'client_id' => $client->id,
                'title' => '指派測試',
                'priority' => ClientTask::PRIORITY_LOW,
                'assignee_user_id' => $ineligibleAssignee->id,
            ])->assertSessionHasErrors('assignee_user_id');
        }

        $this->post(route('tasks.store'), [
            'client_id' => $otherClient->id,
            'title' => '指派給可處理此客戶的成員',
            'priority' => ClientTask::PRIORITY_LOW,
            'assignee_user_id' => $scopedEditor->id,
        ])->assertSessionHasNoErrors();

        $this->assertSame(1, ClientTask::query()->count());
    }

    public function test_tasks_are_isolated_between_workspaces_and_client_scopes(): void
    {
        $owner = User::factory()->create();
        $visibleClient = $owner->clients()->create(['name' => '可見客戶']);
        $hiddenClient = $owner->clients()->create(['name' => '隱藏客戶']);
        $visibleTask = ClientTask::factory()->create(['client_id' => $visibleClient->id, 'title' => '可見任務']);
        $hiddenTask = ClientTask::factory()->create(['client_id' => $hiddenClient->id, 'title' => '隱藏任務']);
        $scopedEditor = $this->member($owner, WorkspaceMembership::ROLE_EDITOR, [$visibleClient->id]);

        $this->actingAs($scopedEditor)
            ->get(route('tasks.index', ['view' => 'list']))
            ->assertOk()
            ->assertSee('可見任務')
            ->assertDontSee('隱藏任務');
        $this->get(route('tasks.show', $hiddenTask))->assertNotFound();
        $this->patch(route('tasks.status.update', $hiddenTask), ['status' => ClientTask::STATUS_DONE])->assertNotFound();
        $this->post(route('tasks.store'), [
            'client_id' => $hiddenClient->id,
            'title' => '不應建立',
            'priority' => ClientTask::PRIORITY_LOW,
        ])->assertSessionHasErrors('client_id');

        $outsider = User::factory()->create();
        $outsider->clients()->create(['name' => '外部客戶']);
        $this->actingAs($outsider)
            ->get(route('tasks.index', ['view' => 'list']))
            ->assertOk()
            ->assertDontSee('可見任務');
        $this->get(route('tasks.show', $visibleTask))->assertNotFound();
        $this->delete(route('tasks.destroy', $visibleTask))->assertNotFound();
        $this->post(route('tasks.comments.store', $visibleTask), ['body' => '越權留言'])->assertNotFound();

        $this->assertSame(ClientTask::STATUS_TODO, $hiddenTask->refresh()->status);
        $this->assertDatabaseCount('client_tasks', 2);
        $this->assertDatabaseCount('client_task_activities', 0);
    }

    public function test_read_only_members_can_view_but_not_change_tasks(): void
    {
        $owner = User::factory()->create();
        $client = $owner->clients()->create(['name' => '任務客戶']);
        $task = ClientTask::factory()->create(['client_id' => $client->id, 'title' => '唯讀可見']);
        $readOnly = $this->member($owner, WorkspaceMembership::ROLE_READ_ONLY);

        $this->actingAs($readOnly)
            ->get(route('tasks.show', $task))
            ->assertOk()
            ->assertSee('唯讀可見')
            ->assertDontSee('儲存變更');
        $this->get(route('tasks.index'))->assertOk()->assertDontSee('新增任務</button>', false);
        $this->patch(route('tasks.status.update', $task), ['status' => ClientTask::STATUS_DONE])->assertForbidden();
        $this->post(route('tasks.comments.store', $task), ['body' => '唯讀留言'])->assertForbidden();
        $this->delete(route('tasks.destroy', $task))->assertForbidden();

        $this->assertSame(ClientTask::STATUS_TODO, $task->refresh()->status);
    }

    public function test_filters_and_overdue_summary(): void
    {
        $owner = User::factory()->create();
        $client = $owner->clients()->create(['name' => '任務客戶']);
        ClientTask::factory()->create(['client_id' => $client->id, 'title' => '過期未處理', 'due_on' => '2026-11-08', 'priority' => ClientTask::PRIORITY_URGENT]);
        ClientTask::factory()->create(['client_id' => $client->id, 'title' => '本人負責任務', 'assignee_user_id' => $owner->id, 'due_on' => '2026-11-15']);
        ClientTask::factory()->status(ClientTask::STATUS_DONE)->create(['client_id' => $client->id, 'title' => '逾期但已完成', 'due_on' => '2026-11-01']);

        $response = $this->actingAs($owner)
            ->get(route('tasks.index', ['view' => 'list', 'due' => 'overdue']))
            ->assertOk()
            ->assertSee('過期未處理')
            ->assertDontSee('本人負責任務')
            ->assertDontSee('逾期但已完成');
        $this->assertSame(1, $response->viewData('summary')['overdue']);
        $this->assertSame(1, $response->viewData('summary')['mine']);

        $this->get(route('tasks.index', ['view' => 'list', 'assignee' => 'me']))
            ->assertSee('本人負責任務')
            ->assertDontSee('過期未處理');
    }

    public function test_incident_alert_delivery_issue_and_ai_recommendation_become_tasks_once(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $client = $owner->clients()->create(['name' => '來源客戶']);

        $monitor = Monitor::factory()->create(['user_id' => $owner->id, 'client_id' => $client->id, 'name' => '官網首頁']);
        $incident = Incident::factory()->create(['monitor_id' => $monitor->id, 'rule_key' => 'tracking_tags', 'severity' => 'warning', 'state' => Incident::STATE_OPEN, 'opened_at' => now()]);

        $rule = MarketingAlertRule::factory()->create(['client_id' => $client->id]);
        $event = MarketingAlertEvent::query()->forceCreate([
            'marketing_alert_rule_id' => $rule->id,
            'subject_key' => 'client:'.$client->id,
            'source' => 'google_ads',
            'observed_on' => '2026-11-09',
            'message' => 'ROAS 0.5 倍低於 1 倍',
        ]);

        $issue = $client->adDeliveryIssues()->create([
            'source' => 'meta_ads',
            'issue_key' => 'ad:1',
            'status' => 'DISAPPROVED',
            'message' => '廣告「限時優惠」未通過審核',
            'first_detected_at' => now(),
            'last_detected_at' => now(),
        ]);

        $insight = $client->marketingInsights()->create([
            'from_on' => '2026-11-01',
            'to_on' => '2026-11-09',
            'status' => ClientMarketingInsight::STATUS_COMPLETED,
            'input_payload' => [],
        ]);
        $insight->forceFill(['content' => [
            'summary' => '摘要',
            'highlights' => [],
            'issues' => [],
            'recommendations' => ['降低低效受眾預算', '更換 CTR 下滑的素材'],
        ]])->save();

        $sources = [
            [ClientTask::SOURCE_INCIDENT, $incident->id, null, '處理網站異常：官網首頁－頁面缺少追蹤碼', ClientTask::PRIORITY_HIGH],
            [ClientTask::SOURCE_MARKETING_ALERT_EVENT, $event->id, null, '檢查行銷警示：ROAS 0.5 倍低於 1 倍', ClientTask::PRIORITY_HIGH],
            [ClientTask::SOURCE_AD_DELIVERY_ISSUE, $issue->id, null, '排除廣告投放問題：廣告「限時優惠」未通過審核', ClientTask::PRIORITY_URGENT],
            [ClientTask::SOURCE_MARKETING_INSIGHT, $insight->id, 1, '更換 CTR 下滑的素材', ClientTask::PRIORITY_MEDIUM],
        ];

        foreach ($sources as [$sourceType, $sourceId, $recommendation, $expectedTitle, $expectedPriority]) {
            $payload = array_filter([
                'client_id' => $client->id,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'recommendation' => $recommendation,
            ], static fn ($value) => $value !== null);

            $this->post(route('tasks.from-source'), $payload)->assertRedirect();
            $this->post(route('tasks.from-source'), $payload)->assertSessionHas('status', '此項目已建立過任務。');

            $task = $client->tasks()->where('source_type', $sourceType)->sole();
            $this->assertSame($expectedTitle, $task->title, $sourceType);
            $this->assertSame($expectedPriority, $task->priority, $sourceType);
            $this->assertSame($owner->id, $task->assignee_user_id);
        }

        $this->post(route('tasks.from-source'), [
            'client_id' => $client->id,
            'source_type' => ClientTask::SOURCE_MARKETING_INSIGHT,
            'source_id' => $insight->id,
            'recommendation' => 0,
        ])->assertRedirect();

        $this->assertSame(5, $client->tasks()->count());
        $this->assertSame('2026-11-10', $client->tasks()->where('source_type', ClientTask::SOURCE_AD_DELIVERY_ISSUE)->sole()->due_on->toDateString());

        $incidentTask = $client->tasks()->where('source_type', ClientTask::SOURCE_INCIDENT)->sole();
        $this->get(route('tasks.show', $incidentTask))
            ->assertOk()
            ->assertSee(route('monitors.show', $monitor), false)
            ->assertSee('查看來源：網站監測事件');
    }

    public function test_sources_of_other_clients_or_workspaces_cannot_become_tasks(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $client = $owner->clients()->create(['name' => '我的客戶']);
        $siblingClient = $owner->clients()->create(['name' => '同工作區另一客戶']);
        $siblingIssue = $siblingClient->adDeliveryIssues()->create([
            'source' => 'meta_ads',
            'issue_key' => 'ad:9',
            'status' => 'DISAPPROVED',
            'message' => '其他客戶的問題',
            'first_detected_at' => now(),
            'last_detected_at' => now(),
        ]);

        $outsider = User::factory()->create();
        $outsiderClient = Client::factory()->for($outsider)->create();
        $outsiderMonitor = Monitor::factory()->create(['user_id' => $outsider->id, 'client_id' => $outsiderClient->id]);
        $outsiderIncident = Incident::factory()->create(['monitor_id' => $outsiderMonitor->id, 'state' => Incident::STATE_OPEN]);

        $this->post(route('tasks.from-source'), [
            'client_id' => $client->id,
            'source_type' => ClientTask::SOURCE_AD_DELIVERY_ISSUE,
            'source_id' => $siblingIssue->id,
        ])->assertNotFound();
        $this->post(route('tasks.from-source'), [
            'client_id' => $client->id,
            'source_type' => ClientTask::SOURCE_INCIDENT,
            'source_id' => $outsiderIncident->id,
        ])->assertNotFound();
        $this->post(route('tasks.from-source'), [
            'client_id' => $outsiderClient->id,
            'source_type' => ClientTask::SOURCE_INCIDENT,
            'source_id' => $outsiderIncident->id,
        ])->assertNotFound();

        $this->assertDatabaseCount('client_tasks', 0);
        $this->assertInstanceOf(ClientAdDeliveryIssue::class, $siblingIssue);
    }

    public function test_source_pages_offer_create_task_buttons(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $client = $owner->clients()->create(['name' => '來源客戶']);
        $client->adDeliveryIssues()->create([
            'source' => 'meta_ads',
            'issue_key' => 'ad:1',
            'status' => 'DISAPPROVED',
            'message' => '廣告未通過審核',
            'first_detected_at' => now(),
            'last_detected_at' => now(),
        ]);

        $this->get(route('clients.marketing-alerts.index', $client))
            ->assertOk()
            ->assertSee(route('tasks.from-source'), false)
            ->assertSee('建立任務：廣告未通過審核');
        $this->get(route('clients.index'))
            ->assertOk()
            ->assertSee(route('tasks.index', ['client_id' => $client->id]), false);
    }

    /**
     * @param  list<int>|null  $clientIds  Null gives the member access to every client.
     */
    private function member(User $owner, string $role, ?array $clientIds = null, string $name = '成員'): User
    {
        $member = User::factory()->create(['name' => $name]);
        $membership = WorkspaceMembership::factory()->create([
            'owner_user_id' => $owner->id,
            'member_user_id' => $member->id,
            'role' => $role,
            'client_scope' => $clientIds === null ? WorkspaceMembership::CLIENT_SCOPE_ALL : WorkspaceMembership::CLIENT_SCOPE_SELECTED,
        ]);

        if ($clientIds !== null) {
            $membership->clients()->sync($clientIds);
        }

        return $member;
    }
}
