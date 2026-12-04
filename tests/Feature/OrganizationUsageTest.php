<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Organization;
use App\Models\User;
use App\Models\WorkspaceMembership;
use App\Services\PlatformConsole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrganizationUsageTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_sees_plan_usage_and_organization_quotas_override_platform_defaults(): void
    {
        config(['services.data_api.daily_request_limit' => 20000]);
        $owner = User::factory()->create();
        $organization = Organization::factory()->create(['owner_user_id' => $owner->id, 'plan_name' => '代理商標準方案', 'client_limit' => 5]);
        $owner->clients()->create(['name' => '甲客戶']);
        $organization->update(['api_daily_request_limit' => 1]);
        ['plain_text' => $plainText] = ApiToken::issue($owner, 'BI', null);

        $this->withToken($plainText)->getJson('/api/v1/clients')->assertOk();
        $this->withToken($plainText)->getJson('/api/v1/clients')->assertStatus(429);

        $this->actingAs($owner)
            ->get(route('team.usage.index'))
            ->assertOk()
            ->assertSee('代理商標準方案')
            ->assertSee('今日 API 請求')
            ->assertSee('100%')
            ->assertSee('5 個');

        $editor = User::factory()->create();
        WorkspaceMembership::factory()->create(['owner_user_id' => $owner->id, 'member_user_id' => $editor->id, 'role' => WorkspaceMembership::ROLE_EDITOR]);
        $this->actingAs($editor)->get(route('team.usage.index'))->assertForbidden();
    }

    public function test_platform_admin_sets_api_and_ai_quotas(): void
    {
        if (! PlatformConsole::isEnabled()) {
            $this->markTestSkipped('Platform console is disabled.');
        }

        $owner = User::factory()->create();
        $organization = Organization::factory()->create(['owner_user_id' => $owner->id]);

        $platformAdmin = User::factory()->create();
        $platformAdmin->forceFill(['is_platform_admin' => true])->save();

        $this->actingAs($platformAdmin, 'platform')
            ->patch(route('platform.organizations.update', $organization), [
                'name' => $organization->name,
                'is_enabled' => true,
                'api_daily_request_limit' => 5000,
                'ai_monthly_request_limit' => 50,
            ])
            ->assertRedirect(route('platform.index'));

        $this->assertSame(5000, $organization->fresh()->apiDailyRequestLimit());
        $this->assertSame(50, Organization::aiMonthlyRequestLimitForOwner($owner->id));
    }
}
