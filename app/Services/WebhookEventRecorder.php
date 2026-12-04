<?php

namespace App\Services;

use App\Models\Client;
use App\Models\ClientAdChangeLog;
use App\Models\ClientApproval;
use App\Models\ClientTask;
use App\Models\Incident;
use App\Models\MarketingAlertEvent;
use App\Models\MarketingAlertRule;
use App\Models\Monitor;

/**
 * Turns model changes into webhook events with a small, stable payload. Called from model events so every
 * code path that creates a task or opens an incident sends the same event.
 */
class WebhookEventRecorder
{
    public function __construct(private readonly WebhookDispatcher $dispatcher) {}

    public function taskCreated(ClientTask $task): void
    {
        $client = $this->client($task->client_id);
        $this->dispatcher->dispatch($this->ownerId($client), 'task.created', $this->taskData($task, $client));
    }

    public function taskStatusChanged(ClientTask $task, ?string $previousStatus): void
    {
        $client = $this->client($task->client_id);
        $this->dispatcher->dispatch($this->ownerId($client), 'task.status_changed', $this->taskData($task, $client) + [
            'previous_status' => $previousStatus,
        ]);
    }

    public function approvalDecided(ClientApproval $approval): void
    {
        $client = $this->client($approval->client_id);
        $this->dispatcher->dispatch($this->ownerId($client), 'approval.decided', [
            'approval_id' => $approval->getKey(),
            'title' => $approval->title,
            'type' => $approval->type,
            'status' => $approval->status,
            'version' => $approval->current_version,
            'client' => $this->clientData($client),
            'url' => route('approvals.show', $approval->getKey()),
        ]);
    }

    public function incidentChanged(Incident $incident): void
    {
        $event = match ($incident->state) {
            Incident::STATE_OPEN => 'incident.opened',
            Incident::STATE_RESOLVED => 'incident.resolved',
            default => null,
        };

        if ($event === null) {
            return;
        }

        $monitor = Monitor::withoutGlobalScopes()->find($incident->monitor_id, ['id', 'name', 'url', 'user_id', 'client_id']);

        if (! $monitor instanceof Monitor) {
            return;
        }

        $this->dispatcher->dispatch($monitor->user_id === null ? null : (int) $monitor->user_id, $event, [
            'incident_id' => $incident->getKey(),
            'rule' => $incident->rule_key,
            'rule_label' => $incident->ruleLabel(),
            'severity' => $incident->severity,
            'opened_at' => $incident->opened_at?->toIso8601String(),
            'resolved_at' => $incident->resolved_at?->toIso8601String(),
            'monitor' => ['id' => $monitor->getKey(), 'name' => $monitor->name, 'url' => $monitor->url],
            'client' => $this->clientData($monitor->client_id === null ? null : $this->client((int) $monitor->client_id)),
            'url' => route('monitors.show', $monitor->getKey()),
        ]);
    }

    public function marketingAlertTriggered(MarketingAlertEvent $alertEvent): void
    {
        $rule = MarketingAlertRule::withoutGlobalScopes()->find($alertEvent->marketing_alert_rule_id, ['id', 'client_id', 'metric']);
        $client = $rule === null ? null : $this->client((int) $rule->client_id);

        $this->dispatcher->dispatch($this->ownerId($client), 'marketing_alert.triggered', [
            'alert_event_id' => $alertEvent->getKey(),
            'metric' => $rule?->metric,
            'message' => $alertEvent->message,
            'observed_on' => $alertEvent->observed_on?->toDateString(),
            'client' => $this->clientData($client),
            'url' => $client === null ? null : route('clients.marketing-alerts.index', $client->getKey()),
        ]);
    }

    public function adChangeDetected(ClientAdChangeLog $change): void
    {
        $client = $this->client($change->client_id);

        $this->dispatcher->dispatch($this->ownerId($client), 'ad_change.detected', [
            'change_id' => $change->getKey(),
            'platform' => $change->source,
            'subject' => $change->subject_name,
            'change_type' => $change->change_type,
            'from' => $change->from_value,
            'to' => $change->to_value,
            'change_percent' => $change->change_percent === null ? null : (float) $change->change_percent,
            'client' => $this->clientData($client),
            'url' => $client === null ? null : route('clients.ad-changes.index', $client->getKey()),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function taskData(ClientTask $task, ?Client $client): array
    {
        return [
            'task_id' => $task->getKey(),
            'title' => $task->title,
            'status' => $task->status,
            'priority' => $task->priority,
            'due_on' => $task->due_on?->toDateString(),
            'assignee_user_id' => $task->assignee_user_id,
            'source_type' => $task->source_type,
            'client' => $this->clientData($client),
            'url' => route('tasks.show', $task->getKey()),
        ];
    }

    /**
     * @return array{id: int, name: string}|null
     */
    private function clientData(?Client $client): ?array
    {
        return $client === null ? null : ['id' => (int) $client->getKey(), 'name' => $client->name];
    }

    private function client(?int $clientId): ?Client
    {
        return $clientId === null ? null : Client::withoutGlobalScopes()->find($clientId, ['id', 'name', 'user_id']);
    }

    private function ownerId(?Client $client): ?int
    {
        return $client?->user_id === null ? null : (int) $client->user_id;
    }
}
