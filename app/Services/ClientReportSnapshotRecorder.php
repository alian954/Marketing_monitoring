<?php

namespace App\Services;

use App\Models\ClientReportShare;
use App\Models\ClientReportSnapshot;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Traits\Localizable;

class ClientReportSnapshotRecorder
{
    use Localizable;

    public function __construct(
        private SharedClientReportDataBuilder $reportDataBuilder,
        private SharedClientReportCsv $csv,
    ) {}

    /**
     * Freeze the share's current report data as an immutable CSV snapshot.
     */
    public function record(ClientReportShare $share, ?User $createdBy): ClientReportSnapshot
    {
        $reportData = $this->reportDataBuilder->buildForShare($share);
        // The archived CSV is what the client downloads later, so it is written in the share's language.
        $csvContent = $this->withLocale(AppLocale::normalize($share->locale), fn (): string => $this->csv->build(
            $reportData['client'],
            $reportData['campaignRows'],
            $reportData['reportingCurrencyGroups'],
            $reportData['reportSections'],
            $reportData['reportPeriod'] === null
                ? null
                : SharedClientReportCsv::periodLabel($reportData['reportPeriod']['from'], $reportData['reportPeriod']['to']),
            $reportData['comparisonPeriod']['label'] ?? null,
            $reportData['keywordRankings'],
        ));

        return DB::transaction(fn (): ClientReportSnapshot => $share->snapshots()->create([
            'created_by_user_id' => $createdBy?->getKey(),
            'report_sections' => $reportData['reportSections'],
            'report_starts_on' => $reportData['reportPeriod']['from'] ?? null,
            'report_ends_on' => $reportData['reportPeriod']['to'] ?? null,
            'csv_content' => $csvContent,
            'csv_sha256' => hash('sha256', $csvContent),
        ]));
    }
}
