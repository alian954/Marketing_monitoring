<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\ClientAdChangeLog;
use App\Models\MarketingAlertRule;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class ClientAdChangeLogController extends Controller
{
    private const LIST_LIMIT = 200;

    public function index(Request $request, Client $client): Response
    {
        $filters = $request->validate([
            'source' => ['nullable', 'string', Rule::in(array_keys(ClientAdChangeLog::SOURCES))],
            'type' => ['nullable', 'string', Rule::in(array_keys(ClientAdChangeLog::TYPES))],
        ]);
        $query = $client->adChangeLogs()
            ->when($filters['source'] ?? null, static fn ($query, string $source) => $query->where('source', $source))
            ->when($filters['type'] ?? null, static fn ($query, string $type) => $query->where('change_type', $type));

        return response()
            ->view('clients.ad-changes', [
                'client' => $client,
                'changes' => (clone $query)->with(['target:id,tag', 'notedBy:id,name'])
                    ->orderByDesc('detected_at')
                    ->orderByDesc('id')
                    ->limit(self::LIST_LIMIT)
                    ->get(),
                'totalCount' => $query->count(),
                'filters' => $filters,
                'isTracking' => $client->marketingAlertRules()
                    ->where('metric', MarketingAlertRule::METRIC_DELIVERY_ISSUE)
                    ->whereNull('paused_at')
                    ->exists(),
                'lastObservedAt' => $client->adCampaignStates()->max('observed_at'),
            ])
            ->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, Client $client, ClientAdChangeLog $adChangeLog): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $validated = $request->validateWithBag('adChangeNote', [
            'note' => ['nullable', 'string', 'max:500'],
        ], [
            'note.max' => '說明不得超過 500 個字。',
        ]);
        $note = trim((string) ($validated['note'] ?? ''));

        $adChangeLog->update([
            'note' => $note === '' ? null : $note,
            'noted_by_user_id' => $note === '' ? null : $user->getKey(),
        ]);

        return redirect()
            ->route('clients.ad-changes.index', $client)
            ->with('status', '已更新異動說明。');
    }
}
