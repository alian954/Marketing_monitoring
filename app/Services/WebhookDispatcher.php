<?php

namespace App\Services;

use App\Jobs\DeliverWebhook;
use App\Models\WebhookEndpoint;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Queues an event for every active webhook endpoint of a workspace that subscribed to it. Failures never
 * interrupt the action that raised the event.
 */
class WebhookDispatcher
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function dispatch(?int $workspaceOwnerUserId, string $event, array $data): void
    {
        if ($workspaceOwnerUserId === null || ! array_key_exists($event, WebhookEndpoint::EVENTS)) {
            return;
        }

        try {
            $endpoints = WebhookEndpoint::query()
                ->where('workspace_owner_user_id', $workspaceOwnerUserId)
                ->where('active', true)
                ->get()
                ->filter(static fn (WebhookEndpoint $endpoint): bool => $endpoint->subscribesTo($event));

            foreach ($endpoints as $endpoint) {
                $uuid = (string) Str::uuid();
                $delivery = $endpoint->deliveries()->create([
                    'uuid' => $uuid,
                    'event' => $event,
                    'payload' => [
                        'id' => $uuid,
                        'event' => $event,
                        'occurred_at' => now()->toIso8601String(),
                        'data' => $data,
                    ],
                    'status' => 'pending',
                ]);

                DeliverWebhook::dispatch($delivery->getKey())->afterCommit();
            }
        } catch (Throwable $exception) {
            Log::warning('Webhook event could not be queued.', ['event' => $event, 'exception' => $exception::class]);
        }
    }
}
