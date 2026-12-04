<?php

namespace App\Console\Commands;

use App\Models\LoginEvent;
use App\Models\PlatformAuditAction;
use App\Models\PlatformAuditEvent;
use App\Services\PlatformAuditLogger;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('audit:prune')]
#[Description('依 AUDIT_RETENTION_DAYS 清除過期的中央稽核紀錄；未設定時永久保存，帳務紀錄一律保留')]
class PruneAuditEvents extends Command
{
    public function handle(PlatformAuditLogger $auditLogger): int
    {
        $prunedLoginEvents = LoginEvent::query()->where('created_at', '<', now()->subDays(LoginEvent::RETENTION_DAYS))->delete();
        $this->info('已清除 '.$prunedLoginEvents.' 筆超過 '.LoginEvent::RETENTION_DAYS.' 天的登入紀錄。');

        $retentionDays = config('platform.audit_retention_days');

        if ($retentionDays === null) {
            $this->info('未設定 AUDIT_RETENTION_DAYS，稽核紀錄永久保存。');

            return self::SUCCESS;
        }

        $cutoff = now()->subDays((int) $retentionDays);

        // A query-level delete is the one sanctioned removal path; the model itself refuses deletes to stay append-only.
        $deleted = PlatformAuditEvent::query()
            ->where('created_at', '<', $cutoff)
            ->where('action', 'not like', PlatformAuditAction::ALWAYS_RETAINED_PREFIX.'%')
            ->delete();

        if ($deleted > 0) {
            $auditLogger->record(PlatformAuditAction::AuditEventsPruned, null, [
                'deleted_count' => $deleted,
                'retention_days' => (int) $retentionDays,
            ]);
        }

        $this->info('已清除 '.$deleted.' 筆超過 '.$retentionDays.' 天的稽核紀錄；帳務紀錄均予保留。');

        return self::SUCCESS;
    }
}
