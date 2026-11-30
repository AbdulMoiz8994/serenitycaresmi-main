<?php

namespace App\Services\Billing;

use App\Models\BillingClaimAudit;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * Reconciles a MICH claim against the Claim.MD clearinghouse — polls claim
 * status/response updates (services/response/) and, when an ERA id is known,
 * pulls the parsed ERA/835 (services/eradata/). Mirrors
 * BillingClaimAvailityStatusService so the two clearinghouse paths behave the
 * same way from the UI.
 *
 * Everything is guarded by ClaimMdClient::isConfigured(): until the AccountKey
 * is set in the Credential Vault, canConnect() is false, no API calls are made,
 * and the UI stays in "connect first" mode. The response/ERA field mapping is
 * intentionally conservative — the exact Claim.MD JSON shape is confirmed at EDI
 * enrollment, so we always store the raw payload and only flip billing fields on
 * an unambiguous accepted/paid/denied signal.
 */
class BillingClaimClaimMdStatusService
{
    public function __construct(protected ClaimMdClient $client) {}

    public function isConfigured(): bool
    {
        return $this->client->isConfigured();
    }

    /**
     * Whether this claim is a candidate for Claim.MD reconciliation at all
     * (MICH, not routed through Availity). Does NOT imply keys are present —
     * pair with isConfigured() before making a live call.
     */
    public function canSync(BillingClaimAudit $audit): bool
    {
        return $audit->usesClaimMd();
    }

    /**
     * @return array{success: bool, status: string, reference_id: ?string, era_id: ?string, raw: mixed, message: ?string}
     */
    public function sync(BillingClaimAudit $audit, ?int $userId = null): array
    {
        if (! $this->canSync($audit)) {
            throw new InvalidArgumentException('This claim is not routed through Claim.MD.');
        }

        if (! $this->isConfigured()) {
            return [
                'success' => false,
                'status' => 'not_connected',
                'reference_id' => $audit->claimmd_reference_id,
                'era_id' => $audit->claimmd_era_id,
                'raw' => null,
                'message' => 'Claim.MD is not connected — add your AccountKey in Settings → Credential Vault.',
            ];
        }

        // 1) Poll claim response/status updates (optionally since a prior ResponseID).
        $response = $this->client->responses($audit->claimmd_reference_id);

        // 2) If we already know an ERA id, pull the parsed ERA/835 for payment detail.
        $era = $audit->claimmd_era_id ? $this->client->eraData($audit->claimmd_era_id) : null;

        $status = $this->normalizeStatus($response['raw'] ?? null, $response['ok'] ?? false);
        $referenceId = $this->firstScalar($response['raw'] ?? null, ['ResponseID', 'response_id', 'batch_id', 'BatchID'])
            ?? $audit->claimmd_reference_id;
        $eraId = $this->firstScalar($response['raw'] ?? null, ['ERAID', 'era_id'])
            ?? $audit->claimmd_era_id;

        $result = [
            'success' => (bool) ($response['ok'] ?? false),
            'status' => $status,
            'reference_id' => $referenceId,
            'era_id' => $eraId,
            'raw' => [
                'response' => $response['raw'] ?? null,
                'era' => $era['raw'] ?? null,
            ],
            'message' => $response['message'] ?? null,
        ];

        $this->applyToAudit($audit, $result, $userId);

        Log::info('Billing claim Claim.MD status synced', [
            'audit_id' => $audit->id,
            'success' => $result['success'],
            'status' => $result['status'],
        ]);

        return $result;
    }

    /**
     * @return array{synced: int, failed: int, skipped: int}
     */
    public function syncPeriod(?int $organizationId, \Carbon\Carbon $period, ?int $userId = null): array
    {
        $counts = ['synced' => 0, 'failed' => 0, 'skipped' => 0];

        if (! $this->isConfigured()) {
            return $counts;
        }

        $query = BillingClaimAudit::query()
            ->whereYear('billing_period', $period->year)
            ->whereMonth('billing_period', $period->month)
            ->where('program_type', BillingClaimAudit::PROGRAM_MICH)
            ->whereNotNull('submitted_at');

        if ($organizationId !== null) {
            $query->where('organization_id', $organizationId);
        }

        foreach ($query->get() as $audit) {
            if (! $this->canSync($audit)) {
                $counts['skipped']++;

                continue;
            }

            try {
                $result = $this->sync($audit, $userId);
                $result['success'] ? $counts['synced']++ : $counts['failed']++;
            } catch (\Throwable $exception) {
                $counts['failed']++;
                Log::warning('Batch Claim.MD status sync failed for audit', [
                    'audit_id' => $audit->id,
                    'message' => $exception->getMessage(),
                ]);
            }
        }

        return $counts;
    }

    /**
     * @param  array{success: bool, status: string, reference_id: ?string, era_id: ?string, raw: mixed, message: ?string}  $result
     */
    protected function applyToAudit(BillingClaimAudit $audit, array $result, ?int $userId): void
    {
        $updates = [
            'claimmd_status' => $result['status'],
            'claimmd_status_payload' => $result['raw'],
            'claimmd_status_checked_at' => now(),
        ];

        if ($userId !== null) {
            $updates['updated_by'] = $userId;
        }

        if (! empty($result['reference_id'])) {
            $updates['claimmd_reference_id'] = $result['reference_id'];
        }

        if (! empty($result['era_id'])) {
            $updates['claimmd_era_id'] = $result['era_id'];
        }

        if ($result['success']) {
            $this->mapStatusToBillingFields($audit, $result, $updates);
        }

        $audit->fill($updates);
        if (isset($updates['billing_status'])) {
            $audit->syncClaimStatusFromBillingStatus();
            $updates['claim_status'] = $audit->claim_status;
        }

        $audit->update($updates);
    }

    /**
     * Only flip billing/payment fields on an unambiguous signal. The Claim.MD
     * JSON shape is confirmed at EDI enrollment, so keep this conservative.
     *
     * @param  array{status: string, raw: mixed}  $result
     * @param  array<string, mixed>  $updates
     */
    protected function mapStatusToBillingFields(BillingClaimAudit $audit, array $result, array &$updates): void
    {
        $normalized = strtolower($result['status']);

        if (in_array($normalized, ['accepted', 'paid'], true)) {
            $updates['billing_status'] = $normalized === 'paid'
                ? BillingClaimAudit::BILLING_PAID
                : BillingClaimAudit::BILLING_SUBMITTED;

            if ($normalized === 'paid') {
                $updates['payment_status'] = BillingClaimAudit::PAYMENT_PAID_FULL;
            }
        } elseif (in_array($normalized, ['rejected', 'denied'], true)) {
            $updates['billing_status'] = BillingClaimAudit::BILLING_DENIED;
            $updates['payment_status'] = BillingClaimAudit::PAYMENT_DENIED;
        } elseif (in_array($normalized, ['pending', 'processing', 'submitted', 'received'], true)) {
            $updates['billing_status'] = BillingClaimAudit::BILLING_PENDING_PAYMENT;
            $updates['payment_status'] = BillingClaimAudit::PAYMENT_PENDING;
        }

        $paidAmount = $this->extractPaidAmount($result['raw']);
        if ($paidAmount !== null && $paidAmount > 0) {
            $updates['paid_amount'] = $paidAmount;
            $updates['balance_amount'] = max((float) ($audit->total_amount ?? 0) - $paidAmount, 0);
        }
    }

    /**
     * Best-effort status normalization from whatever Claim.MD returns.
     */
    protected function normalizeStatus(mixed $raw, bool $ok): string
    {
        if (! $ok) {
            return 'error';
        }

        $value = $this->firstScalar($raw, ['status', 'Status', 'claim_status', 'ClaimStatus', 'accept_status', 'AcceptStatus']);

        if ($value === null) {
            // No explicit status node — treat a successful, error-free poll as received.
            $error = $this->firstScalar($raw, ['error', 'Error', 'errors']);

            return $error ? 'rejected' : 'received';
        }

        $value = strtolower(trim($value));

        return match (true) {
            str_contains($value, 'paid') => 'paid',
            str_contains($value, 'accept') => 'accepted',
            str_contains($value, 'reject'), str_contains($value, 'deny'), str_contains($value, 'denied') => 'rejected',
            str_contains($value, 'pending'), str_contains($value, 'process') => 'pending',
            default => $value ?: 'received',
        };
    }

    protected function extractPaidAmount(mixed $raw): ?float
    {
        if (! is_array($raw)) {
            return null;
        }

        $era = is_array($raw['era'] ?? null) ? $raw['era'] : $raw;

        foreach (['paid_amount', 'PaidAmount', 'payment_amount', 'PaymentAmount', 'amount_paid', 'AmountPaid'] as $key) {
            if (isset($era[$key]) && is_numeric($era[$key])) {
                return (float) $era[$key];
            }
        }

        return null;
    }

    /**
     * @param  array<string>  $keys
     */
    protected function firstScalar(mixed $raw, array $keys): ?string
    {
        if (! is_array($raw)) {
            return null;
        }

        foreach ($keys as $key) {
            if (isset($raw[$key]) && (is_string($raw[$key]) || is_numeric($raw[$key]))) {
                $value = trim((string) $raw[$key]);
                if ($value !== '') {
                    return $value;
                }
            }
        }

        return null;
    }
}
