<?php

namespace App\Services;

interface MarketingAdvisor
{
    /**
     * Whether the advisor has the credentials it needs to run.
     */
    public function isConfigured(): bool;

    /**
     * Answers a marketer's question about one client from that client's data.
     *
     * @param  array<string, mixed>  $payload
     * @return array{content: array{answer: string, evidence: list<string>, next_steps: list<string>}, model: string, input_tokens: int|null, output_tokens: int|null}
     *
     * @throws MarketingInsightException
     */
    public function answer(string $question, array $payload): array;

    /**
     * Compares every client of the agency and points out common patterns and where to act first.
     *
     * @param  array<string, mixed>  $payload
     * @return array{content: array{summary: string, patterns: list<string>, priorities: list<array{client: string, reason: string}>, recommendations: list<string>}, model: string, input_tokens: int|null, output_tokens: int|null}
     *
     * @throws MarketingInsightException
     */
    public function analyzePortfolio(array $payload): array;
}
