<?php

namespace App\Services\AgentApi\Ichat;

use App\Models\AgentAction;
use App\Models\BackgroundCheck;
use App\Models\CaregiverNote;
use App\Models\Document;
use App\Models\Employee;
use App\Models\User;
use App\Services\AgentApi\AgentSubjectResolver;
use App\Services\AgentApi\AgentWriteService;
use App\Services\DocumentStorageService;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Smalot\PdfParser\Parser;

/**
 * Receives a finished ICHAT (Michigan State Police criminal-history) report the agent downloaded from the
 * portal. The search itself — and its $10 fee, a CAPTCHA and the Pay button — stays a person's job.
 *
 *   - the PDF is saved in the caregiver's documents (only when the caregiver is one unique person AND the
 *     report names them — never filed under the wrong caregiver);
 *   - "record found" is NEVER an auto-disqualification: the CHAMPS-style rule is flag + note for a person;
 *   - "no record" becomes a PROPOSAL (a person approves it) because it clears someone to work;
 *   - a report that cannot be read is filed with a note for a person to read.
 */
class IchatResultIngestService
{
    private const RECORD = '/CRIMINAL HISTORY RECORD INFORMATION|MEETING DISSEMINATION CRITERIA|FOR SID:/i';

    private const NO_RECORD = '/has not been located|no\s+(public\s+)?record|no\s+criminal\s+history|no\s+matching\s+record/i';

    public function __construct(
        private readonly AgentSubjectResolver $subjects,
        private readonly DocumentStorageService $documents,
        private readonly AgentWriteService $writes,
    ) {}

    /**
     * @param  array{agent?:?string,person?:?string,caregiver_id?:?int,searched_on?:?string,ip?:?string}  $meta
     * @return array{action:AgentAction,duplicate:bool,parsed:?array,proposal:?AgentAction}
     */
    public function ingest(User $user, UploadedFile $file, array $meta): array
    {
        $sha = hash_file('sha256', $file->getRealPath());
        $hash = hash('sha256', $user->organization_id.'|files|'.$sha);

        $existing = AgentAction::query()->where('organization_id', $user->organization_id)->where('idempotency_hash', $hash)->first();
        if ($existing) {
            return ['action' => $existing, 'duplicate' => true, 'parsed' => null, 'proposal' => null];
        }

        $text = $this->text($file);
        $result = $this->interpret($text);
        $person = trim((string) ($meta['person'] ?? ''));
        $caregiver = $this->subjects->caregiver((int) $user->organization_id, $person, array_filter(['caregiver_id' => $meta['caregiver_id'] ?? null]));

        $problem = null;
        if (! $caregiver) {
            $problem = 'No unique caregiver matches "'.$person.'".';
        } elseif ($text === '') {
            $problem = 'The report has no readable text, so the name on it could not be checked.';
            $caregiver = null;
        } elseif (stripos($text, (string) $caregiver->last_name) === false) {
            $problem = 'The report does not mention the name "'.$caregiver->last_name.'" — not filed under that caregiver.';
            $caregiver = null;
        }

        $searchedOn = $this->date($meta['searched_on'] ?? null);
        $fields = [
            'kind' => 'ichat_result',
            'filename' => mb_substr($file->getClientOriginalName(), 0, 150),
            'size' => $file->getSize(),
            'sha256' => $sha,
            'result' => $result,
            'searched_on' => $searchedOn,
            'person' => mb_substr($person, 0, 100),
        ];

        $action = DB::transaction(function () use ($user, $file, $meta, $caregiver, $fields, $hash, $problem, $searchedOn) {
            $document = null;
            if ($caregiver) {
                $document = $this->documents->storeUploadedFile(
                    $file,
                    $caregiver,
                    'ICHAT background check '.$searchedOn,
                    'Compliance',
                    'ichat',
                );
            } else {
                $ext = strtolower($file->getClientOriginalExtension() ?: 'pdf');
                $fields['stored_path'] = $file->storeAs('agent-inbox/'.$user->organization_id, Str::uuid().'.'.$ext, DocumentStorageService::DISK);
            }

            return AgentAction::create([
                'organization_id' => $user->organization_id,
                'user_id' => $user->id,
                'agent' => $meta['agent'] ?? null,
                'table_name' => 'files',
                'record_key' => mb_substr($fields['person'] ?: $file->getClientOriginalName(), 0, 100),
                'subject_type' => $caregiver ? 'caregiver' : null,
                'subject_id' => $caregiver?->id,
                'outcome' => $document ? AgentAction::OUTCOME_APPLIED : AgentAction::OUTCOME_RECORDED,
                'fields' => $fields,
                'applied_type' => $document ? Document::class : null,
                'applied_id' => $document?->id,
                'apply_error' => $problem,
                'idempotency_hash' => $hash,
                'ip' => $meta['ip'] ?? null,
            ]);
        });

        $proposal = null;
        if ($caregiver) {
            $proposal = $this->act($user, $action, $caregiver, $result, $searchedOn, $meta);
        }

        return ['action' => $action, 'duplicate' => false, 'parsed' => ['result' => $result, 'searched_on' => $searchedOn], 'proposal' => $proposal];
    }

    /** 'possible_match' | 'clear' | 'review' */
    public function interpret(string $text): string
    {
        if (preg_match(self::RECORD, $text)) {
            return 'possible_match';
        }

        return preg_match(self::NO_RECORD, $text) ? 'clear' : 'review';
    }

    private function act(User $user, AgentAction $file, Employee $caregiver, string $result, string $searchedOn, array $meta): ?AgentAction
    {
        if ($result === 'clear') {
            // Clearing someone to work is a decision: it waits for a person.
            return $this->writes->record($user, 'ichat_results', $caregiver->first_name.' '.$caregiver->last_name, [
                'agent' => $meta['agent'] ?? null,
                'caregiver_id' => $caregiver->id,
                'result' => 'clear',
                'searched_on' => $searchedOn,
                'document_id' => $file->applied_id,
            ], $meta['ip'] ?? null)['action'];
        }

        if ($result === 'possible_match') {
            // The safe direction applies at once: flag it. Never disqualify — a person reviews by name and DOB.
            BackgroundCheck::updateOrCreate(
                ['employee_id' => $caregiver->id, 'type' => 'ICHAT'],
                ['organization_id' => $caregiver->organization_id, 'status' => 'Flagged', 'result' => 'Possible match — review', 'last_run' => $searchedOn, 'source' => 'ICHAT report'],
            );
        }

        CaregiverNote::create([
            'organization_id' => $caregiver->organization_id,
            'employee_id' => $caregiver->id,
            'author_name' => 'SSHC Agent'.($meta['agent'] ?? false ? ' '.$meta['agent'] : ''),
            'author_role' => 'AI',
            'author_type' => 'agent',
            'tag' => $result === 'possible_match' ? 'Concern' : 'Reminder',
            'body' => $result === 'possible_match'
                ? 'ICHAT report ('.$searchedOn.') shows a possible criminal-history match. Not an automatic disqualification — a person should review the report against the caregiver\'s name and date of birth.'
                : 'ICHAT report ('.$searchedOn.') was filed but could not be read automatically — a person should read it.',
            'noted_at' => now(),
        ]);

        return null;
    }

    /** Approved "no record": the caregiver's ICHAT check is Clear and next due in a year. */
    public function applyClear(AgentAction $action, User $reviewer): Employee
    {
        $caregiver = Employee::withoutGlobalScopes()
            ->where('organization_id', $action->organization_id)->where('position', 'Caregiver')->find($action->subject_id);
        if (! $caregiver) {
            throw new \RuntimeException('The caregiver no longer exists.');
        }

        $searchedOn = Carbon::parse($action->fields['searched_on'] ?? now()->toDateString());
        BackgroundCheck::updateOrCreate(
            ['employee_id' => $caregiver->id, 'type' => 'ICHAT'],
            [
                'organization_id' => $caregiver->organization_id, 'status' => 'Clear', 'result' => 'No record',
                'last_run' => $searchedOn->toDateString(), 'next_due' => $searchedOn->copy()->addYear()->toDateString(),
                'source' => 'ICHAT report', 'approved_by' => $reviewer->name, 'approved_at' => now()->toDateString(),
            ],
        );

        CaregiverNote::create([
            'organization_id' => $action->organization_id,
            'employee_id' => $caregiver->id,
            'author_name' => $reviewer->name,
            'author_role' => 'Staff',
            'author_type' => 'human',
            'tag' => 'Activity',
            'body' => 'ICHAT report ('.$searchedOn->toDateString().') — no record; marked Clear after approval by '.$reviewer->name.'.',
            'noted_at' => now(),
        ]);

        return $caregiver;
    }

    private function text(UploadedFile $file): string
    {
        try {
            return trim((new Parser)->parseContent((string) file_get_contents($file->getRealPath()))->getText());
        } catch (\Throwable) {
            return '';
        }
    }

    private function date(?string $value): string
    {
        try {
            return $value ? Carbon::parse($value)->toDateString() : now()->toDateString();
        } catch (\Throwable) {
            return now()->toDateString();
        }
    }
}
