<?php

namespace App\Services;

use App\Models\Employee;
use App\Support\BackgroundCheckTypes;
use Carbon\Carbon;

/**
 * Turns a caregiver's REAL background_checks rows into the display shape the
 * client Caregiver tab (and the Demographics "At a glance" line) need — instead
 * of the hard-coded, always-green sample the tab used to show.
 *
 * Reads the same data the standalone Background Checks module reads
 * (Employee::backgroundChecks), so the two screens can never disagree.
 */
class CaregiverCheckSummary
{
    /**
     * The standard Michigan home-care checks, in display order.
     * Labels and cadences come straight from BackgroundCheckTypes so this client
     * chart can never drift from the caregiver Background Checks tab.
     *
     * @return array<string, array{label: string, cadence: string}>
     */
    public static function standard(): array
    {
        $out = [];
        foreach (BackgroundCheckTypes::TYPES as $key => $meta) {
            $out[$key] = ['label' => $meta['label'], 'cadence' => $meta['cadence']];
        }

        return $out;
    }

    /** Statuses that mean the check is satisfied (green). */
    protected array $clearStatuses = ['clear', 'approved', 'associated', 'assoc.', 'on file', 'exempted', 'passed'];

    /**
     * Per-check rows for the Caregiver tab.
     *
     * @return array<int, array<string, mixed>>
     */
    public function rows(?Employee $caregiver): array
    {
        if (! $caregiver) {
            return [];
        }

        $byType = $caregiver->backgroundChecks->keyBy('type');
        $standard = self::standard();
        $rows = [];

        foreach ($standard as $type => $meta) {
            $check = $byType->get($type);
            $rows[] = $this->row($type, $meta['label'], $meta['cadence'], $check, $type === 'CHAMPS' ? ($caregiver->champs_provider_id ?: $check?->provider_id) : null);
        }

        // Any custom / extra checks the caregiver has on file beyond the four standard ones.
        foreach ($caregiver->backgroundChecks as $check) {
            if (! array_key_exists((string) $check->type, $standard)) {
                $rows[] = $this->row($check->type, $check->label ?: $check->type, $check->cadence ?: 'As needed', $check);
            }
        }

        return $rows;
    }

    /**
     * One-line overall summary for the Demographics "At a glance" card.
     */
    public function overall(?Employee $caregiver): string
    {
        if (! $caregiver) {
            return 'no caregiver assigned';
        }

        $rows = $this->rows($caregiver);
        $onFile = collect($rows)->filter(fn ($r) => $r['onFile']);

        if ($onFile->isEmpty()) {
            return 'not yet on file — record checks on the Caregiver tab';
        }

        if ($onFile->contains(fn ($r) => $r['tone'] === 'red')) {
            return 'action needed — a check has flagged';
        }

        $pending = $onFile->filter(fn ($r) => $r['tone'] !== 'green');
        if ($pending->isNotEmpty()) {
            return 'in progress — '.$pending->pluck('name')->implode(', ').' pending';
        }

        return 'all current ('.$onFile->pluck('name')->implode(', ').')';
    }

    /**
     * @return array<string, mixed>
     */
    protected function row(string $type, string $name, string $cadence, $check, ?string $pid = null): array
    {
        // CHAMPS passes on a Provider ID (Ali, Sep 2026) — it never "expires".
        if ($type === 'CHAMPS' && $pid && (! $check || strtolower((string) $check->status) !== 'flagged')) {
            return [
                'type' => $type, 'name' => $name, 'cadence' => $cadence,
                'status' => 'Provider ID '.$pid, 'tone' => 'green',
                'date' => $check && $check->last_run ? Carbon::parse($check->last_run)->format('M j, Y') : null,
                'nextDue' => null, 'clear' => true, 'onFile' => true, 'overdue' => false, 'dueSoon' => false,
                'report' => $check?->report_document_id,
            ];
        }
        if ($type === 'CHAMPS' && $check && ! $pid && ! $check->is_exempt && in_array(strtolower((string) $check->status), $this->clearStatuses, true)) {
            return [
                'type' => $type, 'name' => $name, 'cadence' => $cadence,
                'status' => 'No Provider ID', 'tone' => 'amber',
                'date' => $check->last_run ? Carbon::parse($check->last_run)->format('M j, Y') : null,
                'nextDue' => null, 'clear' => false, 'onFile' => true, 'overdue' => false, 'dueSoon' => false,
                'report' => $check->report_document_id,
            ];
        }

        if (! $check) {
            return [
                'type' => $type,
                'name' => $name,
                'cadence' => $cadence,
                'status' => 'Not on file',
                'tone' => 'gray',
                'date' => null,
                'nextDue' => null,
                'clear' => false,
                'onFile' => false,
                'report' => null,
            ];
        }

        $status = trim((string) ($check->status ?: ''));
        $isExempt = (bool) $check->is_exempt;
        $isClear = $isExempt || in_array(strtolower($status), $this->clearStatuses, true) || (bool) $check->provider_id;
        $isFlagged = strtolower($status) === 'flagged';

        // Recurring re-check tracking: SAM.gov / OIG are monthly, ICHAT annual.
        // Even a previously-cleared check needs re-running once its next_due passes.
        // Due date = last run + the check's cadence (stored dates can drift).
        $dueAt = $check->last_run ? BackgroundCheckTypes::nextDue($type, $check->last_run) : null;
        $dueAt = $dueAt ?: ($check->next_due ? Carbon::parse($check->next_due) : null);
        $overdue = ! $isExempt && $dueAt && $dueAt->isPast();
        $dueSoon = ! $isExempt && ! $overdue && $dueAt
            && $dueAt->lte(Carbon::now()->addDays(14));

        $tone = 'amber';
        $statusLabel = $isExempt ? 'Exempt' : ($status ?: 'Enrolling');
        if ($isFlagged) {
            $tone = 'red';
        } elseif ($isClear && $overdue) {
            $tone = 'amber';
            $statusLabel = 'Due for renewal';
        } elseif ($isClear && $dueSoon) {
            $tone = 'amber';
            $statusLabel = 'Due soon';
        } elseif ($isClear) {
            $tone = 'green';
        }

        $date = $check->last_run ? Carbon::parse($check->last_run)->format('M j, Y') : null;

        return [
            'type' => $type,
            'name' => $name,
            'cadence' => $cadence,
            'status' => $statusLabel,
            'tone' => $tone,
            'date' => $date,
            'nextDue' => $dueAt ? $dueAt->format('M j, Y') : null,
            'clear' => $isClear && ! $overdue,
            'onFile' => true,
            'overdue' => $overdue,
            'dueSoon' => $dueSoon,
            'report' => $check->report_document_id,
        ];
    }
}
