<?php

namespace Tests\Feature;

use App\Models\ClientTask;
use App\Models\ClientTaskAttachment;
use App\Models\User;
use App\Models\WorkspaceMembership;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ClientTaskAttachmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_files_are_uploaded_downloaded_and_removed_with_the_task(): void
    {
        Storage::fake('local');
        $owner = User::factory()->create();
        $client = $owner->clients()->create(['name' => '附件客戶']);
        $task = ClientTask::factory()->create(['client_id' => $client->id]);

        $this->actingAs($owner)
            ->post(route('tasks.attachments.store', $task), ['attachment' => UploadedFile::fake()->create('素材初稿.pdf', 120, 'application/pdf')])
            ->assertRedirect(route('tasks.show', $task));
        $attachment = ClientTaskAttachment::query()->sole();
        Storage::disk('local')->assertExists($attachment->path);
        $this->assertSame('素材初稿.pdf', $attachment->original_name);

        $this->actingAs($owner)->post(route('tasks.attachments.store', $task), ['attachment' => UploadedFile::fake()->create('script.php', 1)])
            ->assertSessionHasErrors('attachment');
        $this->actingAs($owner)->post(route('tasks.attachments.store', $task), ['attachment' => UploadedFile::fake()->create('big.pdf', 11000)])
            ->assertSessionHasErrors('attachment');

        $this->actingAs($owner)->get(route('tasks.show', $task))->assertOk()->assertSee('素材初稿.pdf')->assertSee('上傳附件：素材初稿.pdf');
        $download = $this->actingAs($owner)->get(route('tasks.attachments.download', [$task, $attachment->id]))->assertOk();
        $this->assertStringContainsString(rawurlencode('素材初稿.pdf'), (string) $download->headers->get('Content-Disposition'));

        $outsider = User::factory()->create();
        $this->actingAs($outsider)->get(route('tasks.attachments.download', [$task, $attachment->id]))->assertNotFound();
        $readOnly = User::factory()->create();
        WorkspaceMembership::factory()->create(['owner_user_id' => $owner->id, 'member_user_id' => $readOnly->id, 'role' => WorkspaceMembership::ROLE_READ_ONLY]);
        $this->actingAs($readOnly)->get(route('tasks.attachments.download', [$task, $attachment->id]))->assertOk();
        $this->actingAs($readOnly)->delete(route('tasks.attachments.destroy', [$task, $attachment->id]))->assertForbidden();

        $this->actingAs($owner)->delete(route('tasks.destroy', $task));
        Storage::disk('local')->assertExists($attachment->path);
        $this->travel(31)->days();
        $this->artisan('trash:purge')->assertExitCode(0);
        Storage::disk('local')->assertMissing($attachment->path);
        $this->assertModelMissing($attachment);
    }
}
