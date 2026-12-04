<?php

namespace Tests\Feature;

use App\Models\ClientApproval;
use App\Models\ClientContract;
use App\Models\ClientTask;
use App\Models\PlatformAuditEvent;
use App\Models\User;
use App\Models\WorkspaceMembership;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

class TrashAndDataExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_deleted_items_can_be_restored_and_are_purged_after_thirty_days(): void
    {
        $owner = User::factory()->create();
        $client = $owner->clients()->create(['name' => '回收客戶']);
        $task = ClientTask::factory()->create(['client_id' => $client->id, 'title' => '誤刪任務']);
        $approval = ClientApproval::factory()->create(['client_id' => $client->id, 'title' => '誤刪素材']);
        $contract = ClientContract::factory()->create(['client_id' => $client->id, 'title' => '誤刪合約']);

        $this->actingAs($owner)->delete(route('tasks.destroy', $task))->assertSessionHas('status', fn (string $status): bool => str_contains($status, '回收桶'));
        $this->actingAs($owner)->delete(route('approvals.destroy', $approval));
        $this->actingAs($owner)->delete(route('contracts.destroy', $contract));
        $this->assertSoftDeleted($task);
        $this->assertSame($owner->id, ClientTask::withTrashed()->find($task->id)->deleted_by_user_id);
        $this->actingAs($owner)->get(route('tasks.show', $task))->assertNotFound();

        $this->actingAs($owner)->get(route('trash.index'))->assertOk()->assertSee('誤刪任務')->assertSee('誤刪素材')->assertSee('誤刪合約');
        $this->actingAs($owner)->post(route('trash.restore', ['tasks', $task->id]))->assertRedirect(route('trash.index'));
        $this->assertNotSoftDeleted($task);
        $this->actingAs($owner)->get(route('tasks.show', $task))->assertOk();

        $outsider = User::factory()->create();
        $this->actingAs($outsider)->post(route('trash.restore', ['approvals', $approval->id]))->assertNotFound();
        $this->actingAs($outsider)->get(route('trash.index'))->assertOk()->assertDontSee('誤刪素材');

        $member = User::factory()->create();
        WorkspaceMembership::factory()->create(['owner_user_id' => $owner->id, 'member_user_id' => $member->id, 'role' => WorkspaceMembership::ROLE_EDITOR, 'permissions' => ['tasks']]);
        $this->actingAs($member)->get(route('trash.index'))->assertOk()->assertDontSee('誤刪合約');
        $this->actingAs($member)->post(route('trash.restore', ['contracts', $contract->id]))->assertForbidden();

        $this->travel(31)->days();
        $this->artisan('trash:purge')->assertExitCode(0);
        $this->assertModelMissing($approval);
        $this->assertModelMissing($contract);
        $this->assertModelExists($task);
    }

    public function test_owner_downloads_a_zip_of_workspace_data_without_other_workspaces(): void
    {
        $owner = User::factory()->create();
        $client = $owner->clients()->create(['name' => '匯出客戶']);
        ClientTask::factory()->create(['client_id' => $client->id, 'title' => '=HYPERLINK("http://evil")']);
        $other = User::factory()->create();
        $otherClient = $other->clients()->create(['name' => '別人的客戶']);
        ClientTask::factory()->create(['client_id' => $otherClient->id, 'title' => '別人的任務']);

        $this->actingAs($owner)->get(route('team.data-export.show'))->assertOk()->assertSee('下載 ZIP');
        $response = $this->actingAs($owner)->post(route('team.data-export.download'))->assertOk();
        $path = $response->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));
        $clients = (string) $zip->getFromName('clients.csv');
        $tasks = (string) $zip->getFromName('tasks.csv');
        $this->assertStringContainsString('匯出客戶', $clients);
        $this->assertStringNotContainsString('別人的客戶', $clients);
        $this->assertStringContainsString("'=HYPERLINK", $tasks);
        $this->assertStringNotContainsString('別人的任務', $tasks);
        $this->assertNotFalse($zip->getFromName('README.txt'));
        $zip->close();
        $this->assertTrue(PlatformAuditEvent::query()->withoutGlobalScopes()->where('action', 'workspace.data_exported')->exists());

        $editor = User::factory()->create();
        WorkspaceMembership::factory()->create(['owner_user_id' => $owner->id, 'member_user_id' => $editor->id, 'role' => WorkspaceMembership::ROLE_EDITOR]);
        $this->actingAs($editor)->post(route('team.data-export.download'))->assertForbidden();
    }
}
