<?php

namespace App\Services\Ai;

use App\Models\OpenAiUsageLog;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Thin OpenAI Chat Completions client for document field extraction.
 * Uses OPENAI_API_KEY (also wired via config/communications.php ai.openai_api_key).
 */
class OpenAiService
{
    public const QUOTA_CACHE_KEY = 'openai.quota_exhausted';

    protected ?string $lastError = null;

    protected ?string $lastErrorCode = null;

    /** @var array{source?: string, purpose?: string, migration_run_id?: int|null} */
    protected array $usageContext = [];

    public function isConfigured(): bool
    {
        return filled($this->apiKey());
    }

    public function model(): string
    {
        return (string) config('services.openai.model', config('communications.ai.openai_model', 'gpt-4o'));
    }

    public function apiKey(): ?string
    {
        $key = config('services.openai.key')
            ?: config('communications.ai.openai_api_key')
            ?: env('OPENAI_API_KEY');

        return filled($key) ? (string) $key : null;
    }

    public function lastError(): ?string
    {
        return $this->lastError;
    }

    public function lastErrorCode(): ?string
    {
        return $this->lastErrorCode;
    }

    public function isQuotaExhausted(): bool
    {
        if (Cache::get(self::QUOTA_CACHE_KEY)) {
            return true;
        }

        return in_array($this->lastErrorCode, ['insufficient_quota', 'credit_balance_exhausted'], true)
            || str_contains(strtolower((string) $this->lastError), 'credit')
            || str_contains(strtolower((string) $this->lastError), 'quota');
    }

    /** Park quota across queue workers (TTL minutes). */
    public function markQuotaExhausted(?string $message = null, int $ttlMinutes = 30): void
    {
        $this->lastErrorCode = 'insufficient_quota';
        $this->lastError = $message ?: ($this->lastError ?: 'OpenAI quota exhausted');
        Cache::put(self::QUOTA_CACHE_KEY, [
            'at' => now()->toIso8601String(),
            'message' => $this->lastError,
        ], now()->addMinutes(max(1, $ttlMinutes)));
    }

    public function clearQuotaExhausted(): void
    {
        Cache::forget(self::QUOTA_CACHE_KEY);
        if (in_array($this->lastErrorCode, ['insufficient_quota', 'credit_balance_exhausted'], true)) {
            $this->lastErrorCode = null;
            $this->lastError = null;
        }
    }

    /**
     * Request-scoped metadata for usage logs (source, purpose, migration_run_id).
     *
     * @param  array{source?: string, purpose?: string, migration_run_id?: int|null}  $context
     */
    public function setUsageContext(array $context): void
    {
        $this->usageContext = $context;
    }

    public function clearUsageContext(): void
    {
        $this->usageContext = [];
    }

    /**
     * @param  array<int, array<string, mixed>>  $messages
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function json(array $messages, array $options = []): array
    {
        $this->lastError = null;
        $this->lastErrorCode = null;

        if (! $this->isConfigured()) {
            $this->lastError = 'OPENAI_API_KEY is not configured.';
            $this->lastErrorCode = 'not_configured';

            return [];
        }

        if ($this->isQuotaExhausted()) {
            $cached = Cache::get(self::QUOTA_CACHE_KEY);
            $this->lastErrorCode = 'insufficient_quota';
            $this->lastError = is_array($cached) && filled($cached['message'] ?? null)
                ? (string) $cached['message']
                : 'OpenAI quota exhausted (shared flag).';

            return [];
        }

        $model = (string) ($options['model'] ?? $this->model());
        $payload = [
            'model' => $model,
            'max_tokens' => $options['max_tokens'] ?? 900,
            'temperature' => $options['temperature'] ?? 0,
            'messages' => $messages,
            'response_format' => ['type' => 'json_object'],
        ];

        try {
            $response = Http::withToken((string) $this->apiKey())
                ->acceptJson()
                ->timeout((int) ($options['timeout'] ?? config('services.openai.timeout', 90)))
                ->post(rtrim((string) config('services.openai.base_url', 'https://api.openai.com'), '/').'/v1/chat/completions', $payload);
        } catch (ConnectionException $e) {
            $this->lastError = $e->getMessage();
            $this->lastErrorCode = 'connection';
            Log::warning('OpenAI connection failed', ['error' => $e->getMessage()]);
            $this->recordUsage($model, 0, 0, false, 'connection', $options);

            return [];
        }

        if (! $response->successful()) {
            $code = (string) ($response->json('error.code') ?? '');
            $type = (string) ($response->json('error.type') ?? '');
            $message = (string) ($response->json('error.message') ?? $response->body());
            $this->lastErrorCode = $code !== '' ? $code : ($type !== '' ? $type : 'http_'.$response->status());
            $this->lastError = trim($message) !== '' ? $message : 'OpenAI HTTP '.$response->status();
            if ($this->looksLikeQuotaError($this->lastErrorCode, $this->lastError)) {
                $this->markQuotaExhausted($this->lastError);
            }
            Log::warning('OpenAI HTTP error', [
                'status' => $response->status(),
                'code' => $this->lastErrorCode,
                'body' => mb_substr((string) $response->body(), 0, 500),
            ]);
            $this->recordUsage($model, 0, 0, false, $this->lastErrorCode, $options);

            return [];
        }

        $promptTokens = (int) ($response->json('usage.prompt_tokens') ?? 0);
        $completionTokens = (int) ($response->json('usage.completion_tokens') ?? 0);
        $this->recordUsage($model, $promptTokens, $completionTokens, true, null, $options);

        $text = trim((string) $response->json('choices.0.message.content'));
        if ($text === '') {
            $this->lastError = 'OpenAI returned an empty response.';
            $this->lastErrorCode = 'empty_response';

            return [];
        }

        if (str_starts_with($text, '```')) {
            $text = (string) preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $text);
        }

        $decoded = json_decode($text, true);
        if (is_array($decoded)) {
            return $decoded;
        }

        if (preg_match('/\{.*\}/s', $text, $m)) {
            $decoded = json_decode($m[0], true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        $this->lastError = 'OpenAI response was not valid JSON.';
        $this->lastErrorCode = 'invalid_json';

        return [];
    }

    /**
     * @param  array<string, mixed>  $options
     */
    protected function recordUsage(
        string $model,
        int $promptTokens,
        int $completionTokens,
        bool $success,
        ?string $errorCode,
        array $options = [],
    ): void {
        try {
            if (! Schema::hasTable('openai_usage_logs')) {
                return;
            }

            $ctx = array_merge($this->usageContext, is_array($options['usage_context'] ?? null) ? $options['usage_context'] : []);
            $total = $promptTokens + $completionTokens;
            if ($total <= 0 && (int) ($options['usage']['total_tokens'] ?? 0) > 0) {
                $promptTokens = (int) ($options['usage']['prompt_tokens'] ?? 0);
                $completionTokens = (int) ($options['usage']['completion_tokens'] ?? 0);
                $total = $promptTokens + $completionTokens;
            }

            OpenAiUsageLog::query()->create([
                'source' => (string) ($ctx['source'] ?? 'openai'),
                'purpose' => isset($ctx['purpose']) ? (string) $ctx['purpose'] : null,
                'migration_run_id' => isset($ctx['migration_run_id']) ? (int) $ctx['migration_run_id'] : null,
                'model' => $model,
                'prompt_tokens' => $promptTokens,
                'completion_tokens' => $completionTokens,
                'total_tokens' => $total > 0 ? $total : (int) ($options['usage']['total_tokens'] ?? 0),
                'estimated_cost_usd' => $success
                    ? OpenAiUsageReporter::estimateCostUsd($model, $promptTokens, $completionTokens)
                    : 0,
                'success' => $success,
                'error_code' => $errorCode,
            ]);
        } catch (\Throwable $e) {
            Log::warning('OpenAI usage log failed', ['error' => $e->getMessage()]);
        }
    }

    protected function looksLikeQuotaError(?string $code, ?string $message): bool
    {
        if (in_array($code, ['insufficient_quota', 'credit_balance_exhausted'], true)) {
            return true;
        }
        $lower = strtolower((string) $message);

        return str_contains($lower, 'credit') || str_contains($lower, 'quota');
    }
}
