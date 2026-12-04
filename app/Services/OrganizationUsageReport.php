<?php

namespace App\Services;

use App\Models\ApiTokenDailyUsage;
use App\Models\Client;
use App\Models\ClientPortalContact;
use App\Models\ClientTask;
use App\Models\ClientTaskAttachment;
use App\Models\MarketingAiRequest;
use App\Models\Monitor;
use App\Models\MonitorVisualSnapshot;
use App\Models\Organization;
use App\Models\User;
use App\Models\WebhookEndpoint;
use Carbon\CarbonImmutable;

/**
 * What the organization's plan allows and how much of it is used: seats, clients, monitors, campaigns,
 * data API requests, AI questions, webhooks, portal contacts and stored files.
 */
class OrganizationUsageReport
{
    public const WEBHOOK_LIMIT = 10;

    /**
     * @return array{organization: Organization|null, rows: list<array{label: string, used: int|float, limit: int|null, unit: string, note: string|null}>}
     */
    public function build(User $owner, CarbonImmutable $now): array
    {
        $organization = $owner->workspaceOrganization();
        $ownerId = $owner->workspaceOwnerId();
        $today = $now->setTimezone('Asia/Taipei')->toDateString();
        $monthStart = $now->setTimezone('Asia/Taipei')->startOfMonth()->toDateString();
        $apiLimit = Organization::apiDailyRequestLimitForOwner($ownerId);
        $aiLimit = Organization::aiMonthlyRequestLimitForOwner($ownerId);
        $clientIds = Client::query()->select('id');
        $storedBytes = (int) ClientTaskAttachment::query()
            ->whereIn('client_task_id', ClientTask::withTrashed()->whereIn('client_id', $clientIds)->select('id'))
            ->sum('size_bytes');

        $rows = [
            ['label' => '成員席次', 'used' => $organization?->occupiedSeats() ?? 1, 'limit' => $organization?->seat_limit, 'unit' => '位', 'note' => '含擁有者與待接受的邀請。'],
            ['label' => '客戶', 'used' => $organization?->clientUsageCount() ?? Client::query()->count(), 'limit' => $organization?->client_limit, 'unit' => '個', 'note' => null],
            ['label' => '監測項目', 'used' => $organization?->monitorUsageCount() ?? Monitor::query()->count(), 'limit' => $organization?->monitorLimit(), 'unit' => '個', 'note' => null],
            ['label' => '行銷活動', 'used' => $organization?->campaignUsageCount() ?? 0, 'limit' => $organization?->campaignLimit(), 'unit' => '個', 'note' => null],
            ['label' => '今日 API 請求', 'used' => ApiTokenDailyUsage::workspaceRequestsOn($ownerId, $today), 'limit' => $apiLimit > 0 ? $apiLimit : null, 'unit' => '次', 'note' => '本月合計 '.number_format((int) ApiTokenDailyUsage::query()->where('workspace_owner_user_id', $ownerId)->whereDate('used_on', '>=', $monthStart)->sum('request_count')).' 次。'],
            ['label' => '本月 AI 問答與分析', 'used' => MarketingAiRequest::monthlyCount($ownerId), 'limit' => $aiLimit > 0 ? $aiLimit : null, 'unit' => '次', 'note' => null],
            ['label' => 'Webhook', 'used' => WebhookEndpoint::query()->where('workspace_owner_user_id', $ownerId)->count(), 'limit' => self::WEBHOOK_LIMIT, 'unit' => '個', 'note' => null],
            ['label' => '客戶專區聯絡人', 'used' => ClientPortalContact::query()->whereIn('client_id', $clientIds)->whereNull('revoked_at')->count(), 'limit' => null, 'unit' => '位', 'note' => '每個客戶最多 50 位。'],
            ['label' => '任務附件儲存', 'used' => round($storedBytes / 1048576, 1), 'limit' => null, 'unit' => 'MB', 'note' => '視覺監測截圖另計 '.number_format(MonitorVisualSnapshot::query()->whereIn('monitor_id', Monitor::query()->select('id'))->whereNotNull('path')->count()).' 張。'],
        ];

        return ['organization' => $organization, 'rows' => $rows];
    }
}
