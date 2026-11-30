<?php

namespace App\Services;

use App\Models\AgentActivity;
use App\Models\CaregiverAssignment;
use App\Models\Client;
use App\Models\ClientRequest;
use Carbon\Carbon;

/**
 * Live-In Exemption expiry monitor.
 *
 * An approved exemption must be re-verified every 6 months (exemption_renew_at =
 * approval + 6 months). When that date passes, the exemption has lapsed: a fresh
 * blank form has to be signed, uploaded and scanned before a new request is sent.
 *
 * This service DETECTS that lapse and LOGS it — it never auto-sends anything and
 * never silently changes EVV / payroll. It:
 *   (a) writes a history entry into the exemption "Send log" (a ClientRequest row
 *       flagged as a system expiry event), visible on the Caregiver tab;
 *   (b) records the event in the AI Agents activity log so it shows in metrics.
 *
 * It runs two ways: opportunistically when a client chart is opened (evaluate),
 * and on a daily scheduled sweep across every client (sweep). Both are idempotent
 * — one expiry entry per renewal cycle.
 */
class ExemptionExpiryService
{
    public const AGENT_SLUG = 'exemption-monitor';

    /**
     * Check a single client's active assignment and log the expiry once if it has
     * lapsed. Safe to call on every page load — never throws, never duplicates.
     */
    public function evaluate(Client $client): void
    {
        try {
            $assignment = $client->active_assignment;
            if (! $assignment || ! $assignment->isExemptionExpired()) {
                return;
            }
            $this->logExpiry($client, $assignment);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * Daily sweep across all approved, expired exemptions. Returns the number of
     * NEW expiry events logged this run.
     */
    public function sweep(): int
    {
        $today = Carbon::today()->toDateString();

        $assignments = CaregiverAssignment::query()
            ->where('status', 'Active')
            ->whereRaw('LOWER(live_in_exemption) = ?', ['approved'])
            ->whereNotNull('exemption_renew_at')
            ->whereDate('exemption_renew_at', '<', $today)
            ->with('client')
            ->get();

        $logged = 0;
        foreach ($assignments as $assignment) {
            $client = $assignment->client;
            if (! $client) {
                continue;
            }
            try {
                if ($this->logExpiry($client, $assignment)) {
                    $logged++;
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $logged;
    }

    /**
     * Log a single expiry event, guarded so it fires once per renewal cycle.
     * Returns true when a NEW event was written, false when already logged.
     */
    protected function logExpiry(Client $client, CaregiverAssignment $assignment): bool
    {
        $renew = $assignment->exemption_renew_at;
        if (! $renew) {
            return false;
        }
        $renewKey = $renew->toDateString();
        $subject = "Live-in exemption expired (renewal due {$renewKey})";

        // Idempotency: one system expiry row per renewal date. When the exemption
        // is renewed a new, later renew date is set — so the next lapse logs again.
        $already = ClientRequest::where('client_id', $client->id)
            ->where('template', 'LiveInExemption')
            ->where('method', 'System')
            ->where('subject', $subject)
            ->exists();

        if ($already) {
            return false;
        }

        $cgName = optional($assignment->employee)->first_name
            ? trim($assignment->employee->first_name.' '.$assignment->employee->last_name)
            : 'the live-in caregiver';
        $clName = trim(($client->first_name ?? '').' '.($client->last_name ?? ''));

        ClientRequest::create([
            'organization_id' => $client->organization_id,
            'client_id' => $client->id,
            'template' => 'LiveInExemption',
            'method' => 'System',
            'delivery_method' => 'system',
            'recipient_type' => 'system',
            'subject' => $subject,
            'body_snapshot' => "The live-in caregiver exemption for {$clName} ({$cgName}) lapsed on "
                .$renew->format('F j, Y').'. A renewal is required: download a fresh blank exemption form, '
                .'have it signed, upload/scan it, then send a new request to the worker on file. '
                .'The next request stays blocked until the renewed, signed form is on file.',
            'status' => 'expired',
            'notes' => 'Flagged automatically by the exemption monitor. No message was sent — this is a '
                .'renewal reminder only.',
        ]);

        AgentActivity::record(
            self::AGENT_SLUG,
            'Flagged live-in exemption for renewal',
            AgentActivity::STATUS_ESCALATED,
            [
                'subject' => $assignment,
                'organization_id' => $client->organization_id,
                'detail' => "Exemption for {$clName} expired ".$renew->format('M j, Y')
                    .' — renewal paperwork required before the next request can be sent.',
            ]
        );

        return true;
    }
}
