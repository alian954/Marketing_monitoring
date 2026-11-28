<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Client;
use App\Models\ClientLead;
use App\Models\User;
use App\Models\WorkspaceMembership;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClientLeadApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_issue_a_token_that_writes_leads(): void
    {
        $owner = User::factory()->create();

        $this->actingAs($owner)
            ->post(route('api-tokens.store'), ['name' => 'HubSpot', 'expires_in' => '90', 'allows_lead_writes' => '1'])
            ->assertRedirect(route('api-tokens.index'));
        $this->post(route('api-tokens.store'), ['name' => 'Looker Studio', 'expires_in' => '90'])
            ->assertRedirect(route('api-tokens.index'));

        $this->assertTrue(ApiToken::query()->where('name', 'HubSpot')->sole()->allows_lead_writes);
        $this->assertFalse(ApiToken::query()->where('name', 'Looker Studio')->sole()->allows_lead_writes);
        $this->get(route('api-tokens.index'))->assertOk()->assertSee('可寫入名單');
    }

    public function test_pushed_leads_are_stored_hashed_and_resending_moves_them_through_the_funnel(): void
    {
        $owner = User::factory()->create();
        $client = $owner->clients()->create(['name' => '名單客戶', 'reporting_currency_code' => 'TWD']);
        $headers = $this->headersFor($owner, allowsLeadWrites: true);

        $this->postJson(route('api.v1.clients.leads.store', $client), ['leads' => [
            ['email' => 'Amy@Example.com', 'created_at' => '2026-11-20T10:00:00+08:00', 'source' => 'facebook', 'campaign' => '雙11', 'status' => 'new'],
            ['id' => 9001, 'created_at' => '2026-11-21', 'source' => 'google', 'gclid' => 'Cj0-abc'],
            ['phone' => '', 'created_at' => '2026-11-21'],
        ]], $headers)
            ->assertOk()
            ->assertJsonPath('data.imported', 2)
            ->assertJsonPath('data.error_count', 1)
            ->assertJsonPath('data.errors.0.index', 2)
            ->assertJsonPath('data.stages.new', 2);

        $amy = $client->leads()->where('lead_reference', 'email:'.hash('sha256', 'amy@example.com'))->sole();
        $this->assertSame('meta_marketing', $amy->platform);
        $this->assertSame('2026-11-20', $amy->created_on->toDateString());
        $this->assertDatabaseMissing('client_leads', ['lead_reference' => 'Amy@Example.com']);

        $this->postJson(route('api.v1.clients.leads.store', $client), ['leads' => [
            ['email' => 'amy@example.com', 'status' => 'closed won', 'deal_value' => 12000, 'won_at' => '2026-11-25'],
            ['id' => '9001', 'status' => 'qualified'],
        ]], $headers)->assertOk()->assertJsonPath('data.imported', 2);

        $amy->refresh();
        $this->assertSame(ClientLead::STAGE_WON, $amy->stage);
        $this->assertSame('12000.00', $amy->deal_value);
        $this->assertSame('2026-11-25', $amy->won_on->toDateString());
        $this->assertSame('2026-11-20', $amy->created_on->toDateString());
        $this->assertSame('meta_marketing', $amy->platform);
        $this->assertSame('雙11', $amy->campaign_name);

        $googleLead = $client->leads()->where('lead_reference', 'id:9001')->sole();
        $this->assertSame(ClientLead::STAGE_QUALIFIED, $googleLead->stage);
        $this->assertSame('google_ads', $googleLead->platform);
        $this->assertSame('Cj0-abc', $googleLead->google_click_id);
        $this->assertSame(2, $client->leads()->count());
    }

    public function test_new_leads_still_need_a_created_date(): void
    {
        $owner = User::factory()->create();
        $client = $owner->clients()->create(['name' => '名單客戶']);

        $this->postJson(route('api.v1.clients.leads.store', $client), ['leads' => [['id' => 'new-lead', 'status' => 'won']]], $this->headersFor($owner, allowsLeadWrites: true))
            ->assertUnprocessable()
            ->assertJsonPath('data.imported', 0)
            ->assertJsonPath('data.errors.0.message', '日期格式無法辨識：');

        $this->assertDatabaseCount('client_leads', 0);
    }

    public function test_read_only_tokens_cannot_write_leads(): void
    {
        $owner = User::factory()->create();
        $client = $owner->clients()->create(['name' => '名單客戶']);

        $this->postJson(route('api.v1.clients.leads.store', $client), ['leads' => [['id' => '1', 'created_at' => '2026-11-20']]], $this->headersFor($owner, allowsLeadWrites: false))
            ->assertForbidden();

        $this->assertDatabaseCount('client_leads', 0);
    }

    public function test_tokens_cannot_write_to_another_workspace_or_a_member_whose_role_became_read_only(): void
    {
        $owner = User::factory()->create();
        $otherClient = Client::factory()->create();

        $this->postJson(route('api.v1.clients.leads.store', $otherClient), ['leads' => [['id' => '1', 'created_at' => '2026-11-20']]], $this->headersFor($owner, allowsLeadWrites: true))
            ->assertNotFound();

        $member = User::factory()->create();
        $membership = WorkspaceMembership::factory()->create([
            'owner_user_id' => $owner->id,
            'member_user_id' => $member->id,
            'role' => WorkspaceMembership::ROLE_EDITOR,
            'client_scope' => WorkspaceMembership::CLIENT_SCOPE_ALL,
        ]);
        $client = $owner->clients()->create(['name' => '名單客戶']);
        $memberHeaders = $this->headersFor($member, allowsLeadWrites: true);
        $membership->update(['role' => WorkspaceMembership::ROLE_READ_ONLY]);

        $this->postJson(route('api.v1.clients.leads.store', $client), ['leads' => [['id' => '1', 'created_at' => '2026-11-20']]], $memberHeaders)
            ->assertForbidden();

        $this->assertDatabaseCount('client_leads', 0);
    }

    public function test_request_shape_is_validated(): void
    {
        $owner = User::factory()->create();
        $client = $owner->clients()->create(['name' => '名單客戶']);
        $headers = $this->headersFor($owner, allowsLeadWrites: true);

        $this->postJson(route('api.v1.clients.leads.store', $client), [], $headers)
            ->assertUnprocessable()
            ->assertJsonPath('message', '請在 leads 欄位傳送名單陣列。');
        $this->postJson(route('api.v1.clients.leads.store', $client), ['leads' => array_fill(0, 501, ['id' => '1'])], $headers)
            ->assertUnprocessable()
            ->assertJsonPath('message', '每次最多傳送 500 筆名單。');
        $this->postJson(route('api.v1.clients.leads.store', $client), ['leads' => [['id' => '1', 'created_at' => '2026-11-20', 'deal_value' => 'abc']]], $headers)
            ->assertUnprocessable()
            ->assertJsonPath('message', 'deal_value 必須是數字。');
    }

    /** @return array<string, string> */
    private function headersFor(User $user, bool $allowsLeadWrites): array
    {
        ['plain_text' => $plainText] = ApiToken::issue($user, 'CRM', null, $allowsLeadWrites);

        return ['Authorization' => 'Bearer '.$plainText];
    }
}
