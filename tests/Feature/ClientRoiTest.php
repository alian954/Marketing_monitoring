<?php

namespace Tests\Feature;

use App\Models\ClientAdPlatformDailyMetric;
use App\Models\ClientContract;
use App\Models\ClientLead;
use App\Models\ClientMonthlyCost;
use App\Models\ClientStoreOrder;
use App\Models\User;
use App\Models\WorkspaceMembership;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ClientRoiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-04 10:00:00', 'Asia/Taipei'));
    }

    public function test_full_return_includes_agency_fees_other_costs_and_lifetime_value(): void
    {
        $owner = User::factory()->create();
        $client = $owner->clients()->create(['name' => '電商客戶']);
        ClientAdPlatformDailyMetric::factory()->create([
            'client_id' => $client->id, 'metric_on' => '2026-11-10', 'campaign_name' => 'TikTok 活動', 'spend' => '100000', 'conversions' => '50',
        ]);
        ClientContract::factory()->create([
            'client_id' => $client->id, 'starts_on' => '2026-01-01', 'ends_on' => '2027-12-31',
            'monthly_fee' => '20000', 'ad_management_fee_percent' => '10',
        ]);
        ClientStoreOrder::factory()->create([
            'client_id' => $client->id, 'ordered_on' => '2026-11-15', 'revenue' => '300000', 'orders_count' => 100, 'new_customer_orders' => 40,
        ]);

        $this->actingAs($owner)->post(route('clients.roi.costs.store', $client), [
            'month' => '2026-11', 'category' => 'creative', 'currency_code' => 'twd', 'amount' => '30000', 'note' => '主視覺',
        ])->assertRedirect(route('clients.roi.index', $client));
        $this->assertSame('TWD', ClientMonthlyCost::query()->sole()->currency_code);

        // November: spend 100,000 + fees 20,000 + 10% of spend 10,000 + other 30,000 = 160,000 against 300,000 revenue.
        $response = $this->actingAs($owner)->get(route('clients.roi.index', $client))->assertOk();
        $november = collect($response->viewData('report')['months'])->firstWhere('month', '2026-11');
        $this->assertSame(160000.0, $november['investment']);
        $this->assertSame(87.5, $november['roi_percent']);
        $this->assertSame(3.0, $november['revenue_roas']);

        $lifetimeValue = $response->viewData('report')['lifetime_value'];
        $this->assertSame(3000.0, $lifetimeValue['average_order_value']);
        $this->assertSame(2.5, $lifetimeValue['orders_per_customer']);
        $this->assertSame(7500.0, $lifetimeValue['lifetime_value']);
        $this->assertSame(60.0, $lifetimeValue['returning_order_percent']);
        $response->assertSee('商店實際營收')->assertSee('87.5%')->assertSee('主視覺');

        $cost = ClientMonthlyCost::query()->sole();
        $outsider = User::factory()->create();
        $this->actingAs($outsider)->get(route('clients.roi.index', $client))->assertNotFound();
        $this->actingAs($outsider)->delete(route('clients.roi.costs.destroy', [$client, $cost]))->assertNotFound();
        $this->actingAs($owner)->delete(route('clients.roi.costs.destroy', [$client, $cost]))->assertRedirect();
        $this->assertModelMissing($cost);
    }

    public function test_won_deals_are_used_without_store_revenue_and_finance_permission_hides_the_page(): void
    {
        $owner = User::factory()->create();
        $client = $owner->clients()->create(['name' => '名單客戶']);
        ClientAdPlatformDailyMetric::factory()->create(['client_id' => $client->id, 'metric_on' => '2026-11-10', 'spend' => '50000']);
        ClientLead::factory()->create(['client_id' => $client->id, 'stage' => ClientLead::STAGE_WON, 'deal_value' => '80000', 'won_on' => '2026-11-20', 'created_on' => '2026-11-12', 'platform' => 'tiktok_ads']);
        ClientLead::factory()->create(['client_id' => $client->id, 'stage' => ClientLead::STAGE_LOST, 'created_on' => '2026-11-12', 'platform' => 'tiktok_ads']);

        $report = $this->actingAs($owner)->get(route('clients.roi.index', $client))->assertOk()->assertSee('CRM 成交金額')->viewData('report');
        $this->assertSame('deals', $report['revenue_basis']);
        $this->assertSame(80000.0, $report['totals']['revenue']);

        $member = User::factory()->create();
        WorkspaceMembership::factory()->create([
            'owner_user_id' => $owner->id, 'member_user_id' => $member->id,
            'role' => WorkspaceMembership::ROLE_EDITOR, 'permissions' => ['tasks'],
        ]);
        $this->actingAs($member)->get(route('clients.roi.index', $client))->assertForbidden();
    }
}
