<?php

namespace App\Console\Commands;

use App\Mail\NotificationMessage;
use App\Models\Client;
use App\Models\ClientContract;
use App\Models\Organization;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

#[Signature('contracts:send-renewal-reminders')]
#[Description('在客戶合約到期前寄送續約提醒給組織擁有者與合約建立者。')]
class SendContractRenewalReminders extends Command
{
    public function handle(): int
    {
        $today = CarbonImmutable::now('Asia/Taipei')->startOfDay();
        $sentCount = 0;
        $failedCount = 0;

        $contracts = ClientContract::query()
            ->where('auto_renews', false)
            ->whereNull('renewal_reminded_at')
            ->whereNotNull('ends_on')
            ->whereDate('ends_on', '>=', $today->toDateString())
            ->whereDate('ends_on', '<=', $today->addDays(365)->toDateString())
            ->whereIn('client_id', Client::withoutGlobalScopes()->select('id'))
            ->with(['client' => static fn ($query) => $query->withoutGlobalScopes(), 'createdBy:id,email'])
            ->get()
            ->filter(static fn (ClientContract $contract): bool => $contract->ends_on->subDays($contract->renewal_notice_days)->lessThanOrEqualTo($today));

        foreach ($contracts as $contract) {
            $ownerId = $contract->client?->user_id === null ? null : (int) $contract->client->user_id;

            if ($contract->client === null || ! Organization::isAccessibleForOwner($ownerId)) {
                continue;
            }

            $recipients = collect([
                $ownerId === null ? null : User::query()->whereKey($ownerId)->value('email'),
                $contract->createdBy?->email,
            ])->filter()->unique()->values()->all();

            if ($recipients === []) {
                continue;
            }

            $daysLeft = (int) $today->diffInDays($contract->ends_on, false);

            try {
                Mail::to($recipients)->send(new NotificationMessage(
                    subjectLine: "[{$contract->client->name}] 合約將於 {$daysLeft} 天後到期：{$contract->title}",
                    heading: "{$contract->client->name} 的合約即將到期",
                    lines: array_values(array_filter([
                        "合約：{$contract->title}",
                        '到期日：'.$contract->ends_on->format('Y/n/j')."（剩 {$daysLeft} 天）",
                        $contract->monthly_fee !== null ? "月費：{$contract->currency_code} ".number_format((float) $contract->monthly_fee) : null,
                        '請與客戶確認續約，或更新合約的結束日期。',
                    ])),
                    actionUrl: route('contracts.edit', $contract),
                    actionLabel: '查看合約',
                ));
                $contract->forceFill(['renewal_reminded_at' => now()])->save();
                $sentCount++;
            } catch (Throwable $exception) {
                $failedCount++;
                Log::warning('Contract renewal reminder could not be sent.', ['contract_id' => $contract->getKey(), 'exception' => $exception::class]);
            }
        }

        $this->info("已寄出 {$sentCount} 封續約提醒，{$failedCount} 封失敗。");

        return $failedCount === 0 ? self::SUCCESS : self::FAILURE;
    }
}
