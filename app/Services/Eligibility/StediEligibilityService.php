<?php

namespace App\Services\Eligibility;

use App\Models\Client;
use App\Models\IntegrationCredential;
use App\Services\CredentialVaultService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Coverage verification through Stedi — real-time eligibility (270/271) with an
 * Insurance Discovery fallback. Everything is guarded by isConfigured(): until
 * the Stedi API key is set in the Credential Vault, no calls are made and the
 * chart stays in "record manually" mode.
 *
 * verify() runs a real-time eligibility check first. If the member ID is missing
 * or the payer reports the member inactive/not found, it falls back to Insurance
 * Discovery to locate active coverage. The normalized result feeds the patient
 * chart badge, the monthly auto-recheck, and the coverage-issue flag.
 *
 * Endpoints/paths are confirmable at connection (Settings → Credential Vault)
 * without a code change; the request/response shapes below follow Stedi's
 * healthcare API and are finalized against your account at enrollment.
 */
class StediEligibilityService
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_INACTIVE = 'inactive';
    public const STATUS_NOT_FOUND = 'not_found';
    public const STATUS_NOT_CONNECTED = 'not_connected';
    public const STATUS_ERROR = 'error';

    public function __construct(protected CredentialVaultService $vault) {}

    public function isConfigured(): bool
    {
        return ! empty($this->apiKey());
    }

    protected function apiKey(): ?string
    {
        return $this->vault->apiKey(IntegrationCredential::KEY_STEDI);
    }

    protected function baseUrl(): string
    {
        return rtrim((string) config('services.stedi.base_url', 'https://healthcare.us.stedi.com/2024-04-01'), '/');
    }

    /**
     * Verify a client's coverage. Runs eligibility first; falls back to Insurance
     * Discovery when the member can't be identified or reads inactive.
     *
     * @return array{ok:bool, status:string, source:?string, coverage_issue:bool, message:string, payload:mixed}
     */
    public function verify(Client $client): array
    {
        if (! $this->isConfigured()) {
            return $this->result(false, self::STATUS_NOT_CONNECTED, null,
                'Stedi is not connected — add your API key in Settings → Credential Vault.', null);
        }

        $memberId = $this->memberId($client);

        // 1) Real-time eligibility when we have a member ID.
        if ($memberId !== null) {
            $elig = $this->checkEligibility($client);
            if ($elig['ok'] && $elig['status'] === self::STATUS_ACTIVE) {
                return $elig;
            }
            // Member known but inactive/not found → try discovery to find active coverage.
            $discovery = $this->insuranceDiscovery($client);
            if ($discovery['ok'] && $discovery['status'] === self::STATUS_ACTIVE) {
                return $discovery;
            }

            return $elig['status'] === self::STATUS_ERROR ? $discovery : $elig;
        }

        // 2) No member ID on file → Insurance Discovery from the start.
        return $this->insuranceDiscovery($client);
    }

    /**
     * Real-time eligibility (270/271).
     *
     * @return array{ok:bool, status:string, source:?string, coverage_issue:bool, message:string, payload:mixed}
     */
    public function checkEligibility(Client $client): array
    {
        if (! $this->isConfigured()) {
            return $this->result(false, self::STATUS_NOT_CONNECTED, null, 'Stedi not connected.', null);
        }

        try {
            $response = Http::withHeaders(['Authorization' => 'Key '.$this->apiKey()])
                ->acceptJson()
                ->timeout((int) config('services.stedi.timeout', 30))
                ->post($this->baseUrl().config('services.stedi.eligibility_path', '/change/medicalnetwork/eligibility/v3'), [
                    'controlNumber' => $this->controlNumber(),
                    'tradingPartnerServiceId' => $this->payerId($client),
                    'provider' => $this->providerBlock(),
                    'subscriber' => $this->subscriberBlock($client),
                    'encounter' => ['serviceTypeCodes' => ['30']], // 30 = health benefit plan coverage
                ]);
        } catch (\Throwable $e) {
            return $this->result(false, self::STATUS_ERROR, 'eligibility', 'Could not reach Stedi: '.$e->getMessage(), null);
        }

        $body = json_decode($response->body(), true);

        if (! $response->successful()) {
            return $this->result(false, self::STATUS_ERROR, 'eligibility', 'Stedi returned HTTP '.$response->status().'.', $body);
        }

        $status = $this->readActiveStatus($body);

        return $this->result(true, $status, 'eligibility', $this->statusMessage($status, 'eligibility'), $body);
    }

    /**
     * Insurance Discovery — find active coverage when the member ID is missing or
     * the primary check didn't confirm coverage.
     *
     * @return array{ok:bool, status:string, source:?string, coverage_issue:bool, message:string, payload:mixed}
     */
    public function insuranceDiscovery(Client $client): array
    {
        if (! $this->isConfigured()) {
            return $this->result(false, self::STATUS_NOT_CONNECTED, null, 'Stedi not connected.', null);
        }

        try {
            $response = Http::withHeaders(['Authorization' => 'Key '.$this->apiKey()])
                ->acceptJson()
                ->timeout((int) config('services.stedi.timeout', 30))
                ->post($this->baseUrl().config('services.stedi.discovery_path', '/insurance-discovery/check/v1'), [
                    'subscriber' => $this->subscriberBlock($client, false),
                    'provider' => $this->providerBlock(),
                    'encounter' => ['dateOfService' => Carbon::now()->format('Ymd')],
                ]);
        } catch (\Throwable $e) {
            return $this->result(false, self::STATUS_ERROR, 'discovery', 'Could not reach Stedi: '.$e->getMessage(), null);
        }

        $body = json_decode($response->body(), true);

        if (! $response->successful()) {
            return $this->result(false, self::STATUS_ERROR, 'discovery', 'Stedi discovery returned HTTP '.$response->status().'.', $body);
        }

        $status = $this->readActiveStatus($body);
        // Discovery that finds nothing is "not found" rather than "inactive".
        if ($status !== self::STATUS_ACTIVE) {
            $status = self::STATUS_NOT_FOUND;
        }

        return $this->result(true, $status, 'discovery', $this->statusMessage($status, 'discovery'), $body);
    }

    // ---- request builders ----

    protected function memberId(Client $client): ?string
    {
        // member_id carries the Medicaid / MCO member number on the chart.
        $id = trim((string) ($client->member_id ?? ''));

        return $id !== '' ? $id : null;
    }

    protected function payerId(Client $client): string
    {
        // Prefer a payer identifier on the chart; fall back to the configured default.
        $payer = trim((string) ($client->health_plan_id ?? ''));

        return $payer !== '' ? $payer : (string) config('services.stedi.default_payer_id', '');
    }

    /**
     * @return array<string,mixed>
     */
    protected function providerBlock(): array
    {
        $agency = app(\App\Services\AgencyIdentityService::class)->primaryOrganization();

        return array_filter([
            'organizationName' => $agency?->name ?? config('app.name'),
            'npi' => preg_replace('/\D/', '', (string) ($agency?->agency_npi ?? '')),
        ]);
    }

    /**
     * @return array<string,mixed>
     */
    protected function subscriberBlock(Client $client, bool $withMemberId = true): array
    {
        return array_filter([
            'firstName' => $client->first_name,
            'lastName' => $client->last_name,
            'dateOfBirth' => $client->dob ? Carbon::parse($client->dob)->format('Ymd') : null,
            'gender' => $client->gender ? strtoupper(substr($client->gender, 0, 1)) : null,
            'memberId' => $withMemberId ? $this->memberId($client) : null,
        ]);
    }

    protected function controlNumber(): string
    {
        return str_pad((string) random_int(100000000, 999999999), 9, '0', STR_PAD_LEFT);
    }

    // ---- response parsing ----

    /**
     * Best-effort read of active/inactive coverage from a Stedi eligibility or
     * discovery response. Exact shape is confirmed at enrollment.
     */
    protected function readActiveStatus(mixed $body): string
    {
        if (! is_array($body)) {
            return self::STATUS_ERROR;
        }

        if (! empty($body['errors'])) {
            return self::STATUS_ERROR;
        }

        $benefits = $body['benefitsInformation'] ?? $body['coverage'] ?? [];
        if (is_array($benefits)) {
            foreach ($benefits as $b) {
                $code = strtoupper((string) ($b['code'] ?? $b['eligibilityCode'] ?? ''));
                if ($code === '1' || $code === 'ACTIVE' || str_contains($code, 'ACTIVE')) {
                    return self::STATUS_ACTIVE;
                }
                if ($code === '6' || $code === 'INACTIVE' || str_contains($code, 'INACTIVE')) {
                    return self::STATUS_INACTIVE;
                }
            }
        }

        $planStatus = strtolower((string) ($body['planStatus'][0]['statusCode'] ?? $body['status'] ?? ''));
        if (str_contains($planStatus, 'active')) {
            return self::STATUS_ACTIVE;
        }
        if (str_contains($planStatus, 'inactive')) {
            return self::STATUS_INACTIVE;
        }

        return self::STATUS_NOT_FOUND;
    }

    protected function statusMessage(string $status, string $source): string
    {
        return match ($status) {
            self::STATUS_ACTIVE => 'Active coverage confirmed'.($source === 'discovery' ? ' (via Insurance Discovery)' : '').'.',
            self::STATUS_INACTIVE => 'Coverage is inactive for this member.',
            self::STATUS_NOT_FOUND => 'No active coverage found.',
            default => 'Coverage could not be verified.',
        };
    }

    /**
     * @return array{ok:bool, status:string, source:?string, coverage_issue:bool, message:string, payload:mixed}
     */
    protected function result(bool $ok, string $status, ?string $source, string $message, mixed $payload): array
    {
        $coverageIssue = in_array($status, [self::STATUS_INACTIVE, self::STATUS_NOT_FOUND], true);

        return [
            'ok' => $ok,
            'status' => $status,
            'source' => $source,
            'coverage_issue' => $coverageIssue,
            'message' => $message,
            'payload' => $payload,
        ];
    }

    /**
     * Persist a verification result onto the client and log a coverage issue.
     *
     * @param  array{status:string, source:?string, coverage_issue:bool, message:string, payload:mixed}  $result
     */
    public function applyToClient(Client $client, array $result, ?int $userId = null): void
    {
        $client->forceFill([
            'eligibility_status' => $result['status'],
            'eligibility_source' => $result['source'],
            'eligibility_payload' => $result['payload'],
            'eligibility_checked_at' => Carbon::now(),
            'eligibility_coverage_issue' => $result['coverage_issue'],
            // keep the human-facing legacy fields in sync
            'eligibility_result' => match ($result['status']) {
                self::STATUS_ACTIVE => 'Eligible',
                self::STATUS_INACTIVE, self::STATUS_NOT_FOUND => 'Needs review',
                default => $client->eligibility_result,
            },
            'eligibility_verified_date' => $result['status'] === self::STATUS_ACTIVE
                ? Carbon::now()->toDateString()
                : $client->eligibility_verified_date,
        ]);

        if ($userId !== null) {
            $client->eligibility_checked_by = $userId;
        }

        $client->save();

        // Append to the coverage log (skip the "not connected" no-op, which means
        // nothing was actually checked). A real check — active, inactive, not
        // found, or a transport error — is recorded so the history is complete.
        if ($result['status'] !== self::STATUS_NOT_CONNECTED) {
            $coverageActive = match ($result['status']) {
                self::STATUS_ACTIVE => true,
                self::STATUS_INACTIVE, self::STATUS_NOT_FOUND => false,
                default => null, // error / undetermined
            };
            $method = ($result['source'] ?? null) === 'discovery'
                ? \App\Models\CoverageVerification::METHOD_DISCOVERY
                : (($result['source'] ?? null) === 'claimmd'
                    ? \App\Models\CoverageVerification::METHOD_CLAIMMD
                    : ($userId === null ? \App\Models\CoverageVerification::METHOD_SYSTEM : \App\Models\CoverageVerification::METHOD_STEDI));

            \App\Models\CoverageVerification::create([
                'organization_id' => $client->organization_id,
                'client_id' => $client->id,
                'checked_at' => Carbon::now(),
                'method' => $method,
                'coverage_active' => $coverageActive,
                'result' => ucfirst(str_replace('_', ' ', (string) $result['status'])),
                'program' => $client->program_label,
                'checked_by' => $userId ? (\App\Models\User::find($userId)?->name ?? 'User') : 'System (automatic)',
                'note' => $result['message'] ?? null,
                'payload' => $result['payload'] ?? null,
            ]);
        }

        if ($result['coverage_issue']) {
            Log::channel(config('logging.default'))->info('Coverage issue flagged', [
                'client_id' => $client->id,
                'status' => $result['status'],
                'source' => $result['source'],
            ]);
        }
    }
}
