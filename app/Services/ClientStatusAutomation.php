<?php

namespace App\Services;

use App\Models\Client;
use App\Models\ClientStatusHistory;
use App\Models\Status;
use Carbon\Carbon;

/**
 * Automatic, PA-driven client status transitions.
 *
 *  - A MICH (waiver) client whose Prior Authorization has EXPIRED with no active
 *    authorization on file is moved from Active → On Hold (billing can't run
 *    without a valid PA).
 *  - An On-Hold client that was auto-held for an expired PA, and now has an
 *    active PA again, is moved back On Hold → Active.
 *
 * DHS (Home Help) has no PA expiry (reassessment only), so DHS clients are never
 * auto-held here. Terminal / manual states (Discharged, Deceased, Denied,
 * Pending) are never overridden. Every change is written to the status history
 * as "System (automatic)".
 *
 * NOTE: hospitalization-driven holds are intentionally NOT handled here — there
 * is no live "currently hospitalized" signal in the data model yet (compliance
 * hospital days are recorded month-end, retrospectively). That trigger can be
 * added once a live admit/discharge input exists.
 */
class ClientStatusAutomation
{
    private const AUTO_HOLD_REASON = 'Prior authorization expired';
    private const AUTO_ACTIVE_REASON = 'Active prior authorization on file';
    private const PROTECTED_STATUSES = ['Discharged', 'Deceased', 'Denied', 'Pending'];

    /**
     * Evaluate and apply the PA-driven status for a client.
     *
     * @return string|null the new status name if it changed, else null
     */
    public function evaluate(Client $client): ?string
    {
        if ($client->program_label !== 'MICH') {
            return null;
        }

        $current = $client->statusRecord?->name ?? $client->status ?? 'Pending';
        if (in_array($current, self::PROTECTED_STATUSES, true)) {
            return null;
        }

        $auth = $client->currentAuthorization();
        $hasActiveAuth = $auth && ! $auth->is_expired;
        $paExpired = $auth && $auth->is_expired;

        if ($current === 'Active' && $paExpired && ! $hasActiveAuth) {
            return $this->apply($client, $current, 'On Hold', self::AUTO_HOLD_REASON);
        }

        if ($current === 'On Hold' && $hasActiveAuth && $this->lastReason($client) === self::AUTO_HOLD_REASON) {
            return $this->apply($client, $current, 'Active', self::AUTO_ACTIVE_REASON);
        }

        return null;
    }

    private function lastReason(Client $client): ?string
    {
        return ClientStatusHistory::where('client_id', $client->id)->latest('id')->value('reason');
    }

    private function apply(Client $client, string $from, string $to, string $reason): string
    {
        $status = Status::where('entity_type', 'Client')->where('name', $to)->first();

        ClientStatusHistory::create([
            'client_id' => $client->id,
            'from_status' => $from,
            'to_status' => $to,
            'effective_date' => Carbon::now()->toDateString(),
            'reason' => $reason,
            'note' => 'Automatic status update.',
            'changed_by' => null,
            'changed_by_name' => 'System (automatic)',
        ]);

        $client->forceFill(['status' => $to, 'status_id' => $status?->id])->save();

        return $to;
    }
}
