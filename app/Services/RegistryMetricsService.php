<?php

namespace App\Services;

use App\Models\Client;
use App\Models\ComplianceForm;
use App\Models\Document;
use App\Models\Employee;
use App\Support\AgencyScope;
use App\Support\CaregiverRegistryMetrics;
use App\Support\CaregiverStatus;
use App\Support\ClientRegistryStatus;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class RegistryMetricsService
{
    public function __construct(
        protected ApprovalQueueMetricsService $queueMetrics,
    ) {}

    public function organizationId(): ?int
    {
        return AgencyScope::organizationId();
    }

    /**
     * @return Collection<int, Client>
     */
    public function clients(): Collection
    {
        $clients = Client::query()
            ->tap(fn ($q) => AgencyScope::applyOrganization($q))
            ->with([
                'coverageType',
                'statusRecord',
                'careDetails',
                'employees',
                'contacts',
                'caregiverAssignments.employee',
                'documents',
            ])
            ->latest()
            ->get();

        $this->attachAuthorizationDocumentFlags($clients);

        return $clients;
    }

    /**
     * One batched documents query for clients with no Care Detail — drives the
     * registry "PDF on file / no auth" alert without hydrating every document row.
     *
     * @param  Collection<int, Client>  $clients
     */
    protected function attachAuthorizationDocumentFlags(Collection $clients): void
    {
        $needsCheck = $clients->filter(fn (Client $c) => $c->currentAuthorization() === null);
        $hitIds = [];

        if ($needsCheck->isNotEmpty()) {
            $hitIds = Document::query()
                ->where('documentable_type', Client::class)
                ->whereIn('documentable_id', $needsCheck->modelKeys())
                ->whereNull('archived_at')
                ->where(function ($q) {
                    $q->where('folder', 'authorizations')
                        ->orWhere('name', 'like', '%authoriz%')
                        ->orWhere('original_filename', 'like', '%authoriz%')
                        ->orWhere('category', 'like', '%authoriz%')
                        ->orWhere('name', 'like', '%prior auth%')
                        ->orWhere('original_filename', 'like', '%prior auth%')
                        ->orWhere('name', 'like', '%time and task%')
                        ->orWhere('name', 'like', '%time & task%')
                        ->orWhere('original_filename', 'like', '%time and task%')
                        ->orWhere('original_filename', 'like', '%time & task%')
                        ->orWhere('name', 'like', '%dhs-1210%')
                        ->orWhere('name', 'like', '%dhs 1210%')
                        ->orWhere('original_filename', 'like', '%dhs-1210%')
                        ->orWhere('original_filename', 'like', '%dhs 1210%')
                        ->orWhere('name', 'like', '%task sheet%')
                        ->orWhere('original_filename', 'like', '%task sheet%');
                })
                ->distinct()
                ->pluck('documentable_id')
                ->all();
        }

        $hit = array_fill_keys($hitIds, true);

        foreach ($clients as $client) {
            $client->setAttribute('has_authorization_document', isset($hit[$client->id]));
        }
    }

    /**
     * @return array{total:int,active:int,pending:int,denied:int,deceased:int,recovery:int,on_hold:int,discharged:int,auth_expiring:int,auth_expired:int,compliance_missing:int,dhs:int,mich:int,attention:int}
     */
    public function clientStats(?Collection $clients = null): array
    {
        $clients ??= $this->clients();

        $rows = $clients->map(function (Client $client) {
            $statusName = $client->statusRecord?->name ?? $client->status ?? 'Pending';
            $statusKey = ClientRegistryStatus::normalize($statusName);

            return [
                'status' => $statusKey,
                'program' => $client->program_label,
            ];
        });

        $authExpiring = $clients->filter(function (Client $client) {
            if (ClientRegistryStatus::normalize($client->statusRecord?->name ?? $client->status ?? 'Pending') !== 'active') {
                return false;
            }
            $days = $client->authStatus()['days'];

            return $days !== null && $days >= 0 && $days <= 21;
        });
        $authExpired = $clients->filter(fn (Client $client) => ClientRegistryStatus::normalize($client->statusRecord?->name ?? $client->status ?? 'Pending') === 'active' && $client->authStatus()['tone'] === 'red');
        $complianceMissing = $clients->filter(function (Client $client) {
            $status = ClientRegistryStatus::normalize($client->statusRecord?->name ?? $client->status ?? 'Active');
            if ($status !== 'active') {
                return false;
            }

            $docs = $client->relationLoaded('documents') ? $client->documents : $client->documents()->get();
            if ($docs->isEmpty()) {
                return true;
            }

            return $docs->where('verification_status', 'Verified')->isEmpty();
        });

        return [
            'total' => $clients->count(),
            'active' => $rows->where('status', 'active')->count(),
            'pending' => $rows->where('status', 'pending')->count(),
            'denied' => $rows->where('status', 'denied')->count(),
            'deceased' => $rows->where('status', 'deceased')->count(),
            'recovery' => $rows->where('status', 'recovery')->count(),
            'on_hold' => $rows->where('status', 'on_hold')->count(),
            'discharged' => $rows->where('status', 'discharged')->count(),
            'auth_expiring' => $authExpiring->count(),
            'auth_expired' => $authExpired->count(),
            'compliance_missing' => $complianceMissing->count(),
            'dhs' => $rows->filter(fn ($r) => ($r['program'] ?? null) === 'DHS' && $r['status'] === 'active')->count(),
            'mich' => $rows->filter(fn ($r) => ($r['program'] ?? null) === 'MICH' && $r['status'] === 'active')->count(),
            'attention' => $clients->filter(function (Client $client) use ($authExpiring, $authExpired, $complianceMissing) {
                $status = ClientRegistryStatus::normalize($client->statusRecord?->name ?? $client->status ?? 'Active');

                return $status === 'on_hold'
                    || $authExpiring->contains('id', $client->id)
                    || $authExpired->contains('id', $client->id)
                    || $complianceMissing->contains('id', $client->id);
            })->count(),
        ];
    }

    /**
     * @param  iterable<int, array{status_key?: string, status?: string, program?: string}>  $rows
     * @return array<string, int>
     */
    public function clientTabCounts(iterable $rows): array
    {
        return ClientRegistryStatus::tabCounts($rows);
    }

    public function activeClientCount(): int
    {
        return $this->clientStats()['active'];
    }

    /**
     * @return Collection<int, Employee>
     */
    public function caregivers(): Collection
    {
        return Employee::query()
            ->tap(fn ($q) => AgencyScope::applyOrganization($q))
            ->with([
                // total_weekly_hours → currentAuthorization() needs careDetails on each client.
                'assignments.client.careDetails',
                'backgroundChecks',
                'complianceForms',
                'schedules',
            ])
            ->where('position', 'Caregiver')
            ->latest()
            ->get();
    }

    /**
     * @return array{total:int,active:int,pending:int,on_hold:int,on_leave:int,inactive:int,checks_expiring:int,checks_overdue:int,checks_flagged:int,compliance_missing:int,visits_expiring:int,attention:int,family_pct:int,compliance_pct:int}
     */
    public function caregiverStats(?Collection $caregivers = null): array
    {
        $caregivers ??= $this->caregivers();

        $normalized = $caregivers->map(fn (Employee $c) => CaregiverStatus::normalize($c));
        $flags = $caregivers->map(fn (Employee $c) => CaregiverRegistryMetrics::rowFlags($c));
        $active = $normalized->filter(fn ($status) => $status === 'Active')->count();
        $checksExpiring = $flags->filter(fn ($row) => $row['checks_expiring'])->count();
        $checksFlagged = $flags->filter(fn ($row) => $row['checks_flagged'])->count();
        $complianceMissing = $flags->filter(fn ($row) => $row['compliance_missing'])->count();
        $visitsExpiring = $caregivers->filter(fn (Employee $c) => CaregiverRegistryMetrics::visitsExpiring($c))->count();

        return [
            'total' => $caregivers->count(),
            'active' => $active,
            'pending' => $normalized->filter(fn ($status) => $status === 'Pending')->count(),
            'on_hold' => $normalized->filter(fn ($status) => $status === 'On Hold')->count(),
            'on_leave' => $normalized->filter(fn ($status) => $status === 'On Leave')->count(),
            'inactive' => $normalized->filter(fn ($status) => $status === 'Inactive')->count(),
            'checks_expiring' => $checksExpiring,
            'checks_overdue' => $flags->filter(fn ($row) => ! empty($row['checks_overdue']))->count(),
            'checks_flagged' => $checksFlagged,
            'compliance_missing' => $complianceMissing,
            'visits_expiring' => $visitsExpiring,
            'attention' => $caregivers->filter(function (Employee $c) {
                $row = CaregiverRegistryMetrics::rowFlags($c);

                return $row['checks_expiring'] || $row['checks_flagged'] || $row['compliance_missing']
                    || $row['status'] === 'Pending' || $row['status'] === 'On Hold'
                    || CaregiverRegistryMetrics::visitsExpiring($c);
            })->count(),
            'family_pct' => $caregivers->count()
                ? (int) round($caregivers->where('caregiver_type', 'Family')->count() / $caregivers->count() * 100)
                : 0,
            'compliance_pct' => $active > 0
                ? (int) round($complianceMissing / $active * 100)
                : 0,
        ];
    }

    public function activeCaregiverCount(): int
    {
        return $this->caregiverStats()['active'];
    }

    /**
     * Single source of truth for the monthly compliance-form cycle: how many
     * ACTIVE clients have this month's compliance form in. Monthly forms are
     * only required for clients currently receiving services, so deceased /
     * discharged / denied clients are excluded from both the denominator and
     * the "late" count. Used by the Compliance page tracker and the Reports
     * "Monthly forms received" KPI so the two pages can never disagree, and the
     * active roster (active_client_ids) is returned so the tracker scopes to the
     * exact same set (client review item A5).
     *
     * @return array{total:int,received:int,received_pct:int,received_client_ids:Collection<int,int>,active_client_ids:Collection<int,int>}
     */
    // Accept the base Carbon\Carbon (parent of Illuminate\Support\Carbon) so
    // callers can pass either now() (Illuminate subclass) or a Carbon::createFromFormat
    // result (base class) without a TypeError — both are valid month markers.
    public function complianceFormStats(?int $organizationId, ?\Carbon\Carbon $period = null): array
    {
        $period ??= now();

        // Active clients are the only ones that owe a monthly form.
        $activeClientIds = Client::withoutGlobalScopes()
            ->when($organizationId, fn ($q) => $q->where('organization_id', $organizationId))
            ->where('status', 'Active')
            ->pluck('id')
            ->values();

        try {
            $receivedClientIds = ComplianceForm::query()
                ->whereNotNull('submitted_at')
                ->whereMonth('submitted_at', $period->month)
                ->whereYear('submitted_at', $period->year)
                ->when($organizationId, fn ($q) => $q->where('organization_id', $organizationId))
                ->pluck('client_id')
                ->filter()
                ->unique()
                ->intersect($activeClientIds)
                ->values();
        } catch (\Throwable) {
            $receivedClientIds = collect();
        }

        $total = $activeClientIds->count();
        $received = $receivedClientIds->count();

        return [
            'total' => $total,
            'received' => $received,
            'received_pct' => $total ? (int) round($received / $total * 100) : 0,
            'received_client_ids' => $receivedClientIds,
            'active_client_ids' => $activeClientIds,
        ];
    }

    /**
     * Billing & Claims Audit metrics for the current month (aligned with registry header + tabs).
     * Claim-audit rows are merged with unmatched client invoices so dashboard money KPIs
     * stay in sync with billing holds on the approval queue.
     *
     * @return array{in_flight:int,outstanding_amount:float,billed_amount:float,collected_amount:float}
     */
    public function billingClaimStats(?int $organizationId, ?Carbon $period = null): array
    {
        return $this->queueMetrics->periodBillingDollarStats(
            $organizationId,
            $period ?? now()->startOfMonth()
        );
    }

    /**
     * Total accounts-receivable outstanding across every period (running balance).
     *
     * @return array{outstanding_amount: float, in_flight: int}
     */
    public function totalOutstanding(?int $organizationId): array
    {
        return $this->queueMetrics->totalOutstanding($organizationId);
    }
}
