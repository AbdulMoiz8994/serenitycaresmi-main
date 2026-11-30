<?php

namespace App\Services\AgentApi\Compass;

use App\Models\AgentAction;
use App\Models\Document;
use App\Models\User;
use App\Services\AgentApi\AgentSubjectResolver;
use App\Services\AgentApi\AgentWriteService;
use App\Services\AgentApi\Ichat\IchatResultIngestService;
use App\Services\DocumentStorageService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Receives a file the agent downloaded from the DAAA Compass portal.
 *
 *  service_authorization (PDF) -> saved in the matched client's documents ("the patient's file"),
 *                                 parsed, and turned into an authorization PROPOSAL for staff approval
 *  anything else (monthly detail CSV/PDF, notice report) -> kept in the agent inbox
 *
 * Every upload is an `agent_actions` row (table "files"); the same file twice is stored once.
 */
class CompassFileIngestService
{
    public const KINDS = ['service_authorization', 'monthly_detail', 'notice_report', 'ichat_result', 'other'];

    public function __construct(
        private readonly ServiceAuthorizationParser $parser,
        private readonly AgentSubjectResolver $subjects,
        private readonly DocumentStorageService $documents,
        private readonly AgentWriteService $writes,
        private readonly IchatResultIngestService $ichat,
    ) {}

    /**
     * @param  array{kind:string,agent?:?string,period?:?string,ip?:?string}  $meta
     * @return array{action:AgentAction,duplicate:bool,parsed:?array,proposal:?AgentAction}
     */
    public function ingest(User $user, UploadedFile $file, array $meta): array
    {
        if ($meta['kind'] === 'ichat_result') {
            return $this->ichat->ingest($user, $file, $meta);
        }

        $sha = hash_file('sha256', $file->getRealPath());
        $hash = hash('sha256', $user->organization_id.'|files|'.$sha);

        $existing = AgentAction::query()->where('organization_id', $user->organization_id)->where('idempotency_hash', $hash)->first();
        if ($existing) {
            return ['action' => $existing, 'duplicate' => true, 'parsed' => null, 'proposal' => null];
        }

        $parsed = null;
        if ($meta['kind'] === 'service_authorization') {
            try {
                $parsed = $this->parser->parsePdf((string) file_get_contents($file->getRealPath()));
            } catch (\Throwable) {
                $parsed = null;   // unreadable PDF: still kept, flagged below
            }
        }

        $client = $parsed
            ? $this->subjects->client((int) $user->organization_id, $parsed['first_name'].' '.$parsed['last_name'], [])
            : null;

        $fields = [
            'kind' => $meta['kind'],
            'filename' => mb_substr($file->getClientOriginalName(), 0, 150),
            'size' => $file->getSize(),
            'sha256' => $sha,
            'period' => $meta['period'] ?? null,
        ] + ($parsed ? array_diff_key($parsed, ['services' => 1]) : []);

        $action = DB::transaction(function () use ($user, $file, $meta, $parsed, $client, $fields, $hash) {
            $document = null;
            if ($client) {
                $document = $this->documents->storeUploadedFile(
                    $file,
                    $client,
                    'DAAA Service Authorization '.$parsed['compass_id'].' ('.$parsed['pa_start'].' to '.$parsed['pa_end'].')',
                    'Authorization',
                    'daaa_service_authorization',
                );
            } else {
                // Not attachable to a client: keep the file privately for staff to look at.
                $ext = strtolower($file->getClientOriginalExtension() ?: 'bin');
                $fields['stored_path'] = $file->storeAs('agent-inbox/'.$user->organization_id, Str::uuid().'.'.$ext, DocumentStorageService::DISK);
            }

            return AgentAction::create([
                'organization_id' => $user->organization_id,
                'user_id' => $user->id,
                'agent' => $meta['agent'] ?? null,
                'table_name' => 'files',
                'record_key' => mb_substr($parsed['compass_id'] ?? $file->getClientOriginalName(), 0, 100),
                'subject_type' => $client ? 'client' : null,
                'subject_id' => $client?->id,
                'outcome' => $document ? AgentAction::OUTCOME_APPLIED : AgentAction::OUTCOME_RECORDED,
                'fields' => $fields,
                'applied_type' => $document ? Document::class : null,
                'applied_id' => $document?->id,
                'apply_error' => $this->problem($meta['kind'], $parsed, $client),
                'idempotency_hash' => $hash,
                'ip' => $meta['ip'] ?? null,
            ]);
        });

        // The authorization itself goes to staff as a proposal (never applied automatically).
        $proposal = null;
        if ($client && $parsed) {
            $proposal = $this->writes->record($user, 'authorizations', 'Compass '.$parsed['compass_id'], [
                'agent' => $meta['agent'] ?? null,
                'client_id' => $client->id,
                'pa_start' => $parsed['pa_start'],
                'pa_end' => $parsed['pa_end'],
                'hours_per_week' => $parsed['hours_per_week'],
                'units_per_week' => $parsed['units_per_week'],
                'rate_per_unit' => $parsed['rate'],
                'service' => $parsed['service'],
                'fund_source' => $parsed['fund_source'],
                'sdl' => $parsed['sdl'],
                'compass_id' => $parsed['compass_id'],
                'document_id' => $action->applied_id,
            ], $meta['ip'] ?? null)['action'];
        }

        return ['action' => $action, 'duplicate' => false, 'parsed' => $parsed, 'proposal' => $proposal];
    }

    /** Absolute path of a file stored in the agent inbox (for staff download). */
    public static function inboxPath(AgentAction $action): ?string
    {
        $path = $action->fields['stored_path'] ?? null;

        return $path && Storage::disk(DocumentStorageService::DISK)->exists($path) ? $path : null;
    }

    private function problem(string $kind, ?array $parsed, $client): ?string
    {
        if ($kind !== 'service_authorization') {
            return null;
        }
        if (! $parsed) {
            return 'Could not read a service authorization from this PDF.';
        }
        if (! $client) {
            return 'No unique client named "'.$parsed['first_name'].' '.$parsed['last_name'].'" (Compass '.$parsed['compass_id'].').';
        }

        return null;
    }
}
