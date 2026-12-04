<?php

namespace App\Console\Commands;

use App\Mail\NotificationMessage;
use App\Models\Client;
use App\Models\ClientTask;
use App\Models\Organization;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

#[Signature('tasks:send-due-reminders')]
#[Description('每天寄一封今天到期與已逾期的工作任務摘要給各負責人。')]
class SendTaskDueReminders extends Command
{
    private const MAX_TASKS_PER_EMAIL = 50;

    public function handle(): int
    {
        $today = CarbonImmutable::now('Asia/Taipei')->toDateString();
        $sentCount = 0;
        $failedCount = 0;

        $tasks = ClientTask::query()
            ->open()
            ->whereNotNull('assignee_user_id')
            ->whereNotNull('due_on')
            ->whereDate('due_on', '<=', $today)
            ->where(static fn ($query) => $query->whereNull('due_reminded_on')->orWhereDate('due_reminded_on', '<', $today))
            ->whereIn('client_id', Client::withoutGlobalScopes()->select('id'))
            ->with(['client' => static fn ($query) => $query->withoutGlobalScopes()->select(['id', 'name', 'user_id']), 'assignee:id,name,email'])
            ->orderBy('due_on')
            ->get();

        foreach ($tasks->groupBy('assignee_user_id') as $assigneeTasks) {
            $assignee = $assigneeTasks->first()->assignee;
            $accessibleTasks = $assigneeTasks->filter(
                static fn (ClientTask $task): bool => $task->client !== null && Organization::isAccessibleForOwner($task->client->user_id === null ? null : (int) $task->client->user_id),
            );

            if (! $assignee instanceof User || $accessibleTasks->isEmpty()) {
                continue;
            }

            $overdueCount = $accessibleTasks->filter(static fn (ClientTask $task): bool => $task->due_on->toDateString() < $today)->count();
            $lines = $accessibleTasks->take(self::MAX_TASKS_PER_EMAIL)->map(static fn (ClientTask $task): string => sprintf(
                '%s｜%s｜%s%s',
                $task->due_on->format('n/j'),
                $task->client->name,
                $task->title,
                $task->due_on->toDateString() < $today ? '（已逾期）' : '',
            ))->values()->all();

            try {
                Mail::to($assignee->email)->send(new NotificationMessage(
                    subjectLine: "工作任務提醒：今天到期 {$accessibleTasks->count()} 項中有 {$overdueCount} 項已逾期",
                    heading: "{$assignee->name} 您好，以下任務今天到期或已逾期",
                    lines: $lines,
                    actionUrl: route('tasks.index', ['assignee' => 'me', 'due' => 'overdue']),
                    actionLabel: '查看我的逾期任務',
                ));
                ClientTask::query()->whereKey($accessibleTasks->modelKeys())->update(['due_reminded_on' => $today]);
                $sentCount++;
            } catch (Throwable $exception) {
                $failedCount++;
                Log::warning('Task due reminder could not be sent.', ['user_id' => $assignee->getKey(), 'exception' => $exception::class]);
            }
        }

        $this->info("已寄出 {$sentCount} 封任務提醒，{$failedCount} 封失敗。");

        return $failedCount === 0 ? self::SUCCESS : self::FAILURE;
    }
}
