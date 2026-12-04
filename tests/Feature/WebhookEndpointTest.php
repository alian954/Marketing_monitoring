<?php

namespace Tests\Feature;

use App\Models\ClientTask;
use App\Models\Incident;
use App\Models\Monitor;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Models\WorkspaceMembership;
use App\Services\Probe\HostResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WebhookEndpointTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    private array $resolvedIps = ['93.184.216.34'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->mock(HostResolver::class, function ($mock): void {
            $mock->shouldReceive('resolve')->andReturnUsing(fn (): array => $this->resolvedIps);
        });
        Http::preventStrayRequests();
        Http::fake(['hooks.example.com/*' => Http::response(['ok' => true])]);
    }

    public function test_owner_creates_an_endpoint_and_receives_signed_task_events(): void
    {
        $owner = User::factory()->create();
        $client = $owner->clients()->create(['name' => '串接客戶']);

        $this->actingAs($owner)->post(route('webhooks.store'), [
            'name' => 'CRM',
            'url' => 'https://hooks.example.com/marketing',
            'events' => ['task.created', 'task.status_changed'],
        ])->assertRedirect(route('webhooks.index'))->assertSessionHas('webhookSecret');
        $endpoint = WebhookEndpoint::query()->sole();
        $secret = (string) $endpoint->secret;

        $this->actingAs($owner)->post(route('tasks.store'), [
            'client_id' => $client->id, 'title' => '檢查到達頁', 'priority' => 'high',
        ])->assertSessionHasNoErrors();
        $task = ClientTask::query()->sole();
        $task->update(['status' => ClientTask::STATUS_IN_PROGRESS]);

        Http::assertSentCount(2);
        Http::assertSent(function (Request $request) use ($secret, $task): bool {
            $payload = json_decode($request->body(), true);
            $expected = 'sha256='.hash_hmac('sha256', $request->header('X-Webhook-Timestamp')[0].'.'.$request->body(), $secret);

            return $request->url() === 'https://hooks.example.com/marketing'
                && $request->header('X-Webhook-Event')[0] === 'task.created'
                && hash_equals($expected, $request->header('X-Webhook-Signature')[0])
                && $payload['data']['task_id'] === $task->id
                && $payload['data']['client']['name'] === '串接客戶';
        });
        Http::assertSent(fn (Request $request): bool => $request->header('X-Webhook-Event')[0] === 'task.status_changed'
            && json_decode($request->body(), true)['data']['previous_status'] === 'todo');
        $this->assertSame(2, WebhookDelivery::query()->where('status', WebhookDelivery::STATUS_SUCCEEDED)->count());
        $this->actingAs($owner)->get(route('webhooks.index'))->assertOk()->assertSee('task.status_changed')->assertDontSee($secret);
    }

    public function test_unsubscribed_events_other_workspaces_and_private_addresses_are_not_delivered(): void
    {
        $owner = User::factory()->create();
        $client = $owner->clients()->create(['name' => '串接客戶']);
        WebhookEndpoint::query()->create([
            'workspace_owner_user_id' => $owner->id, 'name' => '只收事件', 'url' => 'https://hooks.example.com/incidents',
            'secret' => 'whsec_test', 'events' => ['incident.opened'], 'active' => true,
        ]);
        $other = User::factory()->create();
        $otherClient = $other->clients()->create(['name' => '他人客戶']);

        ClientTask::factory()->create(['client_id' => $client->id]);
        ClientTask::factory()->create(['client_id' => $otherClient->id]);
        Http::assertNothingSent();

        $monitor = Monitor::factory()->create(['user_id' => $owner->id, 'client_id' => $client->id, 'name' => '官網']);
        Incident::factory()->create(['monitor_id' => $monitor->id, 'state' => Incident::STATE_OPEN]);
        Http::assertSent(fn (Request $request): bool => $request->header('X-Webhook-Event')[0] === 'incident.opened'
            && json_decode($request->body(), true)['data']['monitor']['name'] === '官網');

        $this->resolvedIps = ['10.0.0.5'];
        Incident::factory()->create(['monitor_id' => $monitor->id, 'state' => Incident::STATE_OPEN]);
        Http::assertSentCount(1);
        $failed = WebhookDelivery::query()->latest('id')->first();
        $this->assertNotSame(WebhookDelivery::STATUS_SUCCEEDED, $failed->status);
        $this->assertStringContainsString('私有', (string) $failed->error);
    }

    public function test_only_owners_manage_webhooks_and_urls_must_be_https(): void
    {
        $owner = User::factory()->create();
        $endpoint = WebhookEndpoint::query()->create([
            'workspace_owner_user_id' => $owner->id, 'name' => 'CRM', 'url' => 'https://hooks.example.com/a',
            'secret' => 'whsec_test', 'events' => ['task.created'], 'active' => true,
        ]);

        $this->actingAs($owner)->post(route('webhooks.store'), [
            'name' => '明碼', 'url' => 'http://hooks.example.com/a', 'events' => ['task.created'],
        ])->assertSessionHasErrors('url');

        $editor = User::factory()->create();
        WorkspaceMembership::factory()->create(['owner_user_id' => $owner->id, 'member_user_id' => $editor->id, 'role' => WorkspaceMembership::ROLE_EDITOR]);
        $this->actingAs($editor)->get(route('webhooks.index'))->assertForbidden();

        $outsider = User::factory()->create();
        $this->actingAs($outsider)->delete(route('webhooks.destroy', $endpoint))->assertNotFound();
        $this->assertModelExists($endpoint);
    }
}
