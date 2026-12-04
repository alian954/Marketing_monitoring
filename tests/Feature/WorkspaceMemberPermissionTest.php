<?php

namespace Tests\Feature;

use App\Models\ClientContract;
use App\Models\ClientTask;
use App\Models\PlatformAuditEvent;
use App\Models\User;
use App\Models\WorkspaceMembership;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkspaceMemberPermissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_limits_an_editor_to_selected_permission_groups(): void
    {
        $owner = User::factory()->create();
        $client = $owner->clients()->create(['name' => '權限客戶']);
        $member = User::factory()->create(['name' => '執行人員']);
        $membership = WorkspaceMembership::factory()->create([
            'owner_user_id' => $owner->id,
            'member_user_id' => $member->id,
            'role' => WorkspaceMembership::ROLE_EDITOR,
            'client_scope' => WorkspaceMembership::CLIENT_SCOPE_ALL,
        ]);
        $task = ClientTask::factory()->create(['client_id' => $client->id]);
        $contract = ClientContract::factory()->create(['client_id' => $client->id]);

        $this->actingAs($member)->get(route('contracts.index'))->assertOk();

        $this->actingAs($owner)
            ->get(route('team.members.permissions.edit', $membership))
            ->assertOk()
            ->assertSee('合約與財務');
        $this->actingAs($owner)
            ->patch(route('team.members.permissions.update', $membership), ['mode' => 'custom', 'permissions' => ['tasks']])
            ->assertRedirect(route('team.index'));
        $this->assertSame(['tasks'], $membership->fresh()->permissions);
        $this->assertTrue(PlatformAuditEvent::query()->withoutGlobalScopes()->where('action', 'member.permissions_updated')->exists());
        $this->actingAs($owner)->get(route('team.index'))->assertSee('功能：工作任務');
        $member = $member->fresh();

        $this->actingAs($member)->post(route('tasks.comments.store', $task), ['body' => '可以留言'])->assertRedirect();
        $this->actingAs($member)->get(route('clients.index'))->assertOk();
        $this->actingAs($member)->put(route('clients.update', $client), ['name' => '改名'])->assertForbidden();
        $this->actingAs($member)->post(route('approvals.store'), ['client_id' => $client->id, 'title' => 'x', 'type' => 'creative'])->assertForbidden();
        $this->actingAs($member)->get(route('contracts.index'))->assertForbidden();
        $this->actingAs($member)->get(route('contracts.edit', $contract))->assertForbidden();
        $this->actingAs($member)->get(route('tasks.index'))->assertOk()->assertDontSee(route('contracts.index'));

        $this->actingAs($owner)
            ->patch(route('team.members.permissions.update', $membership), ['mode' => 'custom', 'permissions' => ['not-a-permission']])
            ->assertSessionHasErrors('permissions.0');
        $this->actingAs($owner)->patch(route('team.members.permissions.update', $membership), ['mode' => 'all']);
        $this->assertNull($membership->fresh()->permissions);
        $this->actingAs($member->fresh())->get(route('contracts.index'))->assertOk();
    }

    public function test_members_cannot_change_permissions(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $membership = WorkspaceMembership::factory()->create([
            'owner_user_id' => $owner->id,
            'member_user_id' => $member->id,
            'role' => WorkspaceMembership::ROLE_EDITOR,
            'permissions' => ['tasks'],
        ]);

        $this->actingAs($member)
            ->patch(route('team.members.permissions.update', $membership), ['mode' => 'all'])
            ->assertForbidden();
        $this->assertSame(['tasks'], $membership->fresh()->permissions);
    }
}
