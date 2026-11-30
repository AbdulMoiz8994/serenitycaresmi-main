<?php

namespace App\Services\Billing;

use App\Models\IntegrationCredential;
use App\Services\CredentialVaultService;
use Illuminate\Support\Facades\Http;

/**
 * Thin client for the Claim.MD clearinghouse REST API — MICH 837P submission,
 * claim status, ERA/835 (EOB) retrieval, and eligibility. Authentication is the
 * account's AccountKey, stored encrypted in the Credential Vault
 * (Settings → Credential Vault → Claim.MD). Everything is guarded by
 * isConfigured(): until the AccountKey is set, no calls are made and the app
 * stays in "prepare / stage only" mode.
 *
 * Base host + endpoints are per Claim.MD's API docs (api.claim.md); the host is
 * configurable so it can be confirmed at EDI enrollment without a code change.
 * Humana (DAAA portal) is never sent here — it is manual-only.
 */
class ClaimMdClient
{
    public function __construct(protected CredentialVaultService $vault) {}

    public function isConfigured(): bool
    {
        return ! empty($this->accountKey());
    }

    protected function accountKey(): ?string
    {
        return $this->vault->apiKey(IntegrationCredential::KEY_CLAIMMD);
    }

    /**
     * Read-only check for Settings → Credential Vault → "Test connection": asks Claim.MD for its response
     * list (nothing is sent or changed) and reads the answer. A wrong AccountKey comes back as an error node.
     *
     * @return array{success: bool, message: string}
     */
    public function testConnection(): array
    {
        if (! $this->isConfigured()) {
            return ['success' => false, 'message' => 'No AccountKey saved.'];
        }

        $answer = $this->responses();

        if (! $answer['ok']) {
            return ['success' => false, 'message' => $answer['message']];
        }

        $body = $answer['raw'];

        if (! is_array($body)) {
            return ['success' => false, 'message' => 'Claim.MD answered, but not in the expected format. Check the AccountKey and API base URL.'];
        }

        foreach (['error', 'Error', 'errors'] as $key) {
            if (! empty($body[$key])) {
                $detail = is_string($body[$key]) ? ': '.mb_substr($body[$key], 0, 160) : '.';

                return ['success' => false, 'message' => 'Claim.MD rejected the request'.$detail];
            }
        }

        return ['success' => true, 'message' => 'Claim.MD accepted the AccountKey.'];
    }

    protected function baseUrl(): string
    {
        return rtrim((string) config('services.claimmd.base_url', 'https://svc.claim.md'), '/');
    }

    /**
     * Submit an 837P claim file. Returns a normalized result array; never throws
     * for API/transport errors (they come back as ok=false with a message).
     *
     * @return array{ok:bool, message:string, reference:?string, raw:mixed}
     */
    public function submit837(string $edi, string $filename = 'claim.txt'): array
    {
        if (! $this->isConfigured()) {
            return ['ok' => false, 'message' => 'Claim.MD is not connected — add your AccountKey in Settings → Credential Vault.', 'reference' => null, 'raw' => null];
        }

        try {
            $response = Http::asMultipart()
                ->acceptJson()
                ->timeout(30)
                ->attach('File', $edi, $filename)
                ->post($this->baseUrl().'/services/upload/', [
                    'AccountKey' => $this->accountKey(),
                    'ResponseType' => 'JSON',
                ]);
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Could not reach Claim.MD: '.$e->getMessage(), 'reference' => null, 'raw' => null];
        }

        $body = $this->decode($response->body());

        if (! $response->successful()) {
            return ['ok' => false, 'message' => 'Claim.MD returned HTTP '.$response->status().'.', 'reference' => null, 'raw' => $body];
        }

        // Claim.MD echoes claim-level acceptance/errors. Treat an explicit error
        // node as a failure; otherwise accepted.
        $error = $this->firstValue($body, ['error', 'Error', 'errors']);
        if ($error) {
            return ['ok' => false, 'message' => is_string($error) ? $error : 'Claim.MD reported claim errors — see response.', 'reference' => $this->firstValue($body, ['ResponseID', 'response_id']), 'raw' => $body];
        }

        return [
            'ok' => true,
            'message' => 'Submitted to Claim.MD.',
            'reference' => $this->firstValue($body, ['ResponseID', 'response_id', 'batch_id', 'BatchID']),
            'raw' => $body,
        ];
    }

    /**
     * Poll claim status/response updates since an optional last ResponseID.
     *
     * @return array{ok:bool, message:string, raw:mixed}
     */
    public function responses(?string $lastResponseId = null): array
    {
        if (! $this->isConfigured()) {
            return ['ok' => false, 'message' => 'Claim.MD not connected.', 'raw' => null];
        }

        try {
            $response = Http::acceptJson()->timeout(30)->asForm()->post($this->baseUrl().'/services/response/', array_filter([
                'AccountKey' => $this->accountKey(),
                'ResponseID' => $lastResponseId,
                'ResponseType' => 'JSON',
            ]));
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Could not reach Claim.MD: '.$e->getMessage(), 'raw' => null];
        }

        return ['ok' => $response->successful(), 'message' => $response->successful() ? 'OK' : 'HTTP '.$response->status(), 'raw' => $this->decode($response->body())];
    }

    /**
     * Retrieve parsed ERA/835 (EOB) data.
     *
     * @return array{ok:bool, message:string, raw:mixed}
     */
    public function eraData(?string $eraId = null): array
    {
        if (! $this->isConfigured()) {
            return ['ok' => false, 'message' => 'Claim.MD not connected.', 'raw' => null];
        }

        try {
            $response = Http::acceptJson()->timeout(30)->asForm()->post($this->baseUrl().'/services/eradata/', array_filter([
                'AccountKey' => $this->accountKey(),
                'ERAID' => $eraId,
                'ResponseType' => 'JSON',
            ]));
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Could not reach Claim.MD: '.$e->getMessage(), 'raw' => null];
        }

        return ['ok' => $response->successful(), 'message' => $response->successful() ? 'OK' : 'HTTP '.$response->status(), 'raw' => $this->decode($response->body())];
    }

    /**
     * Real-time eligibility (270/271). Requires a known payer (Claim.MD has no
     * insurance discovery — the payer must be identified).
     *
     * @param  array<string,mixed>  $params
     * @return array{ok:bool, message:string, raw:mixed}
     */
    public function eligibility(array $params): array
    {
        if (! $this->isConfigured()) {
            return ['ok' => false, 'message' => 'Claim.MD not connected.', 'raw' => null];
        }

        try {
            $response = Http::acceptJson()->timeout(30)->asForm()->post($this->baseUrl().'/services/eligdata/', array_merge([
                'AccountKey' => $this->accountKey(),
                'ResponseType' => 'JSON',
            ], $params));
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Could not reach Claim.MD: '.$e->getMessage(), 'raw' => null];
        }

        return ['ok' => $response->successful(), 'message' => $response->successful() ? 'OK' : 'HTTP '.$response->status(), 'raw' => $this->decode($response->body())];
    }

    /**
     * Claim.MD's payer list (payer IDs and what each payer supports). Read-only; nothing is sent or changed.
     *
     * @return array{ok:bool, message:string, raw:mixed}
     */
    public function payerList(): array
    {
        if (! $this->isConfigured()) {
            return ['ok' => false, 'message' => 'Claim.MD not connected.', 'raw' => null];
        }

        try {
            $response = Http::acceptJson()->timeout(60)->asForm()->post($this->baseUrl().'/services/payerlist/', [
                'AccountKey' => $this->accountKey(),
                'ResponseType' => 'JSON',
            ]);
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Could not reach Claim.MD: '.$e->getMessage(), 'raw' => null];
        }

        return ['ok' => $response->successful(), 'message' => $response->successful() ? 'OK' : 'HTTP '.$response->status(), 'raw' => $this->decode($response->body())];
    }

    protected function decode(string $body): mixed
    {
        $json = json_decode($body, true);

        return json_last_error() === JSON_ERROR_NONE ? $json : $body;
    }

    /**
     * @param  array<string>  $keys
     */
    protected function firstValue(mixed $body, array $keys): ?string
    {
        if (! is_array($body)) {
            return null;
        }
        foreach ($keys as $key) {
            if (isset($body[$key]) && (is_string($body[$key]) || is_numeric($body[$key]))) {
                return (string) $body[$key];
            }
        }

        return null;
    }
}
