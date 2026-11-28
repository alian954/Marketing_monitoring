<?php

namespace Tests\Feature;

use App\Jobs\SendNotificationOutbox;
use App\Mail\ClientReportDelivered;
use App\Models\Client;
use App\Models\ClientReportSchedule;
use App\Models\ClientReportShare;
use App\Models\Incident;
use App\Models\Monitor;
use App\Models\NotificationOutbox;
use App\Models\SocialEngagementTarget;
use App\Models\StatusPage;
use App\Models\StatusPageSubscription;
use App\Models\User;
use App\Services\StatusPageSubscriptionDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class LocalizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_pages_follow_the_browser_language_and_default_to_traditional_chinese(): void
    {
        $this->withHeader('Accept-Language', 'en-US,en;q=0.9')
            ->get(route('login'))
            ->assertOk()
            ->assertSee('<html lang="en">', false)
            ->assertSee('Welcome back')
            ->assertDontSee('歡迎回來');

        $this->withHeader('Accept-Language', 'ja-JP')
            ->get(route('login'))
            ->assertOk()
            ->assertSee('<html lang="zh-Hant-TW">', false)
            ->assertSee('歡迎回來');
    }

    public function test_signed_in_users_keep_traditional_chinese_until_they_choose_english(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withHeader('Accept-Language', 'en-US')
            ->get(route('account.password.edit'))
            ->assertOk()
            ->assertSee('介面語言');

        $this->actingAs($user)
            ->put(route('account.locale.update'), ['locale' => 'en'])
            ->assertRedirect(route('account.password.edit'))
            ->assertSessionHas('status', 'Interface language updated.');

        $this->assertSame('en', $user->fresh()->locale);
        $this->actingAs($user->fresh())
            ->withHeader('Accept-Language', 'zh-TW')
            ->get(route('account.password.edit'))
            ->assertOk()
            ->assertSee('Interface language')
            ->assertSee('Sign out');
    }

    public function test_interface_language_rejects_unsupported_locales(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from(route('account.password.edit'))
            ->put(route('account.locale.update'), ['locale' => 'fr'])
            ->assertSessionHasErrors('locale');

        $this->assertNull($user->fresh()->locale);
    }

    public function test_shared_report_and_csv_use_the_share_language_not_the_viewer_browser(): void
    {
        $this->travelTo(Carbon::parse('2026-11-25 12:00:00', 'Asia/Taipei'));
        $owner = User::factory()->create();
        $client = Client::factory()->for($owner)->create(['name' => 'North Client']);
        $target = SocialEngagementTarget::factory()->create(['client_id' => $client->id, 'tag' => 'Launch', 'social_platform' => 'facebook', 'starts_on' => '2026-11-01', 'ends_on' => '2026-11-20']);
        $englishToken = str_repeat('a', 64);
        $chineseToken = str_repeat('b', 64);
        ClientReportShare::factory()->for($client)->create([
            'token_hash' => hash('sha256', $englishToken),
            'campaign_target_ids' => [$target->id],
            'report_starts_on' => '2026-11-01',
            'report_ends_on' => '2026-11-23',
            'locale' => 'en',
        ]);
        ClientReportShare::factory()->for($client)->create([
            'token_hash' => hash('sha256', $chineseToken),
            'campaign_target_ids' => [$target->id],
            'report_starts_on' => '2026-11-01',
            'report_ends_on' => '2026-11-23',
        ]);

        $this->withHeader('Accept-Language', 'zh-TW')
            ->get(route('client-report-shares.public', ['token' => $englishToken]))
            ->assertOk()
            ->assertSee('<html lang="en">', false)
            ->assertSee('Marketing performance report')
            ->assertSee('Report period 2026/11/1–2026/11/23')
            ->assertSee('GA4 sessions')
            ->assertDontSee('報表期間');

        $csv = $this->get(route('client-report-shares.public.export', ['token' => $englishToken]))
            ->assertOk()
            ->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF\"Row type\",Client,Campaign,Platform", $csv);
        $this->assertStringContainsString('Campaign,"North Client",Launch,Facebook', $csv);
        $this->assertStringContainsString('2026-11-01 to 2026-11-23', $csv);

        $this->withHeader('Accept-Language', 'en-US')
            ->get(route('client-report-shares.public', ['token' => $chineseToken]))
            ->assertOk()
            ->assertSee('報表期間 2026/11/1–2026/11/23')
            ->assertDontSee('Marketing performance report');
    }

    public function test_owner_chooses_the_language_when_creating_a_share(): void
    {
        $this->travelTo(Carbon::parse('2026-11-25 12:00:00', 'Asia/Taipei'));
        $owner = User::factory()->create();
        $client = Client::factory()->for($owner)->create();
        $target = SocialEngagementTarget::factory()->create(['client_id' => $client->id]);
        $payload = [
            'name' => 'Monthly',
            'expires_in_days' => 30,
            'from' => '2026-11-01',
            'to' => '2026-11-23',
            'target_ids' => [$target->id],
        ];

        $this->actingAs($owner)
            ->post(route('clients.report-shares.store', $client), $payload + ['locale' => 'en'])
            ->assertSessionHasNoErrors();
        $this->actingAs($owner)
            ->post(route('clients.report-shares.store', $client), $payload + ['locale' => 'de'])
            ->assertSessionHasErrors('locale');

        $this->assertSame(['en'], ClientReportShare::query()->pluck('locale')->all());
    }

    public function test_scheduled_report_email_and_share_use_the_schedule_language(): void
    {
        Mail::fake();
        $this->travelTo(Carbon::parse('2026-11-30 08:41:00', 'Asia/Taipei'));
        $owner = User::factory()->create();
        $client = Client::factory()->for($owner)->create(['name' => 'North Client']);
        $target = SocialEngagementTarget::factory()->create(['client_id' => $client->id]);
        $template = $client->reportTemplates()->create([
            'name' => 'Weekly',
            'report_brand_name' => 'Acme',
            'campaign_target_ids' => [$target->id],
            'report_sections' => ClientReportShare::DEFAULT_REPORT_SECTIONS,
        ]);
        ClientReportSchedule::factory()->create([
            'client_report_template_id' => $template->id,
            'recipients' => 'client@example.com',
            'next_run_on' => '2026-11-30',
            'locale' => 'en',
        ]);

        $this->artisan('client-reports:send-scheduled')->assertExitCode(0);

        $share = ClientReportShare::query()->sole();
        $this->assertSame('en', $share->locale);
        $this->assertStringContainsString('"Row type",Client', (string) $share->snapshots()->sole()->csv_content);
        Mail::assertSent(ClientReportDelivered::class, function (ClientReportDelivered $mail): bool {
            $mail->assertSeeInHtml('View online report');

            return $mail->hasSubject('[Acme] North Client | Weekly report 2026/11/23–2026/11/29')
                && $mail->locale === 'en';
        });
    }

    public function test_status_page_subscription_pages_and_notifications_use_the_page_language(): void
    {
        Queue::fake([SendNotificationOutbox::class]);
        $token = Str::random(64);
        $statusPage = StatusPage::factory()->create([
            'setting_key' => 'default',
            'title' => 'Acme status',
            'public_token' => $token,
            'public_token_hash' => hash('sha256', $token),
            'is_published' => true,
            'locale' => 'en',
        ]);
        $monitor = Monitor::factory()->create(['public_status' => true, 'name' => 'Checkout']);
        $monitor->forceFill(['user_id' => $statusPage->user_id])->save();

        $this->withHeader('Accept-Language', 'zh-TW')
            ->get(route('status-pages.public', ['token' => $token]))
            ->assertOk()
            ->assertSee('<html lang="en">', false)
            ->assertSee('Subscribe to updates')
            ->assertSee('Websites')
            ->assertDontSee('訂閱服務更新');

        $this->post(route('status-page-subscriptions.subscribe', ['token' => $token]), ['email' => 'not-an-email'])
            ->assertSessionHasErrors(['email' => 'Enter a valid email address.']);

        $subscription = StatusPageSubscription::factory()->for($statusPage)->create([
            'email' => 'subscriber@example.test',
            'confirmed_at' => now(),
        ]);
        $incident = Incident::factory()->for($monitor)->create();

        $this->assertTrue(app(StatusPageSubscriptionDispatcher::class)->queue($incident, $monitor, 'opened'));

        $outbox = NotificationOutbox::query()->where('status_page_subscription_id', $subscription->id)->sole();
        $this->assertSame('[Acme status] Checkout Service down', $outbox->subject);
        $this->assertStringContainsString('Checkout: Service down', $outbox->body);
        $this->assertStringContainsString('Unsubscribe: ', $outbox->body);
    }

    public function test_every_chinese_translation_key_has_an_english_translation(): void
    {
        $english = json_decode((string) file_get_contents(lang_path('en.json')), true, flags: JSON_THROW_ON_ERROR);
        $files = [
            ...glob(app_path('{,*/,*/*/,*/*/*/}*.php'), GLOB_BRACE),
            ...glob(resource_path('views/{,*/,*/*/,*/*/*/}*.blade.php'), GLOB_BRACE),
        ];
        $missing = [];

        foreach ($files as $file) {
            preg_match_all("/__\\('((?:[^'\\\\]|\\\\.)*)'/u", (string) file_get_contents($file), $matches);

            foreach ($matches[1] as $key) {
                $key = str_replace("\\'", "'", $key);

                if (preg_match('/\p{Han}/u', $key) === 1 && ! array_key_exists($key, $english)) {
                    $missing[] = basename($file).': '.$key;
                }
            }
        }

        $this->assertSame([], array_values(array_unique($missing)));
    }
}
