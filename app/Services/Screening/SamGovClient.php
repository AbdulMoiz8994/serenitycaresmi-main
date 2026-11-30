<?php

namespace App\Services\Screening;

use App\Models\IntegrationCredential;
use App\Services\CredentialVaultService;
use Illuminate\Support\Facades\Http;

/**
 * SAM.gov exclusions screening. Uses the SAM.gov Entity/Exclusions API with a
 * free API key stored in the Credential Vault. Guarded by isConfigured(): no key
 * means no live screening (the monthly batch falls back to tracking only).
 *
 * screen() returns a normalized result; it never throws for transport errors.
 */
class SamGovClient
{
    public function __construct(protected CredentialVaultService $vault) {}

    public function isConfigured(): bool
    {
        return ! empty($this->apiKey());
    }

    protected function apiKey(): ?string
    {
        return $this->vault->apiKey(IntegrationCredential::KEY_SAM_GOV);
    }

    protected function baseUrl(): string
    {
        return (string) config('services.sam_gov.base_url', 'https://api.sam.gov/entity-information/v4/exclusions');
    }

    /**
     * Screen a person against the SAM.gov exclusions list.
     *
     * @return array{ok:bool, excluded:?bool, matches:int, message:string, raw:mixed}
     */
    public function screen(string $firstName, string $lastName): array
    {
        if (! $this->isConfigured()) {
            return ['ok' => false, 'excluded' => null, 'matches' => 0, 'message' => 'SAM.gov not connected.', 'raw' => null];
        }

        try {
            $response = Http::acceptJson()
                ->timeout((int) config('services.sam_gov.timeout', 30))
                ->get($this->baseUrl(), [
                    'api_key' => $this->apiKey(),
                    'exclusionName' => trim($lastName.', '.$firstName),
                    'classification' => 'Individual',
                ]);
        } catch (\Throwable $e) {
            return ['ok' => false, 'excluded' => null, 'matches' => 0, 'message' => 'Could not reach SAM.gov: '.$e->getMessage(), 'raw' => null];
        }

        if (! $response->successful()) {
            return ['ok' => false, 'excluded' => null, 'matches' => 0, 'message' => 'SAM.gov returned HTTP '.$response->status().'.', 'raw' => $response->body()];
        }

        $body = $response->json();
        $count = (int) ($body['totalRecords'] ?? ($body['totalCount'] ?? 0));

        return [
            'ok' => true,
            'excluded' => $count > 0,
            'matches' => $count,
            'message' => $count > 0 ? "SAM.gov: {$count} possible exclusion match(es) — verify same person." : 'SAM.gov: no exclusions found.',
            'raw' => $body,
        ];
    }
}
