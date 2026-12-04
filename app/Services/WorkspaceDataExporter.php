<?php

namespace App\Services;

use App\Models\Client;
use App\Models\ClientAdChangeLog;
use App\Models\ClientApproval;
use App\Models\ClientApprovalEvent;
use App\Models\ClientApprovalVersion;
use App\Models\ClientContract;
use App\Models\ClientLead;
use App\Models\ClientMarketingAnnotation;
use App\Models\ClientMonthlyBudget;
use App\Models\ClientMonthlyCost;
use App\Models\ClientPortalContact;
use App\Models\ClientStoreOrder;
use App\Models\ClientTask;
use App\Models\ClientTaskActivity;
use App\Models\Incident;
use App\Models\MarketingAlertEvent;
use App\Models\MarketingAlertRule;
use App\Models\Monitor;
use Closure;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;
use ZipArchive;

/**
 * Packs the workspace's own business data into a ZIP of UTF-8 CSV files, so an agency can keep an offline
 * backup or move its data elsewhere. Secrets such as API tokens, OAuth tokens and webhook keys are never
 * included.
 */
class WorkspaceDataExporter
{
    private const MAX_ROWS_PER_FILE = 100000;

    /**
     * @return array{path: string, files: array<string, int>}
     */
    public function export(): array
    {
        $clientIds = Client::query()->select('id');
        $taskIds = ClientTask::withTrashed()->whereIn('client_id', $clientIds)->select('id');
        $approvalIds = ClientApproval::withTrashed()->whereIn('client_id', $clientIds)->select('id');
        $datasets = [
            'clients.csv' => [Client::query(), ['id', 'name', 'reporting_currency_code', 'portal_brand_name', 'created_at']],
            'monitors.csv' => [Monitor::query(), ['id', 'client_id', 'name', 'url', 'enabled', 'interval_seconds', 'created_at']],
            'incidents.csv' => [Incident::query()->whereIn('monitor_id', Monitor::query()->select('id'))->where('created_at', '>=', now()->subYear()), ['id', 'monitor_id', 'rule_key', 'severity', 'state', 'classification', 'note', 'opened_at', 'resolved_at']],
            'tasks.csv' => [ClientTask::withTrashed()->whereIn('client_id', $clientIds), ['id', 'client_id', 'title', 'description', 'status', 'priority', 'due_on', 'assignee_user_id', 'source_type', 'source_id', 'time_spent_minutes', 'client_visible', 'completed_at', 'created_at', 'deleted_at']],
            'task_activities.csv' => [ClientTaskActivity::query()->whereIn('client_task_id', $taskIds), ['id', 'client_task_id', 'user_id', 'client_portal_contact_id', 'type', 'from_value', 'to_value', 'body', 'created_at']],
            'approvals.csv' => [ClientApproval::withTrashed()->whereIn('client_id', $clientIds), ['id', 'client_id', 'title', 'type', 'status', 'current_version', 'due_on', 'decided_at', 'created_at', 'deleted_at']],
            'approval_versions.csv' => [ClientApprovalVersion::query()->whereIn('client_approval_id', $approvalIds), ['id', 'client_approval_id', 'version', 'description', 'asset_url', 'created_at']],
            'approval_events.csv' => [ClientApprovalEvent::query()->whereIn('client_approval_id', $approvalIds), ['id', 'client_approval_id', 'version', 'action', 'user_id', 'client_portal_contact_id', 'body', 'created_at']],
            'contracts.csv' => [ClientContract::withTrashed()->whereIn('client_id', $clientIds), ['id', 'client_id', 'title', 'starts_on', 'ends_on', 'auto_renews', 'currency_code', 'monthly_fee', 'ad_management_fee_percent', 'monthly_service_hours', 'monthly_report_count', 'service_scope', 'notes', 'deleted_at']],
            'monthly_costs.csv' => [ClientMonthlyCost::query()->whereIn('client_id', $clientIds), ['id', 'client_id', 'month', 'category', 'currency_code', 'amount', 'note']],
            'monthly_budgets.csv' => [ClientMonthlyBudget::query()->whereIn('client_id', $clientIds), ['id', 'client_id', 'month', 'currency_code', 'total_budget', 'google_ads_budget', 'meta_marketing_budget', 'note']],
            'marketing_annotations.csv' => [ClientMarketingAnnotation::query()->whereIn('client_id', $clientIds), ['id', 'client_id', 'occurred_on', 'category', 'title', 'note']],
            'ad_change_logs.csv' => [ClientAdChangeLog::query()->whereIn('client_id', $clientIds), ['id', 'client_id', 'source', 'subject_name', 'change_type', 'from_value', 'to_value', 'change_percent', 'note', 'detected_at']],
            'marketing_alert_events.csv' => [MarketingAlertEvent::query()->whereIn('marketing_alert_rule_id', MarketingAlertRule::query()->whereIn('client_id', $clientIds)->select('id')), ['id', 'marketing_alert_rule_id', 'observed_on', 'observed_value', 'currency_code', 'message', 'created_at']],
            'leads.csv' => [ClientLead::query()->whereIn('client_id', $clientIds), ['id', 'client_id', 'lead_reference', 'created_on', 'platform', 'campaign_name', 'stage', 'deal_value', 'won_on', 'currency_code']],
            'store_orders.csv' => [ClientStoreOrder::query()->whereIn('client_id', $clientIds), ['id', 'client_id', 'order_reference', 'ordered_on', 'currency_code', 'revenue', 'orders_count', 'new_customer_orders', 'source_label']],
            'portal_contacts.csv' => [ClientPortalContact::query()->whereIn('client_id', $clientIds), ['id', 'client_id', 'name', 'email', 'last_login_at', 'revoked_at']],
        ];
        $path = tempnam(sys_get_temp_dir(), 'workspace-export-');
        $zip = new ZipArchive;

        if ($path === false || $zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('無法建立匯出檔。');
        }

        $counts = [];

        foreach ($datasets as $filename => [$query, $columns]) {
            $counts[$filename] = $this->addCsv($zip, $filename, $query, $columns);
        }

        $zip->addFromString('README.txt', implode("\n", [
            '工作區資料匯出',
            '匯出時間：'.now('Asia/Taipei')->format('Y/n/j H:i'),
            '每個 CSV 為 UTF-8（含 BOM），時間欄位為 UTC。',
            '不包含 API 金鑰、平台授權權杖、Webhook 簽章金鑰、密碼與附件檔案本身。',
            '',
            ...array_map(static fn (string $file, int $rows): string => $file.'：'.$rows.' 筆', array_keys($counts), $counts),
        ]));
        $zip->close();

        return ['path' => $path, 'files' => $counts];
    }

    /**
     * @param  Builder<Model>  $query
     * @param  list<string>  $columns
     */
    private function addCsv(ZipArchive $zip, string $filename, Builder $query, array $columns): int
    {
        $stream = fopen('php://temp', 'w+');
        fwrite($stream, "\xEF\xBB\xBF");
        fputcsv($stream, $columns, escape: '');
        $rows = 0;
        $format = Closure::fromCallable([$this, 'formatValue']);

        $query->orderBy($query->getModel()->getQualifiedKeyName())
            ->limit(self::MAX_ROWS_PER_FILE)
            ->get()
            ->each(function (Model $model) use ($stream, $columns, $format, &$rows): void {
                fputcsv($stream, array_map(static fn (string $column): string => $format($model->getAttribute($column)), $columns), escape: '');
                $rows++;
            });

        rewind($stream);
        $zip->addFromString($filename, (string) stream_get_contents($stream));
        fclose($stream);

        return $rows;
    }

    private function formatValue(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            is_bool($value) => $value ? '1' : '0',
            $value instanceof DateTimeInterface => $value->format('Y-m-d H:i:s'),
            is_array($value) => (string) json_encode($value, JSON_UNESCAPED_UNICODE),
            default => CsvFormulaSanitizer::escape((string) $value),
        };
    }
}
