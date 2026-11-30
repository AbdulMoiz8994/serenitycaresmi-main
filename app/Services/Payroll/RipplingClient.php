<?php

namespace App\Services\Payroll;

use App\Models\IntegrationCredential;
use App\Services\CredentialVaultService;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Rippling Platform API v2 client (payroll / HRIS).
 *
 * Auth: Bearer API token from Rippling Developer → API credentials, or the
 * Credential Vault key `rippling` (api_key). Dashboard email/password is never
 * used by the app.
 *
 * @see https://developer.rippling.com/documentation/rest-api/essentials/quickstart
 */
class RipplingClient
{
    public function __construct(protected CredentialVaultService $vault) {}

    public function isConfigured(): bool
    {
        return filled($this->apiToken());
    }

    public function apiToken(): ?string
    {
        $fromEnv = config('rippling.api_token');
        if (filled($fromEnv)) {
            return (string) $fromEnv;
        }

        $fromVault = $this->vault->apiKey(IntegrationCredential::KEY_RIPPLING);

        return filled($fromVault) ? (string) $fromVault : null;
    }

    public function baseUrl(): string
    {
        $meta = $this->vault->metadata(IntegrationCredential::KEY_RIPPLING) ?? [];
        $fromMeta = $meta['base_url'] ?? null;

        return rtrim((string) ($fromMeta ?: config('rippling.base_url', 'https://rest.ripplingapis.com')), '/');
    }

    /**
     * Read-only connection check: list companies.
     *
     * @return array{success: bool, message: string}
     */
    public function testConnection(): array
    {
        if (! $this->isConfigured()) {
            return [
                'success' => false,
                'message' => 'No Rippling API token saved.',
            ];
        }

        try {
            $response = $this->request()->get('/companies/');
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'message' => 'Could not reach Rippling: '.$e->getMessage(),
            ];
        }

        if ($response->status() === 401) {
            return [
                'success' => false,
                'message' => 'Rippling rejected the API token (401). Create a new token in Developer → API credentials.',
            ];
        }

        if ($response->status() === 403) {
            return [
                'success' => false,
                'message' => 'Rippling forbidden (403). Token needs companies.read (and payroll scopes as required).',
            ];
        }

        if (! $response->successful()) {
            return [
                'success' => false,
                'message' => 'Rippling HTTP '.$response->status().'.',
            ];
        }

        $results = $response->json('results');
        $count = is_array($results) ? count($results) : 0;
        $name = is_array($results) && isset($results[0]['name']) ? (string) $results[0]['name'] : null;

        return [
            'success' => true,
            'message' => $name
                ? "Rippling connected — company “{$name}” ({$count})."
                : "Rippling connected — {$count} company record(s).",
        ];
    }

    /**
     * @return array{ok: bool, message: string, results: array<int, mixed>}
     */
    public function listWorkers(int $limit = 25): array
    {
        if (! $this->isConfigured()) {
            return ['ok' => false, 'message' => 'Rippling is not configured.', 'results' => []];
        }

        try {
            $response = $this->request()->get('/workers/', [
                'limit' => max(1, min($limit, 100)),
            ]);
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage(), 'results' => []];
        }

        if (! $response->successful()) {
            return [
                'ok' => false,
                'message' => 'HTTP '.$response->status(),
                'results' => [],
            ];
        }

        $results = $response->json('results');

        return [
            'ok' => true,
            'message' => 'OK',
            'results' => is_array($results) ? $results : [],
        ];
    }

    protected function request(): PendingRequest
    {
        $version = (string) config('rippling.api_version', '2024-01-01');

        return Http::baseUrl($this->baseUrl())
            ->acceptJson()
            ->timeout((int) config('rippling.timeout', 30))
            ->withToken((string) $this->apiToken())
            ->withHeaders(array_filter([
                'Rippling-Api-Version' => filled($version) ? $version : null,
            ]));
    }
}
