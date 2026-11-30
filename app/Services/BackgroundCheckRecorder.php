<?php

namespace App\Services;

use App\Models\BackgroundCheck;
use App\Models\BackgroundCheckRun;
use App\Models\Employee;
use App\Support\BackgroundCheckTypes;
use Illuminate\Http\UploadedFile;

/**
 * One path for recording a background-check result, shared by the caregiver
 * Background Checks tab, the client chart's Caregiver tab and the agency-wide
 * Background Checks page. Every result is appended to Check History (never
 * overwritten) and the standing summary is re-synced from the latest finished
 * run, so the three screens can never disagree.
 */
class BackgroundCheckRecorder
{
    /** Statuses that mean a run finished with a real result. */
    public const FINISHED = ['Clear', 'Flagged', 'On file', 'Exempted'];

    /**
     * @param  array<string, mixed>  $data  type, status, last_run, next_due, result, note,
     *                                      provider_id, association_date, report_document_id
     */
    public function record(Employee $caregiver, array $data, ?UploadedFile $report = null, string $source = 'Manual entry'): BackgroundCheckRun
    {
        $type = (string) $data['type'];
        $runDate = ! empty($data['last_run']) ? (string) $data['last_run'] : now()->toDateString();
        $nextDue = ! empty($data['next_due'])
            ? (string) $data['next_due']
            : optional(BackgroundCheckTypes::nextDue($type, $runDate))?->toDateString();

        $reportDocId = $data['report_document_id'] ?? null;
        if ($report) {
            $doc = app(DocumentStorageService::class)->storeUploadedFile(
                $report,
                $caregiver,
                $type.' report — '.trim($caregiver->first_name.' '.$caregiver->last_name).' · '.$runDate,
                'Background Check',
            );
            $reportDocId = $doc->id;
        }

        $run = BackgroundCheckRun::create([
            'organization_id' => $caregiver->organization_id,
            'employee_id' => $caregiver->id,
            'type' => $type,
            'status' => (string) $data['status'],
            'result' => $data['result'] ?? null,
            'run_date' => $runDate,
            'next_due' => $nextDue,
            'run_by' => auth()->user()?->name,
            'source' => $source,
            'report_document_id' => $reportDocId,
            'note' => $data['note'] ?? null,
        ]);

        $this->syncSummary($caregiver, $type);

        if ($type === 'CHAMPS' && ! empty($data['provider_id'])) {
            $this->saveChampsProvider($caregiver, (string) $data['provider_id'], $data['association_date'] ?? null);
        }

        return $run;
    }

    /**
     * The CHAMPS pass: a Provider ID on file. Kept on the caregiver profile
     * (champs_provider_id / champs_association_date, which pay eligibility
     * reads) and mirrored onto the CHAMPS check row.
     */
    public function saveChampsProvider(Employee $caregiver, string $providerId, ?string $associationDate): void
    {
        $providerId = trim($providerId);

        BackgroundCheck::where('employee_id', $caregiver->id)
            ->where('type', 'CHAMPS')
            ->update(['provider_id' => $providerId]);

        $attrs = ['champs_provider_id' => $providerId, 'champs_status' => 'Associated'];
        if (! empty($associationDate)) {
            $attrs['champs_association_date'] = $associationDate;
        }
        $caregiver->forceFill($attrs)->save();
    }

    /**
     * Point the summary row at the most recent FINISHED run for a type. A run
     * that's still pending (Submitted / Enrolling) is kept in history but does
     * not move the standing status until a result comes back.
     */
    public function syncSummary(Employee $caregiver, string $type): void
    {
        $runs = BackgroundCheckRun::where('employee_id', $caregiver->id)
            ->where('type', $type)
            ->orderByDesc('run_date')->orderByDesc('id')
            ->get();
        if ($runs->isEmpty()) {
            return;
        }

        $base = $runs->first(fn ($r) => in_array($r->status, self::FINISHED, true)) ?? $runs->first();

        $attrs = [
            'organization_id' => $caregiver->organization_id,
            'status' => $base->status,
            'is_exempt' => $base->status === 'Exempted',
            'result' => $base->result,
            'last_run' => $base->run_date,
            'next_due' => $base->next_due,
            'approved_by' => $base->run_by,
            'approved_at' => in_array($base->status, ['Clear', 'On file', 'Exempted'], true) ? ($base->run_date ?: now()->toDateString()) : null,
        ];
        if ($base->report_document_id) {
            $attrs['report_document_id'] = $base->report_document_id;
        }

        BackgroundCheck::updateOrCreate(
            ['employee_id' => $caregiver->id, 'type' => $type],
            $attrs,
        );
    }
}
