<?php

namespace Tests\Feature;

use App\Mail\NotificationMessage;
use App\Models\Client;
use App\Models\ClientApproval;
use App\Models\ClientTask;
use App\Models\User;
use App\Models\WorkspaceMembership;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ClientPortalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
    }

    public function test_invited_contact_signs_in_with_a_single_use_link(): void
    {
        ['owner' => $owner, 'client' => $client] = $this->createClient();

        $this->actingAs($owner)
            ->post(route('clients.portal.contacts.store', $client), ['name' => '王經理', 'email' => 'Manager@Client.test'])
            ->assertRedirect(route('clients.portal.index', $client));
        $contact = $client->portalContacts()->sole();
        $this->assertSame('manager@client.test', $contact->email);

        $loginUrl = null;
        Mail::assertSent(NotificationMessage::class, function (NotificationMessage $mail) use (&$loginUrl): bool {
            $loginUrl = $mail->actionUrl;

            return $mail->hasTo('manager@client.test') && str_contains($mail->subjectLine, '邀請您使用');
        });
        Auth::guard('web')->logout();

        $this->get($loginUrl)->assertOk()->assertSee('確認登入');
        $this->assertNull(Auth::guard('portal')->user());

        $token = basename((string) parse_url($loginUrl, PHP_URL_PATH));
        $this->post(route('portal.login.token.consume', $token))->assertRedirect(route('portal.home'));
        $this->assertAuthenticatedAs($contact, 'portal');
        $this->assertNotNull($contact->fresh()->last_login_at);
        $this->get(route('portal.home'))->assertOk()->assertSee('王經理 您好')->assertSee('投放客戶｜客戶專區');

        $this->post(route('portal.logout'))->assertRedirect(route('portal.login'));
        $this->post(route('portal.login.token.consume', $token))
            ->assertRedirect(route('portal.login'))
            ->assertSessionHasErrors('email');
        $this->get(route('portal.home'))->assertRedirect(route('portal.login'));
    }

    public function test_login_link_requests_do_not_reveal_unknown_emails_and_revoked_contacts_lose_access(): void
    {
        ['owner' => $owner, 'client' => $client] = $this->createClient();
        $contact = $client->portalContacts()->create(['name' => '客戶', 'email' => 'client@example.test']);

        $this->post(route('portal.login.send'), ['email' => 'nobody@example.test'])
            ->assertSessionHas('status', fn (string $status): bool => str_contains($status, '如果這個 Email'));
        Mail::assertNothingSent();
        $this->post(route('portal.login.send'), ['email' => 'client@example.test'])
            ->assertSessionHas('status', fn (string $status): bool => str_contains($status, '如果這個 Email'));
        Mail::assertSent(NotificationMessage::class, 1);

        $this->actingAs($contact, 'portal')->get(route('portal.home'))->assertOk();
        $this->actingAs($owner)->delete(route('clients.portal.contacts.destroy', [$client, $contact]));
        $this->assertNotNull($contact->fresh()->revoked_at);
        $this->actingAs($contact->fresh(), 'portal')->get(route('portal.home'))->assertRedirect(route('portal.login'));
    }

    public function test_approval_round_trip_with_versions_and_client_decisions(): void
    {
        ['owner' => $owner, 'client' => $client] = $this->createClient();
        $contact = $client->portalContacts()->create(['name' => '王經理', 'email' => 'manager@client.test']);

        $this->actingAs($owner)->post(route('approvals.store'), [
            'client_id' => $client->id,
            'title' => '雙 11 動態素材',
            'type' => 'creative',
            'asset_url' => 'https://drive.example.com/v1',
            'description' => '三張輪播圖',
        ])->assertSessionHasNoErrors();
        $approval = ClientApproval::query()->sole();
        $this->assertSame(ClientApproval::STATUS_PENDING, $approval->status);
        Mail::assertSent(NotificationMessage::class, fn (NotificationMessage $mail): bool => $mail->hasTo('manager@client.test') && str_contains($mail->subjectLine, '待審核'));

        $this->actingAs($owner)->post(route('approvals.store'), [
            'client_id' => $client->id, 'title' => '惡意連結', 'type' => 'creative', 'asset_url' => 'javascript:alert(1)',
        ])->assertSessionHasErrors('asset_url');

        $this->actingAs($contact, 'portal')->get(route('portal.home'))->assertOk()->assertSee('雙 11 動態素材');
        $this->actingAs($contact, 'portal')
            ->post(route('portal.approvals.decision', $approval->id), ['decision' => 'changes_requested', 'version' => 1])
            ->assertSessionHasErrors('body');
        $this->actingAs($contact, 'portal')
            ->post(route('portal.approvals.decision', $approval->id), ['decision' => 'changes_requested', 'version' => 1, 'body' => 'Logo 放大'])
            ->assertRedirect(route('portal.approvals.show', $approval->id));
        $this->assertSame(ClientApproval::STATUS_CHANGES_REQUESTED, $approval->fresh()->status);
        Mail::assertSent(NotificationMessage::class, fn (NotificationMessage $mail): bool => $mail->hasTo($owner->email) && in_array('意見：Logo 放大', $mail->lines, true));

        $this->actingAs($owner)->post(route('approvals.versions.store', $approval), ['asset_url' => 'https://drive.example.com/v2', 'description' => 'Logo 已放大']);
        $approval->refresh();
        $this->assertSame(2, $approval->current_version);
        $this->assertSame(ClientApproval::STATUS_PENDING, $approval->status);

        $this->actingAs($contact, 'portal')
            ->post(route('portal.approvals.decision', $approval->id), ['decision' => 'approved', 'version' => 1])
            ->assertSessionHasErrors('decision');
        $this->actingAs($contact, 'portal')
            ->post(route('portal.approvals.decision', $approval->id), ['decision' => 'approved', 'version' => 2]);
        $this->assertSame(ClientApproval::STATUS_APPROVED, $approval->fresh()->status);
        $this->assertSame($contact->id, $approval->fresh()->decided_by_contact_id);

        $this->actingAs($owner)
            ->get(route('approvals.show', $approval))
            ->assertOk()
            ->assertSee('王經理（客戶）')
            ->assertSee('Logo 放大')
            ->assertSee('第 2 版');
        $this->assertSame(['submitted', 'changes_requested', 'resubmitted', 'approved'], $approval->events()->orderBy('id')->pluck('action')->all());
    }

    public function test_client_confirms_or_returns_tasks_shared_for_confirmation(): void
    {
        ['owner' => $owner, 'client' => $client] = $this->createClient();
        $contact = $client->portalContacts()->create(['name' => '王經理', 'email' => 'manager@client.test']);
        $task = ClientTask::factory()->create(['client_id' => $client->id, 'title' => '更新首頁橫幅', 'created_by_user_id' => $owner->id, 'assignee_user_id' => $owner->id]);
        $hiddenTask = ClientTask::factory()->status(ClientTask::STATUS_IN_REVIEW)->create(['client_id' => $client->id, 'title' => '內部檢查']);

        $this->actingAs($owner)->patch(route('tasks.update', $task), [
            'title' => $task->title, 'status' => ClientTask::STATUS_IN_REVIEW, 'priority' => $task->priority, 'client_visible' => '1',
        ])->assertSessionHasNoErrors();
        Mail::assertSent(NotificationMessage::class, fn (NotificationMessage $mail): bool => $mail->hasTo('manager@client.test') && str_contains($mail->subjectLine, '請確認已完成的工作'));

        $this->actingAs($contact, 'portal')->get(route('portal.home'))->assertOk()->assertSee('更新首頁橫幅')->assertDontSee('內部檢查');
        $this->actingAs($contact, 'portal')->post(route('portal.tasks.review', $hiddenTask->id), ['decision' => 'confirm'])->assertNotFound();
        $this->actingAs($contact, 'portal')->post(route('portal.tasks.review', $task->id), ['decision' => 'return'])->assertSessionHasErrors('body');
        $this->actingAs($contact, 'portal')->post(route('portal.tasks.review', $task->id), ['decision' => 'return', 'body' => '顏色太淡']);
        $this->assertSame(ClientTask::STATUS_IN_PROGRESS, $task->fresh()->status);

        $task->forceFill(['status' => ClientTask::STATUS_IN_REVIEW])->save();
        $this->actingAs($contact, 'portal')->post(route('portal.tasks.review', $task->id), ['decision' => 'confirm']);
        $this->assertSame(ClientTask::STATUS_DONE, $task->fresh()->status);
        $this->assertNotNull($task->fresh()->completed_at);

        $this->actingAs($owner)->get(route('tasks.show', $task))->assertOk()->assertSee('王經理（客戶）')->assertSee('顏色太淡');
        $this->actingAs($contact, 'portal')->get(route('portal.home'))->assertSee('近 30 天完成的工作')->assertSee('更新首頁橫幅');
    }

    public function test_contacts_and_staff_cannot_reach_other_clients(): void
    {
        ['owner' => $owner, 'client' => $client] = $this->createClient();
        $otherClient = $owner->clients()->create(['name' => '另一客戶']);
        $contact = $client->portalContacts()->create(['name' => '王經理', 'email' => 'manager@client.test']);
        $otherApproval = ClientApproval::factory()->create(['client_id' => $otherClient->id, 'title' => '另一客戶素材']);
        $otherTask = ClientTask::factory()->status(ClientTask::STATUS_IN_REVIEW)->create(['client_id' => $otherClient->id, 'client_visible' => true]);

        $this->actingAs($contact, 'portal')->get(route('portal.approvals.show', $otherApproval->id))->assertNotFound();
        $this->actingAs($contact, 'portal')->post(route('portal.approvals.decision', $otherApproval->id), ['decision' => 'approved', 'version' => 1])->assertNotFound();
        $this->actingAs($contact, 'portal')->post(route('portal.tasks.review', $otherTask->id), ['decision' => 'confirm'])->assertNotFound();
        $this->actingAs($contact, 'portal')->get(route('portal.home'))->assertDontSee('另一客戶素材');
        $this->assertSame(ClientApproval::STATUS_PENDING, $otherApproval->fresh()->status);

        $outsider = User::factory()->create();
        $this->actingAs($outsider)->get(route('approvals.show', $otherApproval))->assertNotFound();
        $this->actingAs($outsider)->get(route('clients.portal.index', $client))->assertNotFound();
        $this->actingAs($outsider)->post(route('clients.portal.contacts.resend', [$client, $contact]))->assertNotFound();

        $readOnly = User::factory()->create();
        WorkspaceMembership::factory()->create(['owner_user_id' => $owner->id, 'member_user_id' => $readOnly->id, 'role' => WorkspaceMembership::ROLE_READ_ONLY]);
        $this->actingAs($readOnly)->get(route('approvals.show', $otherApproval))->assertOk()->assertDontSee('送出新版本');
        $this->actingAs($readOnly)->patch(route('approvals.withdraw', $otherApproval))->assertForbidden();
    }

    /** @return array{owner: User, client: Client} */
    private function createClient(): array
    {
        $owner = User::factory()->create();

        return ['owner' => $owner, 'client' => $owner->clients()->create(['name' => '投放客戶'])];
    }
}
