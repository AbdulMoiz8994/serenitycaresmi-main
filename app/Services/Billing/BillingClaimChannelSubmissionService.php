<?php

namespace App\Services\Billing;

use App\Models\BillingClaimAudit;
use App\Models\User;
use App\Services\BillingClaimAuditWorkflowService;
use App\Services\Mich837PGenerator;
use Carbon\Carbon;

/**
 * Sends a bill through its program's channel.
 *   MICH / ICO -> 837P through Claim.MD (Ali's clearinghouse, Sep 2026).
 *   DHS        -> Home Help invoice to the ASW (+ Sigma queue).
 * Availity is kept only for bills already routed there before the switch.
 */
class BillingClaimChannelSubmissionService
{
    public const CHANNEL_AVAILITY = 'availity';

    public const CHANNEL_CLAIMMD = 'claimmd';

    public const CHANNEL_SIGMA_DHS = 'sigma_dhs';

    public const CHANNEL_UNKNOWN = 'unknown';

    /** DAAA bills are keyed into Compass by hand; never sent electronically. */
    public const CHANNEL_COMPASS = 'compass';

    public function __construct(
        protected BillingClaimSubmissionService $availitySubmissionService,
        protected DhsHomeHelpSubmissionService $dhsSubmissionService,
        protected BillingClaimAvailityStatusService $availityStatusService,
        protected BillingClaimAuditWorkflowService $workflowService,
        protected ClaimMdClient $claimMd,
        protected Mich837PGenerator $mich837,
    ) {}

    public function resolveChannel(BillingClaimAudit $audit): string
    {
        if ($audit->billingProgram() === 'DAAA') {
            return self::CHANNEL_COMPASS;
        }

        if ($audit->program_type === BillingClaimAudit::PROGRAM_MICH) {
            return self::CHANNEL_CLAIMMD;
        }

        if ($audit->isDhs() || $audit->usesSigmaPortal()) {
            return self::CHANNEL_SIGMA_DHS;
        }

        $channel = strtolower((string) $audit->submission_channel);

        if (str_contains($channel, 'sigma') || str_contains($channel, 'home help')) {
            return self::CHANNEL_SIGMA_DHS;
        }

        return self::CHANNEL_UNKNOWN;
    }

    /**
     * @return array{success: bool, channel: string, message: string, reference_id: ?string}
     */
    public function submit(BillingClaimAudit $audit, User $user): array
    {
        $channel = $this->resolveChannel($audit);

        $result = match ($channel) {
            self::CHANNEL_COMPASS => [
                'success' => false,
                'channel' => self::CHANNEL_COMPASS,
                'message' => 'DAAA bills are keyed into Compass by hand. Open the bill and mark it keyed in Compass.',
                'reference_id' => null,
            ],
            self::CHANNEL_CLAIMMD => $this->submitClaimMd($audit),
            self::CHANNEL_AVAILITY => $this->submitAvaility($audit, $user),
            self::CHANNEL_SIGMA_DHS => $this->submitDhs($audit, $user),
            default => [
                'success' => false,
                'channel' => self::CHANNEL_UNKNOWN,
                'message' => 'No submission channel is configured for this claim.',
                'reference_id' => null,
            ],
        };

        if ($result['success']) {
            $this->finalizeSuccessfulSubmission($audit, $user, $result);
        }

        return $result;
    }

    /**
     * @return array{success: bool, channel: string, message: string, reference_id: ?string}
     */
    protected function submitClaimMd(BillingClaimAudit $audit): array
    {
        if (! $this->claimMd->isConfigured()) {
            return [
                'success' => false,
                'channel' => self::CHANNEL_CLAIMMD,
                'message' => 'Claim.MD isn\'t connected yet. Add the Claim.MD account key in Settings → Integrations, then submit again.',
                'reference_id' => null,
            ];
        }

        $client = $audit->client;
        if (! $client) {
            return ['success' => false, 'channel' => self::CHANNEL_CLAIMMD, 'message' => 'This bill has no client.', 'reference_id' => null];
        }

        $month = $audit->billing_period ? Carbon::parse($audit->billing_period) : now();

        try {
            $edi = $this->mich837->forClient($client, $month);
            $edi = is_array($edi) ? (string) ($edi['edi'] ?? $edi['content'] ?? '') : (string) $edi;
            $response = $this->claimMd->submit837($edi, $this->mich837->filename($client, $month));
        } catch (\Throwable $e) {
            return ['success' => false, 'channel' => self::CHANNEL_CLAIMMD, 'message' => 'Claim.MD submission failed: '.$e->getMessage(), 'reference_id' => null];
        }

        if (! $response['ok']) {
            return ['success' => false, 'channel' => self::CHANNEL_CLAIMMD, 'message' => $response['message'], 'reference_id' => $response['reference'] ?? null];
        }

        $audit->claimmd_reference_id = $response['reference'];
        $audit->billing_status = BillingClaimAudit::BILLING_SUBMITTED;
        $audit->billing_route = 'claimmd_837p';
        $audit->submission_channel = '837P → Claim.MD';
        $audit->status_detail = '837P submitted to Claim.MD';
        $audit->syncClaimStatusFromBillingStatus();

        return [
            'success' => true,
            'channel' => self::CHANNEL_CLAIMMD,
            'message' => 'Claim submitted to Claim.MD.',
            'reference_id' => $response['reference'],
        ];
    }

    /**
     * @return array{success: bool, channel: string, message: string, reference_id: ?string}
     */
    protected function submitAvaility(BillingClaimAudit $audit, User $user): array
    {
        try {
            $apiResult = $this->availitySubmissionService->submit($audit);
        } catch (\Throwable $exception) {
            return [
                'success' => false,
                'channel' => self::CHANNEL_AVAILITY,
                'message' => 'Availity submission failed: '.$exception->getMessage(),
                'reference_id' => null,
            ];
        }

        if (! $apiResult['success']) {
            return [
                'success' => false,
                'channel' => self::CHANNEL_AVAILITY,
                'message' => 'Availity rejected the claim submission. Check Availity credentials and claim data.',
                'reference_id' => null,
            ];
        }

        $audit->refresh();

        if ($this->availityStatusService->canSync($audit)) {
            try {
                $this->availityStatusService->sync($audit, $user->id);
            } catch (\Throwable) {
                // Submission succeeded; status sync can be retried separately.
            }
        }

        $audit->billing_status = BillingClaimAudit::BILLING_SUBMITTED;
        $audit->billing_route = 'availity_837p';
        $audit->status_detail = '837P submitted to Availity';
        $audit->syncClaimStatusFromBillingStatus();

        return [
            'success' => true,
            'channel' => self::CHANNEL_AVAILITY,
            'message' => 'Claim submitted to Availity.',
            'reference_id' => $audit->availity_reference_id,
        ];
    }

    /**
     * @return array{success: bool, channel: string, message: string, reference_id: ?string}
     */
    protected function submitDhs(BillingClaimAudit $audit, User $user): array
    {
        $result = $this->dhsSubmissionService->submit($audit, $user);

        return [
            'success' => $result['success'],
            'channel' => self::CHANNEL_SIGMA_DHS,
            'message' => $result['message'],
            'reference_id' => $result['communication_id'] ? (string) $result['communication_id'] : null,
        ];
    }

    /**
     * @param  array{success: bool, channel: string, message: string, reference_id: ?string}  $result
     */
    protected function finalizeSuccessfulSubmission(BillingClaimAudit $audit, User $user, array $result): void
    {
        $audit->submitted_at = now();
        $audit->updated_by = $user->id;

        $events = $audit->lifecycle_events ?? [];
        $events[] = [
            'status' => 'completed',
            'title' => match ($result['channel']) {
                self::CHANNEL_CLAIMMD => '837P submitted to Claim.MD',
                self::CHANNEL_AVAILITY => '837P submitted to Availity',
                self::CHANNEL_SIGMA_DHS => 'DHS invoice emailed to ASW',
                default => 'Claim submitted',
            },
            'date' => now()->format('M j, Y'),
            'detail' => $result['reference_id'] ? 'ref '.$result['reference_id'] : '',
        ];
        $audit->lifecycle_events = $events;

        $this->workflowService->appendActivity(
            $audit,
            'Claim submitted via '.$result['channel'],
            $user->id,
            $result['message']
        );

        $audit->save();
    }
}
