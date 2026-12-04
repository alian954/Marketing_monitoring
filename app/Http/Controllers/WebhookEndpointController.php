<?php

namespace App\Http\Controllers;

use App\Jobs\DeliverWebhook;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Services\OrganizationUsageReport;
use App\Services\Probe\ProbeException;
use App\Services\Probe\UrlSafetyPolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class WebhookEndpointController extends Controller
{
    private const MAX_ENDPOINTS = OrganizationUsageReport::WEBHOOK_LIMIT;

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $endpoints = WebhookEndpoint::query()
            ->where('workspace_owner_user_id', $user->workspaceOwnerId())
            ->orderBy('name')
            ->get();

        return response()
            ->view('webhooks.index', [
                'endpoints' => $endpoints,
                'deliveries' => WebhookDelivery::query()
                    ->whereIn('webhook_endpoint_id', $endpoints->modelKeys())
                    ->with('endpoint:id,name')
                    ->orderByDesc('id')
                    ->limit(50)
                    ->get(),
            ])
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, UrlSafetyPolicy $urlPolicy): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'url' => ['required', 'string', 'max:2048', 'url', 'starts_with:https://'],
            'events' => ['required', 'array', 'min:1'],
            'events.*' => ['string', Rule::in(array_keys(WebhookEndpoint::EVENTS))],
        ], [
            'name.required' => '請輸入名稱。',
            'name.max' => '名稱不得超過 80 個字。',
            'url.required' => '請輸入接收網址。',
            'url.url' => '網址格式無效。',
            'url.starts_with' => '接收網址必須使用 HTTPS。',
            'url.max' => '網址不得超過 2048 個字。',
            'events.required' => '請至少選擇一種事件。',
            'events.min' => '請至少選擇一種事件。',
            'events.*.in' => '所選事件無效。',
        ]);

        try {
            $url = $urlPolicy->normalizeUrl($validated['url']);
        } catch (ProbeException $exception) {
            return back()->withErrors(['url' => $exception->getMessage()])->withInput();
        }

        $ownerId = $user->workspaceOwnerId();

        if (WebhookEndpoint::query()->where('workspace_owner_user_id', $ownerId)->count() >= self::MAX_ENDPOINTS) {
            return back()->withErrors(['name' => '每個組織最多 '.self::MAX_ENDPOINTS.' 個 Webhook。'])->withInput();
        }

        $secret = 'whsec_'.Str::random(40);
        WebhookEndpoint::query()->create([
            'workspace_owner_user_id' => $ownerId,
            'name' => trim($validated['name']),
            'url' => $url,
            'secret' => $secret,
            'events' => array_values(array_unique($validated['events'])),
            'active' => true,
        ]);

        return redirect()
            ->route('webhooks.index')
            ->with('webhookSecret', $secret)
            ->with('status', '已建立 Webhook。請立即複製簽章金鑰，離開此頁後將無法再次查看。');
    }

    public function update(Request $request, WebhookEndpoint $webhook): RedirectResponse
    {
        $this->authorizeEndpoint($request, $webhook);

        $webhook->forceFill(['active' => $request->boolean('active'), 'consecutive_failures' => 0])->save();

        return redirect()->route('webhooks.index')->with('status', $webhook->active ? '已啟用 Webhook「'.$webhook->name.'」。' : '已停用 Webhook「'.$webhook->name.'」。');
    }

    public function test(Request $request, WebhookEndpoint $webhook): RedirectResponse
    {
        $this->authorizeEndpoint($request, $webhook);

        $uuid = (string) Str::uuid();
        $delivery = $webhook->deliveries()->create([
            'uuid' => $uuid,
            'event' => 'webhook.test',
            'payload' => ['id' => $uuid, 'event' => 'webhook.test', 'occurred_at' => now()->toIso8601String(), 'data' => ['message' => '這是一則測試事件。']],
            'status' => 'pending',
        ]);
        DeliverWebhook::dispatch($delivery->getKey());

        return redirect()->route('webhooks.index')->with('status', '已送出測試事件，結果會顯示在最近傳送紀錄。');
    }

    public function destroy(Request $request, WebhookEndpoint $webhook): RedirectResponse
    {
        $this->authorizeEndpoint($request, $webhook);

        $webhook->delete();

        return redirect()->route('webhooks.index')->with('status', '已刪除 Webhook「'.$webhook->name.'」。');
    }

    private function authorizeEndpoint(Request $request, WebhookEndpoint $webhook): void
    {
        $user = $request->user();
        abort_unless($user instanceof User && (int) $webhook->workspace_owner_user_id === $user->workspaceOwnerId(), 404);
    }
}
