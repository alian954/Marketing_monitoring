<?php

namespace App\Jobs;

use App\Models\MarketingAiRequest;
use App\Services\MarketingAdvisor;
use App\Services\MarketingInsightException;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class GenerateMarketingAiResponse implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    public int $uniqueFor = 600;

    public function __construct(public readonly int $requestId) {}

    public function uniqueId(): string
    {
        return (string) $this->requestId;
    }

    public function handle(MarketingAdvisor $advisor): void
    {
        $request = MarketingAiRequest::query()->find($this->requestId);

        if ($request === null || $request->status !== MarketingAiRequest::STATUS_PENDING) {
            return;
        }

        try {
            $payload = $request->input_payload ?? [];
            $result = $request->kind === MarketingAiRequest::KIND_PORTFOLIO
                ? $advisor->analyzePortfolio($payload)
                : $advisor->answer((string) $request->question, $payload);
        } catch (MarketingInsightException $exception) {
            $this->markFailed($request, $exception->getMessage());

            return;
        } catch (Throwable $exception) {
            Log::warning('AI marketing response failed.', ['request_id' => $request->getKey(), 'exception' => $exception::class]);
            $this->markFailed($request, 'AI 回答產生失敗，請稍後再試。');

            return;
        }

        $request->forceFill([
            'status' => MarketingAiRequest::STATUS_COMPLETED,
            'content' => $result['content'],
            'model' => $result['model'],
            'input_tokens' => $result['input_tokens'],
            'output_tokens' => $result['output_tokens'],
            'error_message' => null,
            'input_payload' => null,
            'completed_at' => now(),
        ])->save();
    }

    private function markFailed(MarketingAiRequest $request, string $message): void
    {
        $request->forceFill([
            'status' => MarketingAiRequest::STATUS_FAILED,
            'error_message' => mb_substr($message, 0, 255),
            'input_payload' => null,
            'completed_at' => now(),
        ])->save();
    }
}
