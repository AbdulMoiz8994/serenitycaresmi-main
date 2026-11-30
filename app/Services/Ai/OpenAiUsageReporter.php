<?php

namespace App\Services\Ai;

use App\Models\OpenAiUsageLog;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Aggregates logged OpenAI token usage into spend estimates.
 * Exact remaining credit balance is not available from OpenAI's public API;
 * optional OPENAI_PREPAID_BALANCE_USD lets staff track an estimated remainder.
 */
class OpenAiUsageReporter
{
    public function __construct(protected OpenAiService $openAi) {}

    /**
     * @return array{
     *   configured: bool,
     *   quota_exhausted: bool,
     *   quota_message: ?string,
     *   quota_at: ?string,
     *   calls: int,
     *   prompt_tokens: int,
     *   completion_tokens: int,
     *   total_tokens: int,
     *   estimated_spend_usd: float,
     *   estimated_spend_today_usd: float,
     *   prepaid_balance_usd: ?float,
     *   estimated_remaining_usd: ?float,
     *   balance_is_estimate: bool,
     *   note: string
     * }
     */
    public function snapshot(): array
    {
        $quota = Cache::get(OpenAiService::QUOTA_CACHE_KEY);
        $quotaExhausted = $this->openAi->isQuotaExhausted();
        $quotaMessage = is_array($quota) ? ($quota['message'] ?? null) : null;
        $quotaAt = is_array($quota) ? ($quota['at'] ?? null) : null;

        $empty = [
            'configured' => $this->openAi->isConfigured(),
            'quota_exhausted' => $quotaExhausted,
            'quota_message' => $quotaMessage ? (string) $quotaMessage : null,
            'quota_at' => $quotaAt ? (string) $quotaAt : null,
            'calls' => 0,
            'prompt_tokens' => 0,
            'completion_tokens' => 0,
            'total_tokens' => 0,
            'estimated_spend_usd' => 0.0,
            'estimated_spend_today_usd' => 0.0,
            'prepaid_balance_usd' => $this->prepaidBalance(),
            'estimated_remaining_usd' => null,
            'balance_is_estimate' => true,
            'note' => 'OpenAI does not expose exact remaining credits via API. Figures below are from Valora-logged calls only.',
        ];

        if (! Schema::hasTable('openai_usage_logs')) {
            return $empty;
        }

        $agg = OpenAiUsageLog::query()
            ->where('success', true)
            ->selectRaw('COUNT(*) as calls')
            ->selectRaw('COALESCE(SUM(prompt_tokens),0) as prompt_tokens')
            ->selectRaw('COALESCE(SUM(completion_tokens),0) as completion_tokens')
            ->selectRaw('COALESCE(SUM(total_tokens),0) as total_tokens')
            ->selectRaw('COALESCE(SUM(estimated_cost_usd),0) as estimated_spend_usd')
            ->first();

        $today = OpenAiUsageLog::query()
            ->where('success', true)
            ->where('created_at', '>=', now()->startOfDay())
            ->sum('estimated_cost_usd');

        $spend = round((float) ($agg->estimated_spend_usd ?? 0), 4);
        $prepaid = $this->prepaidBalance();
        $remaining = $prepaid !== null ? round($prepaid - $spend, 4) : null;

        return array_merge($empty, [
            'calls' => (int) ($agg->calls ?? 0),
            'prompt_tokens' => (int) ($agg->prompt_tokens ?? 0),
            'completion_tokens' => (int) ($agg->completion_tokens ?? 0),
            'total_tokens' => (int) ($agg->total_tokens ?? 0),
            'estimated_spend_usd' => $spend,
            'estimated_spend_today_usd' => round((float) $today, 4),
            'prepaid_balance_usd' => $prepaid,
            'estimated_remaining_usd' => $remaining,
        ]);
    }

    public function prepaidBalance(): ?float
    {
        $raw = config('services.openai.prepaid_balance_usd');
        if ($raw === null || $raw === '') {
            return null;
        }

        return round((float) $raw, 4);
    }

    /**
     * Estimate USD cost from token counts using configured per-1M rates.
     */
    public static function estimateCostUsd(string $model, int $promptTokens, int $completionTokens): float
    {
        $rates = config('services.openai.pricing', []);
        $modelRates = $rates[$model] ?? $rates['default'] ?? [
            'input_per_million' => 2.50,
            'output_per_million' => 10.00,
        ];

        $in = ((float) ($modelRates['input_per_million'] ?? 2.5)) / 1_000_000;
        $out = ((float) ($modelRates['output_per_million'] ?? 10.0)) / 1_000_000;

        return round(($promptTokens * $in) + ($completionTokens * $out), 6);
    }
}
