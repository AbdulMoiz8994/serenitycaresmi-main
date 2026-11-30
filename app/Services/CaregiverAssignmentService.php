<?php

namespace App\Services;

use App\Models\CaregiverAssignment;
use App\Models\Client;
use App\Models\Employee;
use App\Models\Schedule;

class CaregiverAssignmentService
{
    /**
     * Assign a caregiver to a client, ending any other active assignment.
     */
    public function assignToClient(
        Client $client,
        int $employeeId,
        ?string $relationship = null,
        bool $liveIn = false,
        ?string $assignedSince = null,
        ?string $liveInExemption = null,
    ): CaregiverAssignment {
        $caregiver = Employee::withoutGlobalScopes()->findOrFail($employeeId);

        CaregiverAssignment::query()
            ->where('client_id', $client->id)
            ->where('status', 'Active')
            ->whereNull('ended_at')
            ->update([
                'status' => 'Ended',
                'ended_at' => now()->toDateString(),
            ]);

        $exemption = $liveInExemption ?: 'Not exempt';
        $isExempt = strcasecmp($exemption, 'Approved') === 0;

        $assignment = CaregiverAssignment::create([
            'organization_id'   => $client->organization_id,
            'employee_id'       => $employeeId,
            'client_id'         => $client->id,
            'relationship'      => $relationship,
            'live_in'           => $liveIn,
            'live_in_exemption' => $exemption,
            'evv_status'        => $isExempt ? 'Exempt (live-in)' : 'Active',
            'status'            => 'Active',
            // Defaults to today; can be backdated for prior service.
            'assigned_since'    => $assignedSince ?: now()->toDateString(),
        ]);

        // The assignment is the source of truth; mirror EVV onto the client so
        // the Compliance tab (which reads client.evv_status) reflects it.
        $client->update([
            'evv_status'         => $assignment->evvStatusForClient(),
            'lives_with_caregiver' => $liveIn,
        ]);

        $client->employees()->syncWithoutDetaching([$employeeId]);

        return $assignment;
    }

    /**
     * End an active assignment from EITHER side (caregiver profile or client
     * profile) with a single code path, so the two always stay in sync:
     *   - marks the assignment Ended (with date + optional reason),
     *   - unlinks the caregiver from the client (the primary-caregiver lookup
     *     falls back to this pivot, so it must be detached),
     *   - resets the client's EVV mirror when they have no other active caregiver,
     *   - writes a clear record on BOTH the client's audit trail and the
     *     caregiver's audit trail.
     */
    public function endAssignment(CaregiverAssignment $assignment, ?string $endedAt = null, ?string $reason = null): void
    {
        $endDate = $endedAt ? \Carbon\Carbon::parse($endedAt) : now();
        $reason = $reason ? trim($reason) : null;

        $caregiver = $assignment->employee
            ?: Employee::withoutGlobalScopes()->find($assignment->employee_id);
        $client = $assignment->client;

        $assignment->update([
            'status'       => 'Ended',
            'ended_at'     => $endDate->toDateString(),
            'ended_reason' => $reason,
        ]);

        // ── Client side ──────────────────────────────────────────────────────
        if ($client && $caregiver) {
            $client->employees()->detach($caregiver->id);

            $clientStillHasActive = CaregiverAssignment::query()
                ->where('client_id', $client->id)
                ->where('status', 'Active')
                ->whereNull('ended_at')
                ->exists();
            if (! $clientStillHasActive) {
                $client->update([
                    'evv_status'           => 'Required — clock in / out',
                    'lives_with_caregiver' => false,
                ]);
            }

            $desc = trim($caregiver->first_name.' '.$caregiver->last_name)
                .' ended as caregiver on '.$endDate->format('M j, Y').'.';
            if ($reason) {
                $desc .= ' Reason: '.$reason;
            }
            \App\Models\ActivityLog::create([
                'organization_id' => $client->organization_id,
                'user_id'         => auth()->id(),
                'action'          => 'Caregiver assignment ended',
                'subject_type'    => Client::class,
                'subject_id'      => $client->id,
                'description'     => $desc,
                'properties'      => [],
                'ip_address'      => \Illuminate\Support\Facades\Request::ip(),
            ]);
        }

        // ── Caregiver side ───────────────────────────────────────────────────
        if ($caregiver) {
            \App\Models\CaregiverAuditLog::create([
                'organization_id' => $caregiver->organization_id,
                'employee_id'     => $caregiver->id,
                'actor_name'      => trim((auth()->user()->first_name ?? '').' '.(auth()->user()->last_name ?? '')) ?: 'System',
                'actor_role'      => auth()->user()->role ?? 'Owner',
                'actor_type'      => 'human',
                'action'          => 'Assignment ended',
                'entity'          => 'Client Assignments',
                'value_before'    => optional($client)->first_name,
                'value_after'     => 'Ended '.$endDate->format('M j, Y').($reason ? ' · '.$reason : ''),
                'detail'          => null,
                'source'          => 'App (web)',
                'occurred_at'     => now(),
            ]);
        }
    }

    /**
     * When a care visit is scheduled for an unassigned client, confirm the caregiver assignment.
     */
    public function confirmFromCareVisit(Schedule $schedule): bool
    {
        if ($schedule->event_type !== Schedule::EVENT_CARE_VISIT) {
            return false;
        }

        if (! $schedule->client_id || ! $schedule->employee_id) {
            return false;
        }

        $client = Client::withoutGlobalScopes()->find($schedule->client_id);

        if (! $client) {
            return false;
        }

        $activeAssignment = CaregiverAssignment::query()
            ->where('client_id', $client->id)
            ->where('status', 'Active')
            ->whereNull('ended_at')
            ->first();

        if ($activeAssignment) {
            if ((int) $activeAssignment->employee_id === (int) $schedule->employee_id) {
                $client->employees()->syncWithoutDetaching([$schedule->employee_id]);

                return false;
            }

            return false;
        }

        $caregiver = Employee::withoutGlobalScopes()->find($schedule->employee_id);
        $liveIn = (bool) ($caregiver?->live_in ?? false);

        $this->assignToClient($client, (int) $schedule->employee_id, null, $liveIn);

        return true;
    }
}
