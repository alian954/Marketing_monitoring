<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\ApiTokenDailyUsage;
use App\Models\LoginEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountSecurityHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_successful_and_failed_sign_ins_are_listed_on_the_security_page(): void
    {
        $user = User::factory()->create(['email' => 'owner@example.test']);

        $this->post(route('login.store'), ['email' => 'owner@example.test', 'password' => 'wrong-password'], ['User-Agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_0) Chrome/130.0'])
            ->assertSessionHasErrors('email');
        $this->post(route('login.store'), ['email' => 'nobody@example.test', 'password' => 'wrong-password'])->assertSessionHasErrors('email');
        $this->post(route('login.store'), ['email' => 'owner@example.test', 'password' => 'password'], ['User-Agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_0) Chrome/130.0'])
            ->assertRedirect(route('dashboard'));

        $this->assertSame([false, true], LoginEvent::query()->where('user_id', $user->id)->orderBy('id')->pluck('succeeded')->all());
        $unknown = LoginEvent::query()->whereNull('user_id')->sole();
        $this->assertNotNull($unknown->email_hash);
        $this->assertStringNotContainsString('nobody', (string) $unknown->email_hash);

        $this->get(route('account.password.edit'))
            ->assertOk()
            ->assertSee('最近登入紀錄')
            ->assertSee('登入成功')
            ->assertSee('密碼錯誤')
            ->assertSee('Chrome・macOS');

        LoginEvent::query()->whereKey($unknown->id)->update(['created_at' => now()->subDays(LoginEvent::RETENTION_DAYS + 1)]);
        $this->artisan('audit:prune')->assertExitCode(0);
        $this->assertModelMissing($unknown);
    }

    public function test_api_requests_are_counted_and_refused_over_the_daily_quota(): void
    {
        config(['services.data_api.daily_request_limit' => 2]);
        $owner = User::factory()->create();
        ['plain_text' => $plainText, 'token' => $token] = ApiToken::issue($owner, 'Looker Studio', null);

        $this->withToken($plainText)->getJson('/api/v1/clients')->assertOk();
        $this->withToken($plainText)->getJson('/api/v1/clients')->assertOk();
        $this->withToken($plainText)->getJson('/api/v1/clients')->assertStatus(429)->assertHeader('Retry-After');

        $usage = ApiTokenDailyUsage::query()->where('api_token_id', $token->id)->sole();
        $this->assertSame(2, $usage->request_count);
        $this->assertSame(1, $usage->rejected_count);

        $this->actingAs($owner)
            ->get(route('api-tokens.index'))
            ->assertOk()
            ->assertSee('今日請求 2 / 2 次', false)
            ->assertSee('接近上限')
            ->assertSee('超量拒絕 1');
    }
}
