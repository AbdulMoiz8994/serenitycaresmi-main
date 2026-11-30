<?php

namespace App\Services\Billing;

use App\Models\BillingClaimAudit;
use App\Models\Client;
use App\Models\ClientRequest;
use App\Services\BillingClaimAuditWorkflowService;

/**
 * "Request status" on a sent bill — by hand from the page, or automatically
 * by the AI follow-up at 14, 30, 45 and 60 days after sending.
 *
 *  DHS  -> a status email to the client's ASW, staged the same way as the
 *          client-chart request (a ClientRequest draft; nothing sends until
 *          email delivery is configured).
 *  MICH -> a live claim-status check in Claim.MD (276/277) when connected;
 *          otherwise it is logged as waiting for the Claim.MD connection.
 *
 * Every request is logged on the bill (status_requested_at, count, activity).
 */
class BillingStatusRequestService
{
    public const FOLLOW_UP_DAYS = [14, 30, 45, 60];

    public function __construct(
        protected BillingClaimAuditWorkflowService $workflow,
        protected BillingClaimClaimMdStatusService $claimMdStatus,
    ) {}

    /**
     * @return array{ok: bool, message: string}
     */
    public function request(BillingClaimAudit $audit, ?int $userId, string $by = 'you'): array
    {
        if (! in_array($audit->effectiveClaimStatus(), [BillingClaimAudit::STATUS_AWAITING_PAYMENT, BillingClaimAudit::STATUS_SUBMITTED], true)) {
            return ['ok' => false, 'message' => 'Only bills that were sent and aren\'t paid yet can be asked about.'];
        }

        $result = $audit->billingProgram() === 'DHS'
            ? $this->emailAsw($audit, $userId)
            : $this->checkClaimMd($audit, $userId);

        $audit->status_requested_at = now();
        $audit->status_request_count = (int) ($audit->status_request_count ?? 0) + 1;
        $this->workflow->appendActivity($audit, 'Status requested ('.$by.')', $userId, $result['message']);
        $audit->save();

        return $result;
    }

    /**
     * Which follow-up is due for this bill today (null = none): the latest of
     * 14 / 30 / 45 / 60 days the bill has passed, asked once. A bill sent long
     * ago gets one request (its 60-day one), not a burst of catch-up requests.
     */
    public function followUpDue(BillingClaimAudit $audit): ?int
    {
        if (! $audit->submitted_at) {
            return null;
        }
        $age = (int) $audit->submitted_at->diffInDays(now());
        $due = null;
        foreach (self::FOLLOW_UP_DAYS as $day) {
            if ($age >= $day) {
                $due = $day;
            }
        }
        if ($due === null) {
            return null;
        }
        // Already asked on or after this milestone (by the AI or by hand)?
        if ($audit->status_requested_at && $audit->status_requested_at->gte($audit->submitted_at->copy()->addDays($due))) {
            return null;
        }

        return $due;
    }

    protected function emailAsw(BillingClaimAudit $audit, ?int $userId): array
    {
        $client = Client::withoutGlobalScopes()->with('contacts')->find($audit->client_id);
        if (! $client) {
            return ['ok' => false, 'message' => 'This bill has no client.'];
        }

        $worker = method_exists($client, 'aswContact') ? ($client->aswContact() ?? (method_exists($client, 'caseCoordinator') ? $client->caseCoordinator() : null)) : null;
        $email = optional($worker)->email;
        if (! $email) {
            return ['ok' => false, 'message' => 'No Adult Services Worker email on '.trim($client->first_name.' '.$client->last_name).'\'s chart. Add one, then request again.'];
        }

        $name = trim($client->first_name.' '.$client->last_name);
        $period = optional($audit->billing_period)->format('F Y');
        $subject = 'Home Help payment status — '.$name.' ('.($audit->claim_number ?: $audit->invoice_number ?: $period).')';
        $body = 'Hello'.($worker?->name ? ' '.$worker->name : '').",\n\n"
            ."Could you please provide a status update on the Home Help invoice for {$name} for {$period}"
            .' (billed $'.number_format((float) $audit->total_amount, 2).')'
            .($audit->submitted_at ? ', sent '.$audit->submitted_at->format('M j, Y') : '').'? '
            ."We're confirming whether it has been processed and paid.\n\nThank you,\n"
            .(optional(\App\Models\User::find($userId))->name ?? '')."\n".($client->organization?->name ?: config('app.name'));

        ClientRequest::create([
            'organization_id' => $client->organization_id,
            'client_id' => $client->id,
            'coordinator_id' => $worker?->id,
            'template' => 'BillingStatus',
            'method' => 'Email',
            'delivery_method' => 'email',
            'recipient_type' => 'asw',
            'recipient_email' => $email,
            'subject' => $subject,
            'body_snapshot' => $body,
            'status' => ClientRequest::STATUS_DRAFT,
            'sent_by' => $userId,
            'notes' => "Payment-status request for {$name} ({$period}) to ASW <{$email}>, from Billing & Claims.",
        ]);

        return ['ok' => true, 'message' => 'Status email to the ASW'.($worker?->name ? ' ('.$worker->name.')' : '').' is ready in Communications. It sends once email delivery is set up.'];
    }

    protected function checkClaimMd(BillingClaimAudit $audit, ?int $userId): array
    {
        try {
            if (method_exists($this->claimMdStatus, 'canSync') && $this->claimMdStatus->canSync($audit)) {
                $this->claimMdStatus->sync($audit, $userId);
                $audit->refresh();

                return ['ok' => true, 'message' => 'Claim.MD status: '.($audit->claimMdStatusLabel() ?? 'checked').'.'];
            }
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Claim.MD check failed: '.$e->getMessage()];
        }

        return ['ok' => true, 'message' => 'Logged. Claim.MD isn\'t connected yet, so the live status check runs once the account key is added.'];
    }
}
