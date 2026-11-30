<?php

namespace App\Services\AgentApi;

use App\Models\ActivityLog;
use App\Models\AgentAction;
use App\Models\BackgroundCheck;
use App\Models\CareDetail;
use App\Models\CaregiverNote;
use App\Models\Client;
use App\Models\Employee;
use App\Models\Task;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Turns an agent's write into something real in the app — within firm limits:
 *
 *  - `tasks`                              -> an office Task awaiting human approval        (applied)
 *  - findings about a client / caregiver  -> a note on that person's record                (applied)
 *  - captured authorization data (EN-05)  -> a PROPOSED change, a person approves it       (pending_review)
 *  - a CHAMPS Provider ID / application   -> a PROPOSED change, a person approves it       (pending_review)
 *  - everything else                      -> logged only                                   (recorded)
 *
 * Agents never send email, resubmit denials, touch billing/claims, or fill the MDHHS-6200:
 * there is deliberately no applier for any of that.
 */
class AgentActionApplier
{
    /** Authorization fields an agent may propose; mapped to care_details columns. */
    private const AUTH_FIELD_MAP = ['pa_start' => 'start_date', 'pa_end' => 'end_date', 'hours_per_week' => 'hours_per_week'];

    /** CHAMPS fields an agent may propose, mapped to employees columns. */
    private const CHAMPS_FIELD_MAP = [
        'provider_id' => 'champs_provider_id',
        'application_id' => 'champs_application_id',
        'submitted_date' => 'champs_submitted_at',
        'association_date' => 'champs_association_date',
        'champs_status' => 'champs_status',
    ];

    /** The labels shown on the caregiver profile for DH-07's status values. */
    private const CHAMPS_STATUS_LABELS = [
        'none' => 'Not started', 'in_progress' => 'In progress', 'submitted' => 'Submitted', 'in_review' => 'In review',
        'active' => 'Active', 'denied' => 'Denied',
    ];

    /**
     * Tracking details are applied straight away (they are what stops the agent starting a second
     * application for the same caregiver); anything that decides pay or billing waits for a person.
     */
    private const CHAMPS_TRACKING_COLUMNS = ['champs_application_id', 'champs_submitted_at'];

    private const CHAMPS_TRACKING_STATUSES = ['Not started', 'In progress', 'Submitted', 'In review'];

    /** Renewal states EN-06 reports that need a human. */
    private const RENEWAL_ALERT_STATES = ['RENEW_NOW', 'LAPSED', 'RENEW_SOON'];

    public function __construct(private readonly AgentSubjectResolver $subjects) {}

    /** Called right after a write is recorded; sets outcome / subject / applied record. */
    public function process(AgentAction $action, User $apiUser): void
    {
        $fields = $action->fields ?? [];

        match ($action->table_name) {
            'tasks' => $this->task($action, $apiUser, $fields),
            'authorizations' => $this->authorization($action, $apiUser, $fields),
            'champs_status' => $this->champs($action, $apiUser, $fields),
            'ichat_results' => $this->ichatResult($action, $apiUser, $fields),
            'client_quality_scores' => ! $this->truthy($fields['passed'] ?? true)
                ? $this->clientNote($action, $apiUser, $fields, 'Quality check not passed'.$this->detail($fields, 'gaps', 'gaps'), 'Concern')
                : null,
            'applications' => ($fields['qa_outcome'] ?? '') === 'NOT_READY'
                ? $this->clientNote($action, $apiUser, $fields, 'Application not ready'.$this->detail($fields, 'qa_missing', 'missing').$this->detail($fields, 'qa_issues', 'issues'), 'Concern')
                : null,
            // DAAA Compass "Current Notices" (service schedule changes) -> note on the client.
            'compass_notices' => $this->clientNote($action, $apiUser, $fields,
                'DAAA Compass notice: '.trim((string) ($fields['action_detail'] ?? '')).
                (! empty($fields['effective']) ? ' (effective '.$fields['effective'].')' : ''), 'Activity'),
            'evv_weekly_actions' => ($fields['outcome'] ?? 'OK') !== 'OK'
                ? $this->caregiverNote($action, $apiUser, $fields, 'Weekly EVV follow-up: '.($fields['outcome'] ?? '').' ('.($fields['missed'] ?? '?').' missed, week '.($fields['week'] ?? '?').')', 'Reminder')
                : null,
            'month_close_readiness' => ! $this->truthy($fields['clean'] ?? true)
                ? $this->caregiverNote($action, $apiUser, $fields, 'Month-close not clean ('.($fields['month'] ?? '?').')'.$this->detail($fields, 'gaps', 'gaps'), 'Reminder')
                : null,
            default => null,   // recorded only
        };
    }

    /** A person approves a proposed change. Returns the action (applied or failed). */
    public function approve(AgentAction $action, User $reviewer): AgentAction
    {
        abort_unless($action->outcome === AgentAction::OUTCOME_PENDING_REVIEW, 409, 'Only a pending proposal can be approved.');

        try {
            DB::transaction(function () use ($action, $reviewer) {
                $applied = match ($action->table_name) {
                    'champs_status' => $this->applyChampsChange($action, $reviewer),
                    'ichat_results' => app(\App\Services\AgentApi\Ichat\IchatResultIngestService::class)->applyClear($action, $reviewer),
                    default => $this->applyAuthorizationChange($action, $reviewer),
                };
                $action->update([
                    'outcome' => AgentAction::OUTCOME_APPLIED,
                    'applied_type' => $applied::class,
                    'applied_id' => $applied->getKey(),
                    'apply_error' => null,
                ]);
            });
        } catch (\Throwable $e) {
            $action->update(['outcome' => AgentAction::OUTCOME_FAILED, 'apply_error' => mb_substr($e->getMessage(), 0, 250)]);
        }

        $action->update(['reviewed_by' => $reviewer->id, 'reviewed_at' => now()]);

        return $action->fresh();
    }

    public function reject(AgentAction $action, User $reviewer, ?string $note = null): AgentAction
    {
        abort_unless($action->outcome === AgentAction::OUTCOME_PENDING_REVIEW, 409, 'Only a pending proposal can be rejected.');

        $action->update([
            'outcome' => AgentAction::OUTCOME_REJECTED,
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
            'review_note' => $note ? mb_substr($note, 0, 250) : null,
        ]);

        return $action->fresh();
    }

    // ───────────────────────── appliers ─────────────────────────

    private function task(AgentAction $action, User $apiUser, array $fields): void
    {
        $subject = trim(implode(' ', array_filter([
            (string) ($fields['source'] ?? 'agent'),
            isset($fields['from']) ? 'from '.$fields['from'] : null,
        ])));

        $task = Task::create([
            'organization_id' => $apiUser->organization_id,
            'title' => (string) ($fields['title'] ?? 'Agent task: '.($subject !== '' ? $subject : $action->record_key)),
            'description' => "Created by the SSHC agent orchestrator (ref {$action->record_key}).\n".json_encode($fields, JSON_PRETTY_PRINT),
            'status' => Task::STATUS_TODO,
            'priority' => ! empty($fields['urgent']) ? Task::PRIORITY_HIGH : Task::PRIORITY_MEDIUM,
            'assignee_type' => Task::ASSIGNEE_AGENT,
            'source' => 'agent',
            'created_by' => $apiUser->id,
            'awaiting_approval' => true,
        ]);

        $action->update(['outcome' => AgentAction::OUTCOME_APPLIED, 'applied_type' => Task::class, 'applied_id' => $task->id]);
    }

    private function authorization(AgentAction $action, User $apiUser, array $fields): void
    {
        $client = $this->subjects->client((int) $apiUser->organization_id, $action->record_key, $fields);

        // EN-05 captured authorization data -> a proposal a person must approve.
        if (array_intersect_key($fields, self::AUTH_FIELD_MAP)) {
            if (! $client) {
                $action->update(['apply_error' => 'No unique client matches "'.$action->record_key.'".']);

                return;
            }
            if (! CareDetail::withoutGlobalScopes()->where('client_id', $client->id)->exists()) {
                $action->update(['subject_type' => 'client', 'subject_id' => $client->id, 'apply_error' => 'Client has no authorization on file to update.']);

                return;
            }
            $action->update(['subject_type' => 'client', 'subject_id' => $client->id, 'outcome' => AgentAction::OUTCOME_PENDING_REVIEW]);

            return;
        }

        // EN-06 renewal state -> a note when a person has to act.
        if (in_array($fields['renewal_state'] ?? '', self::RENEWAL_ALERT_STATES, true)) {
            $days = $fields['days_to_expiry'] ?? null;
            $this->clientNote(
                $action, $apiUser, $fields,
                'Authorization renewal: '.str_replace('_', ' ', $fields['renewal_state']).($days !== null && $days !== '' ? " ({$days} days to expiry)" : ''),
                'Reminder',
                $client,
            );
        }
    }

    /**
     * DH-06/DH-07 report on a caregiver's CHAMPS enrollment. A Provider ID or association date drives payroll
     * eligibility, HHAeXchange and claims, so those are only PROPOSED: a person approves them. The application id,
     * submitted date and in-flight status are tracking details and apply at once.
     * A problem the agent cannot fix (SSN already registered, "additional information required", …) becomes a
     * note on the caregiver so someone makes the call to the CHAMPS hotline.
     */
    private function champs(AgentAction $action, User $apiUser, array $fields): void
    {
        $caregiver = $this->subjects->caregiver((int) $apiUser->organization_id, $action->record_key, $fields);
        if (! $caregiver) {
            $action->update(['apply_error' => 'No unique caregiver matches "'.$action->record_key.'".']);

            return;
        }

        $issue = trim((string) ($fields['issue'] ?? ''));
        if ($issue !== '') {
            $message = trim((string) ($fields['message'] ?? ''));
            $this->caregiverNote($action, $apiUser, $fields,
                'CHAMPS needs a person: '.str_replace('_', ' ', $issue).($message !== '' ? " — {$message}" : '').
                (! empty($fields['application_id']) ? ' (application '.$fields['application_id'].')' : ''), 'Concern');
        }

        try {
            $changes = $this->champsChanges($caregiver, $fields);
        } catch (\RuntimeException $e) {
            $action->update(['subject_type' => 'caregiver', 'subject_id' => $caregiver->id, 'apply_error' => $e->getMessage()]);

            return;
        }

        $tracking = array_filter($changes, fn ($new, $column) => in_array($column, self::CHAMPS_TRACKING_COLUMNS, true)
            || ($column === 'champs_status' && in_array($new, self::CHAMPS_TRACKING_STATUSES, true)), ARRAY_FILTER_USE_BOTH);
        $consequential = array_diff_key($changes, $tracking);

        if ($tracking) {
            $caregiver->update($tracking);
            CaregiverNote::create([
                'organization_id' => $apiUser->organization_id,
                'employee_id' => $caregiver->id,
                'author_name' => 'SSHC Agent'.($action->agent ? ' '.$action->agent : ''),
                'author_role' => 'AI',
                'author_type' => 'agent',
                'tag' => 'Activity',
                'body' => 'CHAMPS enrollment tracking updated: '.collect($tracking)->map(fn ($v, $c) => str_replace('champs_', '', $c).' '.$v)->implode('; '),
                'noted_at' => now(),
            ]);
        }

        if ($consequential) {
            $action->update(['subject_type' => 'caregiver', 'subject_id' => $caregiver->id, 'outcome' => AgentAction::OUTCOME_PENDING_REVIEW]);
        } elseif ($tracking) {
            $action->update([
                'subject_type' => 'caregiver', 'subject_id' => $caregiver->id, 'outcome' => AgentAction::OUTCOME_APPLIED,
                'applied_type' => Employee::class, 'applied_id' => $caregiver->id,
            ]);
        }
    }

    /**
     * The caregiver columns this report would change (only those that differ from today), validated.
     *
     * @return array<string,mixed> employees column => new value
     */
    private function champsChanges(Employee $caregiver, array $fields): array
    {
        $changes = [];
        foreach (self::CHAMPS_FIELD_MAP as $field => $column) {
            $value = trim((string) ($fields[$field] ?? ''));
            if ($value === '') {
                continue;
            }
            $changes[$column] = match ($field) {
                'provider_id' => preg_match('/^\d{6,10}$/', $value) ? $value : throw new \RuntimeException('"'.$value.'" is not a CHAMPS Provider ID (expected 6–10 digits).'),
                'application_id' => preg_match('/^[A-Za-z0-9-]{1,40}$/', $value) ? $value : throw new \RuntimeException('"'.$value.'" is not a valid CHAMPS application id.'),
                'submitted_date', 'association_date' => $this->date($value, $field),
                'champs_status' => self::CHAMPS_STATUS_LABELS[strtolower($value)] ?? throw new \RuntimeException('Unknown CHAMPS status "'.$value.'".'),
            };
        }
        // An issued Provider ID is how CHAMPS says "approved".
        if (isset($changes['champs_provider_id']) && ! isset($changes['champs_status'])) {
            $changes['champs_status'] = self::CHAMPS_STATUS_LABELS['active'];
        }

        return array_filter($changes, function ($new, $column) use ($caregiver) {
            $old = $caregiver->{$column};
            $old = $old instanceof \DateTimeInterface ? $old->format('Y-m-d') : (string) $old;

            return strcasecmp($old, (string) $new) !== 0;
        }, ARRAY_FILTER_USE_BOTH);
    }

    /** Approved CHAMPS proposal -> update the caregiver (and their CHAMPS check row), with a note recording who approved. */
    private function applyChampsChange(AgentAction $action, User $reviewer): Employee
    {
        $caregiver = Employee::withoutGlobalScopes()
            ->where('organization_id', $action->organization_id)
            ->where('position', 'Caregiver')
            ->find($action->subject_id);
        if (! $caregiver) {
            throw new \RuntimeException('The caregiver no longer exists.');
        }

        $changes = $this->champsChanges($caregiver, $action->fields ?? []);
        if (! $changes) {
            throw new \RuntimeException('Nothing to change: the caregiver already has these CHAMPS details.');
        }

        $before = [];
        foreach (array_keys($changes) as $column) {
            $old = $caregiver->{$column};
            $before[$column] = $old instanceof \DateTimeInterface ? $old->format('Y-m-d') : (string) $old;
        }
        $caregiver->update($changes);

        // Keep the CHAMPS background-check row (what the Compliance pages read) in step.
        if (isset($changes['champs_provider_id'])) {
            BackgroundCheck::query()
                ->where('employee_id', $caregiver->id)->where('type', 'CHAMPS')
                ->update(['provider_id' => $changes['champs_provider_id'], 'status' => 'Clear', 'last_run' => now()->toDateString()]);
        }

        CaregiverNote::create([
            'organization_id' => $action->organization_id,
            'employee_id' => $caregiver->id,
            'author_name' => $reviewer->name,
            'author_role' => 'Staff',
            'author_type' => 'human',
            'tag' => 'Activity',
            'body' => $this->label($action).' · CHAMPS details updated after approval by '.$reviewer->name.': '.
                collect($changes)->map(fn ($new, $col) => str_replace('champs_', '', $col).' '.($before[$col] !== '' ? $before[$col] : '—').' → '.$new)->implode('; '),
            'noted_at' => now(),
        ]);

        return $caregiver;
    }

    /** A clean ICHAT report: marking the caregiver's ICHAT check Clear waits for a person. */
    private function ichatResult(AgentAction $action, User $apiUser, array $fields): void
    {
        $caregiver = $this->subjects->caregiver((int) $apiUser->organization_id, $action->record_key, $fields);
        if (! $caregiver) {
            $action->update(['apply_error' => 'No unique caregiver matches "'.$action->record_key.'".']);

            return;
        }
        if (($fields['result'] ?? '') === 'clear') {
            $action->update(['subject_type' => 'caregiver', 'subject_id' => $caregiver->id, 'outcome' => AgentAction::OUTCOME_PENDING_REVIEW]);
        }
    }

    /** Note on the client's activity timeline (shown on the client profile). */
    private function clientNote(AgentAction $action, User $apiUser, array $fields, string $text, string $tag, ?Client $client = null): void
    {
        $client ??= $this->subjects->client((int) $apiUser->organization_id, $action->record_key, $fields);
        if (! $client) {
            $action->update(['apply_error' => 'No unique client matches "'.$action->record_key.'".']);

            return;
        }

        $log = ActivityLog::create([
            'organization_id' => $apiUser->organization_id,
            'user_id' => $apiUser->id,
            'action' => 'Agent finding',
            'subject_type' => Client::class,
            'subject_id' => $client->id,
            'description' => $this->label($action).' · '.$text,
            'properties' => ['table' => $action->table_name, 'tag' => $tag, 'fields' => $fields],
            'ip_address' => $action->ip,
        ]);

        $action->update([
            'outcome' => AgentAction::OUTCOME_APPLIED,
            'subject_type' => 'client', 'subject_id' => $client->id,
            'applied_type' => ActivityLog::class, 'applied_id' => $log->id,
        ]);
    }

    /** Note on the caregiver's profile. */
    private function caregiverNote(AgentAction $action, User $apiUser, array $fields, string $text, string $tag): void
    {
        $caregiver = $this->subjects->caregiver((int) $apiUser->organization_id, $action->record_key, $fields);
        if (! $caregiver) {
            $action->update(['apply_error' => 'No unique caregiver matches "'.$action->record_key.'".']);

            return;
        }

        $note = CaregiverNote::create([
            'organization_id' => $apiUser->organization_id,
            'employee_id' => $caregiver->id,
            'author_name' => 'SSHC Agent'.($action->agent ? ' '.$action->agent : ''),
            'author_role' => 'AI',
            'author_type' => 'agent',
            'tag' => $tag,
            'body' => $text,
            'noted_at' => now(),
        ]);

        $action->update([
            'outcome' => AgentAction::OUTCOME_APPLIED,
            'subject_type' => 'caregiver', 'subject_id' => $caregiver->id,
            'applied_type' => CaregiverNote::class, 'applied_id' => $note->id,
        ]);
    }

    /** Approved EN-05 proposal -> update the client's latest authorization, with an audit entry. */
    private function applyAuthorizationChange(AgentAction $action, User $reviewer): CareDetail
    {
        $fields = $action->fields ?? [];
        $detail = CareDetail::withoutGlobalScopes()
            ->where('client_id', $action->subject_id)
            ->where('organization_id', $action->organization_id)
            ->orderByDesc('end_date')->orderByDesc('id')
            ->first();
        if (! $detail) {
            throw new \RuntimeException('The client has no authorization on file to update.');
        }

        $changes = [];
        foreach (self::AUTH_FIELD_MAP as $field => $column) {
            if (! isset($fields[$field]) || $fields[$field] === '') {
                continue;
            }
            $changes[$column] = $column === 'hours_per_week'
                ? $this->number($fields[$field], $field)
                : $this->date($fields[$field], $field);
        }
        $start = $changes['start_date'] ?? $detail->start_date;
        $end = $changes['end_date'] ?? $detail->end_date;
        if ($start && $end && Carbon::parse($end)->lt(Carbon::parse($start))) {
            throw new \RuntimeException('The proposed end date is before the start date.');
        }

        $before = array_intersect_key($detail->getAttributes(), $changes);
        $detail->update($changes);

        ActivityLog::create([
            'organization_id' => $action->organization_id,
            'user_id' => $reviewer->id,
            'action' => 'Agent change approved',
            'subject_type' => Client::class,
            'subject_id' => $action->subject_id,
            'description' => $this->label($action).' · authorization updated after approval by '.$reviewer->name,
            'properties' => ['old' => $before, 'new' => $changes, 'agent_action_id' => $action->id],
        ]);

        return $detail;
    }

    // ───────────────────────── helpers ─────────────────────────

    private function label(AgentAction $action): string
    {
        return $action->agent ? 'Agent '.$action->agent : 'AI agent';
    }

    private function detail(array $fields, string $key, string $label): string
    {
        $value = trim((string) ($fields[$key] ?? ''));

        return $value !== '' ? " — {$label}: {$value}" : '';
    }

    private function truthy(mixed $value): bool
    {
        return in_array(strtolower((string) $value), ['1', 'true', 'yes', 'y'], true) || $value === true;
    }

    private function date(mixed $value, string $field): string
    {
        try {
            return Carbon::parse((string) $value)->toDateString();
        } catch (\Throwable) {
            throw new \RuntimeException("Invalid date for {$field}: ".(string) $value);
        }
    }

    private function number(mixed $value, string $field): float
    {
        if (! is_numeric($value) || (float) $value < 0 || (float) $value > 168) {
            throw new \RuntimeException("Invalid value for {$field}: ".(string) $value);
        }

        return (float) $value;
    }
}
