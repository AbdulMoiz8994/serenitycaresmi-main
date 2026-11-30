<?php

namespace App\Services;

use App\Models\BackgroundCheck;
use App\Models\CaregiverAuditLog;
use App\Support\BackgroundCheckTypes;

/**
 * Owner review of a flagged background check, from Workflow Queues.
 * Mirrors CaregiverController::reviewFlag (the Background Checks page) so the
 * result is identical wherever the decision is made:
 *  - clear: check recorded Clear ("Flag reviewed: not the same person")
 *  - same:  flag kept ("same person confirmed") and the caregiver put On Hold
 * Both write a Check History run and a caregiver audit entry.
 */
class BackgroundFlagReviewService
{
    public function clear(BackgroundCheck $check, ?int $userId = null, ?string $note = null): string
    {
        return $this->decide($check, true, $note);
    }

    public function confirm(BackgroundCheck $check, ?int $userId = null, ?string $note = null): string
    {
        return $this->decide($check, false, $note);
    }

    protected function decide(BackgroundCheck $check, bool $clear, ?string $note): string
    {
        $caregiver = $check->employee;
        $label = BackgroundCheckTypes::label($check->type);

        if (! $caregiver || $check->status !== 'Flagged') {
            return 'There is no open '.$label.' flag for this caregiver any more.';
        }

        $user = auth()->user();
        $who = $user?->name ?: 'Staff';

        app(BackgroundCheckRecorder::class)->record($caregiver, [
            'type' => $check->type,
            'status' => $clear ? 'Clear' : 'Flagged',
            'last_run' => now()->toDateString(),
            'result' => $clear ? 'Flag reviewed: not the same person' : 'Flag reviewed: same person confirmed',
            'note' => 'Reviewed by '.$who.' in Workflow Queues'.($note ? ' · '.$note : ''),
            'report_document_id' => $check->report_document_id,
        ], null, 'Flag review');

        $name = trim($caregiver->first_name.' '.$caregiver->last_name);
        if (! $clear && $caregiver->status !== 'On Hold') {
            $caregiver->forceFill(['status' => 'On Hold'])->save();
        }

        CaregiverAuditLog::create([
            'organization_id' => $caregiver->organization_id,
            'employee_id' => $caregiver->id,
            'actor_name' => trim(($user->first_name ?? '').' '.($user->last_name ?? '')) ?: ($user->name ?? 'System'),
            'actor_role' => $user->role ?? 'Owner',
            'actor_type' => 'human',
            'action' => 'Background check flag reviewed',
            'entity' => 'Background Checks',
            'value_before' => null,
            'value_after' => $label.' · '.($clear ? 'not the same person' : 'same person — On Hold'),
            'detail' => null,
            'source' => 'Workflow Queues',
            'occurred_at' => now(),
        ]);

        return $clear
            ? $label.' flag cleared for '.$name.': not the same person.'
            : $label.' flag confirmed for '.$name.'. '.$name.' is now On Hold.';
    }
}