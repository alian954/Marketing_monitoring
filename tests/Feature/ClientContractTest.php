<?php

namespace Tests\Feature;

use App\Mail\NotificationMessage;
use App\Models\ClientContract;
use App\Models\ClientTask;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ClientContractTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->travelTo(Carbon::parse('2026-12-04 10:00:00', 'Asia/Taipei'));
    }

    public function test_contracts_are_managed_with_monthly_usage_from_task_hours(): void
    {
        $owner = User::factory()->create();
        $client = $owner->clients()->create(['name' => '合約客戶']);

        $this->actingAs($owner)->post(route('contracts.store'), [
            'client_id' => $client->id,
            'title' => '2027 年度代操',
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-12-20',
            'renewal_notice_days' => 30,
            'monthly_fee' => '60000',
            'monthly_service_hours' => '10',
            'monthly_report_count' => '2',
        ])->assertSessionHasNoErrors();
        $contract = ClientContract::query()->sole();

        $task = ClientTask::factory()->create(['client_id' => $client->id, 'title' => '月報製作']);
        $this->actingAs($owner)->patch(route('tasks.update', $task), [
            'title' => $task->title, 'status' => ClientTask::STATUS_DONE, 'priority' => $task->priority, 'time_spent_hours' => '12.5',
        ])->assertSessionHasNoErrors();
        $this->assertSame(750, $task->fresh()->time_spent_minutes);

        $this->actingAs($owner)
            ->get(route('contracts.index'))
            ->assertOk()
            ->assertSee('即將到期')
            ->assertSee('剩 16 天')
            ->assertSee('本月工時 12.5 / 10 小時（125%）', false)
            ->assertSee('超出時數');

        $this->actingAs($owner)->post(route('contracts.store'), [
            'client_id' => $client->id, 'title' => '錯誤', 'starts_on' => '2026-05-01', 'ends_on' => '2026-04-01', 'renewal_notice_days' => 30,
        ])->assertSessionHasErrors('ends_on');

        $this->actingAs($owner)->patch(route('contracts.update', $contract), [
            'title' => '2027 年度代操', 'starts_on' => '2026-01-01', 'ends_on' => '2027-12-31', 'renewal_notice_days' => 30, 'auto_renews' => '1',
        ])->assertRedirect(route('contracts.edit', $contract));
        $this->assertTrue($contract->fresh()->auto_renews);

        $outsider = User::factory()->create();
        $this->actingAs($outsider)->get(route('contracts.edit', $contract))->assertNotFound();
        $this->actingAs($outsider)->delete(route('contracts.destroy', $contract))->assertNotFound();
        $this->actingAs($outsider)->post(route('contracts.store'), [
            'client_id' => $client->id, 'title' => '入侵', 'starts_on' => '2026-01-01', 'renewal_notice_days' => 30,
        ])->assertSessionHasErrors('client_id');
    }

    public function test_renewal_reminders_are_sent_once_inside_the_notice_window(): void
    {
        $owner = User::factory()->create();
        $client = $owner->clients()->create(['name' => '合約客戶']);
        $dueContract = ClientContract::factory()->create(['client_id' => $client->id, 'title' => '即將到期', 'ends_on' => '2026-12-30', 'renewal_notice_days' => 30]);
        ClientContract::factory()->create(['client_id' => $client->id, 'title' => '還很久', 'ends_on' => '2027-06-30']);
        ClientContract::factory()->create(['client_id' => $client->id, 'title' => '自動續約', 'ends_on' => '2026-12-10', 'auto_renews' => true]);

        $this->artisan('contracts:send-renewal-reminders')->assertExitCode(0);
        $this->artisan('contracts:send-renewal-reminders')->assertExitCode(0);

        Mail::assertSent(NotificationMessage::class, 1);
        Mail::assertSent(NotificationMessage::class, fn (NotificationMessage $mail): bool => $mail->hasTo($owner->email) && str_contains($mail->subjectLine, '26 天後到期：即將到期'));
        $this->assertNotNull($dueContract->fresh()->renewal_reminded_at);
    }

    public function test_due_reminders_send_one_digest_per_assignee_per_day(): void
    {
        $owner = User::factory()->create(['name' => '負責人']);
        $client = $owner->clients()->create(['name' => '任務客戶']);
        ClientTask::factory()->create(['client_id' => $client->id, 'title' => '今天到期', 'due_on' => '2026-12-04', 'assignee_user_id' => $owner->id]);
        ClientTask::factory()->create(['client_id' => $client->id, 'title' => '已逾期', 'due_on' => '2026-12-01', 'assignee_user_id' => $owner->id]);
        ClientTask::factory()->create(['client_id' => $client->id, 'title' => '明天到期', 'due_on' => '2026-12-05', 'assignee_user_id' => $owner->id]);
        ClientTask::factory()->status(ClientTask::STATUS_DONE)->create(['client_id' => $client->id, 'title' => '已完成', 'due_on' => '2026-12-01', 'assignee_user_id' => $owner->id]);

        $this->artisan('tasks:send-due-reminders')->assertExitCode(0);
        $this->artisan('tasks:send-due-reminders')->assertExitCode(0);

        Mail::assertSent(NotificationMessage::class, 1);
        Mail::assertSent(NotificationMessage::class, function (NotificationMessage $mail) use ($owner): bool {
            $text = implode("\n", $mail->lines);

            return $mail->hasTo($owner->email)
                && str_contains($text, '今天到期')
                && str_contains($text, '已逾期（已逾期）')
                && ! str_contains($text, '明天到期')
                && ! str_contains($text, '已完成');
        });

        $this->travelTo(Carbon::parse('2026-12-05 10:00:00', 'Asia/Taipei'));
        $this->artisan('tasks:send-due-reminders')->assertExitCode(0);
        Mail::assertSent(NotificationMessage::class, 2);
    }
}
