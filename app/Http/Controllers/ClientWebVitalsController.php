<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Monitor;
use App\Models\MonitorWebVital;
use Illuminate\Http\Response;

class ClientWebVitalsController extends Controller
{
    private const HISTORY_PER_MONITOR = 8;

    public function __invoke(Client $client): Response
    {
        $monitors = $client->monitors()->orderBy('name')->get(['id', 'name', 'url', 'enabled']);
        $history = MonitorWebVital::query()
            ->whereIn('monitor_id', $monitors->modelKeys())
            ->where('measured_at', '>=', now()->subDays(120))
            ->orderByDesc('measured_at')
            ->get()
            ->groupBy('monitor_id')
            ->map(static fn ($rows) => $rows->take(self::HISTORY_PER_MONITOR)->values());

        return response()
            ->view('clients.web-vitals', [
                'client' => $client,
                'rows' => $monitors->map(static fn (Monitor $monitor): array => [
                    'monitor' => $monitor,
                    'latest' => $history->get($monitor->id)?->first(static fn (MonitorWebVital $vital): bool => $vital->error === null),
                    'history' => $history->get($monitor->id, collect()),
                ]),
                'hasApiKey' => filled(config('services.pagespeed.api_key')),
            ])
            ->header('Cache-Control', 'private, no-store');
    }
}
