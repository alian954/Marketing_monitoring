<?php

namespace App\Providers;

use App\Models\User;
use App\Services\ClaudeMarketingAdvisor;
use App\Services\ClaudeMarketingInsightWriter;
use App\Services\LoginEventRecorder;
use App\Services\MarketingAdvisor;
use App\Services\MarketingInsightWriter;
use App\Services\MySqlIdentifierBlueprint;
use App\Services\Probe\CurlProbeTransport;
use App\Services\Probe\DcardBrowserRenderer;
use App\Services\Probe\FixtureProbeClient;
use App\Services\Probe\HostResolver;
use App\Services\Probe\NativeHostResolver;
use App\Services\Probe\PlaywrightDcardBrowserRenderer;
use App\Services\Probe\ProbeClient;
use App\Services\Probe\ProbeTransport;
use App\Services\Probe\RobotsTxtProbe;
use App\Services\Probe\SecureProbeClient;
use App\Services\Probe\SecureRobotsTxtProbe;
use App\Services\Probe\SecureTlsCertificateProbe;
use App\Services\Probe\StreamTlsCertificateTransport;
use App\Services\Probe\TlsCertificateProbe;
use App\Services\Probe\TlsCertificateTransport;
use App\Services\ProductRegistry;
use App\Services\Visual\PageScreenshotRenderer;
use App\Services\Visual\PlaywrightPageScreenshotRenderer;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(ProductRegistry::class, static fn (Application $app): ProductRegistry => new ProductRegistry(
            $app['config']->get('products', []),
        ));

        $this->app->bind(Blueprint::class, MySqlIdentifierBlueprint::class);
        $this->app->bind(HostResolver::class, NativeHostResolver::class);
        $this->app->bind(MarketingInsightWriter::class, ClaudeMarketingInsightWriter::class);
        $this->app->bind(MarketingAdvisor::class, ClaudeMarketingAdvisor::class);
        $this->app->bind(PageScreenshotRenderer::class, PlaywrightPageScreenshotRenderer::class);
        $this->app->bind(ProbeTransport::class, CurlProbeTransport::class);
        $this->app->bind(DcardBrowserRenderer::class, PlaywrightDcardBrowserRenderer::class);
        $this->app->bind(RobotsTxtProbe::class, SecureRobotsTxtProbe::class);
        $this->app->bind(TlsCertificateTransport::class, StreamTlsCertificateTransport::class);
        $this->app->bind(TlsCertificateProbe::class, SecureTlsCertificateProbe::class);
        $this->app->bind(ProbeClient::class, function ($app): ProbeClient {
            if (config('monitoring.transport') === 'fixture') {
                abort_if(app()->isProduction(), 500, '正式環境禁止使用離線測試傳輸。');

                return $app->make(FixtureProbeClient::class);
            }

            return $app->make(SecureProbeClient::class);
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Event::listen(Login::class, static function (Login $event): void {
            if ($event->user instanceof User && in_array($event->guard, ['web', 'platform'], true)) {
                app(LoginEventRecorder::class)->recordSuccess($event->user, $event->guard, request());
            }
        });
        RateLimiter::for('login', static fn (Request $request): Limit => Limit::perMinute(30)->by('login-ip:'.(string) $request->ip())
        );
        RateLimiter::for('notification-test', static function (Request $request): Limit {
            $userId = $request->user()?->getAuthIdentifier();

            return Limit::perMinute(5)->by('user:'.($userId ?? $request->ip()));
        });
        RateLimiter::for('monitor-probe-preview', static function (Request $request): Limit {
            $userId = $request->user()?->getAuthIdentifier();

            return Limit::perMinute(5)->by('user:'.($userId ?? $request->ip()));
        });
        RateLimiter::for('status-page-subscription', static function (Request $request): array {
            $limits = [Limit::perMinute(5)->by('status-subscribe-ip:'.$request->ip())];
            $email = mb_strtolower(trim((string) $request->input('email', '')));

            if ($email !== '') {
                $emailHash = hash_hmac('sha256', $email, (string) config('app.key'));
                $limits[] = Limit::perHour(3)->by('status-subscribe-email:'.$emailHash);
            }

            return $limits;
        });
    }
}
