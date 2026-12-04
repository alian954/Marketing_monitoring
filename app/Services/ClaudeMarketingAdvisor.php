<?php

namespace App\Services;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\RateLimitException;
use JsonException;

/**
 * Answers marketing questions and compares clients with Claude, using structured outputs so replies always
 * match what the pages render.
 */
class ClaudeMarketingAdvisor implements MarketingAdvisor
{
    private const MAX_TOKENS = 12000;

    private const FALLBACK_BETA = 'server-side-fallback-2026-07-01';

    private const SHARED_RULES = <<<'PROMPT'
寫作原則：
- 使用繁體中文與台灣行銷業慣用詞彙（ROAS、CPA、轉換、檔期、素材）。
- 只根據提供的 JSON 數據回答；數據不足以回答時直接說明缺少什麼，不要推測沒有的數字。
- 提到數字時附上單位或幣別，變化用百分比表達；推論要標明是推論。
- 建議要具體可執行，例如「把 A 活動 15% 預算移到 B 活動」。
PROMPT;

    private const QUESTION_PROMPT = <<<'PROMPT'
你是台灣數位行銷代理商的資深成效分析師。行銷人員會針對一個客戶提問，並附上該客戶近期與前一等長期間的跨平台廣告、GA4、預算、營收、名單、關鍵字排名與期間事件數據。請直接回答問題。

answer 用 2 到 6 句回答問題；evidence 列出支持答案的數據（每點一句）；next_steps 列出 1 到 4 個可以馬上執行的下一步。
PROMPT;

    private const PORTFOLIO_PROMPT = <<<'PROMPT'
你是台灣數位行銷代理商的營運顧問。你會收到代理商所有客戶近期與前一等長期間的廣告成效摘要、追蹤狀態、未結事件與工作量。請跨客戶比較，找出共同趨勢與最需要優先處理的客戶。

summary 用 2 到 3 句總結整體狀況；patterns 列出 2 到 5 個跨客戶的共同現象；priorities 依急迫程度列出最多 5 個需要優先處理的客戶與原因；recommendations 列出 2 到 5 個對代理商團隊的具體建議。
PROMPT;

    public function isConfigured(): bool
    {
        return $this->apiKey() !== null;
    }

    public function answer(string $question, array $payload): array
    {
        $stringList = ['type' => 'array', 'items' => ['type' => 'string']];
        $result = $this->request(self::QUESTION_PROMPT, "問題：{$question}\n\n客戶數據：\n".$this->json($payload), [
            'type' => 'object',
            'properties' => [
                'answer' => ['type' => 'string'],
                'evidence' => $stringList,
                'next_steps' => $stringList,
            ],
            'required' => ['answer', 'evidence', 'next_steps'],
            'additionalProperties' => false,
        ]);

        if (! is_string($result['content']['answer'] ?? null)) {
            throw new MarketingInsightException('AI 回答格式不完整，請重新提問。');
        }

        return [
            'content' => [
                'answer' => $result['content']['answer'],
                'evidence' => self::strings($result['content']['evidence'] ?? []),
                'next_steps' => self::strings($result['content']['next_steps'] ?? []),
            ],
        ] + $result;
    }

    public function analyzePortfolio(array $payload): array
    {
        $stringList = ['type' => 'array', 'items' => ['type' => 'string']];
        $result = $this->request(self::PORTFOLIO_PROMPT, "以下是所有客戶的數據：\n\n".$this->json($payload), [
            'type' => 'object',
            'properties' => [
                'summary' => ['type' => 'string'],
                'patterns' => $stringList,
                'priorities' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => ['client' => ['type' => 'string'], 'reason' => ['type' => 'string']],
                        'required' => ['client', 'reason'],
                        'additionalProperties' => false,
                    ],
                ],
                'recommendations' => $stringList,
            ],
            'required' => ['summary', 'patterns', 'priorities', 'recommendations'],
            'additionalProperties' => false,
        ]);

        if (! is_string($result['content']['summary'] ?? null)) {
            throw new MarketingInsightException('AI 分析格式不完整，請重新產生。');
        }

        return [
            'content' => [
                'summary' => $result['content']['summary'],
                'patterns' => self::strings($result['content']['patterns'] ?? []),
                'priorities' => array_values(array_filter(
                    is_array($result['content']['priorities'] ?? null) ? $result['content']['priorities'] : [],
                    static fn (mixed $item): bool => is_array($item) && is_string($item['client'] ?? null) && is_string($item['reason'] ?? null),
                )),
                'recommendations' => self::strings($result['content']['recommendations'] ?? []),
            ],
        ] + $result;
    }

    /**
     * @param  array<string, mixed>  $schema
     * @return array{content: array<string, mixed>, model: string, input_tokens: int|null, output_tokens: int|null}
     */
    private function request(string $systemPrompt, string $userMessage, array $schema): array
    {
        $apiKey = $this->apiKey();

        if ($apiKey === null) {
            throw new MarketingInsightException('尚未設定 ANTHROPIC_API_KEY。');
        }

        try {
            $message = (new Client(apiKey: $apiKey))->beta->messages->create(
                model: (string) config('services.anthropic.insight_model', 'claude-opus-5-5'),
                maxTokens: self::MAX_TOKENS,
                system: [
                    ['type' => 'text', 'text' => $systemPrompt."\n\n".self::SHARED_RULES, 'cacheControl' => ['type' => 'ephemeral']],
                ],
                messages: [['role' => 'user', 'content' => $userMessage]],
                outputConfig: [
                    'effort' => (string) config('services.anthropic.insight_effort', 'medium'),
                    'format' => ['type' => 'json_schema', 'schema' => $schema],
                ],
                fallbacks: 'default',
                betas: [self::FALLBACK_BETA],
            );
        } catch (AuthenticationException) {
            throw new MarketingInsightException('Claude API 金鑰無效，請確認 ANTHROPIC_API_KEY。');
        } catch (RateLimitException) {
            throw new MarketingInsightException('Claude API 目前請求過多，請稍後再試。');
        } catch (APIStatusException $exception) {
            throw new MarketingInsightException('Claude API 回應錯誤（HTTP '.$exception->status.'），請稍後再試。');
        } catch (APIConnectionException) {
            throw new MarketingInsightException('無法連線到 Claude API，請稍後再試。');
        }

        if ($message->stopReason === 'refusal') {
            throw new MarketingInsightException('AI 未回答這個問題，請換個方式提問。');
        }

        if ($message->stopReason === 'max_tokens') {
            throw new MarketingInsightException('AI 回答過長而被截斷，請縮小問題範圍。');
        }

        $text = '';

        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $text .= $block->text;
            }
        }

        try {
            $content = json_decode($text, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new MarketingInsightException('AI 回答格式無法解析，請重新產生。');
        }

        return [
            'content' => is_array($content) ? $content : [],
            'model' => $message->model,
            'input_tokens' => $message->usage->inputTokens,
            'output_tokens' => $message->usage->outputTokens,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function json(array $payload): string
    {
        try {
            return json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new MarketingInsightException('數據無法轉成 JSON。');
        }
    }

    /** @return list<string> */
    private static function strings(mixed $items): array
    {
        return array_values(array_filter(is_array($items) ? $items : [], static fn (mixed $item): bool => is_string($item) && $item !== ''));
    }

    private function apiKey(): ?string
    {
        $apiKey = config('services.anthropic.api_key');

        return is_string($apiKey) && $apiKey !== '' ? $apiKey : null;
    }
}
