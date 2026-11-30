<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\Task;
use App\Support\BackgroundCheckTypes;
use Carbon\Carbon;

/**
 * The background-check rules in one place (Ali, Sep 2026), used by the
 * Background Checks page, the reminders command and the assignment warning.
 *
 *   CHAMPS        – passes when a Provider ID is on file (with the association date).
 *   ICHAT         – required once a caregiver is assigned a client; valid one year
 *                   from the run date; renewal reminder 30 days before it expires.
 *   SAM.gov, OIG, sex-offender registry
 *                 – monthly, automatic on the 1st; due one month after the last clear run.
 *   Flags         – never auto-hold; must be reviewed within 7 days.
 */
class BackgroundCheckStatus
{
    public const MONTHLY = ['SAM', 'OIG', 'NSOPW'];

    public const ICHAT_REMIND_DAYS = 30;

    public const FLAG_REVIEW_DAYS = 7;

    /** Display names for the checks a caregiver can be missing. */
    public const NAMES = [
        'flag' => 'Flag review',
        'champs' => 'CHAMPS Provider ID',
        'ichat' => 'ICHAT',
        'sam' => 'SAM.gov',
        'oig' => 'OIG',
        'nsopw' => 'Sex-offender registry',
    ];

    /**
     * Full status for one caregiver. The caregiver's backgroundChecks and
     * clients relations should be loaded.
     *
     * @return array<string, mixed>
     */
    public function evaluate(Employee $c, ?Carbon $today = null, ?bool $assigned = null): array
    {
        $today = ($today ?: now())->copy()->startOfDay();
        $checks = $c->backgroundChecks->keyBy('type');

        if ($assigned === null) {
            $assigned = $c->clients->contains(fn ($x) => in_array(strtolower((string) $x->status), ['active', 'pending'], true));
        }

        $champs = $this->champsCell($c, $checks->get('CHAMPS'));
        $ichat = $this->ichatCell($checks->get('ICHAT'), $assigned, $today);
        $sam = $this->monthlyCell($checks->get('SAM'), $today);
        $oig = $this->monthlyCell($checks->get('OIG'), $today);
        $nsopw = $this->monthlyCell($checks->get('NSOPW'), $today);

        $flag = null;
        foreach (['CHAMPS', 'ICHAT', 'SAM', 'OIG', 'NSOPW'] as $t) {
            $b = $checks->get($t);
            if ($b && $b->status === 'Flagged') {
                $since = $b->last_run ? Carbon::parse($b->last_run)->startOfDay() : $today;
                $reviewBy = $since->copy()->addDays(self::FLAG_REVIEW_DAYS);
                $flag = [
                    'type' => $t,
                    'check_id' => $b->id,
                    'label' => BackgroundCheckTypes::label($t),
                    'on' => $since->format('M j, Y'),
                    'result' => $b->result ?: 'Possible match',
                    'report' => $b->report_document_id ? route('documents.download', $b->report_document_id) : null,
                    'review_by' => $reviewBy->format('M j, Y'),
                    'review_by_date' => $reviewBy->toDateString(),
                    'overdue_days' => $reviewBy->lt($today) ? (int) $reviewBy->diffInDays($today) : 0,
                ];
                break;
            }
        }

        $missing = [];
        if ($flag) {
            $missing[] = 'flag';
        }
        if ($champs['state'] !== 'pass') {
            $missing[] = 'champs';
        }
        if ($ichat['required'] && ! in_array($ichat['state'], ['ok', 'due'], true)) {
            $missing[] = 'ichat';
        }
        foreach (['sam' => $sam, 'oig' => $oig, 'nsopw' => $nsopw] as $k => $cell) {
            if ($cell['state'] !== 'ok') {
                $missing[] = $k;
            }
        }

        // Fully cleared: Provider ID, ICHAT (when required), a clear result on
        // file for each monthly check and no open flag. A monthly run that is
        // merely overdue (the automatic run missed) doesn't undo it.
        $cleared = ! $flag
            && $champs['state'] === 'pass'
            && (! $ichat['required'] || in_array($ichat['state'], ['ok', 'due'], true))
            && in_array($sam['state'], ['ok', 'overdue'], true)
            && in_array($oig['state'], ['ok', 'overdue'], true)
            && in_array($nsopw['state'], ['ok', 'overdue'], true);

        return [
            'champs' => $champs,
            'ichat' => $ichat,
            'sam' => $sam,
            'oig' => $oig,
            'nsopw' => $nsopw,
            'flag' => $flag,
            'missing' => $missing,
            'ichat_due' => $ichat['state'] === 'due',
            'cleared' => $cleared,
        ];
    }

    /**
     * What stands between this caregiver and a first visit — used to warn at
     * assignment. Only real gaps count: an open flag, no Provider ID, no valid
     * ICHAT, or a monthly check that has never come back clear.
     *
     * @return array<int, string>
     */
    public function gapsBeforeFirstVisit(Employee $c): array
    {
        $c->loadMissing(['backgroundChecks', 'clients']);
        $s = $this->evaluate($c, null, true);
        $gaps = [];
        if ($s['flag']) {
            $gaps[] = $s['flag']['label'].' flag to review';
        }
        if ($s['champs']['state'] !== 'pass') {
            $gaps[] = 'CHAMPS Provider ID';
        }
        if (! in_array($s['ichat']['state'], ['ok', 'due'], true)) {
            $gaps[] = 'ICHAT';
        }
        foreach (['sam' => 'SAM.gov', 'oig' => 'OIG', 'nsopw' => 'sex-offender registry'] as $k => $name) {
            if (in_array($s[$k]['state'], ['never', 'flag'], true)) {
                $gaps[] = $name;
            }
        }

        return $gaps;
    }

    /**
     * Warn at assignment: returns the warning text (or null when everything
     * is on file) and opens one follow-up task in Workflow Queues.
     */
    public function assignmentWarning(Employee $caregiver, ?int $clientId = null): ?string
    {
        $gaps = $this->gapsBeforeFirstVisit($caregiver->fresh(['backgroundChecks', 'clients']) ?? $caregiver);
// CHAMPS Provider IDs are a DHS Home Help requirement (the caregiver is the
// enrolled provider). MICH / MCO care is billed under the agency's NPI, so a
// missing CHAMPS ID is not a gap when the client being assigned is not DHS.
if ($clientId && ($assignClient = \App\Models\Client::withoutGlobalScopes()->find($clientId)) && $assignClient->program_label !== 'DHS') {
$gaps = array_values(array_filter($gaps, fn ($g) => $g !== 'CHAMPS Provider ID'));
}
if (! $gaps) {
return null;
}

        $name = trim($caregiver->first_name.' '.$caregiver->last_name);
        $list = $this->humanList($gaps);

        $this->openTask(
            $caregiver->organization_id,
            'Finish background checks — '.$name,
            $name.' was assigned a client but is missing: '.$list.'. Record them on the Background Checks page before the first visit.',
            now()->addDays(7)->toDateString(),
            Task::PRIORITY_HIGH,
            $caregiver->id,
            $clientId,
            'background-checks:assignment',
            $caregiver->id,
        );

        return 'Heads up: '.$name.' is missing '.$list.'. Record '.(count($gaps) === 1 ? 'it' : 'them').' before the first visit — a task was added to Workflow Queues.';
    }

    /** @param array<int, string> $items */
    public function humanList(array $items): string
    {
        if (count($items) <= 1) {
            return implode('', $items);
        }

        return implode(', ', array_slice($items, 0, -1)).' and '.end($items);
    }

    /**
     * Open (or refresh) one system task, keyed by related_type + related_id, so
     * a daily run never creates duplicates. Returns true when a task was created.
     */
    public function openTask(?int $orgId, string $title, string $description, ?string $dueDate, string $priority, ?int $employeeId, ?int $clientId, string $relatedType, int $relatedId): bool
    {
        $existing = Task::withoutGlobalScopes()
            ->where('source', Task::SOURCE_SYSTEM)
            ->where('related_type', $relatedType)
            ->where('related_id', $relatedId)
            ->whereNotIn('status', [Task::STATUS_DONE])
            ->first();

        if ($existing) {
            $existing->fill(['title' => $title, 'description' => $description, 'due_date' => $dueDate, 'priority' => $priority])->save();

            return false;
        }

        Task::create([
            'organization_id' => $orgId,
            'title' => $title,
            'description' => $description,
            'status' => Task::STATUS_TODO,
            'priority' => $priority,
            'due_date' => $dueDate,
            'assignee_type' => Task::ASSIGNEE_USER,
            'employee_id' => $employeeId,
            'client_id' => $clientId,
            'related_type' => $relatedType,
            'related_id' => $relatedId,
            'source' => Task::SOURCE_SYSTEM,
        ]);

        return true;
    }

    /** Close open system tasks of a type whose condition no longer holds. */
    public function closeTasksExcept(string $relatedType, array $keepIds): int
    {
        $q = Task::withoutGlobalScopes()
            ->where('source', Task::SOURCE_SYSTEM)
            ->where('related_type', $relatedType)
            ->whereNotIn('status', [Task::STATUS_DONE]);
        if ($keepIds) {
            $q->whereNotIn('related_id', $keepIds);
        }

        return $q->update(['status' => Task::STATUS_DONE, 'completed_at' => now()]);
    }

    /** @return array<string, mixed> */
    public function champsCell(Employee $c, $b): array
    {
        $pid = $c->champs_provider_id ?: ($b?->provider_id);
        $assoc = $c->champs_association_date ? Carbon::parse($c->champs_association_date)->format('M j, Y') : null;

        if ($b && $b->status === 'Flagged') {
            return ['state' => 'flag', 'label' => 'Flagged', 'sub' => (optional($b->last_run)->format('M j, Y') ?? '').' · review', 'pid' => $pid, 'assoc' => $assoc];
        }
        if ($pid) {
            return ['state' => 'pass', 'label' => 'ID '.$pid, 'sub' => $assoc ? 'Associated '.$assoc : 'Association date not recorded', 'pid' => $pid, 'assoc' => $assoc];
        }
        if ($b && in_array($b->status, ['Submitted', 'Enrolling'], true)) {
            return ['state' => 'sub', 'label' => 'Not associated', 'sub' => 'Submitted '.(optional($b->last_run)->format('M j, Y') ?? ''), 'pid' => null, 'assoc' => $assoc];
        }
        if ($b) {
            return ['state' => 'nopid', 'label' => 'No Provider ID', 'sub' => 'Marked '.strtolower((string) $b->status).' '.(optional($b->last_run)->format('M j, Y') ?? ''), 'pid' => null, 'assoc' => $assoc];
        }

        return ['state' => 'none', 'label' => 'Not started', 'sub' => 'No CHAMPS record', 'pid' => null, 'assoc' => $assoc];
    }

    /** @return array<string, mixed> */
    public function ichatCell($b, bool $required, Carbon $today): array
    {
        if ($b && $b->status === 'Flagged') {
            return ['state' => 'flag', 'required' => true, 'label' => 'Possible match', 'sub' => 'Since '.(optional($b->last_run)->format('M j, Y') ?? '—')];
        }
        if ($b && $b->status === 'Exempted') {
            return ['state' => 'ok', 'required' => $required, 'label' => 'Exempt', 'sub' => $b->result ?: 'Exempted'];
        }
        if ($b && in_array($b->status, ['Clear', 'On file'], true) && $b->last_run) {
            // ICHAT expires one year from the run date (not the stored due date).
            $validTo = Carbon::parse($b->last_run)->addYearNoOverflow()->startOfDay();
            if ($validTo->lt($today)) {
                if (! $required) {
                    return ['state' => 'notneeded', 'required' => false, 'label' => 'Not needed yet', 'sub' => 'Expired '.$validTo->format('M j, Y').' · no client'];
                }

                return ['state' => 'expired', 'required' => true, 'label' => 'Expired', 'sub' => 'Was valid to '.$validTo->format('M j, Y'), 'valid_to' => $validTo->format('M j, Y')];
            }
            $days = (int) $today->diffInDays($validTo);
            if ($required && $days <= self::ICHAT_REMIND_DAYS) {
                return ['state' => 'due', 'required' => true, 'label' => 'Renew by '.$validTo->format('M j, Y'), 'sub' => $days.' day'.($days === 1 ? '' : 's').' left', 'valid_to' => $validTo->format('M j, Y'), 'days' => $days];
            }

            return ['state' => 'ok', 'required' => $required, 'label' => 'Valid to '.$validTo->format('M j, Y'), 'sub' => 'Ran '.Carbon::parse($b->last_run)->format('M j, Y'), 'valid_to' => $validTo->format('M j, Y'), 'days' => $days];
        }
        if (! $required) {
            return ['state' => 'notneeded', 'required' => false, 'label' => 'Not needed yet', 'sub' => 'No client assigned'];
        }
        if ($b && in_array($b->status, ['Submitted', 'Enrolling'], true)) {
            return ['state' => 'queued', 'required' => true, 'label' => 'Ordered', 'sub' => 'Waiting for result · '.(optional($b->last_run)->format('M j, Y') ?? '')];
        }

        return ['state' => 'none', 'required' => true, 'label' => 'None on file', 'sub' => 'Required: has a client'];
    }

    /** SAM.gov / OIG / sex-offender registry: due one month after the last clear run. @return array<string, mixed> */
    public function monthlyCell($b, Carbon $today): array
    {
        if (! $b) {
            return ['state' => 'never', 'label' => 'Never run', 'sub' => 'Next run includes them'];
        }
        if ($b->status === 'Flagged') {
            return ['state' => 'flag', 'label' => 'Possible match', 'sub' => 'Since '.(optional($b->last_run)->format('M j, Y') ?? '—')];
        }
        if (in_array($b->status, ['Clear', 'On file', 'Exempted'], true) && $b->last_run) {
            $due = Carbon::parse($b->last_run)->addMonthNoOverflow()->startOfDay();
            if ($due->lt($today)) {
                $days = (int) $due->diffInDays($today);

                return ['state' => 'overdue', 'label' => 'Clear '.Carbon::parse($b->last_run)->format('M j'), 'sub' => $days.'d overdue', 'days' => $days];
            }

            return ['state' => 'ok', 'label' => 'Clear '.Carbon::parse($b->last_run)->format('M j'), 'sub' => 'Next due '.$due->format('M j')];
        }

        if (\App\Support\BackgroundCheckTypes::isUnscreened($b->result)) {
            return ['state' => 'never', 'label' => 'Not screened', 'sub' => 'Screening not connected — needs to be run'];
        }

        return ['state' => 'never', 'label' => 'Never run', 'sub' => 'Queued · no result yet'];
    }
}