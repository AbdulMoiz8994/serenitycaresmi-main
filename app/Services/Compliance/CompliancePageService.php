<?php

namespace App\Services\Compliance;

use App\Models\BackgroundCheck;
use App\Models\Client;
use App\Models\Communication;
use App\Models\ComplianceForm;
use App\Models\Document;
use App\Models\Employee;
use App\Models\FormSubmission;
use App\Models\User;
use App\Services\RegistryMetricsService;
use App\Support\ClientRegistryStatus;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class CompliancePageService
{
    public function __construct(
        protected RegistryMetricsService $registryMetrics,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(?User $user, Carbon $period): array
    {
        $orgId = $user?->organization_id;

        $formStats = $this->registryMetrics->complianceFormStats($orgId, $period);
        $prevStats = $this->registryMetrics->complianceFormStats($orgId, $period->copy()->subMonth());
        $submitted = $formStats['received_client_ids']->flip();

        $clients = Client::withoutGlobalScopes()
            ->with([
                'coverageType',
                'statusRecord',
                'careDetails',
                'employees',
                'contacts',
                'caregiverAssignments.employee',
                'documents',
            ])
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get();

        $pastCutoff = $period->isCurrentMonth()
            ? now()->day > 5
            : true;

        $wellnessClientIds = $this->wellnessClientIds($orgId, $period);
        $lastForms = $this->latestFormsByClient($orgId);

        $rows = $clients->map(function (Client $client) use ($submitted, $pastCutoff, $wellnessClientIds, $lastForms, $period) {
            return $this->clientRow($client, $submitted, $pastCutoff, $wellnessClientIds, $lastForms, $period);
        })->values();

        $received = $formStats['received'];
        $total = $formStats['total'];
        $late = $rows->where('late', true)->count();
        $pending = max(0, $total - $received - $late);
        $missingDocs = $rows->where('compliance_missing', true)->count();
        $authRisk = $rows->filter(fn ($r) => $r['auth_expiring'] || $r['auth_expired'])->count();

        $prevReceived = $prevStats['received'];
        $prevTotal = max(1, $prevStats['total']);
        $prevPending = max(0, $prevStats['total'] - $prevReceived);

        $cycleStart = $period->copy()->startOfMonth();
        $cycleTarget = $period->copy()->startOfMonth()->day(min(5, $period->copy()->endOfMonth()->day));
        $onTrack = $formStats['received_pct'] >= 80 || (! $pastCutoff && $late === 0);

        $attention = $rows->filter(
            fn (array $row) => $row['late']
                || $row['pending']
                || $row['compliance_missing']
                || $row['auth_expiring']
                || $row['auth_expired']
        )->count();

        $allDocuments = Document::with(['documentable'])
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->latest()
            ->get();

        $expired = $allDocuments->filter(fn ($doc) => $doc->isExpired());
        $expiringSoon = $allDocuments->filter(fn ($doc) => $doc->isExpiringSoon());
        $pendingVerification = $allDocuments->where('verification_status', 'Pending');

        $wellnessCalls = Communication::withoutGlobalScopes()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->where('channel', Communication::CHANNEL_CALL)
            ->whereJsonContains('metadata->wellness_call', true)
            ->whereBetween('created_at', [$cycleStart, $period->copy()->endOfMonth()->endOfDay()])
            ->count();

        return [
            'period' => $period,
            'cycleLabel' => $period->format('F Y'),
            'monthOptions' => $this->monthOptions(),
            'rows' => $rows,
            'monthlyKpis' => [
                'total' => $total,
                'received' => $received,
                'pending' => $pending,
                'late' => $late,
                'received_pct' => $formStats['received_pct'],
                'wellness_calls' => $wellnessCalls,
                'missing_docs' => $missingDocs,
                'auth_risk' => $authRisk,
                'attention' => $attention,
            ],
            'kpiTrends' => [
                'received' => $this->trend($received, $prevReceived),
                'pending' => $this->trend($pending, $prevPending),
                'late' => $this->trend($late, max(0, $prevTotal - $prevReceived - $prevPending)),
                'rate' => $this->trend($formStats['received_pct'], $prevStats['received_pct']),
            ],
            'progress' => [
                'received' => $received,
                'late' => $late,
                'pending' => $pending,
                'total' => max(1, $total),
                'received_pct' => $total ? (int) round($received / $total * 100) : 0,
                'late_pct' => $total ? (int) round($late / $total * 100) : 0,
                'pending_pct' => $total ? (int) round($pending / max(1, $total) * 100) : 0,
                'received_delta' => $this->signedDelta($received, $prevReceived),
                'late_delta' => $this->signedDelta($late, max(0, $prevTotal - $prevReceived - $prevPending)),
                'pending_delta' => $this->signedDelta($pending, $prevPending),
            ],
            'cycleDetails' => [
                'start' => $cycleStart->format('M d, Y'),
                'target' => $cycleTarget->format('M d, Y'),
                'trend' => $onTrack ? 'On track' : 'At risk',
                'on_track' => $onTrack,
                'owner' => trim(($user?->name ?? '')),
            ],
            'expired' => $expired,
            'expiringSoon' => $expiringSoon,
            'pendingVerification' => $pendingVerification,
            'needsAttention' => $this->needsAttention($expired, $expiringSoon, $pendingVerification, $orgId),
            'hubActivity' => $this->hubActivity($expired, $expiringSoon, $pendingVerification),
            'hubDocs' => $this->hubDocs($allDocuments),
            'signedComplianceForms' => FormSubmission::query()
                ->with(['template', 'document'])
                ->where('status', FormSubmission::STATUS_SIGNED)
                ->whereHas('template', fn ($q) => $q->where('is_compliance_required', true))
                ->latest('signed_at')
                ->limit(25)
                ->get(),
            'clientSubjects' => $this->clientSubjects($clients),
            'caregiverSubjects' => $this->caregiverSubjects($orgId),
            'backgroundRows' => $this->backgroundRows($orgId),
        ];
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public function monthOptions(?Carbon $from = null): array
    {
        $from ??= now();
        $options = [];
        for ($i = 0; $i < 12; $i++) {
            $month = $from->copy()->subMonths($i)->startOfMonth();
            $options[] = [
                'value' => $month->format('Y-m'),
                'label' => $month->format('F Y'),
            ];
        }

        return $options;
    }

    public function parsePeriod(?string $value): Carbon
    {
        if (is_string($value) && preg_match('/^\d{4}-\d{2}$/', $value)) {
            return Carbon::createFromFormat('Y-m-d', $value.'-01')->startOfMonth();
        }

        return now()->startOfMonth();
    }

    /**
     * @param  Collection<int, mixed>  $submitted
     * @param  Collection<int, int>  $wellnessClientIds
     * @param  Collection<int, ComplianceForm>  $lastForms
     * @return array<string, mixed>
     */
    protected function clientRow(
        Client $client,
        Collection $submitted,
        bool $pastCutoff,
        Collection $wellnessClientIds,
        Collection $lastForms,
        Carbon $period,
    ): array {
        $auth = $client->authStatus();
        $coordinator = $client->caseCoordinator();
        $assignment = $client->relationLoaded('caregiverAssignments')
            ? $client->caregiverAssignments
                ->where('status', 'Active')
                ->sortByDesc(fn ($a) => optional($a->assigned_since)->timestamp ?? optional($a->created_at)->timestamp ?? 0)
                ->first()
            : null;
        $caregiver = $assignment?->employee ?? $client->primary_caregiver;
        $statusName = $client->statusRecord?->name ?? $client->status ?? 'Active';
        $statusKey = ClientRegistryStatus::normalize($statusName);
        $lastDoc = $client->documents->sortByDesc('created_at')->first();
        $asw = $client->contacts->first(fn ($contact) => str_contains(strtolower((string) ($contact->pivot->role ?? $contact->type ?? '')), 'asw')
            || str_contains(strtolower((string) ($contact->type ?? '')), 'adult services'));
        $mcoAsW = collect([$client->mco_name, $asw?->name ?? $coordinator?->name])->filter()->implode(' / ');

        $received = $submitted->has($client->id);
        $late = ! $received && $pastCutoff;
        $formStatus = $received ? 'Received' : ($late ? 'Late' : 'Pending');
        $lastForm = $lastForms->get($client->id);
        $lastCompliance = $lastForm?->submitted_at
            ? $lastForm->submitted_at->format('M Y').' — '.$lastForm->submitted_at->copy()->addMonth()->format('M').' due'
            : ($lastDoc?->created_at
                ? $lastDoc->created_at->format('M Y').' — '.$lastDoc->created_at->copy()->addMonth()->format('M').' due'
                : null);

        $wellnessDone = $wellnessClientIds->contains($client->id);

        return [
            'id' => $client->id,
            'show_url' => route('clients.show', $client->id),
            'name' => trim($client->first_name.' '.$client->last_name) ?: 'Client #'.$client->id,
            'initials' => strtoupper(mb_substr($client->first_name ?: 'C', 0, 1).mb_substr($client->last_name ?: '', 0, 1)),
            'dob' => $client->dob ? Carbon::parse($client->dob)->format('m/d/Y') : null,
            'age' => $client->age,
            'county' => $client->county,
            'medicaid' => $client->member_id,
            'ssn' => $client->ssn_last4 ? '**** '.$client->ssn_last4 : '—',
            'program' => $client->program_label,
            'program_display' => $client->program_display,
            'mco' => $mcoAsW !== '' ? $mcoAsW : null,
            'auth_label' => $auth['label'],
            'auth_tone' => $auth['tone'],
            'auth_expiring' => $auth['days'] !== null && $auth['days'] >= 0 && $auth['days'] <= 21,
            'auth_expired' => $auth['tone'] === 'red',
            'caregiver' => $caregiver ? trim($caregiver->first_name.' '.$caregiver->last_name) : null,
            'last_compliance' => $lastCompliance,
            'compliance_missing' => $statusKey === 'active' && (
                $client->documents->isEmpty()
                || $client->documents->where('verification_status', 'Verified')->isEmpty()
            ),
            'status' => $statusName,
            'status_key' => $statusKey,
            'status_tone' => $client->status_tone,
            'received' => $received,
            'late' => $late,
            'pending' => ! $received && ! $late,
            'form_status' => $formStatus,
            'form_tone' => $received ? 'green' : ($late ? 'red' : 'amber'),
            'wellness' => $wellnessDone ? 'Done' : ($late ? 'No answer' : 'Scheduled'),
            'wellness_tone' => $wellnessDone ? 'green' : ($late ? 'red' : 'amber'),
            'cycle' => $period->format('M'),
        ];
    }

    /**
     * @return Collection<int, int>
     */
    protected function wellnessClientIds(?int $orgId, Carbon $period): Collection
    {
        return Communication::withoutGlobalScopes()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->where('related_type', Client::class)
            ->where('channel', Communication::CHANNEL_CALL)
            ->whereJsonContains('metadata->wellness_call', true)
            ->whereBetween('created_at', [
                $period->copy()->startOfMonth(),
                $period->copy()->endOfMonth()->endOfDay(),
            ])
            ->pluck('related_id')
            ->filter()
            ->unique()
            ->values();
    }

    /**
     * @return Collection<int, ComplianceForm>
     */
    protected function latestFormsByClient(?int $orgId): Collection
    {
        try {
            return ComplianceForm::query()
                ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
                ->whereNotNull('submitted_at')
                ->orderByDesc('submitted_at')
                ->get(['id', 'client_id', 'submitted_at', 'status'])
                ->unique('client_id')
                ->keyBy('client_id');
        } catch (\Throwable) {
            return collect();
        }
    }

    /**
     * @param  Collection<int, Document>  $expired
     * @param  Collection<int, Document>  $expiringSoon
     * @param  Collection<int, Document>  $pendingVerification
     * @return array<string, int>
     */
    protected function needsAttention($expired, $expiringSoon, $pendingVerification, ?int $orgId = null): array
    {
        try {
            $ichatExpiring = BackgroundCheck::query()
                ->where('type', 'ICHAT')
                ->whereNotNull('next_due')
                ->whereBetween('next_due', [now(), now()->copy()->addDays(30)])
                ->when($orgId, fn ($q) => $q->whereHas(
                    'employee',
                    fn ($employee) => $employee->withoutGlobalScopes()->where('organization_id', $orgId)
                ))
                ->count();
        } catch (\Throwable) {
            $ichatExpiring = 0;
        }

        return [
            'expired' => $expired->count(),
            'pending_review' => $pendingVerification->count(),
            'expiring' => $expiringSoon->count(),
            'ichat_expiring' => $ichatExpiring,
            'signed_forms' => FormSubmission::query()
                ->where('status', FormSubmission::STATUS_SIGNED)
                ->whereHas('template', fn ($q) => $q->where('is_compliance_required', true))
                ->count(),
        ];
    }

    /**
     * @param  Collection<int, Document>  $expired
     * @param  Collection<int, Document>  $expiringSoon
     * @param  Collection<int, Document>  $pendingVerification
     * @return Collection<int, array{label: string, who: string, tag: string, tone: string}>
     */
    protected function hubActivity($expired, $expiringSoon, $pendingVerification): Collection
    {
        return collect()
            ->merge($expired->take(2)->map(fn ($d) => [
                'label' => $d->name,
                'who' => trim(($d->documentable?->first_name ?? '').' '.($d->documentable?->last_name ?? '')),
                'tag' => 'Expired',
                'tone' => 'red',
            ]))
            ->merge($expiringSoon->take(2)->map(fn ($d) => [
                'label' => $d->name,
                'who' => trim(($d->documentable?->first_name ?? '').' '.($d->documentable?->last_name ?? '')),
                'tag' => 'NEW',
                'tone' => 'pink',
            ]))
            ->merge($pendingVerification->take(2)->map(fn ($d) => [
                'label' => $d->name,
                'who' => trim(($d->documentable?->first_name ?? '').' '.($d->documentable?->last_name ?? '')),
                'tag' => 'NEW',
                'tone' => 'pink',
            ]))
            ->take(4)
            ->values();
    }

    /**
     * @param  Collection<int, Document>  $documents
     * @return Collection<int, array{id: int, name: string, who: string, status: string, hay: string, download: string}>
     */
    protected function hubDocs(Collection $documents): Collection
    {
        return $documents->take(250)->map(function (Document $doc) {
            $who = trim(($doc->documentable?->first_name ?? '').' '.($doc->documentable?->last_name ?? ''));
            $status = $doc->isExpired()
                ? 'Expired'
                : ($doc->isExpiringSoon() ? 'Expiring' : (string) ($doc->verification_status ?: 'Filed'));

            return [
                'id' => $doc->id,
                'name' => (string) $doc->name,
                'who' => $who,
                'status' => $status,
                'hay' => strtolower($doc->name.' '.$who.' '.$status),
                'download' => route('documents.download', $doc->id),
            ];
        })->values();
    }

    /**
     * @param  Collection<int, Client>  $clients
     * @return Collection<int, array{id: int, label: string, meta: ?string}>
     */
    protected function clientSubjects(Collection $clients): Collection
    {
        return $clients->map(fn (Client $client) => [
            'id' => $client->id,
            'label' => trim($client->first_name.' '.$client->last_name) ?: 'Client #'.$client->id,
            'meta' => $client->member_id ? 'Medicaid: '.$client->member_id : null,
        ])->values();
    }

    /**
     * @return Collection<int, array{id: int, label: string, meta: ?string}>
     */
    protected function caregiverSubjects(?int $orgId): Collection
    {
        return Employee::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->where('position', 'Caregiver')
            ->select(['id', 'first_name', 'last_name', 'position'])
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get()
            ->map(fn (Employee $employee) => [
                'id' => $employee->id,
                'label' => trim($employee->first_name.' '.$employee->last_name) ?: 'Caregiver #'.$employee->id,
                'meta' => $employee->position,
            ])
            ->values();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    protected function backgroundRows(?int $orgId): Collection
    {
        $caregivers = Employee::withoutGlobalScopes()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->where('position', 'Caregiver')
            ->with('backgroundChecks')
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get();

        return $caregivers->map(function (Employee $caregiver) {
            $checks = $caregiver->backgroundChecks->keyBy('type');
            $ichat = $checks->get('ICHAT');
            $flagged = $caregiver->backgroundChecks->contains(fn ($c) => (string) $c->status === 'Flagged');
            $ichatDue = false;
            $ichatLabel = $ichat?->status ?: 'Pending';

            if ($ichat?->next_due) {
                $days = (int) now()->startOfDay()->diffInDays($ichat->next_due->copy()->startOfDay(), false);
                if ($days <= 30) {
                    $ichatDue = true;
                    $ichatLabel = $days < 0 ? 'Overdue' : 'Due '.$days.'d';
                }
            }

            if ($flagged) {
                $status = 'Flagged';
                $tone = 'red';
            } elseif ($ichatDue) {
                $status = 'ICHAT due';
                $tone = 'amber';
            } elseif ($caregiver->backgroundChecks->isEmpty()) {
                $status = 'In onboarding';
                $tone = 'amber';
            } else {
                $status = 'All clear';
                $tone = 'green';
            }

            return [
                'id' => $caregiver->id,
                'show_url' => route('caregivers.show', $caregiver->id),
                'name' => trim($caregiver->first_name.' '.$caregiver->last_name) ?: 'Caregiver #'.$caregiver->id,
                'initials' => strtoupper(mb_substr($caregiver->first_name ?: 'C', 0, 1).mb_substr($caregiver->last_name ?: '', 0, 1)),
                'champs' => $checks->get('CHAMPS')?->status ?: 'Enrolling',
                'ichat' => $ichatLabel,
                'sam' => $checks->get('SAM')?->status ?: '—',
                'oig' => $checks->get('OIG')?->status ?: '—',
                'status' => $status,
                'status_tone' => $tone,
                'flagged' => $flagged,
                'ichat_due' => $ichatDue,
            ];
        })->values();
    }

    /**
     * @return array{label: string, up: bool}
     */
    protected function trend(int $current, int $previous): array
    {
        if ($previous === 0) {
            return ['label' => $current > 0 ? '+100%' : '0%', 'up' => $current >= $previous];
        }

        $delta = (int) round((($current - $previous) / $previous) * 100);

        return [
            'label' => ($delta > 0 ? '+' : '').$delta.'%',
            'up' => $delta >= 0,
        ];
    }

    protected function signedDelta(int $current, int $previous): string
    {
        $delta = $current - $previous;
        if ($delta === 0) {
            return '0%';
        }

        $pct = $previous === 0 ? 100 : (int) round(($delta / $previous) * 100);

        return ($pct > 0 ? '+' : '').$pct.'%';
    }
}
