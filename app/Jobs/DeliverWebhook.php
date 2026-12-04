<?php

namespace App\Jobs;

use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Services\Probe\ProbeException;
use App\Services\Probe\UrlSafetyPolicy;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Posts one webhook event, signed with the endpoint's secret, to an address that resolves only to public IPs.
 *
 * Signature: hex HMAC-SHA256 of "{timestamp}.{body}" sent as "X-Webhook-Signature: sha256=…".
 */
class DeliverWebhook implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 20;

    public function __construct(public readonly int $deliveryId) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 600];
    }

    public function handle(UrlSafetyPolicy $urlPolicy): void
    {
        $delivery = WebhookDelivery::query()->with('endpoint')->find($this->deliveryId);
        $endpoint = $delivery?->endpoint;

        if (! $delivery instanceof WebhookDelivery || ! $endpoint instanceof WebhookEndpoint || $delivery->status === WebhookDelivery::STATUS_SUCCEEDED || ! $endpoint->active) {
            return;
        }

        $delivery->forceFill(['attempts' => $delivery->attempts + 1])->save();

        try {
            $target = $urlPolicy->validateAndResolve($endpoint->url);

            if (! str_starts_with($target['url'], 'https://')) {
                throw new RuntimeException('僅允許 HTTPS 網址。');
            }

            $body = json_encode($delivery->payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            $timestamp = (string) now()->getTimestamp();
            $response = Http::timeout(10)
                ->connectTimeout(5)
                ->withoutRedirecting()
                ->withOptions(['curl' => [CURLOPT_RESOLVE => [$target['host'].':'.$target['port'].':'.$target['ips'][0]]]])
                ->withHeaders([
                    'User-Agent' => 'MarketingMonitoring-Webhook/1.0',
                    'X-Webhook-Event' => $delivery->event,
                    'X-Webhook-Delivery' => $delivery->uuid,
                    'X-Webhook-Timestamp' => $timestamp,
                    'X-Webhook-Signature' => 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, (string) $endpoint->secret),
                ])
                ->withBody($body, 'application/json')
                ->post($target['url']);

            if ($response->successful()) {
                $this->markSucceeded($delivery, $endpoint, $response->status());

                return;
            }

            $this->markFailed($delivery, $endpoint, $response->status(), 'HTTP '.$response->status());
        } catch (ProbeException|RuntimeException|ConnectionException $exception) {
            $this->markFailed($delivery, $endpoint, null, mb_substr($exception->getMessage(), 0, 255));
        }
    }

    private function markSucceeded(WebhookDelivery $delivery, WebhookEndpoint $endpoint, int $status): void
    {
        $delivery->forceFill(['status' => WebhookDelivery::STATUS_SUCCEEDED, 'response_status' => $status, 'error' => null, 'delivered_at' => now()])->save();
        $endpoint->forceFill(['consecutive_failures' => 0, 'last_delivered_at' => now(), 'last_response_status' => $status, 'last_error' => null])->save();
    }

    private function markFailed(WebhookDelivery $delivery, WebhookEndpoint $endpoint, ?int $status, string $error): void
    {
        $isFinalAttempt = $this->attempts() >= $this->tries;
        $failures = $endpoint->consecutive_failures + 1;

        $delivery->forceFill([
            'status' => $isFinalAttempt ? WebhookDelivery::STATUS_FAILED : WebhookDelivery::STATUS_PENDING,
            'response_status' => $status,
            'error' => $error,
        ])->save();
        $endpoint->forceFill([
            'consecutive_failures' => $failures,
            'last_response_status' => $status,
            'last_error' => $error,
            'active' => $failures < WebhookEndpoint::DISABLE_AFTER_FAILURES,
        ])->save();

        if (! $isFinalAttempt) {
            $this->release($this->backoff()[$this->attempts() - 1] ?? 600);
        }
    }
}
