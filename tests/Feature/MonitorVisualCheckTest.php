<?php

namespace Tests\Feature;

use App\Mail\NotificationMessage;
use App\Models\Monitor;
use App\Models\MonitorVisualSnapshot;
use App\Models\User;
use App\Services\Probe\HostResolver;
use App\Services\Visual\PageScreenshotRenderer;
use App\Services\Visual\ScreenshotException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MonitorVisualCheckTest extends TestCase
{
    use RefreshDatabase;

    /** @var array{color: list<int>, block: bool, selector_found: bool|null, fails: bool} */
    public array $page = ['color' => [255, 255, 255], 'block' => false, 'selector_found' => true, 'fails' => false];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Mail::fake();
        $this->mock(HostResolver::class, fn ($mock) => $mock->shouldReceive('resolve')->andReturn(['93.184.216.34']));
        $test = $this;
        $this->app->instance(PageScreenshotRenderer::class, new class($test) implements PageScreenshotRenderer
        {
            public function __construct(private readonly MonitorVisualCheckTest $test) {}

            public function capture(array $target, string $outputPath, ?string $requiredSelector): array
            {
                if ($this->test->page['fails']) {
                    throw new ScreenshotException('頁面無法在時限內載入。');
                }

                $image = imagecreatetruecolor(400, 300);
                imagefill($image, 0, 0, imagecolorallocate($image, ...$this->test->page['color']));

                if ($this->test->page['block']) {
                    imagefilledrectangle($image, 0, 0, 399, 149, imagecolorallocate($image, 20, 20, 20));
                }

                imagepng($image, $outputPath);

                return ['status' => 200, 'selector_found' => $requiredSelector === null ? null : $this->test->page['selector_found'], 'form_count' => 1];
            }
        });
    }

    public function test_baseline_comparison_alerts_once_and_a_new_baseline_can_be_accepted(): void
    {
        $owner = User::factory()->create();
        $monitor = Monitor::factory()->create(['user_id' => $owner->id, 'name' => '活動頁']);

        $this->actingAs($owner)->patch(route('monitors.visual.update', $monitor), [
            'enabled' => '1', 'threshold_percent' => '10', 'required_selector' => 'form#lead button',
        ])->assertRedirect(route('monitors.visual.show', $monitor));

        $this->artisan('visual-snapshots:capture')->assertExitCode(0);
        $baseline = $monitor->visualSnapshots()->sole();
        $this->assertSame(MonitorVisualSnapshot::STATUS_BASELINE, $baseline->status);
        $this->assertSame($baseline->id, $monitor->visualSetting->fresh()->baseline_snapshot_id);
        Storage::disk('local')->assertExists($baseline->path);

        $this->artisan('visual-snapshots:capture')->assertExitCode(0);
        $this->assertSame(MonitorVisualSnapshot::STATUS_UNCHANGED, $monitor->visualSnapshots()->latest('id')->first()->status);
        Mail::assertNothingSent();

        $this->page['block'] = true;
        $this->page['selector_found'] = false;
        $this->artisan('visual-snapshots:capture')->assertExitCode(0);
        $this->artisan('visual-snapshots:capture')->assertExitCode(0);
        $changed = $monitor->visualSnapshots()->latest('id')->first();
        $this->assertSame(MonitorVisualSnapshot::STATUS_CHANGED, $changed->status);
        $this->assertEqualsWithDelta(50.0, (float) $changed->difference_percent, 2.0);
        Storage::disk('local')->assertExists($changed->diff_path);
        Mail::assertSent(NotificationMessage::class, 1);
        Mail::assertSent(NotificationMessage::class, fn (NotificationMessage $mail): bool => $mail->hasTo($owner->email)
            && str_contains(implode("\n", $mail->lines), '找不到必要元素「form#lead button」'));

        $this->actingAs($owner)
            ->get(route('monitors.visual.show', $monitor))
            ->assertOk()
            ->assertSee('畫面變更')
            ->assertSee('找不到');
        $this->actingAs($owner)
            ->get(route('monitors.visual.image', [$monitor, $changed->id, 'diff']))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');

        $this->actingAs($owner)->post(route('monitors.visual.baseline', [$monitor, $changed->id]))->assertRedirect();
        $this->artisan('visual-snapshots:capture')->assertExitCode(0);
        $this->assertSame(MonitorVisualSnapshot::STATUS_UNCHANGED, $monitor->visualSnapshots()->latest('id')->first()->status);

        $this->page['fails'] = true;
        $this->artisan('visual-snapshots:capture')->assertExitCode(0);
        $this->assertSame('頁面無法在時限內載入。', $monitor->visualSnapshots()->latest('id')->first()->error);
    }

    public function test_other_workspaces_cannot_view_or_change_visual_checks(): void
    {
        $owner = User::factory()->create();
        $monitor = Monitor::factory()->create(['user_id' => $owner->id]);
        $this->actingAs($owner)->patch(route('monitors.visual.update', $monitor), ['enabled' => '1', 'threshold_percent' => '10']);
        $this->artisan('visual-snapshots:capture');
        $snapshot = $monitor->visualSnapshots()->sole();

        $outsider = User::factory()->create();
        $this->actingAs($outsider)->get(route('monitors.visual.show', $monitor))->assertNotFound();
        $this->actingAs($outsider)->get(route('monitors.visual.image', [$monitor, $snapshot->id, 'screenshot']))->assertNotFound();
        $this->actingAs($outsider)->patch(route('monitors.visual.update', $monitor), ['enabled' => '0', 'threshold_percent' => '50'])->assertNotFound();
        $this->assertTrue($monitor->visualSetting->fresh()->enabled);

        $this->actingAs($owner)->patch(route('monitors.visual.update', $monitor), ['threshold_percent' => '10', 'required_selector' => '<script>'])
            ->assertSessionHasErrors('required_selector');
    }
}
