<?php

namespace Tests\Feature;

use App\Models\GoogleAdsConnection;
use App\Models\MetaMarketingConnection;
use App\Models\User;
use App\Models\WebhookEndpoint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IntegrationStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_status_page_flags_failed_syncs_expiring_tokens_and_disabled_webhooks(): void
    {
        $owner = User::factory()->create();
        GoogleAdsConnection::factory()->create([
            'user_id' => $owner->id,
            'scheduled_sync_status' => 'failed',
            'scheduled_sync_error' => '授權已撤銷',
            'scheduled_sync_finished_at' => now()->subHour(),
        ]);
        MetaMarketingConnection::factory()->create([
            'user_id' => $owner->id,
            'scheduled_sync_status' => 'succeeded',
            'scheduled_sync_synced_count' => 3,
            'scheduled_sync_finished_at' => now()->subHour(),
            'token_expires_at' => now()->addDays(3),
        ]);
        WebhookEndpoint::query()->create([
            'workspace_owner_user_id' => $owner->id, 'name' => 'CRM', 'url' => 'https://hooks.example.com/a',
            'secret' => 'whsec_test', 'events' => ['task.created'], 'active' => false, 'consecutive_failures' => 50,
        ]);
        $other = User::factory()->create();
        GoogleAdsConnection::factory()->create(['user_id' => $other->id, 'scheduled_sync_status' => 'succeeded', 'scheduled_sync_finished_at' => now()]);

        $this->actingAs($owner)
            ->get(route('service-status.index'))
            ->assertOk()
            ->assertSee('最近一次排程同步失敗：授權已撤銷')
            ->assertSee('授權將於')
            ->assertSee('1 個 Webhook 已停用')
            ->assertSee('Google Analytics 4')
            ->assertSee('未串接');

        $this->actingAs($other)
            ->get(route('service-status.index'))
            ->assertOk()
            ->assertDontSee('授權已撤銷')
            ->assertSee('最近一次排程同步成功');
    }
}
