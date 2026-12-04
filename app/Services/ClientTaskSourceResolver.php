<?php

namespace App\Services;

use App\Models\Client;
use App\Models\ClientAdDeliveryIssue;
use App\Models\ClientMarketingInsight;
use App\Models\ClientTask;
use App\Models\Incident;
use App\Models\MarketingAlertEvent;
use Illuminate\Database\Eloquent\Builder;

/**
 * Turns an incident, marketing alert, ad delivery issue or AI recommendation into the
 * prefilled content of a task. Every lookup goes through the given client, so a source
 * that belongs to another client or workspace resolves to null.
 */
class ClientTaskSourceResolver
{
    /**
     * @return array{title: string, description: string, priority: string, source_reference: string}|null
     */
    public function resolve(Client $client, string $sourceType, int $sourceId, ?int $recommendationIndex = null): ?array
    {
        return match ($sourceType) {
            ClientTask::SOURCE_INCIDENT => $this->fromIncident($client, $sourceId),
            ClientTask::SOURCE_MARKETING_ALERT_EVENT => $this->fromMarketingAlertEvent($client, $sourceId),
            ClientTask::SOURCE_AD_DELIVERY_ISSUE => $this->fromAdDeliveryIssue($client, $sourceId),
            ClientTask::SOURCE_MARKETING_INSIGHT => $this->fromMarketingInsight($client, $sourceId, $recommendationIndex),
            default => null,
        };
    }

    /**
     * The page where the task's source can be reviewed, or null when it no longer exists.
     */
    public function sourceUrl(ClientTask $task): ?string
    {
        $client = $task->client;

        if ($task->source_type === null || $task->source_id === null || $client === null) {
            return null;
        }

        return match ($task->source_type) {
            ClientTask::SOURCE_INCIDENT => ($monitorId = $this->incidentQuery($client)->whereKey($task->source_id)->value('monitor_id')) !== null
                ? route('monitors.show', $monitorId)
                : null,
            ClientTask::SOURCE_MARKETING_ALERT_EVENT, ClientTask::SOURCE_AD_DELIVERY_ISSUE => route('clients.marketing-alerts.index', $client),
            ClientTask::SOURCE_MARKETING_INSIGHT => route('clients.cross-platform', $client),
            default => null,
        };
    }

    /**
     * @return Builder<Incident>
     */
    private function incidentQuery(Client $client): Builder
    {
        return Incident::query()->whereIn('monitor_id', $client->monitors()->select('id'));
    }

    /**
     * @return array{title: string, description: string, priority: string, source_reference: string}|null
     */
    private function fromIncident(Client $client, int $incidentId): ?array
    {
        $incident = $this->incidentQuery($client)->with('monitor:id,name,url')->find($incidentId);

        if (! $incident instanceof Incident || $incident->monitor === null) {
            return null;
        }

        $monitorName = $incident->monitor->name ?: $incident->monitor->url;
        $lines = [
            '監測項目：'.$monitorName,
            '網址：'.$incident->monitor->url,
            '事件類型：'.$incident->ruleLabel(),
        ];

        if ($incident->opened_at !== null) {
            $lines[] = '發生時間：'.$incident->opened_at->timezone('Asia/Taipei')->format('Y/n/j H:i');
        }

        if (is_string($incident->note) && trim($incident->note) !== '') {
            $lines[] = '事件備註：'.trim($incident->note);
        }

        return [
            'title' => mb_substr('處理網站異常：'.$monitorName.'－'.$incident->ruleLabel(), 0, 160),
            'description' => implode("\n", $lines),
            'priority' => $incident->severity === 'critical' ? ClientTask::PRIORITY_URGENT : ClientTask::PRIORITY_HIGH,
            'source_reference' => '',
        ];
    }

    /**
     * @return array{title: string, description: string, priority: string, source_reference: string}|null
     */
    private function fromMarketingAlertEvent(Client $client, int $eventId): ?array
    {
        $event = $client->marketingAlertEvents()->with('target:id,tag')->find($eventId);

        if (! $event instanceof MarketingAlertEvent) {
            return null;
        }

        $lines = [
            '警示內容：'.$event->message,
            '資料日期：'.$event->observed_on->format('Y/n/j'),
        ];

        if ($event->target !== null) {
            $lines[] = '行銷活動：'.$event->target->tag;
        }

        return [
            'title' => mb_substr('檢查行銷警示：'.$event->message, 0, 160),
            'description' => implode("\n", $lines),
            'priority' => ClientTask::PRIORITY_HIGH,
            'source_reference' => '',
        ];
    }

    /**
     * @return array{title: string, description: string, priority: string, source_reference: string}|null
     */
    private function fromAdDeliveryIssue(Client $client, int $issueId): ?array
    {
        $issue = $client->adDeliveryIssues()->with('target:id,tag')->find($issueId);

        if (! $issue instanceof ClientAdDeliveryIssue) {
            return null;
        }

        $lines = [
            '投放問題：'.$issue->message,
            '平台：'.$issue->source,
            '首次偵測：'.$issue->first_detected_at->timezone('Asia/Taipei')->format('Y/n/j H:i'),
        ];

        if ($issue->target !== null) {
            $lines[] = '行銷活動：'.$issue->target->tag;
        }

        return [
            'title' => mb_substr('排除廣告投放問題：'.$issue->message, 0, 160),
            'description' => implode("\n", $lines),
            'priority' => ClientTask::PRIORITY_URGENT,
            'source_reference' => '',
        ];
    }

    /**
     * @return array{title: string, description: string, priority: string, source_reference: string}|null
     */
    private function fromMarketingInsight(Client $client, int $insightId, ?int $recommendationIndex): ?array
    {
        $insight = $client->marketingInsights()->find($insightId);

        if (! $insight instanceof ClientMarketingInsight || ! $insight->isCompleted() || $recommendationIndex === null) {
            return null;
        }

        $recommendation = $insight->sections()['recommendations'][$recommendationIndex] ?? null;

        if (! is_string($recommendation)) {
            return null;
        }

        return [
            'title' => mb_substr($recommendation, 0, 160),
            'description' => implode("\n", [
                'AI 改善建議：'.$recommendation,
                '分析期間：'.$insight->from_on?->format('Y/n/j').'－'.$insight->to_on?->format('Y/n/j'),
                '此建議由 AI 依平台數據產生，執行前請先確認數據與判斷是否正確。',
            ]),
            'priority' => ClientTask::PRIORITY_MEDIUM,
            'source_reference' => 'recommendation:'.$recommendationIndex,
        ];
    }
}
