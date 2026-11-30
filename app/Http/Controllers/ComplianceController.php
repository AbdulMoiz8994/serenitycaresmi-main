<?php

namespace App\Http\Controllers;

use App\Models\BackgroundCheck;
use App\Models\Client;
use App\Models\Communication;
use App\Models\Document;
use App\Models\Employee;
use App\Models\FormSubmission;
use App\Models\FormTemplate;
use Illuminate\Support\Carbon;

class ComplianceController extends Controller
{
    public function index()
    {
        $this->authorize('viewAny', Document::class);

        $orgId = auth()->user()?->organization_id;

        // ── Selected compliance cycle ───────────────────────────────────────
        // VELORA v3: the page opens on LAST month, the cycle still being
        // closed (check-ins for a month happen at month-end / early next
        // month). Any month stays viewable via ?period=YYYY-MM.
        $periodParam = request()->query('period');
        $period = ($periodParam && preg_match('/^\d{4}-\d{2}$/', (string) $periodParam))
            ? Carbon::createFromFormat('!Y-m', $periodParam)->startOfMonth()
            : now()->startOfMonth()->subMonthNoOverflow();

        $cycleLabel = $period->format('F Y');
        $cycleMonth = $period->format('F');
        $isCurrentMonth = $period->isSameMonth(now());
        $isPastMonth = $period->lt(now()->startOfMonth());
        $pastCutoff = $isPastMonth || ($isCurrentMonth && now()->day > 5);

        $prevPeriod = $period->copy()->subMonthNoOverflow()->format('Y-m');
        $nextPeriod = $period->copy()->addMonthNoOverflow()->format('Y-m');
        $canGoNext = $period->lt(now()->startOfMonth());
        $periodOptions = collect(range(0, 5))->map(fn ($o) => [
            'value' => now()->startOfMonth()->subMonthsNoOverflow($o)->format('Y-m'),
            'label' => now()->startOfMonth()->subMonthsNoOverflow($o)->format('F Y'),
        ])->values();

        // ── Documents (org-scoped) ──────────────────────────────────────────
        $allDocuments = Document::with(['documentable'])
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->get();

        $expired = $allDocuments->filter(fn ($doc) => ! $doc->archived_at && $doc->isExpired());
        $expiringSoon = $allDocuments->filter(fn ($doc) => ! $doc->archived_at && $doc->isExpiringSoon());
        $pendingVerification = $allDocuments->filter(fn ($doc) => ! $doc->archived_at && $doc->verification_status === 'Pending');

        $formStats = app(\App\Services\RegistryMetricsService::class)
            ->complianceFormStats($orgId, $period);
        $submitted = $formStats['received_client_ids']->flip();

        // ── Wellness calls for the cycle (unchanged source) ─────────────────
        $cycleStart = $period->copy()->startOfMonth();
        $cycleEnd = $period->copy()->endOfMonth()->endOfDay();
        $wellnessByClient = Communication::withoutGlobalScopes()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->where('related_type', Client::class)
            ->where('channel', Communication::CHANNEL_CALL)
            ->where(function ($q) {
                $q->whereJsonContains('metadata->wellness_call', true)
                    ->orWhere('subject', 'like', '%wellness%');
            })
            ->whereRaw(\App\Services\Communication\CommunicationDashboardService::OCCURRED_AT.' BETWEEN ? AND ?', [
                $cycleStart->toDateTimeString(),
                $cycleEnd->toDateTimeString(),
            ])
            ->orderByRaw(\App\Services\Communication\CommunicationDashboardService::OCCURRED_AT.' asc')
            ->get()
            ->keyBy('related_id');

        $clients = Client::withoutGlobalScopes()
            ->with(['coverageType', 'caregiverAssignments', 'employees'])
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->whereIn('id', $formStats['active_client_ids'])
            ->get();

        // Check-in records for the cycle. Periods are stored both as 'Y-m' and
        // 'Y-m-01', so match both (the old query only matched 'Y-m').
        $formsByClient = \App\Models\ComplianceForm::query()
            ->whereIn('period', [$period->format('Y-m'), $period->format('Y-m').'-01'])
            ->whereNull('reversed_at')
            ->orderByDesc('updated_at')
            ->get()
            ->groupBy('client_id')
            ->map(fn ($forms) => $forms->first());

        $tracker = $clients->map(function (Client $client) use ($submitted, $pastCutoff, $wellnessByClient, $formsByClient) {
            $caregiver = $client->primary_caregiver;
            $form = $formsByClient->get($client->id);
            $hasForm = $submitted->has($client->id);
            $hasCall = $wellnessByClient->has($client->id);
            $received = $hasForm || $hasCall;
            $viaCall = $hasCall && ! $hasForm;
            $wellness = $this->wellnessMeta($wellnessByClient->get($client->id));

            $days = is_array($form?->days) ? $form->days : [];
            $daysMissing = collect($days)->filter(fn ($x) => ($x['state'] ?? 'worked') !== 'worked')->count();

            $state = $received ? 'verified' : ($form ? 'review' : 'missing');
            $how = $viaCall ? 'Wellness call'
                : ($hasForm ? (strtolower((string) $form?->submitted_via) === 'app' ? 'App check-in' : 'Check-in')
                : ($form ? 'Started, not verified' : '—'));

            $delivered = $form?->delivered_hours !== null ? (float) $form->delivered_hours : null;
            $authorized = $form?->authorized_hours !== null ? (float) $form->authorized_hours : null;
            $fmt = fn ($h) => rtrim(rtrim(number_format((float) $h, 1), '0'), '.');

            return [
                'id' => $client->id,
                'client' => trim($client->first_name.' '.$client->last_name) ?: 'Client #'.$client->id,
                'initials' => strtoupper(mb_substr($client->first_name ?: 'C', 0, 1).mb_substr($client->last_name ?: '', 0, 1)),
                'photo' => $client->photoUrl(),
                'caregiver' => $caregiver ? trim($caregiver->first_name.' '.$caregiver->last_name) : null,
                'caregiver_id' => $caregiver?->id,
                'program' => $client->program_label,
                'program_display' => $client->program_display,
                'via_call' => $viaCall,
                'days_missing' => $daysMissing,
                'received' => $received,
                'late' => ! $received && $pastCutoff,
                'state' => $state,
                'how' => $how,
                'hours' => ($delivered !== null && $authorized) ? $fmt($delivered).' of '.$fmt($authorized).' hrs' : null,
                'wellness_label' => $wellness['label'],
                'wellness_tone' => $wellness['tone'],
            ];
        })->sortBy(fn ($r) => ['missing' => 0, 'review' => 1, 'verified' => 2][$r['state']].'|'.$r['client'])->values();

        $received = $tracker->where('received', true)->count();
        $total = $formStats['total'];
        $notReceived = $tracker->where('received', false);

        // Next Tuesday payroll batch (today if it's Tuesday).
        $payDay = now()->isTuesday() ? now()->startOfDay() : now()->next(Carbon::TUESDAY);

        $monthlyKpis = [
            'total' => $total,
            'received' => $received,
            'pending' => max(0, $total - $received),
            'missing' => $tracker->where('state', 'missing')->count(),
            'review' => $tracker->where('state', 'review')->count(),
            'no_caregiver' => $notReceived->whereNull('caregiver')->count(),
            'late' => 0,
            'received_pct' => (int) round($received / max(1, $total) * 100),
            'wellness_calls' => $wellnessByClient->count(),
            'pay_day' => $payDay->format('l, M j'),
            'pay_cutoff' => $payDay->copy()->subDay()->format('l'),
        ];

        $prevStats = app(\App\Services\RegistryMetricsService::class)
            ->complianceFormStats($orgId, $period->copy()->subMonthNoOverflow());
        $monthlyKpis['prev_label'] = $period->copy()->subMonthNoOverflow()->format('F');
        $monthlyKpis['prev_received'] = (int) ($prevStats['received'] ?? 0);
        $monthlyKpis['prev_total'] = (int) ($prevStats['total'] ?? 0);

        // ── EVV for the cycle ───────────────────────────────────────────────
        $evv = $this->evvStats($orgId, $period);
        try {
            $evvTracker = app(\App\Services\Evv\EvvTrackerService::class)->build($orgId);
        } catch (\Throwable $e) {
            report($e);
            $evvTracker = null;
        }

        // ── Document Hub ────────────────────────────────────────────────────
        try {
            $ichatExpiring = BackgroundCheck::where('type', 'ICHAT')
                ->whereNotNull('next_due')
                ->whereBetween('next_due', [now(), now()->copy()->addDays(30)])
                ->count();
        } catch (\Throwable $e) {
            $ichatExpiring = 0;
        }

        $needsAttention = [
            'expired' => $expired->count(),
            'pending_review' => $pendingVerification->count(),
            'expiring' => $expiringSoon->count(),
            'ichat_expiring' => $ichatExpiring,
            'signed_forms' => FormSubmission::query()
                ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
                ->where('status', FormSubmission::STATUS_SIGNED)
                ->whereHas('template', fn ($q) => $q->where('is_compliance_required', true))
                ->count(),
        ];

        $signedComplianceForms = FormSubmission::query()
            ->with(['template', 'document'])
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->where('status', FormSubmission::STATUS_SIGNED)
            ->whereHas('template', fn ($q) => $q->where('is_compliance_required', true))
            ->latest('signed_at')
            ->limit(25)
            ->get();

        // Review queue, grouped by the person each document belongs to.
        $reviewQueue = $pendingVerification
            ->groupBy(fn (Document $d) => (str_contains((string) $d->documentable_type, 'Employee') ? 'Employee' : 'Client').':'.$d->documentable_id)
            ->map(function ($docs, $key) {
                [$kind, $id] = explode(':', $key);
                $owner = $docs->first()->documentable;
                $name = trim(($owner->first_name ?? '').' '.($owner->last_name ?? '')) ?: ($kind === 'Employee' ? 'Caregiver' : 'Client').' #'.$id;
                $dupes = $docs->groupBy(fn ($d) => mb_strtolower(trim((string) $d->name)))->filter(fn ($g) => $g->count() > 1);

                return [
                    'key' => $key,
                    'kind' => $kind === 'Employee' ? 'Caregiver' : 'Client',
                    'id' => (int) $id,
                    'name' => $name,
                    'initials' => strtoupper(mb_substr($owner->first_name ?? 'D', 0, 1).mb_substr($owner->last_name ?? '', 0, 1)),
                    'photo' => $owner && method_exists($owner, 'photoUrl') ? $owner->photoUrl() : null,
                    'meta' => $kind === 'Employee' ? 'Caregiver' : ('Client · '.($owner?->program_label ?? '—')),
                    'url' => $kind === 'Employee' ? url('/caregivers/'.$id.'?tab=documents') : url('/clients/'.$id.'?tab=documents'),
                    'count' => $docs->count(),
                    'dupes' => $dupes->map(fn ($g) => $g->first()->name.' ×'.$g->count())->values()->all(),
                    'docs' => $docs->sortBy('name')->map(fn (Document $d) => [
                        'id' => $d->id,
                        'name' => $d->name ?: 'Document',
                        'category' => $d->category ?: ($d->type ?: ''),
                        'uploaded' => optional($d->created_at)->format('M j, Y'),
                        'download' => route('documents.download', $d->id),
                        'verify' => route('documents.verify', $d->id),
                    ])->values()->all(),
                ];
            })
            ->sortByDesc('count')
            ->values();

        $hubDocsFiltered = $allDocuments
            ->filter(fn (Document $doc) => ! $doc->archived_at)
            ->sortBy('name')
            ->values();
        $hubDocumentsTotal = $hubDocsFiltered->count();
        $hubDocuments = $hubDocsFiltered
            ->take(500)
            ->map(function (Document $doc) {
                $isExpired = $doc->isExpired();
                $isExpiring = $doc->isExpiringSoon();
                $isPending = $doc->verification_status === 'Pending';

                return [
                    'id' => $doc->id,
                    'name' => $doc->name ?: 'Document',
                    'subject' => trim(($doc->documentable?->first_name ?? '').' '.($doc->documentable?->last_name ?? '')) ?: '—',
                    'subject_type' => class_basename($doc->documentable_type ?? '') ?: '—',
                    'category' => $doc->category ?: ($doc->type ?: 'Document'),
                    'status' => $isExpired ? 'Expired' : ($isExpiring ? 'Expiring' : ($isPending ? 'Pending review' : ($doc->verification_status ?: 'Filed'))),
                    'status_tone' => $isExpired ? 'red' : (($isExpiring || $isPending) ? 'amber' : 'green'),
                    'download' => route('documents.download', $doc->id),
                ];
            })->values();

        $clientSubjects = Client::query()
            ->select(['id', 'first_name', 'last_name', 'member_id'])
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get()
            ->map(fn (Client $client) => [
                'id' => $client->id,
                'label' => trim($client->first_name.' '.$client->last_name) ?: 'Client #'.$client->id,
                'meta' => $client->member_id ? 'Medicaid: '.$client->member_id : null,
            ])
            ->values();

        $caregiverSubjects = Employee::query()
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

        $missingDocs = (new \App\Services\DocumentHubService())->missing($orgId);

        // Missing documents organized BY PERSON (Ali, Sep 26): one row per
        // person, each missing item tagged by impact.
        $impact = ['champs' => 'bill', 'dhs_medical' => 'bill', 'live_in' => 'evv', 'missing_id' => 'file', 'medicaid' => 'file'];
        $shortLabel = ['champs' => 'CHAMPS association', 'dhs_medical' => 'Medical needs form', 'live_in' => 'Live-in exemption renewal', 'missing_id' => 'State ID', 'medicaid' => 'Medicaid card'];
        $missingByPerson = [];
        foreach ($missingDocs as $cat) {
            foreach ($cat['people'] ?? [] as $p) {
                $k = $p['type'].':'.$p['id'];
                if (! isset($missingByPerson[$k])) {
                    $missingByPerson[$k] = [
                        'key' => $k, 'id' => $p['id'], 'name' => $p['name'],
                        'type' => $p['type'], 'kind' => $p['type'] === 'Employee' ? 'Caregiver' : 'Client',
                        'url' => $p['url'], 'items' => [],
                        'photo' => optional($p['type'] === 'Employee' ? Employee::find($p['id']) : Client::find($p['id']))->photoUrl(),
                    ];
                }
                $missingByPerson[$k]['items'][] = [
                    'key' => $cat['key'],
                    'label' => $shortLabel[$cat['key']] ?? $cat['label'],
                    'doc' => $cat['doc'],
                    'impact' => $impact[$cat['key']] ?? 'file',
                    'detail' => $cat['key'] === 'live_in' ? $p['detail'] : null,
                ];
            }
        }
        $rank = ['bill' => 0, 'evv' => 1, 'file' => 2];
        $missingByPerson = collect($missingByPerson)->map(function ($p) use ($rank) {
            usort($p['items'], fn ($a, $b) => $rank[$a['impact']] <=> $rank[$b['impact']]);
            $p['worst'] = $rank[$p['items'][0]['impact']] ?? 2;
            $p['count'] = count($p['items']);

            return $p;
        })->sortBy(fn ($p) => $p['worst'] * 100 - $p['count'])->values();

        $missingKpis = [
            'items' => $missingByPerson->sum('count'),
            'people' => $missingByPerson->count(),
            'cant_bill' => $missingByPerson->where('worst', 0)->count(),
            'live_in' => collect($missingDocs)->firstWhere('key', 'live_in')['count'] ?? 0,
        ];

        // Dated documents that genuinely expire (after the non-expiring and
        // skilled-nursing types were taken out of expiry tracking).
        $expiringDocs = $expired->concat($expiringSoon)
            ->sortBy('expires_at')
            ->map(fn (Document $d) => [
                'id' => $d->id,
                'name' => $d->name ?: 'Document',
                'subject' => trim(($d->documentable?->first_name ?? '').' '.($d->documentable?->last_name ?? '')) ?: '—',
                'url' => str_contains((string) $d->documentable_type, 'Employee') ? url('/caregivers/'.$d->documentable_id.'?tab=documents') : url('/clients/'.$d->documentable_id.'?tab=documents'),
                'when' => $d->expires_at ? ($d->expires_at->isPast() ? 'Expired '.$d->expires_at->format('M j, Y') : 'Expires '.$d->expires_at->format('M j, Y')) : '',
                'expired' => $d->isExpired(),
                'download' => route('documents.download', $d->id),
            ])->values();

        return view('pages.compliance.index', compact(
            'expired', 'expiringSoon', 'pendingVerification', 'clientSubjects', 'caregiverSubjects',
            'cycleLabel', 'cycleMonth', 'tracker', 'monthlyKpis', 'needsAttention', 'signedComplianceForms',
            'hubDocuments', 'hubDocumentsTotal', 'prevPeriod', 'nextPeriod', 'periodOptions', 'canGoNext', 'missingDocs',
            'evv', 'evvTracker', 'reviewQueue', 'missingByPerson', 'missingKpis', 'expiringDocs'
        ) + ['periodValue' => $period->format('Y-m')], [
            'title' => 'Compliance & Documents',
        ]);
    }

    /**
     * EVV for one cycle: share of visits clocked in and out on EVV against
     * Michigan's 85% line, plus the exceptions to fix first. Past visits
     * still marked Scheduled (never clocked in) count as NOT on EVV. Visits for
     * clients with an APPROVED, unexpired live-in exemption are excluded
     * (they don't clock in). EVV never holds up a bill.
     *
     * @return array<string, mixed>
     */
    protected function evvStats(?int $orgId, Carbon $period): array
    {
        $from = $period->copy()->startOfMonth()->toDateString();
        $to = $period->copy()->endOfMonth()->toDateString();

        $exemptIds = Client::withoutGlobalScopes()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->where('lives_with_caregiver', true)
            ->whereNotNull('live_in_exemption_approved_at')
            ->where(fn ($q) => $q->whereNull('live_in_exemption_expires_at')->orWhere('live_in_exemption_expires_at', '>=', now()->toDateString()))
            ->pluck('id');

        $base = fn () => \App\Models\Schedule::withoutGlobalScopes()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->whereNotIn('client_id', $exemptIds)
            ->whereNotIn('status', ['Cancelled', 'Canceled'])
            ->where('date', '<=', now()->toDateString());

        $month = $base()->whereBetween('date', [$from, $to]);
        $visits = (clone $month)->count();
        $onEvv = (clone $month)->where('evv_status', 1)->count();
        $allVisits = $base()->count();
        $allOnEvv = $base()->where('evv_status', 1)->count();

        $rate = $visits ? (int) round($onEvv / $visits * 100) : null;

        return [
            'month' => $period->format('F'),
            'visits' => $visits,
            'on_evv' => $onEvv,
            'rate' => $rate,
            'all_visits' => $allVisits,
            'all_on_evv' => $allOnEvv,
            'all_rate' => $allVisits ? (int) round($allOnEvv / $allVisits * 100) : null,
            'exempt_clients' => $exemptIds->count(),
            'gap' => $rate !== null ? max(0, 85 - $rate) : null,
            'open' => \App\Models\Schedule::withoutGlobalScopes()
                ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
                ->whereNotNull('actual_clock_in')->whereNull('actual_clock_out')->count(),
            'missed' => $base()->whereBetween('date', [$from, $to])->where('status', 'Missed')->count(),
            'no_show' => $base()->whereBetween('date', [$from, $to])->where('status', 'No Show')->count(),
            'unclocked' => $base()->whereBetween('date', [$from, $to])->where('status', 'Scheduled')->whereNull('actual_clock_in')->count(),
            'from' => $from,
            'to' => $to,
        ];
    }


    /**
     * Map a client's wellness-call Communication for the cycle to a display
     * label + tone. Returns "Not placed" when no call exists yet.
     *
     * @return array{label: string, tone: string}
     */
    protected function wellnessMeta($comm): array
    {
        if (! $comm) {
            return ['label' => 'Not placed', 'tone' => 'gray'];
        }

        $meta = is_array($comm->metadata) ? $comm->metadata : [];
        $delivery = strtolower((string) ($meta['delivery_status'] ?? ''));
        $status = (string) $comm->status;

        if (in_array($delivery, ['completed', 'answered', 'delivered', 'received'], true)
            || in_array($status, [Communication::STATUS_SENT, Communication::STATUS_RECEIVED, Communication::STATUS_READ], true)) {
            return ['label' => 'Completed', 'tone' => 'green'];
        }

        if (in_array($delivery, ['no_answer', 'voicemail', 'failed'], true)
            || $status === Communication::STATUS_FAILED) {
            return ['label' => 'No answer', 'tone' => 'red'];
        }

        return ['label' => 'Queued', 'tone' => 'amber'];
    }

    public function auditIndex()
    {
        $orgId = auth()->user()->organization_id;

        $activities = \App\Models\ActivityLog::with('user')
            ->where('organization_id', $orgId)
            ->latest()
            ->paginate(20);

        return view('pages.audit.index', [
            'title' => 'Clinical Audit Trail',
            'activities' => $activities,
        ]);
    }
}
