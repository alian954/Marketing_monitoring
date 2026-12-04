<?php

namespace App\Console\Commands;

use App\Http\Controllers\TrashController;
use App\Models\ClientApproval;
use App\Models\ClientContract;
use App\Models\ClientTask;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('trash:purge')]
#[Description('永久刪除回收桶中超過保留期限的任務、審核與合約。')]
class PurgeTrash extends Command
{
    public function handle(): int
    {
        $cutoff = now()->subDays(TrashController::RETENTION_DAYS);
        $purged = 0;

        foreach ([ClientTask::class, ClientApproval::class, ClientContract::class] as $model) {
            $model::onlyTrashed()->where('deleted_at', '<', $cutoff)->chunkById(100, function ($items) use (&$purged): void {
                foreach ($items as $item) {
                    $item->forceDelete();
                    $purged++;
                }
            });
        }

        $this->info("已永久刪除 {$purged} 筆超過 ".TrashController::RETENTION_DAYS.' 天的回收桶項目。');

        return self::SUCCESS;
    }
}
