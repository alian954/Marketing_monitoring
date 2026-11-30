<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\ClientAdCampaign;
use App\Models\Organization;
use App\Models\SocialEngagementTarget;
use App\Models\User;
use App\Services\ClientAdCampaignCoverage;
use App\Services\ClientAdCampaignDiscovery;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ClientAdCampaignController extends Controller
{
    /** @var array<string, string> */
    public const SOCIAL_PLATFORMS = ['facebook' => 'Facebook', 'instagram' => 'Instagram', 'threads' => 'Threads', 'dcard' => 'Dcard'];

    public function index(Client $client, ClientAdCampaignCoverage $coverage): Response
    {
        $report = $coverage->build($client);
        $today = CarbonImmutable::now('Asia/Taipei')->startOfDay();

        return response()
            ->view('clients.ad-campaigns', [
                'client' => $client,
                'rows' => $report['rows'],
                'groups' => $report['groups'],
                'scans' => $report['scans'],
                'bindableTargets' => $this->bindableTargets($client),
                'defaultEndsOn' => $today->addDays(90)->toDateString(),
            ])
            ->header('Cache-Control', 'private, no-store');
    }

    public function refresh(Client $client, ClientAdCampaignDiscovery $discovery): RedirectResponse
    {
        $result = $discovery->discover($client, CarbonImmutable::now());
        $redirect = redirect()->route('clients.ad-campaigns.index', $client);

        if ($result['scanned'] + $result['failed'] === 0) {
            return $redirect->withErrors(['refresh' => '此客戶尚未設定 Google Ads 或 Meta 廣告帳戶。']);
        }

        return $result['failed'] > 0
            ? $redirect->withErrors(['refresh' => '部分廣告帳戶無法盤點，請查看下方原因。'])
            : $redirect->with('status', '已更新廣告活動盤點。');
    }

    /**
     * Links the ad campaign to an existing campaign target that has no campaign on this platform yet.
     */
    public function bind(Request $request, Client $client, ClientAdCampaign $adCampaign): RedirectResponse
    {
        $validated = $request->validateWithBag('adCampaign'.$adCampaign->getKey(), [
            'target_id' => ['required', 'integer'],
        ], ['target_id.*' => '請選擇要綁定的活動。']);

        $target = $this->bindableTargets($client)
            ->first(static fn (SocialEngagementTarget $target): bool => (int) $target->getKey() === (int) $validated['target_id']
                && $target->{$adCampaign->targetColumn()} === null);

        if ($target === null) {
            throw ValidationException::withMessages(['target_id' => '所選活動不存在、未設定期間，或已綁定此平台的其他活動。'])
                ->errorBag('adCampaign'.$adCampaign->getKey())
                ->redirectTo(route('clients.ad-campaigns.index', $client));
        }

        $target->update([$adCampaign->targetColumn() => $adCampaign->campaign_id]);

        return redirect()
            ->route('clients.ad-campaigns.index', $client)
            ->with('status', '已綁定「'.$adCampaign->campaign_name.'」，下次排程同步後計入報表。');
    }

    /**
     * Creates a campaign target for the ad campaign, within the organization's campaign limit.
     */
    public function storeTarget(Request $request, Client $client, ClientAdCampaign $adCampaign): RedirectResponse
    {
        $errorBag = 'adCampaign'.$adCampaign->getKey();
        $validated = $request->validateWithBag($errorBag, [
            'tag' => ['required', 'string', 'max:100'],
            'social_platform' => ['required', 'string', Rule::in(array_keys(self::SOCIAL_PLATFORMS))],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
        ], [
            'tag.*' => '請輸入 100 字以內的活動名稱。',
            'social_platform.*' => '請選擇社群平台。',
            'starts_on.*' => '請選擇有效的活動開始日。',
            'ends_on.*' => '請選擇有效的活動結束日，且不可早於開始日。',
        ]);
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        DB::transaction(function () use ($user, $client, $adCampaign, $validated, $errorBag): void {
            $organization = Organization::query()
                ->where('owner_user_id', $user->workspaceOwnerId())
                ->lockForUpdate()
                ->first();
            $message = match (true) {
                $organization !== null && ! $organization->hasAvailableCampaign() => '此組織已達活動數上限，請聯絡平台管理員調整方案。',
                SocialEngagementTarget::withoutGlobalScopes()
                    ->where('client_id', $client->getKey())
                    ->where('tag', $validated['tag'])
                    ->where('social_platform', $validated['social_platform'])
                    ->exists() => '此客戶已有相同名稱與平台的活動，請改名或綁定既有活動。',
                default => null,
            };

            if ($message !== null) {
                throw ValidationException::withMessages(['tag' => $message])
                    ->errorBag($errorBag)
                    ->redirectTo(route('clients.ad-campaigns.index', $client));
            }

            SocialEngagementTarget::query()->create([
                'client_id' => $client->getKey(),
                'tag' => $validated['tag'],
                'social_platform' => $validated['social_platform'],
                'target_interactions' => 1,
                'starts_on' => $validated['starts_on'],
                'ends_on' => $validated['ends_on'],
                $adCampaign->targetColumn() => $adCampaign->campaign_id,
            ]);
        });

        return redirect()
            ->route('clients.ad-campaigns.index', $client)
            ->with('status', '已建立活動「'.$validated['tag'].'」，下次排程同步後計入報表。');
    }

    public function update(Request $request, Client $client, ClientAdCampaign $adCampaign): RedirectResponse
    {
        $request->validate(['ignored' => ['required', 'boolean']]);
        $ignored = $request->boolean('ignored');
        $adCampaign->forceFill([
            'ignored_at' => $ignored ? ($adCampaign->ignored_at ?? now()) : null,
            'ignored_by_user_id' => $ignored ? $request->user()?->getKey() : null,
        ])->save();

        return redirect()
            ->route('clients.ad-campaigns.index', $client)
            ->with('status', $ignored ? '已忽略此廣告活動，不再計入未納管花費。' : '已恢復提醒此廣告活動。');
    }

    /** @return Collection<int, SocialEngagementTarget> */
    private function bindableTargets(Client $client): Collection
    {
        return $client->socialEngagementTargets()
            ->whereNotNull('starts_on')
            ->whereDate('ends_on', '>=', CarbonImmutable::now('Asia/Taipei')->toDateString())
            ->orderBy('tag')
            ->get();
    }
}
