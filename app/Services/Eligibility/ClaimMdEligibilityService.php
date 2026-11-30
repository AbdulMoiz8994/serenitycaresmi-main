<?php

namespace App\Services\Eligibility;

use App\Models\Client;
use App\Services\Billing\ClaimMdClient;
use App\Support\BillingRates;
use Carbon\Carbon;

/**
 * Insurance eligibility (270/271) through Claim.MD. Same result shape as StediEligibilityService so the chart,
 * the monthly re-check and the Eligibility page treat both alike (`applyToClient` is shared).
 *
 * Claim.MD has no insurance discovery: the payer must be known. The payer comes from the client's MCO
 * (the same payer ID billing uses for the 837P). A client without one is "no payer on file", never guessed.
 *
 * The exact shape of Claim.MD's eligibility reply is confirmed on the first real check
 * (`php artisan eligibility:claimmd-probe <client>`); anything we cannot read is reported as an error, never as active.
 */
class ClaimMdEligibilityService
{
    public const STATUS_NO_PAYER = 'no_payer';

    public function __construct(
        protected ClaimMdClient $claimMd,
        protected StediEligibilityService $shared,
    ) {}

    public function isConfigured(): bool
    {
        return $this->claimMd->isConfigured();
    }

    /** The payer ID Claim.MD needs for this client, or '' when none is on file. */
    public function payerId(Client $client): string
    {
        return BillingRates::payerIdForMco($client->mco_name);
    }

    /**
     * @return array<string, string>  the request fields (no AccountKey — the client adds it)
     */
    public function requestFor(Client $client): array
    {
        $agency = app(\App\Services\AgencyIdentityService::class)->primaryOrganization();
        $memberId = trim((string) ($client->health_plan_id ?: $client->member_id));

        return array_filter([
            'ins_name_l' => (string) $client->last_name,
            'ins_name_f' => (string) $client->first_name,
            'ins_dob' => $client->dob ? Carbon::parse($client->dob)->format('Ymd') : null,
            'ins_number' => $memberId !== '' ? $memberId : null,
            'payerid' => $this->payerId($client),
            'pat_rel' => '18',
            'fdos' => now()->format('Ymd'),
            'prov_npi' => preg_replace('/\D/', '', (string) ($agency?->agency_npi ?? '')) ?: null,
            'prov_taxid' => preg_replace('/\D/', '', (string) ($agency?->tax_id_ein ?? '')) ?: null,
        ], fn ($v) => $v !== null && $v !== '');
    }

    /**
     * @return array{ok:bool, status:string, source:?string, coverage_issue:bool, message:string, payload:mixed}
     */
    public function verify(Client $client): array
    {
        if (! $this->isConfigured()) {
            return $this->result(false, StediEligibilityService::STATUS_NOT_CONNECTED, 'Claim.MD is not connected — add the AccountKey in Settings → Credential Vault.', null);
        }

        if ($this->payerId($client) === '') {
            return $this->result(false, self::STATUS_NO_PAYER, 'No payer ID on file for this client\'s plan, so Claim.MD cannot check it.', null);
        }

        $request = $this->requestFor($client);

        if (empty($request['ins_name_l']) || empty($request['ins_dob'])) {
            return $this->result(false, StediEligibilityService::STATUS_ERROR, 'The chart needs a last name and a date of birth for an eligibility check.', null);
        }

        $answer = $this->claimMd->eligibility($request);

        if (! $answer['ok']) {
            return $this->result(false, StediEligibilityService::STATUS_ERROR, 'Eligibility check could not complete: '.$answer['message'], null);
        }

        $status = $this->readStatus($answer['raw'], $message);

        return $this->result(
            $status !== StediEligibilityService::STATUS_ERROR,
            $status,
            $this->statusMessage($status, $message),
            $answer['raw'],
        );
    }

    /**
     * Persist onto the client and the coverage log (shared with the Stedi path).
     *
     * @param  array{status:string, source:?string, coverage_issue:bool, message:string, payload:mixed}  $result
     */
    public function applyToClient(Client $client, array $result, ?int $userId = null): void
    {
        $this->shared->applyToClient($client, $result, $userId);
    }

    /**
     * Read active / inactive from Claim.MD's reply. Anything unclear stays "error" (undetermined) — never "active".
     */
    protected function readStatus(mixed $body, ?string &$message = null): string
    {
        if (! is_array($body)) {
            $message = 'Claim.MD answered in an unexpected format.';

            return StediEligibilityService::STATUS_ERROR;
        }

        foreach (['error', 'Error', 'errors'] as $key) {
            if (! empty($body[$key])) {
                $message = $this->errorText($body[$key]) ?: 'Claim.MD reported an error.';

                return StediEligibilityService::STATUS_ERROR;
            }
        }

        $text = mb_strtolower(json_encode($body, JSON_UNESCAPED_UNICODE) ?: '');

        if (preg_match('/not found|no match|subscriber not|invalid member|unable to (find|locate)/', $text)) {
            return StediEligibilityService::STATUS_NOT_FOUND;
        }
        if (preg_match('/inactive|terminated|no coverage|no active|not active|not eligible|ineligible|coverage ended/', $text)) {
            return StediEligibilityService::STATUS_INACTIVE;
        }
        if (preg_match('/\bactive\b|active coverage|eligible/', $text)) {
            return StediEligibilityService::STATUS_ACTIVE;
        }

        $message = 'Claim.MD answered, but the coverage status could not be read.';

        return StediEligibilityService::STATUS_ERROR;
    }

    /**
     * Claim.MD's error node is a plain string or a list like [{"error_code":..,"error_mess":..,"field":..}].
     * Turn it into one readable line (messages, with the field name when given), at most 250 characters.
     */
    protected function errorText(mixed $error): ?string
    {
        if (is_string($error)) {
            return mb_substr(trim($error), 0, 250) ?: null;
        }

        if (! is_array($error)) {
            return null;
        }

        $parts = [];
        $walk = function (mixed $node) use (&$walk, &$parts): void {
            if (! is_array($node)) {
                return;
            }
            $text = null;
            foreach (['error_mess', 'error_message', 'message', 'msg', 'description', 'text'] as $key) {
                if (isset($node[$key]) && is_string($node[$key]) && trim($node[$key]) !== '') {
                    $text = trim($node[$key]);
                    break;
                }
            }
            if ($text !== null) {
                $field = isset($node['field']) && is_string($node['field']) && $node['field'] !== '' ? ' ('.$node['field'].')' : '';
                $parts[] = $text.$field;

                return;
            }
            foreach ($node as $child) {
                if (is_string($child) && trim($child) !== '') {
                    $parts[] = trim($child);
                } else {
                    $walk($child);
                }
            }
        };
        $walk($error);

        $parts = array_values(array_unique($parts));

        return $parts === [] ? null : mb_substr(implode('; ', array_slice($parts, 0, 3)), 0, 250);
    }

    protected function statusMessage(string $status, ?string $detail): string
    {
        return match ($status) {
            StediEligibilityService::STATUS_ACTIVE => 'Active coverage confirmed (Claim.MD).',
            StediEligibilityService::STATUS_INACTIVE => 'Coverage is inactive for this member (Claim.MD).',
            StediEligibilityService::STATUS_NOT_FOUND => 'No matching member found (Claim.MD).',
            default => $detail ?: 'Coverage could not be verified.',
        };
    }

    /**
     * @return array{ok:bool, status:string, source:?string, coverage_issue:bool, message:string, payload:mixed}
     */
    protected function result(bool $ok, string $status, string $message, mixed $payload): array
    {
        return [
            'ok' => $ok,
            'status' => $status,
            'source' => 'claimmd',
            'coverage_issue' => in_array($status, [StediEligibilityService::STATUS_INACTIVE, StediEligibilityService::STATUS_NOT_FOUND], true),
            'message' => $message,
            'payload' => $payload,
        ];
    }
}
