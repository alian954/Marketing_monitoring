<?php

namespace App\Services;

use App\Models\Client;
use App\Models\ClientAdCampaignScan;
use App\Models\GoogleAdsConnection;
use App\Models\GoogleAnalyticsConnection;
use App\Models\GoogleSearchConsoleConnection;
use App\Models\LineMessagingChannel;
use App\Models\MetaMarketingConnection;
use App\Models\Monitor;
use App\Models\MonitorWebVital;
use App\Models\NotificationOutbox;
use App\Models\User;
use App\Models\WebhookEndpoint;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Summarizes whether the services the workspace depends on are working: platform connections and their
 * scheduled syncs, ad account reads, notification channels, webhooks and the PageSpeed Insights API.
 */
class IntegrationStatusReport
{
    public const STATUS_OK = 'ok';

    public const STATUS_WARNING = 'warning';

    public const STATUS_ERROR = 'error';

    public const STATUS_NOT_CONNECTED = 'not_connected';

    /** @var array<string, string> */
    public const STATUS_LABELS = [
        self::STATUS_OK => '正常',
        self::STATUS_WARNING => '需注意',
        self::STATUS_ERROR => '異常',
        self::STATUS_NOT_CONNECTED => '未串接',
    ];

    /**
     * @return list<array{key: string, label: string, status: string, message: string, checked_at: CarbonImmutable|null, url: string|null}>
     */
    public function build(User $user, CarbonImmutable $now): array
    {
        $isOwner = $user->isWorkspaceOwner();

        return [
            $this->syncedConnection('ga4', 'Google Analytics 4', GoogleAnalyticsConnection::query()->first(), $now, $isOwner ? route('integrations.google-analytics.edit') : null),
            $this->syncedConnection('meta', 'Meta Ads', MetaMarketingConnection::query()->first(), $now, $isOwner ? route('integrations.meta-marketing.edit') : null),
            $this->syncedConnection('google_ads', 'Google Ads', GoogleAdsConnection::query()->first(), $now, $isOwner ? route('integrations.google-ads.edit') : null),
            $this->simpleConnection('search_console', 'Google Search Console', GoogleSearchConsoleConnection::query()->first(), $isOwner ? route('integrations.google-search-console.edit') : null),
            $this->lineChannel(LineMessagingChannel::query()->first(), $isOwner ? route('integrations.line.edit') : null),
            $this->adAccountReads(),
            $this->notifications($now),
            $this->webhooks($user, $isOwner),
            $this->pageSpeed($now),
        ];
    }

    /**
     * @return array{key: string, label: string, status: string, message: string, checked_at: CarbonImmutable|null, url: string|null}
     */
    private function syncedConnection(string $key, string $label, ?Model $connection, CarbonImmutable $now, ?string $url): array
    {
        if ($connection === null) {
            return $this->row($key, $label, self::STATUS_NOT_CONNECTED, '尚未串接，相關報表與警示不會更新。', null, $url);
        }

        $finishedAt = $connection->scheduled_sync_finished_at;
        $tokenExpiresAt = $connection->getAttribute('token_expires_at');

        if ($tokenExpiresAt instanceof CarbonImmutable && $tokenExpiresAt->lessThanOrEqualTo($now)) {
            return $this->row($key, $label, self::STATUS_ERROR, '授權已於 '.$tokenExpiresAt->timezone('Asia/Taipei')->format('Y/n/j').' 到期，請重新連結。', $finishedAt, $url);
        }

        $status = match ($connection->scheduled_sync_status) {
            'failed' => self::STATUS_ERROR,
            'partial' => self::STATUS_WARNING,
            null => self::STATUS_WARNING,
            default => self::STATUS_OK,
        };
        $message = match ($connection->scheduled_sync_status) {
            'failed' => '最近一次排程同步失敗'.($connection->scheduled_sync_error ? '：'.$connection->scheduled_sync_error : '。'),
            'partial' => '最近一次排程同步有 '.(int) $connection->scheduled_sync_failed_count.' 個活動失敗'.($connection->scheduled_sync_error ? '：'.$connection->scheduled_sync_error : '。'),
            'running' => '排程同步進行中。',
            null => '已串接，尚未執行排程同步。',
            default => '最近一次排程同步成功，更新 '.(int) $connection->scheduled_sync_synced_count.' 個活動。',
        };

        if ($status === self::STATUS_OK && ($finishedAt === null || $finishedAt->lessThan($now->subHours(36)))) {
            $status = self::STATUS_WARNING;
            $message = '超過 36 小時沒有完成排程同步，資料可能過期。';
        }

        if ($status === self::STATUS_OK && $tokenExpiresAt instanceof CarbonImmutable && $tokenExpiresAt->lessThan($now->addDays(7))) {
            $status = self::STATUS_WARNING;
            $message .= ' 授權將於 '.$tokenExpiresAt->timezone('Asia/Taipei')->format('Y/n/j').' 到期，請盡快重新連結。';
        }

        return $this->row($key, $label, $status, $message, $finishedAt, $url);
    }

    /**
     * @return array{key: string, label: string, status: string, message: string, checked_at: CarbonImmutable|null, url: string|null}
     */
    private function simpleConnection(string $key, string $label, ?Model $connection, ?string $url): array
    {
        return $connection === null
            ? $this->row($key, $label, self::STATUS_NOT_CONNECTED, '尚未串接。', null, $url)
            : $this->row($key, $label, self::STATUS_OK, '已串接。', null, $url);
    }

    /**
     * @return array{key: string, label: string, status: string, message: string, checked_at: CarbonImmutable|null, url: string|null}
     */
    private function lineChannel(?LineMessagingChannel $channel, ?string $url): array
    {
        if ($channel === null) {
            return $this->row('line', 'LINE 通知', self::STATUS_NOT_CONNECTED, '尚未設定 LINE 官方帳號。', null, $url);
        }

        return $this->row('line', 'LINE 通知', self::STATUS_OK, '已設定 '.($channel->bot_display_name ?? 'LINE 官方帳號').'。', $channel->last_webhook_received_at, $url);
    }

    /**
     * @return array{key: string, label: string, status: string, message: string, checked_at: CarbonImmutable|null, url: string|null}
     */
    private function adAccountReads(): array
    {
        $scans = ClientAdCampaignScan::query()
            ->whereIn('client_id', Client::query()->select('id'))
            ->get();

        if ($scans->isEmpty()) {
            return $this->row('ad_accounts', '廣告帳戶讀取', self::STATUS_NOT_CONNECTED, '尚未盤點任何客戶的廣告帳戶。', null, null);
        }

        $failed = $scans->whereNotNull('last_error');
        $lastSucceededAt = $scans->max('last_succeeded_at');

        return $failed->isEmpty()
            ? $this->row('ad_accounts', '廣告帳戶讀取', self::STATUS_OK, '所有客戶的廣告帳戶都能讀取。', $lastSucceededAt, null)
            : $this->row('ad_accounts', '廣告帳戶讀取', self::STATUS_WARNING, $failed->count().' 個客戶平台讀取失敗，例如：'.mb_substr((string) $failed->first()->last_error, 0, 120), $lastSucceededAt, null);
    }

    /**
     * @return array{key: string, label: string, status: string, message: string, checked_at: CarbonImmutable|null, url: string|null}
     */
    private function notifications(CarbonImmutable $now): array
    {
        $recent = NotificationOutbox::query()->where('created_at', '>=', $now->subDay());
        $failedCount = (clone $recent)->where('status', 'failed')->count();
        $totalCount = $recent->count();

        return match (true) {
            $totalCount === 0 => $this->row('notifications', '通知寄送', self::STATUS_OK, '近 24 小時沒有通知需要寄送。', null, route('notifications.index')),
            $failedCount === 0 => $this->row('notifications', '通知寄送', self::STATUS_OK, '近 24 小時 '.$totalCount.' 則通知都已處理。', null, route('notifications.index')),
            default => $this->row('notifications', '通知寄送', $failedCount === $totalCount ? self::STATUS_ERROR : self::STATUS_WARNING, '近 24 小時有 '.$failedCount.'／'.$totalCount.' 則通知寄送失敗。', null, route('notifications.index')),
        };
    }

    /**
     * @return array{key: string, label: string, status: string, message: string, checked_at: CarbonImmutable|null, url: string|null}
     */
    private function webhooks(User $user, bool $isOwner): array
    {
        $endpoints = WebhookEndpoint::query()->where('workspace_owner_user_id', $user->workspaceOwnerId())->get();
        $url = $isOwner ? route('webhooks.index') : null;

        if ($endpoints->isEmpty()) {
            return $this->row('webhooks', 'Webhook', self::STATUS_NOT_CONNECTED, '尚未設定 Webhook。', null, $url);
        }

        $disabled = $endpoints->where('active', false)->count();
        $failing = $endpoints->where('active', true)->where('consecutive_failures', '>', 0)->count();

        return match (true) {
            $disabled > 0 => $this->row('webhooks', 'Webhook', self::STATUS_ERROR, $disabled.' 個 Webhook 已停用（可能因連續失敗）。', $endpoints->max('last_delivered_at'), $url),
            $failing > 0 => $this->row('webhooks', 'Webhook', self::STATUS_WARNING, $failing.' 個 Webhook 最近傳送失敗。', $endpoints->max('last_delivered_at'), $url),
            default => $this->row('webhooks', 'Webhook', self::STATUS_OK, $endpoints->count().' 個 Webhook 正常。', $endpoints->max('last_delivered_at'), $url),
        };
    }

    /**
     * @return array{key: string, label: string, status: string, message: string, checked_at: CarbonImmutable|null, url: string|null}
     */
    private function pageSpeed(CarbonImmutable $now): array
    {
        $recent = MonitorWebVital::query()
            ->whereIn('monitor_id', Monitor::query()->select('id'))
            ->where('measured_at', '>=', $now->subDays(8));
        $total = (clone $recent)->count();
        $failed = (clone $recent)->whereNotNull('error')->count();

        return match (true) {
            $total === 0 => $this->row('pagespeed', 'PageSpeed Insights', self::STATUS_NOT_CONNECTED, '近 8 天沒有網站速度檢測。', null, null),
            $failed === 0 => $this->row('pagespeed', 'PageSpeed Insights', self::STATUS_OK, '近 8 天 '.$total.' 次檢測都成功。', $recent->max('measured_at') === null ? null : CarbonImmutable::parse($recent->max('measured_at')), null),
            default => $this->row('pagespeed', 'PageSpeed Insights', self::STATUS_WARNING, '近 8 天有 '.$failed.'／'.$total.' 次檢測失敗。', null, null),
        };
    }

    /**
     * @return array{key: string, label: string, status: string, message: string, checked_at: CarbonImmutable|null, url: string|null}
     */
    private function row(string $key, string $label, string $status, string $message, mixed $checkedAt, ?string $url): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'status' => $status,
            'message' => $message,
            'checked_at' => $checkedAt === null ? null : CarbonImmutable::parse($checkedAt),
            'url' => $url,
        ];
    }
}
