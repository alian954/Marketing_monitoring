<?php

namespace Tests\Feature;

use App\Mail\ClientReportDelivered;
use App\Models\Client;
use App\Models\ClientMarketingAnnotation;
use App\Models\ClientMarketingInsight;
use App\Models\ClientReportSchedule;
use App\Models\ClientReportShare;
use App\Models\ClientReportTemplate;
use App\Models\MarketingAlertRule;
use App\Models\Organization;
use App\Models\SocialEngagementTarget;
use App\Models\User;
use App\Models\WorkspaceMembership;
use App\Services\MarketingInsightException;
use App\Services\MarketingInsightWriter;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ClientReportScheduleTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_create_a_weekly_schedule_from_a_template(): void
    {
        $this->travelTo(Carbon::parse('2026-11-25 10:00:00', 'Asia/Taipei'));
        ['owner' => $owner, 'client' => $client, 'template' => $template] = $this->createClientWithTemplate();

        $this->actingAs($owner)
            ->post(route('clients.report-schedules.store', $client), [
                'template_id' => $template->id,
                'frequency' => ClientReportSchedule::FREQUENCY_WEEKLY,
                'recipients' => "client@example.com, Client@example.com\nboss@example.com",
            ])
            ->assertRedirect(route('clients.report-shares.index', $client));

        $schedule = $client->reportSchedules()->firstOrFail();

        $this->assertSame(['client@example.com', 'boss@example.com'], $schedule->recipientList());
        $this->assertSame('2026-11-30', $schedule->next_run_on->toDateString());
        $this->assertStringNotContainsString(
            'client@example.com',
            (string) DB::table('client_report_schedules')->value('recipients'),
        );

        $this->actingAs($owner)
            ->get(route('clients.report-shares.index', $client))
            ->assertOk()
            ->assertSee('自動寄送')
            ->assertSee('client@example.com')
            ->assertSee('2026/11/30');
    }

    public function test_schedule_rejects_invalid_recipients_and_templates_of_other_clients(): void
    {
        ['owner' => $owner, 'client' => $client, 'template' => $template] = $this->createClientWithTemplate();
        $otherClient = Client::factory()->for($owner)->create();
        $otherTemplate = ClientReportTemplate::factory()->create(['client_id' => $otherClient->id]);

        $this->actingAs($owner)
            ->post(route('clients.report-schedules.store', $client), [
                'template_id' => $template->id,
                'frequency' => ClientReportSchedule::FREQUENCY_MONTHLY,
                'recipients' => 'not-an-email',
            ])
            ->assertSessionHasErrors(['recipients.0'], errorBag: 'reportSchedule');

        $this->actingAs($owner)
            ->post(route('clients.report-schedules.store', $client), [
                'template_id' => $otherTemplate->id,
                'frequency' => ClientReportSchedule::FREQUENCY_MONTHLY,
                'recipients' => 'client@example.com',
            ])
            ->assertSessionHasErrors(['template_id'], errorBag: 'reportSchedule');

        $this->actingAs($owner)
            ->post(route('clients.report-schedules.store', $client), [
                'template_id' => $template->id,
                'frequency' => 'daily',
                'recipients' => implode(',', array_map(static fn (int $index): string => "user{$index}@example.com", range(1, 11))),
            ])
            ->assertSessionHasErrors(['frequency', 'recipients'], errorBag: 'reportSchedule');

        $this->assertDatabaseCount('client_report_schedules', 0);
    }

    public function test_read_only_members_cannot_manage_schedules(): void
    {
        ['owner' => $owner, 'client' => $client, 'template' => $template] = $this->createClientWithTemplate();
        $schedule = ClientReportSchedule::factory()->create(['client_report_template_id' => $template->id]);
        $member = User::factory()->create();
        WorkspaceMembership::factory()->create([
            'owner_user_id' => $owner->id,
            'member_user_id' => $member->id,
            'role' => WorkspaceMembership::ROLE_READ_ONLY,
            'client_scope' => WorkspaceMembership::CLIENT_SCOPE_ALL,
        ]);

        $this->actingAs($member)
            ->get(route('clients.report-shares.index', $client))
            ->assertOk()
            ->assertDontSee('建立自動寄送');

        $this->actingAs($member)
            ->post(route('clients.report-schedules.store', $client), [
                'template_id' => $template->id,
                'frequency' => ClientReportSchedule::FREQUENCY_WEEKLY,
                'recipients' => 'client@example.com',
            ])
            ->assertForbidden();
        $this->patch(route('clients.report-schedules.update', [$client, $schedule]), ['paused' => '1'])
            ->assertForbidden();
        $this->delete(route('clients.report-schedules.destroy', [$client, $schedule]))
            ->assertForbidden();

        $this->assertDatabaseCount('client_report_schedules', 1);
    }

    public function test_owner_can_pause_resume_and_delete_a_schedule_but_not_through_another_client(): void
    {
        $this->travelTo(Carbon::parse('2026-11-25 10:00:00', 'Asia/Taipei'));
        ['owner' => $owner, 'client' => $client, 'template' => $template] = $this->createClientWithTemplate();
        $schedule = ClientReportSchedule::factory()->create([
            'client_report_template_id' => $template->id,
            'next_run_on' => '2026-11-02',
            'consecutive_failures' => 2,
        ]);
        $otherClient = Client::factory()->for($owner)->create();

        $this->actingAs($owner)
            ->patch(route('clients.report-schedules.update', [$otherClient, $schedule]), ['paused' => '1'])
            ->assertNotFound();

        $this->patch(route('clients.report-schedules.update', [$client, $schedule]), ['paused' => '1'])
            ->assertRedirect(route('clients.report-shares.index', $client));
        $this->assertTrue($schedule->refresh()->isPaused());

        $this->patch(route('clients.report-schedules.update', [$client, $schedule]), ['paused' => '0']);
        $schedule->refresh();
        $this->assertFalse($schedule->isPaused());
        $this->assertSame('2026-11-30', $schedule->next_run_on->toDateString());
        $this->assertSame(0, $schedule->consecutive_failures);

        $this->delete(route('clients.report-schedules.destroy', [$client, $schedule]))
            ->assertRedirect(route('clients.report-shares.index', $client));
        $this->assertDatabaseCount('client_report_schedules', 0);
    }

    public function test_command_delivers_the_previous_week_report_with_link_and_csv(): void
    {
        Mail::fake();
        $this->travelTo(Carbon::parse('2026-11-30 08:41:00', 'Asia/Taipei'));
        ['client' => $client, 'template' => $template, 'target' => $target] = $this->createClientWithTemplate('好感行銷');
        $schedule = ClientReportSchedule::factory()->create([
            'client_report_template_id' => $template->id,
            'recipients' => "client@example.com\nboss@example.com",
            'next_run_on' => '2026-11-30',
        ]);

        $this->artisan('client-reports:send-scheduled')->assertExitCode(0);

        $share = ClientReportShare::query()->sole();
        $this->assertSame($client->id, $share->client_id);
        $this->assertSame('2026-11-23', $share->report_starts_on->toDateString());
        $this->assertSame('2026-11-29', $share->report_ends_on->toDateString());
        $this->assertSame([$target->id], $share->campaign_target_ids);
        $this->assertSame('好感行銷', $share->report_brand_name);
        $this->assertTrue($share->expires_at->equalTo(now()->addDays(30)));
        $this->assertSame(1, $share->snapshots()->count());

        Mail::assertSent(ClientReportDelivered::class, function (ClientReportDelivered $mail): bool {
            return $mail->hasTo('client@example.com')
                && $mail->hasTo('boss@example.com')
                && $mail->hasSubject('[好感行銷] 南區客戶｜週報 2026/11/23–2026/11/29')
                && str_starts_with($mail->reportUrl, url('/shared/client-reports').'/')
                && $mail->csvContent !== ''
                && $mail->hasAttachment(
                    Attachment::fromData(fn (): string => $mail->csvContent, 'client-report-2026-11-23-to-2026-11-29.csv')->withMime('text/csv'),
                );
        });

        $this->get(Mail::sent(ClientReportDelivered::class)->first()->reportUrl)->assertOk();

        $schedule->refresh();
        $this->assertSame('2026-12-07', $schedule->next_run_on->toDateString());
        $this->assertSame('2026-11-29', $schedule->last_delivered_period_ends_on->toDateString());
        $this->assertSame($share->id, $schedule->last_report_share_id);
        $this->assertNull($schedule->last_failure_reason);
    }

    public function test_command_delivers_the_previous_calendar_month_for_monthly_schedules(): void
    {
        Mail::fake();
        $this->travelTo(Carbon::parse('2026-12-01 08:41:00', 'Asia/Taipei'));
        ['template' => $template] = $this->createClientWithTemplate();
        $schedule = ClientReportSchedule::factory()->monthly()->create([
            'client_report_template_id' => $template->id,
            'next_run_on' => '2026-12-01',
        ]);

        $this->artisan('client-reports:send-scheduled')->assertExitCode(0);

        $share = ClientReportShare::query()->sole();
        $this->assertSame('2026-11-01', $share->report_starts_on->toDateString());
        $this->assertSame('2026-11-30', $share->report_ends_on->toDateString());
        $this->assertTrue($share->expires_at->equalTo(now()->addDays(90)));
        $this->assertSame('2027-01-01', $schedule->refresh()->next_run_on->toDateString());
        Mail::assertSent(ClientReportDelivered::class, 1);
    }

    public function test_command_skips_paused_future_already_delivered_and_inaccessible_schedules(): void
    {
        Mail::fake();
        $this->travelTo(Carbon::parse('2026-11-30 08:41:00', 'Asia/Taipei'));
        ['template' => $pausedTemplate] = $this->createClientWithTemplate();
        ClientReportSchedule::factory()->paused()->create([
            'client_report_template_id' => $pausedTemplate->id,
            'next_run_on' => '2026-11-30',
        ]);
        ['template' => $futureTemplate] = $this->createClientWithTemplate();
        ClientReportSchedule::factory()->create([
            'client_report_template_id' => $futureTemplate->id,
            'next_run_on' => '2026-12-07',
        ]);
        ['template' => $deliveredTemplate] = $this->createClientWithTemplate();
        $deliveredSchedule = ClientReportSchedule::factory()->create([
            'client_report_template_id' => $deliveredTemplate->id,
            'next_run_on' => '2026-11-30',
        ]);
        $deliveredSchedule->forceFill(['last_delivered_period_ends_on' => '2026-11-29'])->save();
        ['owner' => $disabledOwner, 'template' => $disabledTemplate] = $this->createClientWithTemplate();
        Organization::query()->updateOrCreate(
            ['owner_user_id' => $disabledOwner->id],
            ['name' => '停用組織', 'is_enabled' => false],
        );
        ClientReportSchedule::factory()->create([
            'client_report_template_id' => $disabledTemplate->id,
            'next_run_on' => '2026-11-30',
        ]);

        $this->artisan('client-reports:send-scheduled')->assertExitCode(0);

        Mail::assertNothingSent();
        $this->assertDatabaseCount('client_report_shares', 0);
        $this->assertSame('2026-12-07', $deliveredSchedule->refresh()->next_run_on->toDateString());
    }

    public function test_failed_delivery_retries_the_next_day_then_moves_to_the_next_period(): void
    {
        Mail::fake();
        $this->travelTo(Carbon::parse('2026-11-30 08:41:00', 'Asia/Taipei'));
        ['template' => $template, 'target' => $target] = $this->createClientWithTemplate();
        $target->delete();
        $schedule = ClientReportSchedule::factory()->create([
            'client_report_template_id' => $template->id,
            'next_run_on' => '2026-11-30',
        ]);

        $this->artisan('client-reports:send-scheduled')->assertExitCode(1);

        $schedule->refresh();
        $this->assertSame('樣板沒有可寄送的活動，請更新樣板。', $schedule->last_failure_reason);
        $this->assertSame(1, $schedule->consecutive_failures);
        $this->assertSame('2026-12-01', $schedule->next_run_on->toDateString());

        foreach (['2026-12-01', '2026-12-02'] as $retryDay) {
            $this->travelTo(Carbon::parse($retryDay.' 08:41:00', 'Asia/Taipei'));
            $this->artisan('client-reports:send-scheduled')->assertExitCode(1);
        }

        $schedule->refresh();
        $this->assertSame(0, $schedule->consecutive_failures);
        $this->assertSame('2026-12-07', $schedule->next_run_on->toDateString());
        Mail::assertNothingSent();
        $this->assertDatabaseCount('client_report_shares', 0);
    }

    public function test_mail_failure_revokes_the_generated_share(): void
    {
        $this->travelTo(Carbon::parse('2026-11-30 08:41:00', 'Asia/Taipei'));
        ['template' => $template] = $this->createClientWithTemplate();
        $schedule = ClientReportSchedule::factory()->create([
            'client_report_template_id' => $template->id,
            'next_run_on' => '2026-11-30',
        ]);
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP unavailable'));

        $this->artisan('client-reports:send-scheduled')->assertExitCode(1);

        $this->assertNotNull(ClientReportShare::query()->sole()->revoked_at);
        $schedule->refresh();
        $this->assertSame('報表產生或寄送失敗，系統將於明天重試。', $schedule->last_failure_reason);
        $this->assertNull($schedule->last_delivered_at);
    }

    public function test_periods_cover_the_last_complete_week_or_month(): void
    {
        $sunday = CarbonImmutable::parse('2026-12-06', 'Asia/Taipei');
        $weekly = ClientReportSchedule::periodForDeliveryOn(ClientReportSchedule::FREQUENCY_WEEKLY, $sunday);
        $monthly = ClientReportSchedule::periodForDeliveryOn(ClientReportSchedule::FREQUENCY_MONTHLY, CarbonImmutable::parse('2027-03-15', 'Asia/Taipei'));

        $this->assertSame(['2026-11-23', '2026-11-29'], [$weekly['from']->toDateString(), $weekly['to']->toDateString()]);
        $this->assertSame(['2027-02-01', '2027-02-28'], [$monthly['from']->toDateString(), $monthly['to']->toDateString()]);
        $this->assertSame('2027-02-01', ClientReportSchedule::nextRunAfter(ClientReportSchedule::FREQUENCY_MONTHLY, CarbonImmutable::parse('2027-01-31', 'Asia/Taipei'))->toDateString());
    }

    /**
     * @return array{owner: User, client: Client, template: ClientReportTemplate, target: SocialEngagementTarget}
     */
    public function test_scheduled_report_includes_the_latest_ai_insight_inside_the_report_period(): void
    {
        Mail::fake();
        $this->travelTo(Carbon::parse('2026-11-30 08:41:00', 'Asia/Taipei'));
        ['client' => $client, 'template' => $template] = $this->createClientWithTemplate();
        $template->update(['report_sections' => [...ClientReportShare::DEFAULT_REPORT_SECTIONS, ClientReportShare::SECTION_AI_INSIGHT]]);
        $this->createInsight($client, '2026-11-23', '2026-11-26', '前半週摘要');
        $this->createInsight($client, '2026-11-23', '2026-11-29', '整週摘要');
        $this->createInsight($client, '2026-11-01', '2026-11-29', '整月摘要');
        $client->marketingInsights()->create([
            'from_on' => '2026-11-27',
            'to_on' => '2026-11-29',
            'status' => ClientMarketingInsight::STATUS_PENDING,
            'input_payload' => [],
        ]);
        ClientReportSchedule::factory()->create([
            'client_report_template_id' => $template->id,
            'recipients' => 'client@example.com',
            'next_run_on' => '2026-11-30',
        ]);

        $this->artisan('client-reports:send-scheduled')->assertExitCode(0);

        $mail = Mail::sent(ClientReportDelivered::class)->first();
        $this->assertSame('整週摘要', $mail->insightSummary);
        $mail->assertSeeInHtml('本期重點');
        $mail->assertSeeInHtml('整週摘要');

        $this->get($mail->reportUrl)
            ->assertOk()
            ->assertSee('成效洞察')
            ->assertSee('整週摘要')
            ->assertSee('整週亮點')
            ->assertDontSee('整月摘要');
    }

    public function test_scheduled_report_omits_ai_insight_unless_the_template_selects_it(): void
    {
        Mail::fake();
        $this->travelTo(Carbon::parse('2026-11-30 08:41:00', 'Asia/Taipei'));
        ['client' => $client, 'template' => $template] = $this->createClientWithTemplate();
        $this->createInsight($client, '2026-11-23', '2026-11-29', '整週摘要');
        ClientReportSchedule::factory()->create([
            'client_report_template_id' => $template->id,
            'recipients' => 'client@example.com',
            'next_run_on' => '2026-11-30',
        ]);

        $this->artisan('client-reports:send-scheduled')->assertExitCode(0);

        $mail = Mail::sent(ClientReportDelivered::class)->first();
        $this->assertNull($mail->insightSummary);
        $mail->assertDontSeeInHtml('本期重點');
        $this->get($mail->reportUrl)->assertOk()->assertDontSee('成效洞察')->assertDontSee('整週摘要');
    }

    public function test_enabled_schedules_generate_their_insight_before_delivery(): void
    {
        Mail::fake();
        $payloads = $this->fakeInsightWriter();
        $this->travelTo(Carbon::parse('2026-11-30 08:03:00', 'Asia/Taipei'));
        ['client' => $client, 'schedule' => $schedule] = $this->createAutomaticInsightSchedule();
        ClientMarketingAnnotation::factory()->create(['client_id' => $client->id, 'occurred_on' => '2026-11-25', 'title' => '黑五開跑']);
        $alertTarget = SocialEngagementTarget::withoutGlobalScopes()->where('client_id', $client->id)->sole();
        MarketingAlertRule::factory()->create(['client_id' => $client->id])->events()->create([
            'social_engagement_target_id' => $alertTarget->id,
            'source' => 'google_ads',
            'observed_on' => '2026-11-25',
            'message' => '內部警示內容',
        ]);

        $this->artisan('client-reports:prepare-insights')->assertExitCode(0);
        $this->artisan('client-reports:prepare-insights')->assertExitCode(0);

        $insight = $client->marketingInsights()->sole();
        $this->assertTrue($insight->is_automatic);
        $this->assertSame(['2026-11-23', '2026-11-29'], [$insight->from_on->toDateString(), $insight->to_on->toDateString()]);
        $this->assertSame(['黑五開跑'], array_column($payloads[0]['events'], 'title'), 'Internal alerts are not sent to the client unreviewed.');

        $this->travelTo(Carbon::parse('2026-11-30 08:41:00', 'Asia/Taipei'));
        $this->artisan('client-reports:send-scheduled')->assertExitCode(0);

        $this->assertSame('自動摘要', Mail::sent(ClientReportDelivered::class)->first()->insightSummary);
        $this->assertNotNull($schedule->refresh()->last_delivered_at);
    }

    public function test_a_failed_automatic_insight_does_not_block_the_report(): void
    {
        Mail::fake();
        $this->fakeInsightWriter(failure: 'Claude API 目前請求過多，請稍後再試。');
        $this->travelTo(Carbon::parse('2026-11-30 08:03:00', 'Asia/Taipei'));
        ['client' => $client] = $this->createAutomaticInsightSchedule();

        $this->artisan('client-reports:prepare-insights')->assertExitCode(0);
        $this->artisan('client-reports:send-scheduled')->assertExitCode(0);

        $this->assertSame(ClientMarketingInsight::STATUS_FAILED, $client->marketingInsights()->sole()->status);
        $this->assertNull(Mail::sent(ClientReportDelivered::class)->sole()->insightSummary);
    }

    public function test_automatic_insights_require_opt_in_the_template_section_data_and_monthly_allowance(): void
    {
        $this->fakeInsightWriter();
        $this->travelTo(Carbon::parse('2026-11-30 08:03:00', 'Asia/Taipei'));
        ['schedule' => $notOptedIn] = $this->createAutomaticInsightSchedule();
        $notOptedIn->update(['auto_generate_insight' => false]);
        ['schedule' => $withoutSection] = $this->createAutomaticInsightSchedule();
        $withoutSection->template->update(['report_sections' => ClientReportShare::DEFAULT_REPORT_SECTIONS]);
        ['client' => $withoutData] = $this->createAutomaticInsightSchedule();
        $withoutData->adPlatformDailyMetrics()->delete();
        ['client' => $limited] = $this->createAutomaticInsightSchedule();
        config(['services.anthropic.monthly_automatic_insight_limit' => 1]);
        $limited->marketingInsights()->create([
            'from_on' => '2026-11-16',
            'to_on' => '2026-11-22',
            'status' => ClientMarketingInsight::STATUS_COMPLETED,
            'is_automatic' => true,
            'input_payload' => [],
        ]);

        $this->artisan('client-reports:prepare-insights')->assertExitCode(0);

        $this->assertDatabaseCount('client_marketing_insights', 1);
    }

    public function test_automatic_insight_is_off_unless_the_owner_selects_it(): void
    {
        ['owner' => $owner, 'client' => $client, 'template' => $template] = $this->createClientWithTemplate();
        $input = ['template_id' => $template->id, 'frequency' => ClientReportSchedule::FREQUENCY_WEEKLY, 'recipients' => 'client@example.com'];

        $this->actingAs($owner)->post(route('clients.report-schedules.store', $client), $input);
        $this->post(route('clients.report-schedules.store', $client), $input + ['auto_generate_insight' => '1']);

        $this->assertSame([false, true], $client->reportSchedules()->orderBy('id')->get()->map->auto_generate_insight->all());
        $this->get(route('clients.report-shares.index', $client))->assertOk()->assertSee('自動 AI 洞察');
    }

    /** @return \ArrayObject<int, array<string, mixed>> The payloads sent to the writer. */
    private function fakeInsightWriter(?string $failure = null): \ArrayObject
    {
        $payloads = new \ArrayObject;
        $this->app->instance(MarketingInsightWriter::class, new class($payloads, $failure) implements MarketingInsightWriter
        {
            /** @param \ArrayObject<int, array<string, mixed>> $payloads */
            public function __construct(private \ArrayObject $payloads, private ?string $failure) {}

            public function isConfigured(): bool
            {
                return true;
            }

            public function write(array $payload): array
            {
                $this->payloads->append($payload);

                if ($this->failure !== null) {
                    throw new MarketingInsightException($this->failure);
                }

                return [
                    'content' => ['summary' => '自動摘要', 'highlights' => [], 'issues' => [], 'recommendations' => []],
                    'model' => 'test-model',
                    'input_tokens' => 1,
                    'output_tokens' => 1,
                ];
            }
        });

        return $payloads;
    }

    /** @return array{client: Client, schedule: ClientReportSchedule} */
    private function createAutomaticInsightSchedule(): array
    {
        ['client' => $client, 'template' => $template] = $this->createClientWithTemplate();
        $template->update(['report_sections' => [...ClientReportShare::DEFAULT_REPORT_SECTIONS, ClientReportShare::SECTION_AI_INSIGHT]]);
        $client->adPlatformDailyMetrics()->create([
            'platform' => 'tiktok_ads',
            'metric_on' => '2026-11-25',
            'campaign_name' => '短影音',
            'currency_code' => 'TWD',
            'spend' => '1000',
            'impressions' => 1000,
            'clicks' => 10,
            'conversions' => '1',
            'conversion_value' => '500',
        ]);
        $schedule = ClientReportSchedule::factory()->create([
            'client_report_template_id' => $template->id,
            'recipients' => 'client@example.com',
            'next_run_on' => '2026-11-30',
            'auto_generate_insight' => true,
        ]);

        return compact('client', 'schedule');
    }

    private function createInsight(Client $client, string $fromOn, string $toOn, string $summary): ClientMarketingInsight
    {
        $insight = $client->marketingInsights()->create([
            'from_on' => $fromOn,
            'to_on' => $toOn,
            'status' => ClientMarketingInsight::STATUS_COMPLETED,
            'input_payload' => [],
        ]);
        $insight->forceFill([
            'content' => [
                'summary' => $summary,
                'highlights' => [str_replace('摘要', '亮點', $summary)],
                'issues' => [],
                'recommendations' => [],
            ],
            'completed_at' => now(),
        ])->save();

        return $insight;
    }

    private function createClientWithTemplate(?string $brandName = null): array
    {
        $owner = User::factory()->create();
        $client = Client::factory()->for($owner)->create(['name' => '南區客戶']);
        $target = SocialEngagementTarget::factory()->create([
            'client_id' => $client->id,
            'tag' => '週報活動',
            'social_platform' => 'facebook',
        ]);
        $template = $client->reportTemplates()->create([
            'name' => '週報樣板',
            'report_brand_name' => $brandName,
            'campaign_target_ids' => [$target->id],
            'report_sections' => ClientReportShare::DEFAULT_REPORT_SECTIONS,
        ]);

        return compact('owner', 'client', 'template', 'target');
    }
}
