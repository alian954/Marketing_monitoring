<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use App\Models\PlatformAuditAction;
use App\Models\PlatformAuditEvent;
use App\Services\CsvFormulaSanitizer;
use App\Services\PlatformAuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PlatformAuditEventController extends Controller
{
    public function __construct(private readonly PlatformAuditLogger $auditLogger) {}

    public function index(Request $request): View
    {
        $filters = $this->validatedFilters($request);
        $events = $this->filteredQuery($filters)
            ->with(['actor:id,name,email', 'workspace.organization:id,name'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(50)
            ->withQueryString();

        return view('platform.audit-events.index', [
            'events' => $events,
            'memberNames' => PlatformAuditEvent::memberNamesFor($events->getCollection()),
            'actions' => PlatformAuditAction::cases(),
            'organizations' => Organization::query()->orderBy('name')->get(['id', 'name']),
            'filters' => [
                'action' => $filters['action'] ?? '',
                'organization_id' => (string) ($filters['organization_id'] ?? ''),
                'date_from' => $filters['date_from'] ?? '',
                'date_to' => $filters['date_to'] ?? '',
            ],
            'retentionDays' => config('platform.audit_retention_days'),
        ]);
    }

    /**
     * Downloads the filtered audit events as CSV, and records the export itself as an audit event.
     */
    public function export(Request $request): StreamedResponse
    {
        $filters = $this->validatedFilters($request);
        $query = $this->filteredQuery($filters);

        $this->auditLogger->record(PlatformAuditAction::AuditEventsExported, null, [
            ...collect($filters)
                ->only(['action', 'organization_id', 'date_from', 'date_to'])
                ->filter(static fn (mixed $value): bool => $value !== null && $value !== '')
                ->map(static fn (mixed $value, string $key): mixed => $key === 'organization_id' ? (int) $value : $value)
                ->all(),
            'event_count' => (clone $query)->count(),
        ]);

        return response()->streamDownload(function () use ($query): void {
            $stream = fopen('php://output', 'w');
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, ['時間（台灣）', '操作', '操作代碼', '組織', '操作者', '操作者 Email', '對象', '內容', '來源 IP'], ',', '"', '');

            $query
                ->with(['actor:id,name,email', 'workspace.organization:id,name'])
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->chunk(500, static function (Collection $events) use ($stream): void {
                    $memberNames = PlatformAuditEvent::memberNamesFor($events);

                    foreach ($events as $event) {
                        fputcsv($stream, array_map(static fn (string $value): string => CsvFormulaSanitizer::escape($value), [
                            $event->created_at->timezone('Asia/Taipei')->format('Y-m-d H:i:s'),
                            $event->actionLabel(),
                            $event->action instanceof PlatformAuditAction ? $event->action->value : (string) $event->action,
                            $event->workspace?->organization?->name ?? '平台',
                            $event->actor?->name ?? '系統或已刪除帳號',
                            $event->actor?->email ?? '',
                            $event->subject_type !== null ? $event->subject_type.'#'.$event->subject_id : '',
                            implode('；', $event->detailLines($memberNames)),
                            (string) $event->ip_address,
                        ]), ',', '"', '');
                    }
                });

            fclose($stream);
        }, 'audit-events-'.now('Asia/Taipei')->format('Ymd-His').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * @return array{action?: string|null, organization_id?: int|string|null, date_from?: string|null, date_to?: string|null}
     */
    private function validatedFilters(Request $request): array
    {
        return $request->validate([
            'action' => ['nullable', Rule::enum(PlatformAuditAction::class)],
            'organization_id' => ['nullable', 'integer', 'exists:organizations,id'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
        ], [
            'action.enum' => '請選擇有效的操作類型。',
            'organization_id.exists' => '找不到指定的組織。',
            'date_from.date_format' => '開始日期格式無效。',
            'date_to.date_format' => '結束日期格式無效。',
            'date_to.after_or_equal' => '結束日期不可早於開始日期。',
        ]);
    }

    /**
     * @param  array{action?: string|null, organization_id?: int|string|null, date_from?: string|null, date_to?: string|null}  $filters
     * @return Builder<PlatformAuditEvent>
     */
    private function filteredQuery(array $filters): Builder
    {
        return PlatformAuditEvent::query()
            ->when($filters['action'] ?? null, static fn (Builder $query, string $action): Builder => $query->where('action', $action))
            ->when($filters['organization_id'] ?? null, static fn (Builder $query, int|string $organizationId): Builder => $query
                ->whereHas('workspace', static fn (Builder $workspaceQuery): Builder => $workspaceQuery->where('organization_id', $organizationId)))
            ->when($filters['date_from'] ?? null, static fn (Builder $query, string $dateFrom): Builder => $query
                ->where('created_at', '>=', CarbonImmutable::parse($dateFrom, 'Asia/Taipei')->startOfDay()->utc()))
            ->when($filters['date_to'] ?? null, static fn (Builder $query, string $dateTo): Builder => $query
                ->where('created_at', '<', CarbonImmutable::parse($dateTo, 'Asia/Taipei')->addDay()->startOfDay()->utc()));
    }
}
