{{-- reassess defaults: the reassessment modal renders even when the client has no authorization on file --}}
@php
    $reassessDue = false;
    $reassessCoord = null;
    $reassessSupervisor = null;
    $reassessLog = collect();
@endphp
{{-- Program & Authorization — program-specific: DHS Time & Task Sheet vs MICH Prior Authorization --}}
<div x-show="activeTab === 'authorization'" x-cloak class="space-y-4"
     x-data="{ addAuth: {{ request('add_auth') ? 'true' : 'false' }}, reassessOpen: false, ttOpen: false, changeProgramOpen: false, paOpen: false, paLogOpen: false }"
     @keydown.escape.window="addAuth = false; reassessOpen = false; ttOpen = false; changeProgramOpen = false"
     @open-reassess.window="reassessOpen = true"
     x-init="@if(request('care_detail')) $nextTick(() => document.getElementById('care-detail-{{ (int) request('care_detail') }}')?.scrollIntoView({ block: 'center', behavior: 'smooth' })) @endif">

    @php
        $isDhsAuth = $program === 'DHS';
        $authRef = $authDetail ? $authDetail->authRefForProgram($program) : null;
        $daysLeft = $auth['days'] !== null ? max(0, $auth['days']) : null;
        $highlightTone = $auth['tone'] === 'red' ? 'red' : ($auth['tone'] === 'amber' ? 'amber' : 'blue');
        $borderClr = ['amber' => '#fdecc8', 'red' => '#fee4e2', 'blue' => '#DCEAE5'][$highlightTone];
        $bgClr     = ['amber' => '#fffaf0', 'red' => '#fef3f2', 'blue' => '#EEF4F2'][$highlightTone];
        $accentClr = ['amber' => '#b54708', 'red' => '#d92d20', 'blue' => '#E569B6'][$highlightTone];

        // minutes → "Hh Mm"
        $fmtMin = function ($mins) {
            $mins = (int) round((float) $mins);
            $h = intdiv($mins, 60); $m = $mins % 60;
            return ($h ? $h.'h ' : '').$m.'m';
        };
        // count + unit → readable frequency
        $fmtFreq = function ($c, $u) {
            $c = (float) $c;
            $n = rtrim(rtrim(number_format($c, 2, '.', ''), '0'), '.');
            return $u === 'month'
                ? $n.' '.((float) $c === 1.0 ? 'time' : 'times').'/month'
                : $n.' '.((float) $c === 1.0 ? 'day' : 'days').'/week';
        };
        $dhsTaskOptions = ['Eating','Bathing','Toileting','Dressing','Grooming','Mobility','Transferring','Meal Preparation','Housework','Laundry','Shopping for Food/Meds','Medication','Travel for Shopping','Other'];
        $dhsMonthlyMinutes = $authDetail?->task_minutes_per_month;

        // ASW picker for the Time & Task Sheet — from the Directory, defaulting to
        // the client's linked ASW (item 3). Falls back to free text if none exist.
        $aswOptions  = ($aswContacts ?? collect())->mapWithKeys(fn ($c) => [$c->id => $c->name.($c->county ? ' · '.$c->county : '')])->toArray();
        $aswLinkedId = $client->aswContact()?->id;

        // Client statuses for the suspend/reactivate popup — the user picks one (or
        // leaves it on the current status, which changes nothing).
        $clientStatuses = \App\Models\Status::where('entity_type', 'Client')->orderBy('sort_order')->orderBy('name')->pluck('name')->all();
        $currentClientStatus = $client->statusRecord?->name ?? $client->status ?? 'Pending';

        // "Authorized by" options — program-specific from the Directory:
        // DHS shows only Adult Services Workers, MICH only Case Coordinators.
        $authorizedByOptions = $isDhsAuth
            ? ($aswContacts ?? collect())->values()
            : \App\Models\Contact::where('type', 'Case Coordinator')->where('is_active', true)->orderBy('name')->get(['id', 'name', 'type', 'county']);
        $authorizedByDefault = $isDhsAuth ? ($client->aswContact()?->name ?? '') : ($client->caseCoordinator()?->name ?? '');
    @endphp

    @include('pages.clients.tabs.partials._hours-adjust')

{{-- Program & Authorization — Summary + Detail (approved layout).
         Left rail: the essentials at a glance. Right: grouped detail.
         Utilization figures + status badge are computed once here. --}}
    @php
        $usedUnits = 0;
        if (! $isDhsAuth && $authDetail && $authDetail->start_date && $authDetail->end_date) {
            $usedUnits = $client->schedules
                ->where('start_time', '>=', $authDetail->start_date)
                ->where('start_time', '<=', $authDetail->end_date)
                ->sum(fn($s) => (int) ceil(
                    (\Carbon\Carbon::parse($s->start_time)->diffInMinutes(\Carbon\Carbon::parse($s->end_time))) / 15
                ));
        }
        $totalUnits     = $authDetail?->total_units ?? 0;
        $remainingUnits = max(0, $totalUnits - $usedUnits);
        $usedPct        = $totalUnits > 0 ? min(100, round(($usedUnits / $totalUnits) * 100)) : 0;
        $remainingPct   = 100 - $usedPct;
        $weeklyAvgUnits = $authDetail?->hours_per_week ? round($authDetail->hours_per_week * 4, 1) : null;
        // The exact authorized hours for the current month — the same figure the
        // payroll engine pays against (DHS) / caps at (MICH). Scales with month length.
$authHoursThisMonth = $authDetail ? ($client->authorizedHoursForMonth(now()) ?? $authDetail->authorizedHoursForMonth(now())) : null;
        $thisMonthLabel = now()->format('M Y');

        // Weekly authorized units — the standard MICH figure (4 units = 1 hr).
        // Works for both bases: for a custom-period auth it's the derived weekly avg.
        $weeklyUnits = (! $isDhsAuth && $authDetail && $authDetail->hours_per_week_value !== null)
            ? round($authDetail->hours_per_week_value * 4, 1) : null;
        $isPeriodTotal = (! $isDhsAuth && $authDetail && $authDetail->isPeriodTotalBasis());

        // MICH custom period (total units over a date range): derive the average
        // monthly / weekly / daily units (and the hour conversion, 4 units = 1 hr).
        // Only shown for the period-total basis — a weekly auth doesn't "spread".
        $unitAvgs = null;
        if ($isPeriodTotal && (float) ($authDetail->total_units ?? 0) > 0 && $authDetail->start_date && $authDetail->end_date) {
            $rangeDays = max(1, (int) \Carbon\Carbon::parse($authDetail->start_date)->startOfDay()
                ->diffInDays(\Carbon\Carbon::parse($authDetail->end_date)->startOfDay()) + 1);
            $tu = (float) $authDetail->total_units;
            $unitAvgs = [
                'monthly' => $tu / ($rangeDays / 30.437),
                'weekly'  => $tu / ($rangeDays / 7),
                'daily'   => $tu / $rangeDays,
                'days'    => $rangeDays,
            ];
        }
        // units → hours label (T1019: 4 fifteen-minute units = 1 hour)
        $unitsToHrs = fn ($u) => rtrim(rtrim(number_format(((float) $u) / 4, 1), '0'), '.').' hrs';
        $fmtUnits = fn ($u) => number_format((float) $u, ((float) $u < 10 ? 1 : 0));

        $daysVal = $auth['days'];
        $authSuspended = $authDetail && $authDetail->isCurrentlySuspended();
        $authPdfOnFile = ! $authDetail && $client->hasAuthorizationDocument();
        if ($authSuspended) {
            $statusLabel = 'Suspended';
        } elseif ($isDhsAuth) {
            $statusLabel = $authDetail?->effectiveStatusForProgram($program)
                ?? ($authPdfOnFile ? 'PDF uploaded — enter Care Detail' : 'No sheet on file');
        } elseif ($authDetail && $authDetail->needs_renewal) {
            $statusLabel = 'Renewal due';
        } elseif ($authDetail && $authDetail->is_expired) {
            $statusLabel = 'Expired';
        } else {
            $statusLabel = $authDetail?->effectiveStatusForProgram($program)
                ?? ($authPdfOnFile ? 'PDF uploaded — enter Care Detail' : 'No authorization');
        }
        if ($authPdfOnFile) {
            $highlightTone = 'amber';
        }
        // Serenity Cares v3: one vocabulary — DHS sheets past their end date read "Expired".
        if ($isDhsAuth && ! $authSuspended && $authDetail) {
        // DHS Time & Task sheets don't expire — the date is the ASW's estimated
        // assessment (about every 6 months); the sheet stays in force after it.
        if (($auth['tone'] ?? '') === 'red') { $statusLabel = 'Assessment due'; $highlightTone = 'amber'; }
        elseif (($auth['tone'] ?? '') === 'amber') { $statusLabel = 'Assessment soon'; }
        }
        $badge = [
            'blue'  => ['bg' => '#EEF4F2', 'tx' => '#E569B6', 'dot' => '#E569B6', 'bd' => '#DCEAE5'],
            'amber' => ['bg' => '#fffaeb', 'tx' => '#b45309', 'dot' => '#d97706', 'bd' => '#fde3a7'],
            'red'   => ['bg' => '#fef3f2', 'tx' => '#b42318', 'dot' => '#d92d20', 'bd' => '#fee4e2'],
        ][$highlightTone] ?? ['bg' => '#EEF4F2', 'tx' => '#475569', 'dot' => '#94a3b8', 'bd' => '#DCEAE5'];
        $expiresColor = $highlightTone === 'red' ? '#b42318' : '#0f172a';
    @endphp

    <style>
        .auth-split{ display:grid; grid-template-columns:1fr; }
        @@media (min-width:768px){ .auth-split{ grid-template-columns:300px 1fr; } }
    </style>

    <div class="auth-split bg-white rounded-2xl border border-[#e6eef9] shadow-sm overflow-hidden">

        {{-- Summary rail --}}
        <aside class="px-6 py-6 border-b md:border-b-0 md:border-r border-[#eef2f9]" style="background:#fafbfc">
            <div class="flex items-center gap-2 flex-wrap">
                <x-ui.pill :variant="$isDhsAuth ? 'indigo' : 'blue'">{{ $program }}</x-ui.pill>
                <span class="inline-flex items-center gap-1.5 text-xs font-bold px-2.5 py-1 rounded-full border"
                      style="color:{{ $badge['tx'] }};background:{{ $badge['bg'] }};border-color:{{ $badge['bd'] }}">
                    <span class="w-1.5 h-1.5 rounded-full" style="background:{{ $badge['dot'] }}"></span>{{ $statusLabel }}
                </span>
                <button type="button" @click="changeProgramOpen = true"
                    class="inline-flex items-center gap-1.5 text-xs font-bold px-2.5 py-1 rounded-full border border-[#e2e8f0] text-[#475569] hover:border-[#E569B6] hover:text-[#E569B6] transition">
                    <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M3 2v6h6"/><path d="M21 12A9 9 0 0 0 6 5.3L3 8"/><path d="M21 22v-6h-6"/><path d="M3 12a9 9 0 0 0 15 6.7l3-2.7"/></svg>
                    Change program
                </button>
            </div>

            <div class="mt-4">
                <div class="text-xs font-semibold text-[#94a3b8] uppercase tracking-wide">{{ $isDhsAuth ? 'Time & Task Sheet' : 'Prior Authorization' }}</div>
                <div class="text-lg font-extrabold tracking-tight text-[#0f172a] mt-1 leading-snug break-words">{{ $authDetail?->authorization_number ?: ($authRef ?: '—') }}</div>
            </div>

            <div class="mt-4 space-y-3">
                <div>
                    <div class="text-xs font-semibold text-[#94a3b8] uppercase tracking-wide">{{ $isDhsAuth ? 'Program' : 'Insurance' }}</div>
                    <div class="text-sm font-semibold text-[#0f172a] mt-0.5">{{ $isDhsAuth ? 'DHS · Home Help' : ($client->mco_name ?: '—') }}</div>
                </div>
                @if(! $isDhsAuth)
                    <div>
                        <div class="text-xs font-semibold text-[#94a3b8] uppercase tracking-wide">Service</div>
                        <div class="text-sm font-semibold text-[#0f172a] mt-0.5">{{ $authDetail?->billing_code ?: 'T1019' }} · per 15 min</div>
                    </div>
                @endif
                <div class="flex gap-6">
                    <div>
                        <div class="text-xs font-semibold text-[#94a3b8] uppercase tracking-wide">Effective</div>
                        <div class="text-sm font-semibold text-[#0f172a] mt-0.5">{{ $authDetail?->start_date ? \Carbon\Carbon::parse($authDetail->start_date)->format('M j, Y') : '—' }}</div>
                    </div>
                    <div>
                            <div class="text-xs font-semibold text-[#94a3b8] uppercase tracking-wide">{{ $isDhsAuth ? 'Est. assessment date' : 'Expires' }}</div>
                        <div class="text-sm font-semibold mt-0.5" style="color:{{ $expiresColor }}">{{ $authDetail?->end_date ? \Carbon\Carbon::parse($authDetail->end_date)->format('M j, Y') : '—' }}</div>
                    </div>
                </div>
            </div>

            <div class="mt-5 pt-4 border-t border-[#eef2f9]">
                @if($daysVal !== null)
                        @if($isDhsAuth)
                            <div class="text-xs font-semibold text-[#94a3b8] uppercase tracking-wide">{{ $daysVal < 0 ? 'Assessment date passed' : 'Next assessment' }}</div>
                            <div class="text-lg font-extrabold mt-0.5" style="color:{{ $daysVal < 0 ? '#b45309' : $accentClr }}">{{ $daysVal < 0 ? abs($daysVal).' '.(abs($daysVal) === 1 ? 'day' : 'days').' ago' : 'in '.$daysVal.' '.($daysVal === 1 ? 'day' : 'days') }}</div>
                            @if($daysVal < 0)<div class="text-[11px] text-[#64748b] mt-0.5">Sheet stays active — compliance and billing continue until a new sheet arrives.</div>@endif
                        @else
                            <div class="text-xs font-semibold text-[#94a3b8] uppercase tracking-wide">{{ $daysVal < 0 ? 'Authorization expired' : 'Time remaining' }}</div>
                            <div class="text-lg font-extrabold mt-0.5" style="color:{{ $accentClr }}">{{ abs($daysVal) }} {{ abs($daysVal) === 1 ? 'day' : 'days' }}{{ $daysVal < 0 ? ' ago' : ' left' }}</div>
                        @endif
                @endif
                @if($authDetail?->document_id)
                    <a href="{{ route('documents.download', $authDetail->document_id) }}" class="mt-4 block text-center text-sm font-semibold text-[#475569] border border-[#e6eef9] rounded-lg px-3 py-2 hover:bg-white bg-white">Download {{ $isDhsAuth ? 'Task Sheet' : 'PA letter' }}</a>
                @else
                    <span class="mt-4 block text-center text-sm font-semibold text-[#94a3b8] border border-[#e6eef9] rounded-lg px-3 py-2 cursor-not-allowed bg-white" title="No {{ $isDhsAuth ? 'sheet' : 'PA letter' }} uploaded yet — attach one when you log the {{ $isDhsAuth ? 'Time & Task Sheet' : 'authorization' }}.">Download {{ $isDhsAuth ? 'Task Sheet' : 'PA letter' }}</span>
                @endif

                @if($isDhsAuth)
                    {{-- DHS: request an updated Time & Task sheet from the ASW (staged email draft). --}}
                    <button type="button" @click="ttOpen = true"
                        class="mt-2 w-full inline-flex items-center justify-center gap-1.5 text-sm font-semibold text-[#E569B6] border border-[#c7d7ee] hover:bg-[#f3f8ff] bg-white rounded-lg px-3 py-2 transition">
                        <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
                        Request updated Time &amp; Task sheet
                    </button>
                @else
                    {{-- MICH: request a Prior Authorization from the case coordinator (staged email draft) —
                         the MICH equivalent of the DHS Time & Task request. --}}
                    @php $coordForPa = $client->caseCoordinator(); @endphp
                    <form method="POST" action="{{ route('clients.onboarding.request-pa', $client->id) }}" class="mt-2" x-on:submit.prevent="paOpen = true">
                        @csrf
                        <button type="submit"
                            class="w-full inline-flex items-center justify-center gap-1.5 text-sm font-semibold text-[#E569B6] border border-[#c7d7ee] hover:bg-[#f3f8ff] bg-white rounded-lg px-3 py-2 transition"
                            title="{{ $coordForPa && $coordForPa->email ? 'Stage an email to '.$coordForPa->name.' requesting the Prior Authorization' : 'Add a Case Coordinator email on the chart to enable this' }}">
                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
                            Request Prior Authorization
                        </button>
                    </form>
                @endif
            </div>
        </aside>

        {{-- Detail --}}
        <div>
            <div style="height:3px;background:#E569B6"></div>

            @if($authSuspended)
                <div class="px-7 py-4 border-b border-[#fde68a]" style="background:#fffbeb">
                    <div class="flex items-start gap-2.5">
                        <svg class="w-5 h-5 shrink-0 text-[#b45309] mt-0.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="9" y1="9" x2="9" y2="15"/><line x1="15" y1="9" x2="15" y2="15"/></svg>
                        <div class="min-w-0">
                            <div class="text-sm font-bold text-[#b45309]">Suspended as of {{ $authDetail->suspended_at->format('F j, Y') }}</div>
                            <p class="text-xs text-[#92400e] mt-0.5 leading-relaxed">Authorized hours stop counting from this date and the month's compliance is prorated to the days served. Reactivate it from the Edit window when services resume — the suspended days stay excluded from payroll.</p>
                        </div>
                    </div>
                </div>
            @endif

            @if(! $authDetail)
                <div class="px-7 py-6">
                    <div class="rounded-xl border border-[#fdecc8] bg-[#fffaf0] px-4 py-3 text-sm text-[#92400e] leading-relaxed">
                        @if($authPdfOnFile)
                            {{ $isDhsAuth ? 'Time & Task PDF' : 'PA PDF' }} is on the chart — enter the Care Detail with <span class="font-bold">{{ $isDhsAuth ? 'New Time & Task Sheet' : 'Add authorization' }}</span> below (or parse the uploaded file).
                        @else
                            No {{ $isDhsAuth ? 'Time & Task Sheet' : 'active authorization' }} on file. Use <span class="font-bold">{{ $isDhsAuth ? 'New Time & Task Sheet' : 'Add authorization' }}</span> below to record one.
                        @endif
                    </div>
                </div>
            @elseif($isDhsAuth)
                {{-- DHS detail --}}
                @php
                    // T&T hours are hours:minutes on the sheet — show them that way (28:45),
                    // with the decimal the math uses alongside.
                    $hmFmt = function ($h) { if ($h === null || $h === '') return '—'; $m = (int) round(((float) $h) * 60); return intdiv($m, 60).':'.str_pad($m % 60, 2, '0', STR_PAD_LEFT); };
                    $sheetHrs = $authDetail->monthly_hours ?? $authDetail->hours_per_month;
                @endphp
                <div class="px-7 py-5">
                    <div class="text-xs font-semibold text-[#94a3b8] uppercase tracking-wide mb-3">Sheet details</div>
                    <div class="grid grid-cols-2 gap-x-8 gap-y-3">
                        <div class="flex justify-between border-b border-[#eef2f9] pb-2"><span class="text-sm text-[#64748b]">Sheet reference</span><span class="text-sm font-semibold text-[#0f172a]">{{ $authRef ?: '—' }}</span></div>
                        <div class="flex justify-between border-b border-[#eef2f9] pb-2"><span class="text-sm text-[#64748b]">Approved monthly hours</span><span class="text-sm font-semibold text-[#0f172a]">{{ $hmFmt($sheetHrs) }} <span class="text-[11px] text-[#94a3b8]">({{ $sheetHrs !== null ? number_format((float) $sheetHrs, 2) : '—' }} hrs)</span></span></div>
                    </div>
                    @if($authHoursThisMonth !== null)
                        <div class="mt-4 rounded-xl bg-[#f0f9ff] border border-[#cfe8ff] px-4 py-3 flex items-center justify-between">
                            <div>
                                <div class="text-xs font-semibold text-[#0369a1] uppercase tracking-wide">Authorized this month — {{ $thisMonthLabel }}</div>
                            <div class="text-[11px] text-[#64748b] mt-0.5">The figure payroll pays against — the sheet's monthly total, prorated by day for a partial month or a mid-month sheet change</div>
                        </div>
                        <div class="text-lg font-bold text-[#0369a1]">{{ $hmFmt($authHoursThisMonth) }} <span class="text-xs font-semibold text-[#64748b]">({{ number_format((float) $authHoursThisMonth, 2) }} hrs)</span></div>
                        </div>
                    @endif
                </div>
                @if(is_array($authDetail->task_schedule) && count($authDetail->task_schedule))
                    <div class="px-7 py-5 border-t border-[#eef2f9]">
                        <div class="flex items-center justify-between mb-2">
                            <span class="text-xs font-semibold text-[#94a3b8] uppercase tracking-wide">Approved tasks</span>
<span class="text-sm font-bold text-[#0f172a]">Sheet total {{ $hmFmt($sheetHrs) }} / month @if($dhsMonthlyMinutes !== null && abs($dhsMonthlyMinutes - round(((float) $sheetHrs) * 60)) >= 1)<span class="text-xs font-semibold" style="color:#b54708">· tasks add up to {{ $fmtMin($dhsMonthlyMinutes) }} — sheet total is used</span>@endif</span>
                        </div>
                        <div class="overflow-x-auto no-scrollbar">
                            <table class="w-full min-w-[420px] border-collapse">
                                <thead>
                                    <tr class="border-y border-[#eef2f9] bg-[#fafcff]">
                                        <th class="px-3 py-2 text-left text-[11px] font-bold text-[#94a3b8] uppercase tracking-wider">Task</th>
                                        <th class="px-3 py-2 text-left text-[11px] font-bold text-[#94a3b8] uppercase tracking-wider">Time/day</th>
                                        <th class="px-3 py-2 text-left text-[11px] font-bold text-[#94a3b8] uppercase tracking-wider">Frequency</th>
                                        <th class="px-3 py-2 text-right text-[11px] font-bold text-[#94a3b8] uppercase tracking-wider">Time/month</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-[#f1f5f9]">
                                    @foreach($authDetail->task_schedule as $t)
                                        @php
                                            $perMonthMin = (float) ($t['minutes_per_day'] ?? 0) * (($t['unit'] ?? 'week') === 'month' ? (float) ($t['count'] ?? 0) : (float) ($t['count'] ?? 0) * 4.345);
                                        @endphp
                                        <tr>
                                            <td class="px-3 py-2 text-sm font-medium text-[#1e293b]">{{ $t['task'] ?? '—' }}</td>
                                            <td class="px-3 py-2 text-sm text-[#64748b]">{{ $fmtMin($t['minutes_per_day'] ?? 0) }}</td>
                                            <td class="px-3 py-2 text-sm text-[#64748b]">{{ $fmtFreq($t['count'] ?? 0, $t['unit'] ?? 'week') }}</td>
                                            <td class="px-3 py-2 text-sm font-semibold text-[#0f172a] text-right">{{ $fmtMin($perMonthMin) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @else
                    <div class="px-7 pb-5">
                        <div class="rounded-xl border border-[#fdecc8] bg-[#fffaf0] px-4 py-3 text-sm text-[#92400e] leading-relaxed">
                            No tasks recorded on this sheet yet. Use <span class="font-bold">New Time &amp; Task Sheet</span> to record the approved tasks and monthly hours.
                        </div>
                    </div>
                @endif
                @php
                    $reassessDue = $isDhsAuth && $auth['days'] !== null && $auth['days'] <= 30;
                    $reassessCoord = $client->caseCoordinator() ?? $client->aswContact();
                    $reassessSupervisor = $client->aswSupervisor();
                    $reassessLog = $client->requests->where('template', 'Reassessment')->sortByDesc('created_at');
                @endphp
                @if($reassessDue)
                    <div class="px-7 py-4 border-t border-[#eef2f9]" style="background:#fffaf0">
                        <div class="flex items-start justify-between gap-4">
                            <div class="min-w-0">
                    <div class="text-sm font-bold text-[#92400e]">{{ $auth['days'] < 0 ? 'Estimated assessment date has passed' : 'Assessment coming up' }} — request the updated Time &amp; Task sheet</div>
                            </div>
                            <button type="button" @click="reassessOpen = true"
                                class="shrink-0 inline-flex items-center gap-1.5 text-sm font-bold text-white bg-[#b45309] hover:bg-[#92400e] rounded-lg px-3.5 py-2 transition shadow-sm">
                                Request updated authorization
                            </button>
                        </div>
                    </div>
                @endif
                @if($reassessLog->isNotEmpty())
                    <div class="px-7 py-4 border-t border-[#eef2f9]">
                        <div class="text-xs font-semibold text-[#94a3b8] uppercase tracking-wide mb-2">Reassessment request log</div>
                        <div class="space-y-2">
                            @foreach($reassessLog as $req)
                                <div class="flex items-start gap-2.5 text-sm">
                                    <svg class="w-4 h-4 text-[#E569B6] shrink-0 mt-0.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 4h16v16H4z" fill="none"/><polyline points="22,6 12,13 2,6"/></svg>
                                    <div class="min-w-0">
                                        <div class="text-[#0f172a] font-medium">{{ $req->subject ?: 'Updated authorization request' }}</div>
                                        <div class="text-[11px] text-[#64748b] mt-0.5">
                                            <span class="font-semibold">{{ ucfirst($req->status) }}</span>
                                            @if($req->recipient_email) · to {{ $req->recipient_email }}@endif
                                            · {{ \Carbon\Carbon::parse($req->created_at)->format('M j, Y g:ia') }}
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
            @else
                {{-- MICH detail --}}
                <div class="px-7 py-5">
                    <div class="text-xs font-semibold text-[#94a3b8] uppercase tracking-wide mb-3">Service &amp; billing</div>
                    <div class="grid grid-cols-2 gap-x-8 gap-y-3">
                        <div class="flex justify-between border-b border-[#eef2f9] pb-2"><span class="text-sm text-[#64748b]">Service code</span><span class="text-sm font-semibold text-[#0f172a]">{{ $authDetail->billing_code ?: '—' }}</span></div>
                        <div class="flex justify-between border-b border-[#eef2f9] pb-2"><span class="text-sm text-[#64748b]">Modifier</span><span class="text-sm font-semibold text-[#0f172a]">{{ $authDetail->billing_modifier ?: '—' }}</span></div>
                        <div class="flex justify-between border-b border-[#eef2f9] pb-2 col-span-2"><span class="text-sm text-[#64748b]">Description</span><span class="text-sm font-semibold text-[#0f172a] text-right">{{ $authDetail->service_description ?: 'Personal Care Services, per 15 min' }}</span></div>
                        <div class="flex justify-between border-b border-[#eef2f9] pb-2 col-span-2"><span class="text-sm text-[#64748b]">Diagnosis</span><span class="text-sm font-semibold text-[#0f172a] text-right">{{ $authDetail->diagnosis_code ? trim($authDetail->diagnosis_code.' · '.($authDetail->diagnosis_description ?: '')) : '—' }}</span></div>
                    </div>
                </div>
                <div class="px-7 py-5 border-t border-[#eef2f9]">
                    <div class="flex items-center justify-between mb-3">
                        <div class="text-xs font-semibold text-[#94a3b8] uppercase tracking-wide">Authorized units</div>
                        @if($isPeriodTotal && $totalUnits > 0)
                            <div class="text-xs font-semibold text-[#64748b]">{{ number_format($remainingUnits) }} of {{ number_format($totalUnits) }} · <span class="text-[#0f172a]">{{ $remainingPct }}% left</span></div>
                        @endif
                    </div>
                    @if($isPeriodTotal && $totalUnits > 0)
                        <div class="w-full rounded-full h-1.5 mb-4" style="background:#DCEAE5"><div class="h-1.5 rounded-full" style="width:{{ $usedPct }}%;background:#E569B6"></div></div>
                    @endif
                    <div class="grid grid-cols-3 gap-4">
                        <div><div class="text-xs font-semibold text-[#94a3b8] uppercase tracking-wide">{{ $isPeriodTotal ? 'Period total' : 'Per week' }}</div><div class="text-sm font-semibold text-[#0f172a] mt-0.5">{{ $isPeriodTotal ? ($totalUnits ? number_format($totalUnits).' units' : '—') : ($weeklyUnits !== null ? $weeklyUnits.' units/wk' : '—') }}</div></div>
                        <div><div class="text-xs font-semibold text-[#94a3b8] uppercase tracking-wide">Weekly</div><div class="text-sm font-semibold text-[#0f172a] mt-0.5">{{ $weeklyUnits !== null ? '≈'.$weeklyUnits.' u/wk' : '—' }}</div>@if($authDetail->hours_per_week_value !== null)<div class="text-[11px] text-[#64748b]">{{ $authDetail->hours_per_week_value }} hrs/wk</div>@endif</div>
                        <div><div class="text-xs font-semibold text-[#94a3b8] uppercase tracking-wide">Daily</div><div class="text-sm font-semibold text-[#0f172a] mt-0.5">{{ $authDetail->hours_per_day !== null ? '≈'.$authDetail->hours_per_day.' hrs/day' : '—' }}</div></div>
                    </div>
                    @if($authHoursThisMonth !== null)
                        <div class="mt-4 rounded-xl bg-[#f0f9ff] border border-[#cfe8ff] px-4 py-3 flex items-center justify-between">
                            <div>
                                <div class="text-xs font-semibold text-[#0369a1] uppercase tracking-wide">Authorized this month — {{ $thisMonthLabel }}</div>
                                <div class="text-[11px] text-[#64748b] mt-0.5">Scales with month length · the ceiling payroll pays against</div>
                            </div>
                                        <div class="text-lg font-bold text-[#0369a1]">@if((float) $authHoursThisMonth > 0){{ $authHoursThisMonth }} hrs @else — <span class="text-xs font-semibold text-[#64748b]">no PA covers this month</span>@endif</div>
                        </div>
                    @endif
                    @if($unitAvgs)
                        <div class="mt-4 pt-4 border-t border-[#eef2f9]">
                            <div class="text-xs font-semibold text-[#94a3b8] uppercase tracking-wide mb-2">Average units over the authorized period <span class="normal-case text-[#cbd5e1]">({{ number_format($unitAvgs['days']) }} days)</span></div>
                            <div class="grid grid-cols-3 gap-4">
                                <div><div class="text-xs font-semibold text-[#94a3b8]">Monthly avg</div><div class="text-sm font-semibold text-[#0f172a] mt-0.5">≈{{ $fmtUnits($unitAvgs['monthly']) }} units</div><div class="text-[11px] text-[#64748b]">{{ $unitsToHrs($unitAvgs['monthly']) }}/mo</div></div>
                                <div><div class="text-xs font-semibold text-[#94a3b8]">Weekly avg</div><div class="text-sm font-semibold text-[#0f172a] mt-0.5">≈{{ $fmtUnits($unitAvgs['weekly']) }} units</div><div class="text-[11px] text-[#64748b]">{{ $unitsToHrs($unitAvgs['weekly']) }}/wk</div></div>
                                <div><div class="text-xs font-semibold text-[#94a3b8]">Daily avg</div><div class="text-sm font-semibold text-[#0f172a] mt-0.5">≈{{ $fmtUnits($unitAvgs['daily']) }} units</div><div class="text-[11px] text-[#64748b]">{{ $unitsToHrs($unitAvgs['daily']) }}/day</div></div>
                            </div>
                        </div>
                    @endif
                </div>
            @endif
        </div>
    </div>

    {{-- Schedule reassessment — populates the calendar + a business-day-before reminder --}}
    @php
        $reassessDate = $client->reassessment_date;
        $reassessReminder = $client->reassessmentReminderDate();
    @endphp
    @php
        $reassessHistory = collect($client->reassessment_history ?? [])
            ->sortByDesc('date')->values();
    @endphp
    @php
            $paActivity = \App\Models\ClientRequest::where('client_id', $client->id)->orderByDesc('created_at')->get();
            $paTypeLabels = [
                'PriorAuthRequest' => 'Prior authorization request',
                'TimeTaskRequest' => 'Time & Task sheet request',
                'Reassessment' => 'Reassessment request',
                'MedicalNeeds' => 'Medical needs form',
                'Response' => 'Payer response',
                'Note' => 'Note / call log',
            ];
        @endphp
        <x-ui.panel>
            <div class="flex items-center justify-between mb-1">
                <h3 class="text-base font-bold text-[#0f172a]">Prior Authorization activity</h3>
                <button type="button" @click="paLogOpen = true" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-[12px] font-semibold text-[#E569B6] border border-[#c7d7ee] rounded-lg hover:bg-[#f3f8ff] transition">
                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14M5 12h14"/></svg>
                    Log update
                </button>
            </div>
            <p class="text-xs text-[#64748b] mb-4">Every request and call note for this client — synced to the chart. Use <b>Log update</b> when you phone the worker or insurer instead of emailing.</p>
            @forelse($paActivity as $req)
                @php $by = $req->sent_by ? optional(\App\Models\User::find($req->sent_by))->name : null; @endphp
                <div class="flex gap-3 py-3 border-t border-[#eef2f9] first:border-t-0">
                    <div class="mt-1 w-2 h-2 rounded-full shrink-0 {{ $req->status === \App\Models\ClientRequest::STATUS_MANUAL ? 'bg-[#8b5cf6]' : ($req->status === \App\Models\ClientRequest::STATUS_SENT ? 'bg-[#E569B6]' : 'bg-[#cbd5e1]') }}"></div>
                    <div class="flex-1 min-w-0">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-sm font-semibold text-[#0f172a]">{{ $paTypeLabels[$req->template] ?? ucfirst($req->template ?? 'Update') }}</span>
                            <span class="text-[11px] text-[#94a3b8] whitespace-nowrap">{{ optional($req->created_at)->format('M j, Y · g:i A') }}</span>
                        </div>
                        @if($req->notes)<p class="text-[13px] text-[#475569] mt-0.5 leading-relaxed">{{ $req->notes }}</p>@endif
                        @if($req->response_note)<p class="text-[13px] text-[#166534] mt-1 leading-relaxed"><b>Response:</b> {{ $req->response_note }}</p>@endif
                        <div class="text-[11px] text-[#94a3b8] mt-1">@if($req->recipient_email){{ $req->recipient_email }} · @endif{{ $by ? 'by '.$by : '' }}</div>
                    </div>
                </div>
            @empty
                <p class="text-sm text-[#94a3b8] italic py-4 text-center">No prior-authorization activity logged yet. Use <b>Request Prior Authorization</b> or <b>Log update</b> to start the trail.</p>
            @endforelse
        </x-ui.panel>

        <template x-teleport="body">
            <div x-show="paLogOpen" x-cloak class="fixed inset-0 z-[999999] flex items-center justify-center p-4">
                <div class="fixed inset-0 bg-black/40 backdrop-blur-sm" @click="paLogOpen = false"></div>
                <div class="relative bg-white rounded-2xl shadow-2xl w-full max-w-lg" @click.stop>
                    <div class="flex items-center justify-between px-6 py-5 border-b border-[#eef2f9]">
                        <h3 class="text-base font-bold text-[#0f172a]">Log an update</h3>
                        <button type="button" @click="paLogOpen = false" class="text-[#94a3b8] hover:text-[#475569] text-xl leading-none">&times;</button>
                    </div>
                    <form method="POST" action="{{ route('clients.log-auth-update', $client->id) }}">
                        @csrf
                        <div class="px-6 py-5 space-y-4">
                            <div>
                                <label class="block text-[11px] font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">Update / note</label>
                                <textarea name="note" rows="5" required maxlength="2000" placeholder="e.g. Called Blue Cross Complete — left a message on the PA line; following up Thursday." class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white outline-none focus:border-[#E569B6] leading-relaxed"></textarea>
                            </div>
                            <p class="text-[11px] text-[#94a3b8]">Saved to this client's Prior Authorization activity log. Use it for calls to the worker or insurer when email isn't possible.</p>
                        </div>
                        <div class="flex items-center justify-end gap-3 px-6 py-4 border-t border-[#eef2f9] bg-white">
                            <button type="button" @click="paLogOpen = false" class="px-4 py-2 text-sm font-semibold text-[#475569] border border-[#e2e8f0] rounded-[9px] hover:bg-gray-50 transition">Cancel</button>
                            <button type="submit" class="px-5 py-2 text-sm font-semibold text-white rounded-[9px] transition shadow-sm bg-[#E569B6] hover:bg-[#C94A9A]">Save to log</button>
                        </div>
                    </form>
                </div>
            </div>
        </template>

        @php $reassessUnknown = (bool) ($client->reassessment_unknown ?? false); @endphp
        <x-ui.panel>
        <div class="flex items-center justify-between mb-1">
            <h3 class="text-base font-bold text-[#0f172a]">Reassessment</h3>
            <x-ui.pill :variant="$reassessDate ? 'green' : ($reassessUnknown ? 'amber' : 'gray')">{{ $reassessDate ? 'Scheduled' : ($reassessUnknown ? 'Date unknown / TBD' : 'Not scheduled') }}</x-ui.pill>
        </div>
        <form method="POST" action="{{ route('clients.reassessment-date.update', $client->id) }}" class="flex items-end gap-3 flex-wrap"
              x-data="{ unknown: {{ $reassessUnknown ? 'true' : 'false' }} }">
            @csrf
            <div>
                <label class="block text-xs font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">Reassessment date</label>
                <input type="date" name="reassessment_date" x-bind:disabled="unknown"
                    class="w-full max-w-[200px] px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white outline-none focus:border-[#E569B6] disabled:opacity-50 disabled:bg-[#f8fafc]">
            </div>
            <label class="inline-flex items-center gap-2 text-sm font-semibold text-[#475569] pb-2.5 cursor-pointer">
                <input type="checkbox" name="reassessment_unknown" value="1" x-model="unknown"
                    class="rounded border-[#cbd5e1] text-[#E569B6] focus:ring-[#E569B6]">
                Date unknown / TBD
            </label>
            <x-ui.btn variant="primary" size="sm" type="submit">Save</x-ui.btn>
        </form>
        <p class="mt-2 text-xs text-[#94a3b8]">When the exact reassessment date isn’t known yet, mark <span class="font-semibold">Date unknown / TBD</span> — no fake date is required.</p>
        @if($reassessUnknown && ! $reassessDate)
            <div class="mt-3 rounded-xl border border-[#fde68a] bg-[#fffbeb] px-4 py-3 text-sm text-[#92400e] leading-relaxed flex items-start justify-between gap-3">
                <span>Reassessment date is <span class="font-bold">unknown / TBD</span>. No calendar reminder until staff enter an exact date.</span>
                <form method="POST" action="{{ route('clients.reassessment-date.update', $client->id) }}" class="shrink-0">
                    @csrf
                    <input type="hidden" name="reassessment_date" value="">
                    <input type="hidden" name="reassessment_unknown" value="0">
                    <button type="submit" class="text-xs font-semibold text-[#92400e]/80 hover:text-[#dc2626] transition whitespace-nowrap">Clear TBD</button>
                </form>
            </div>
        @endif
        @if($reassessDate)
            <div class="mt-3 rounded-xl border border-[#d1fadf] bg-[#ecfdf3] px-4 py-3 text-sm text-[#067647] leading-relaxed flex items-start justify-between gap-3">
                <span>Upcoming reassessment on <span class="font-bold">{{ $reassessDate->format('F j, Y') }}</span>@if($reassessReminder) · reminder <span class="font-bold">{{ $reassessReminder->format('F j, Y') }}</span> (business day before)@endif. On the calendar and the task board.</span>
                <form method="POST" action="{{ route('clients.reassessment-date.update', $client->id) }}" class="shrink-0">
                    @csrf
                    <input type="hidden" name="reassessment_date" value="">
                    <button type="submit" class="text-xs font-semibold text-[#067647]/70 hover:text-[#dc2626] transition whitespace-nowrap">Clear active</button>
                </form>
            </div>
        @endif
        @if($reassessHistory->isNotEmpty())
            <div class="mt-4">
                <p class="text-xs font-bold text-[#94a3b8] uppercase tracking-wide mb-2">Reassessment log</p>
                <div class="divide-y divide-[#f1f5f9] rounded-xl border border-[#eef2f9] overflow-hidden">
                    @foreach($reassessHistory as $entry)
                        @php $isActive = $reassessDate && \Carbon\Carbon::parse($entry['date'])->isSameDay($reassessDate); @endphp
                        <div class="flex items-center justify-between gap-3 px-4 py-2.5 {{ $isActive ? 'bg-[#f6fef9]' : 'bg-white' }}">
                            <div class="flex items-center gap-2">
                                <span class="text-sm font-semibold text-[#0f172a]">{{ \Carbon\Carbon::parse($entry['date'])->format('F j, Y') }}</span>
                                @if($isActive)<x-ui.pill variant="green" size="xs">Upcoming</x-ui.pill>@endif
                            </div>
                            <span class="text-[11px] text-[#94a3b8]">{{ isset($entry['logged_at']) ? 'logged '.\Carbon\Carbon::parse($entry['logged_at'])->format('M j, Y') : '' }}{{ !empty($entry['logged_by']) ? ' · '.$entry['logged_by'] : '' }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    </x-ui.panel>

    {{-- All authorizations table --}}
    <x-ui.panel bodyClass="p-0">
        <div class="flex items-center justify-between px-5 pt-5 pb-3">
            <h3 class="text-base font-bold text-[#0f172a]">All {{ $isDhsAuth ? 'Time & Task Sheets' : 'Authorizations' }} &amp; Documents</h3>
            <div class="flex items-center gap-2">
                <x-ui.btn variant="outline" size="sm" :href="route('clients.authorizations.export', $client)">Export</x-ui.btn>
                <x-ui.btn variant="primary" size="sm" x-on:click="$dispatch('new-auth'); addAuth = true">{{ $isDhsAuth ? 'New Time & Task Sheet' : 'Add authorization' }}</x-ui.btn>
            </div>
        </div>
        <div class="w-full overflow-x-auto no-scrollbar">
            <table class="w-full min-w-[760px] border-collapse">
                <thead>
                    <tr class="border-y border-[#eef2f9] bg-[#fafcff]">
                        @foreach([($isDhsAuth ? 'Sheet ref' : 'PA #'),'Period',($isDhsAuth ? 'Tasks' : 'Code'),$isDhsAuth ? 'Hrs/mo' : 'Units/wk','Status','Document',''] as $col)
                            <th class="px-5 py-2.5 text-left text-xs font-bold text-[#94a3b8] uppercase tracking-wider whitespace-nowrap">{{ $col }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#f1f5f9]">
                    {{-- Upload order (newest first): the active sheet sits on top, and
                         superseded/older versions follow right under it in the order
                         they were uploaded — not by service date. --}}
                    @forelse($client->careDetails->sortByDesc(fn ($c) => (optional($c->created_at)->timestamp ?? 0) * 100000000 + $c->id) as $cd)
                        @php
                            $highlightPa = (int) request('care_detail') === $cd->id;
                            $isSuperseded = strcasecmp((string) $cd->status, 'Superseded') === 0;
                        @endphp
                        <tr id="care-detail-{{ $cd->id }}"
                            @class([
                            'hover:bg-[#f7faff] transition-colors',
                            'bg-[#F8F9FB] ring-1 ring-inset ring-[#E569B6]/25' => $highlightPa,
                            'opacity-60' => $isSuperseded,
                        ])>
                            <td class="px-5 py-3 text-sm font-bold text-[#0f172a] whitespace-nowrap">{{ $cd->authorization_number ?: $cd->authRefForProgram($program) }}</td>
                            <td class="px-5 py-3 text-sm text-[#64748b] whitespace-nowrap">{{ $cd->start_date ? \Carbon\Carbon::parse($cd->start_date)->format('M j') : '—' }} – {{ $cd->end_date ? \Carbon\Carbon::parse($cd->end_date)->format('M j, Y') : '—' }}</td>
                            <td class="px-5 py-3 text-sm font-medium text-[#1e293b]">{{ $isDhsAuth ? (is_array($cd->task_schedule) ? count($cd->task_schedule).' tasks' : '—') : $cd->billing_code }}</td>
                            <td class="px-5 py-3 text-sm font-medium text-[#1e293b]">
                            @if($isDhsAuth)
                                @php $hmMins = $cd->monthly_hours !== null ? (int) round(((float) $cd->monthly_hours) * 60) : null; @endphp
                                {{ $hmMins !== null ? intdiv($hmMins, 60).':'.str_pad($hmMins % 60, 2, '0', STR_PAD_LEFT) : ($cd->hours_per_month ?? '—') }}
                            @else
                                    {{ $cd->hours_per_week_value !== null ? rtrim(rtrim(number_format($cd->hours_per_week_value * 4, 1), '0'), '.') : '—' }}@if($cd->isPeriodTotalBasis())<span class="block text-[10px] text-[#94a3b8] font-normal">{{ number_format((float) $cd->total_units) }} total / period</span>@endif
                                @endif
                            </td>
                            @php
                                // A past-date sheet that is NOT the current one has already
                                // been reassessed/replaced — show "Expired", not "Reassessment
                                // due" (the reassessment is obviously done). The current sheet
                                // keeps its live status even if the reassessment is overdue.
                                $isCurrentRow = $authDetail && $cd->id === $authDetail->id;
                                $rowPastDate = $cd->end_date && \Carbon\Carbon::parse($cd->end_date)->isPast();
                                $isSuspendedRow = $cd->isSuspended() || $cd->isCurrentlySuspended();
                                if ($isSuspendedRow) {
                                    $rowStatus = 'Suspended';
                                } elseif ($isSuperseded) {
                                    $rowStatus = 'Superseded';
                            } elseif ($rowPastDate) { // MICH: past end date = Expired. DHS sheets don't expire.
                                $rowStatus = $isDhsAuth ? ($isCurrentRow ? 'Assessment due' : 'Replaced') : 'Expired';
                                } else {
                                    $rowStatus = $cd->effectiveStatusForProgram($program);
                                }
                                $rowTone = match ($rowStatus) {
                                    'Active' => 'green',
                                'Reassessment due', 'Reassess soon', 'Expiring Soon', 'Suspended', 'Assessment due' => 'amber',
                                    'Expired' => 'red',
                                    default => 'gray',
                                };
                            @endphp
                            <td class="px-5 py-3">
                                <x-ui.pill :variant="$rowTone">{{ $rowStatus }}</x-ui.pill>
                                @if(($isSuspendedRow || ($cd->status_changed_by && ! $isSuperseded)) && $cd->status_changed_at)
                                    <div class="text-[10px] text-[#94a3b8] mt-1 leading-tight">{{ $cd->status_note ?: 'Status set' }}@if($cd->status_changed_by) · {{ $cd->status_changed_by }}@endif<br>{{ \Carbon\Carbon::parse($cd->status_changed_at)->format('M j, Y g:ia') }}</div>
                                @endif
                            </td>
                            <td class="px-5 py-3 text-sm">
                                @if($cd->document_id)
                                    <a href="{{ route('documents.download', $cd->document_id) }}" target="_blank" rel="noopener" class="text-[#E569B6] font-semibold hover:underline">{{ optional(\App\Models\Document::withoutGlobalScopes()->find($cd->document_id))->name ?: (($isDhsAuth ? 'TT' : ($cd->billing_code ?: 'PA')).'-'.$cd->id) }}</a>
                                @else
                                    <span class="text-[#94a3b8]" title="No {{ $isDhsAuth ? 'Time & Task Sheet' : 'PA letter' }} uploaded for this record yet.">Not uploaded</span>
                                @endif
                            </td>
                            @php
                                $rowData = [
                                    'id' => $cd->id,
                                    'status' => $cd->status,
                                    'suspended_at' => $cd->suspended_at?->toDateString(),
                                    'resumed_at' => $cd->resumed_at?->toDateString(),
                                    'is_suspended' => $cd->isCurrentlySuspended(),
                                    'units_basis' => $cd->units_basis ?: 'weekly',
                                    // For a weekly-basis auth the units field edits WEEKLY units
                                    // (derived), so re-saving keeps hours consistent and normalizes
                                    // any legacy total_units to the weekly convention. Period-total
                                    // auths keep their raw whole-period total in the field.
                                    'total_units_field' => $cd->isPeriodTotalBasis()
                                        ? $cd->total_units
                                        : ($cd->hours_per_week_value !== null ? (float) round($cd->hours_per_week_value * 4, 2) : $cd->total_units),
                                    'start_date' => $cd->start_date?->toDateString(),
                                    'end_date' => $cd->end_date?->toDateString(),
                                    'monthly_hours' => $cd->monthly_hours,
                                    'required_days_per_week' => $cd->required_days_per_week,
                                    'task_schedule' => is_array($cd->task_schedule) ? $cd->task_schedule : [],
                                    'billing_code' => $cd->billing_code,
                                    'authorization_number' => $cd->authorization_number,
                                    'service_description' => $cd->service_description,
                                    'billing_modifier' => $cd->billing_modifier,
                                    'total_units' => $cd->total_units,
                                    'units_per_period' => $cd->units_per_period,
                                    'frequency' => $cd->frequency,
                                    'diagnosis_code' => $cd->diagnosis_code,
                                    'diagnosis_description' => $cd->diagnosis_description,
                                ];
                            @endphp
                            <td class="px-5 py-3 text-right whitespace-nowrap">
                                <button type="button" class="text-xs font-bold text-[#E569B6] hover:text-[#C94A9A]"
                                    @click="addAuth = true; $dispatch('edit-auth', @js($rowData))">Edit</button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-5 py-12 text-center text-sm text-[#94a3b8] italic">No {{ $isDhsAuth ? 'Time & Task Sheets' : 'authorizations' }} on record yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="m-5" x-data="{ over: false }"
             @dragover.prevent="over = true"
             @dragleave.prevent="over = false"
             @drop.prevent="over = false; if ($event.dataTransfer.files.length) { addAuth = true; $dispatch('drop-auth-file', $event.dataTransfer.files[0]); }">
            <label class="block cursor-pointer rounded-xl border-2 border-dashed px-5 py-4 text-center text-sm font-medium transition"
                   :class="over ? 'border-[#E569B6] bg-[#F8F9FB] text-[#C94A9A]' : 'border-[#dbe6ff] bg-[#f7faff] text-[#E569B6]'">
                <input type="file" class="hidden" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx"
                       @change="if ($event.target.files.length) { addAuth = true; $dispatch('drop-auth-file', $event.target.files[0]); $event.target.value = ''; }">
                @if($isDhsAuth)
                    <span class="font-bold">Drag a Time &amp; Task Sheet here, or click to choose a file.</span>
                @else
                    <span class="font-bold">Drag a PA letter here, or click to choose a file.</span>
                @endif
            </label>
        </div>
    </x-ui.panel>

    {{-- Add authorization modal — program-specific, wired to clients.care-details.store --}}
    <template x-teleport="body">
        <div x-show="addAuth" x-cloak class="fixed inset-0 z-[999999] flex items-center justify-center p-4">
            <div class="fixed inset-0 bg-black/40 backdrop-blur-sm" @click="addAuth = false"></div>

            @if($isDhsAuth)
                {{-- DHS Time & Task Sheet form --}}
                <div class="relative bg-white rounded-2xl shadow-2xl w-full max-w-2xl max-h-[90vh] flex flex-col" @click.stop
                 x-data="dhsTaskSheet(@js($dhsTaskOptions), @js(''), @js(''), @js(route('clients.parse-authorization', $client->id)), @js(csrf_token()))"
                     @edit-auth.window="loadEdit($event.detail)"
                     @new-auth.window="resetForm()"
                     @drop-auth-file.window="resetForm(); attachDroppedFile($event.detail)">
                    <div class="flex items-center justify-between px-6 py-5 border-b border-[#eef2f9] shrink-0">
                        <h3 class="text-base font-bold text-[#0f172a]" x-text="editingId ? 'Edit Time & Task Sheet' : 'Log a Time & Task Sheet'">Log a Time &amp; Task Sheet</h3>
                        <button type="button" @click="addAuth = false" class="text-[#94a3b8] hover:text-[#475569] text-xl leading-none">&times;</button>
                    </div>
                    <form method="POST" enctype="multipart/form-data" class="overflow-y-auto flex-1" @submit="syncHidden"
                          :action="editingId ? '{{ url('/clients/'.$client->id.'/care-details') }}/' + editingId : '{{ route('clients.care-details.store', $client->id) }}'">
                        @csrf
                        <input type="hidden" name="_method" :value="editingId ? 'PUT' : 'POST'">
                        <input type="hidden" name="task_schedule" x-ref="taskScheduleInput" :value="scheduleJson">
                        <input type="hidden" name="monthly_hours" :value="monthlyHours">
                        <div class="px-6 py-5 space-y-5">
                            {{-- Upload the signed sheet — it's read (no key) and the tasks/hours/dates fill in below for review. --}}
                            <div class="rounded-xl border border-dashed border-[#c7d7ee] bg-[#f7faff] px-4 py-3">
                                <div class="flex items-center justify-between gap-3">
                                    <div class="min-w-0">
                                        <div class="text-sm font-bold text-[#0f172a] flex items-center gap-1.5">
                                            <svg class="w-4 h-4 text-[#E569B6]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                                            Upload signed Time &amp; Task Sheet
                                        </div>
                                        <div class="text-[11px] mt-0.5" :class="parsedNote ? 'text-[#067647] font-semibold' : 'text-[#64748b]'"
                                            x-text="parsing ? 'Reading the sheet…' : (parsedNote || docName || '')"></div>
                                    </div>
                                    <label class="shrink-0 inline-flex items-center gap-1.5 cursor-pointer text-sm font-semibold text-[#475569] border border-[#d8e2f0] rounded-[8px] px-3 py-1.5 hover:border-[#94a3b8] bg-white">
                                        <span x-text="docName ? 'Replace' : 'Choose file'"></span>
                                        <input type="file" name="auth_document" x-ref="fileInput" class="hidden" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx" @change="parseAndFill($event.target.files[0])">
                                    </label>
                                </div>
                                <div x-show="docName" x-cloak class="mt-2.5 flex items-center gap-2">
                                    <span class="text-[10px] font-bold text-[#94a3b8] uppercase tracking-wide shrink-0">Save as</span>
                                    <input type="text" name="document_name" x-model="docNameField" placeholder="Document name"
                                        class="flex-1 px-2.5 py-1.5 rounded-lg border border-[#e2e8f0] text-xs text-[#0f172a] bg-white outline-none focus:border-[#E569B6]">
                                </div>
                            </div>

                        {{-- One PDF holding more than one sheet: ask which to use (nothing is filled until picked). --}}
                        <div x-show="sheets.length > 1" x-cloak class="rounded-xl border px-4 py-3" style="background:#fff8eb;border-color:#fdecc8">
                            <div class="text-sm font-bold" style="color:#8a4b06" x-text="sheetNote"></div>
                            <div class="mt-2 space-y-1.5">
                                <template x-for="(s, i) in sheets" :key="i">
                                    <button type="button" @click="pickSheet(i)" class="w-full flex items-center justify-between gap-3 rounded-lg border bg-white px-3 py-2 text-left text-sm" style="border-color:#fdecc8">
                                        <span class="font-semibold" style="color:#122420" x-text="'Sheet ' + (i + 1) + (s.start_date ? ' · effective ' + s.start_date : ' · no date read')"></span>
                                        <span style="color:#54655f" x-text="(s.monthly_hours != null ? decToHm(s.monthly_hours) + ' per month' : 'total not read') + (s.task_schedule ? ' · ' + s.task_schedule.length + ' tasks' : '')"></span>
                                    </button>
                                </template>
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">Effective date <span class="text-[#ef4444]">*</span></label>
                                    <input type="date" name="start_date" x-model="effectiveDate" @input="syncReassess()" required
                                        class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10">
                                </div>
                                <div>
                                <label class="block text-xs font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">Est. assessment date <span class="text-[#ef4444]">*</span></label>
                                    <input type="date" name="end_date" x-model="reassessDate" @input="reassessOverridden = true" required
                                        class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10">
                                </div>
                            </div>

                            {{-- Task rows --}}
                            <div>
                                <div class="flex items-center justify-between mb-2">
                                    <label class="text-xs font-bold text-[#94a3b8] uppercase tracking-wide">Approved tasks <span class="text-[#ef4444]">*</span></label>
                                    <button type="button" @click="addTask()" class="inline-flex items-center gap-1.5 bg-[#eff4ff] text-[#E569B6] text-xs font-bold rounded-lg px-3 py-1.5 hover:bg-[#dbe6ff] transition-colors">
                                        <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                                        Add task
                                    </button>
                                </div>
                                <div class="space-y-2">
                                    <template x-for="(row, i) in tasks" :key="row.uid">
                                        <div class="rounded-xl border border-[#e2e8f0] bg-[#fafcff] p-3">
                                            <div class="flex items-center gap-2">
                                                <select x-model="row.task" class="flex-1 min-w-0 px-2.5 py-2 rounded-lg border border-[#e2e8f0] text-sm font-semibold text-[#0f172a] bg-white outline-none focus:border-[#E569B6]">
                                                    <option value="">Select task…</option>
                                                    @foreach($dhsTaskOptions as $opt)<option value="{{ $opt }}">{{ $opt }}</option>@endforeach
                                                </select>
                                                <button type="button" @click="removeTask(i)" class="text-[#94a3b8] hover:text-[#dc2626] shrink-0 p-1" title="Remove">
                                                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/></svg>
                                                </button>
                                            </div>
                                            <div class="flex items-end gap-2 mt-2">
                                                <div class="w-24">
                                                    <div class="text-[10px] font-bold text-[#94a3b8] uppercase mb-1">Min/day</div>
                                                    <input type="number" min="0" max="1440" x-model.number="row.minutes_per_day" placeholder="30"
                                                        class="w-full px-2.5 py-2 rounded-lg border border-[#e2e8f0] text-sm text-[#0f172a] bg-white outline-none focus:border-[#E569B6]">
                                                </div>
                                                <div class="w-20">
                                                    <div class="text-[10px] font-bold text-[#94a3b8] uppercase mb-1">Count</div>
                                                    <input type="number" min="0" max="60" step="0.5" x-model.number="row.count" placeholder="1"
                                                        class="w-full px-2.5 py-2 rounded-lg border border-[#e2e8f0] text-sm text-[#0f172a] bg-white outline-none focus:border-[#E569B6]">
                                                </div>
                                                <div class="flex-1">
                                                    <div class="text-[10px] font-bold text-[#94a3b8] uppercase mb-1">Per</div>
                                                    <select x-model="row.unit" class="w-full px-2.5 py-2 rounded-lg border border-[#e2e8f0] text-sm text-[#0f172a] bg-white outline-none focus:border-[#E569B6]">
                                                        <option value="week">days / week</option>
                                                        <option value="month">times / month</option>
                                                    </select>
                                                </div>
                                                <div class="text-right shrink-0 pb-1">
                                                    <div class="text-[10px] font-bold text-[#94a3b8] uppercase mb-1">Time/mo</div>
                                                    <div class="text-sm font-bold text-[#0f172a]" x-text="fmtMin(rowMinutes(row))">—</div>
                                                </div>
                                            </div>
                                        </div>
                                    </template>
                                    <div x-show="tasks.length === 0" class="text-center text-sm text-[#94a3b8] py-4">No tasks yet — click “Add task”.</div>
                                </div>
                            </div>

                            {{-- Monthly total (auto-calc + editable) --}}
                            <div class="rounded-xl border-2 border-[#dbe6ff] bg-[#f3f8ff] px-4 py-3">
                                <div class="flex items-center justify-between gap-3">
                            <div>
                                <div class="text-xs font-black uppercase tracking-wide text-[#E569B6]">Approved monthly hours</div>
                                <div class="text-[11px] text-[#64748b] mt-0.5">Exactly as printed on the sheet, in hours:minutes (e.g. 28:45). The sheet's total is what's billed and paid.</div>
                                <div class="text-[11px] mt-0.5" x-show="autoMinutes > 0 && monthlyHM"
                                     :style="Math.abs(Math.round(autoMinutes) - Math.round((monthlyHours || 0) * 60)) > 0 ? 'color:#b54708' : 'color:#067647'"
                                     x-text="'Tasks add up to ' + minToHm(autoMinutes) + (Math.abs(Math.round(autoMinutes) - Math.round((monthlyHours || 0) * 60)) > 0 ? ' — the sheet total ' + monthlyHM + ' is used' : ' — matches the sheet')"></div>
                            </div>
                            <div class="flex items-center gap-2 shrink-0">
                                <input type="text" inputmode="decimal" placeholder="28:45" x-model="monthlyHM" @input="monthlyHours = hmToDec(monthlyHM)" required
                                       class="w-24 px-2.5 py-2 rounded-lg border border-[#c7d7ee] text-sm font-bold text-[#0f172a] bg-white outline-none focus:border-[#E569B6] text-right">
                                <span class="text-sm font-bold text-[#475569]">h:mm</span>
                            </div>
                                </div>
                            </div>

                            {{-- Required service days per week — a flexible COUNT on any days
                                 (not fixed weekdays); Compliance checks the served day-count
                                 each week against this. --}}
                            <div class="rounded-xl border border-[#e2e8f0] px-4 py-3">
                                <div class="flex items-center justify-between gap-3">
                                    <div>
                                        <div class="text-xs font-black uppercase tracking-wide text-[#475569]">Required days / week</div>
                                    </div>
                                    <div class="flex items-center gap-2 shrink-0">
                                        <input type="number" min="0" max="7" step="1" name="required_days_per_week" x-model.number="requiredDays"
                                            placeholder="—"
                                            class="w-20 px-2.5 py-2 rounded-lg border border-[#c7d7ee] text-sm font-bold text-[#0f172a] bg-white outline-none focus:border-[#E569B6] text-right">
                                        <span class="text-sm font-bold text-[#475569]">days</span>
                                    </div>
                                </div>
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">Adult Services Worker (ASW)</label>
                                @if(!empty($aswOptions))
                                    <select name="asw_contact_id"
                                        class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10">
                                        <option value="">Select ASW…</option>
                                        @foreach($aswOptions as $aid => $alabel)
                                            <option value="{{ $aid }}" @selected(old('asw_contact_id', $aswLinkedId) == $aid)>{{ $alabel }}</option>
                                        @endforeach
                                    </select>
                                @else
                                    <input type="text" name="authorized_by" value="{{ old('authorized_by') }}" placeholder="ASW name"
                                        class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10">
                                @endif
                            </div>
                        </div>
                        <div class="flex items-center justify-end gap-3 px-6 py-4 border-t border-[#eef2f9] shrink-0 bg-white">
                            <button type="button" @click="addAuth = false" class="px-4 py-2 text-sm font-semibold text-[#475569] border border-[#e2e8f0] rounded-[9px] hover:bg-gray-50 transition">Cancel</button>
                            <button type="submit" :disabled="tasks.length === 0"
                                :class="tasks.length === 0 ? 'bg-[#cbd5e1] cursor-not-allowed' : 'bg-[#E569B6] hover:bg-[#C94A9A]'"
                                class="px-5 py-2 text-sm font-semibold text-white border border-transparent rounded-[9px] transition shadow-sm"><span x-text="editingId ? 'Save changes' : 'Save Time & Task Sheet'">Save Time &amp; Task Sheet</span></button>
                        </div>
                    </form>
                    @include('pages.clients.tabs.partials.auth-status-controls')
                </div>
            @else
                {{-- MICH Prior Authorization form --}}
                @php
                    $michIcd10List = \App\Support\DiagnosisCodes::list();
                    $michIcd10Map  = \App\Support\DiagnosisCodes::map();
                    // Multiple diagnoses live on the client (same store as the chart +
                    // CMS-1500). Seed the form from that list, falling back to the active
                    // authorization's single diagnosis for older records with none yet.
                    $michDxRows = collect($client->diagnoses ?? []);
                    if ($michDxRows->isEmpty() && $authDetail?->diagnosis_code) {
                        $michDxRows = collect([['code' => $authDetail->diagnosis_code, 'description' => $authDetail->diagnosis_description]]);
                    }
                    $michDxRows = $michDxRows->map(fn ($r) => ['code' => $r['code'] ?? '', 'description' => $r['description'] ?? ''])->values();
                    if ($michDxRows->isEmpty()) { $michDxRows = collect([['code' => '', 'description' => '']]); }
                @endphp
                <div class="relative bg-white rounded-2xl shadow-2xl w-full max-w-lg max-h-[90vh] flex flex-col" @click.stop
                     @edit-auth.window="loadEdit($event.detail)"
                     @new-auth.window="resetForm()"
                     @drop-auth-file.window="resetForm(); attachDroppedFile($event.detail)"
                     x-data="michAuthForm(@js(route('clients.parse-authorization', $client->id)), @js(csrf_token()), @js([
                            'authorization_number' => old('authorization_number', ''),
                            'billing_code' => old('billing_code', 'T1019'),
                            'billing_modifier' => old('billing_modifier', ''),
                            'service_description' => old('service_description', 'Personal Care Services, per 15 minutes'),
                            'total_units' => old('total_units', ''),
                            'units_per_period' => old('units_per_period', ''),
                            'frequency' => old('frequency', ''),
                            'diagnosis_code' => old('diagnosis_code', ''),
                            'diagnosis_description' => old('diagnosis_description', ''),
                            'authorized_by' => old('authorized_by', $authorizedByDefault),
                        ]), { map: @js($michIcd10Map), rows: @js($michDxRows->all()) })">
                    <div class="flex items-center justify-between px-6 py-5 border-b border-[#eef2f9] shrink-0">
                        <h3 class="text-base font-bold text-[#0f172a]" x-text="editingId ? 'Edit Prior Authorization' : 'Log a Prior Authorization'">Log a Prior Authorization</h3>
                        <button type="button" @click="addAuth = false" class="text-[#94a3b8] hover:text-[#475569] text-xl leading-none">&times;</button>
                    </div>
                    <form method="POST" enctype="multipart/form-data" class="overflow-y-auto flex-1"
                          :action="editingId ? '{{ url('/clients/'.$client->id.'/care-details') }}/' + editingId : '{{ route('clients.care-details.store', $client->id) }}'">
                        @csrf
                        <input type="hidden" name="_method" :value="editingId ? 'PUT' : 'POST'">
                        <div class="px-6 py-5 space-y-4">
                            {{-- Upload the PA letter — it's read (no key) and the fields below fill in for review. --}}
                            <div class="rounded-xl border border-dashed border-[#c7d7ee] bg-[#f7faff] px-4 py-3">
                                <div class="flex items-center justify-between gap-3">
                                    <div class="min-w-0">
                                        <div class="text-sm font-bold text-[#0f172a] flex items-center gap-1.5">
                                            <svg class="w-4 h-4 text-[#E569B6]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                                            Upload PA letter
                                        </div>
                                        <div class="text-[11px] mt-0.5" :class="parsedNote ? 'text-[#067647] font-semibold' : 'text-[#64748b]'"
                                            x-text="parsing ? 'Reading the letter…' : (parsedNote || docName || '')"></div>
                                    </div>
                                    <label class="shrink-0 inline-flex items-center gap-1.5 cursor-pointer text-sm font-semibold text-[#475569] border border-[#d8e2f0] rounded-[8px] px-3 py-1.5 hover:border-[#94a3b8] bg-white">
                                        <span x-text="docName ? 'Replace' : 'Choose file'"></span>
                                        <input type="file" name="auth_document" x-ref="fileInput" class="hidden" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx" @change="parseAndFill($event.target.files[0])">
                                    </label>
                                </div>
                                <div x-show="docName" x-cloak class="mt-2.5 flex items-center gap-2">
                                    <span class="text-[10px] font-bold text-[#94a3b8] uppercase tracking-wide shrink-0">Save as</span>
                                    <input type="text" name="document_name" x-model="docNameField" placeholder="Document name"
                                        class="flex-1 px-2.5 py-1.5 rounded-lg border border-[#e2e8f0] text-xs text-[#0f172a] bg-white outline-none focus:border-[#E569B6]">
                                </div>
                            </div>

                            <div class="grid grid-cols-2 gap-4">
                                <div class="col-span-2">
                                    <label class="block text-xs font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">Authorization number</label>
                                    <input type="text" name="authorization_number" x-model="fields.authorization_number" placeholder="e.g. DY2512161541468"
                                        class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10">
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">Service code <span class="text-[#ef4444]">*</span></label>
                                    <input type="text" name="billing_code" x-model="fields.billing_code" required
                                        class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10">
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">Billing modifier</label>
                                    <input type="text" name="billing_modifier" x-model="fields.billing_modifier" placeholder="None"
                                        class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10">
                                </div>
                                <div class="col-span-2">
                                    <label class="block text-xs font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">Service description</label>
                                    <input type="text" name="service_description" x-model="fields.service_description"
                                        class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10">
                                </div>
                                <div class="col-span-2 flex items-start gap-2 rounded-[9px] border border-[#e2e8f0] bg-[#f8fafc] px-3 py-2.5">
                                    <input type="checkbox" id="mich_period_total" x-model="periodTotal" @change="onPeriodTotalToggle()" class="w-4 h-4 mt-0.5 rounded border-[#cbd5e1] text-[#E569B6] focus:ring-[#E569B6]/30 shrink-0">
                                    <label for="mich_period_total" class="text-xs font-semibold text-[#475569] leading-relaxed cursor-pointer">Authorized as a <span class="font-bold">total for a custom period</span> — enter the total units for the start–end span; the system spreads them evenly and works out the weekly units. Frequency doesn't apply.</label>
                                </div>
                                <input type="hidden" name="units_basis" :value="periodTotal ? 'period_total' : 'weekly'">
                                <div>
                                    <label class="block text-xs font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5"><span x-text="periodTotal ? 'Total units for the period' : 'Units per week'">Units per week</span> <span class="text-[#ef4444]">*</span></label>
                                    <input type="number" name="total_units" x-model="fields.total_units" min="0" required :placeholder="periodTotal ? 'e.g. 2701 total' : 'e.g. 96 / week'"
                                        class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10">
                                    <p class="text-[11px] text-[#E569B6] mt-1" x-show="periodTotal && weeklyEquiv" x-cloak>≈ <span x-text="weeklyEquiv"></span> units/week over the period (<span x-text="periodWeeks"></span> weeks). Set the start &amp; end dates below.</p>
                                </div>
                                {{-- Units/period + Frequency only apply to a weekly authorization — a
                                     custom-period total overrides them, so they're hidden then. --}}
                                <div class="grid grid-cols-2 gap-2" x-show="!periodTotal" x-cloak>
                                    <div>
                                        <label class="block text-xs font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">Units / period</label>
                                        <input type="number" name="units_per_period" x-model="fields.units_per_period" min="0" placeholder="e.g. 96"
                                            class="w-full px-3 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white outline-none focus:border-[#E569B6]">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">Frequency</label>
                                        <select name="frequency" x-model="fields.frequency" class="w-full px-2.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white outline-none focus:border-[#E569B6]">
                                            <option value="">—</option>
                                            @foreach(['Weekly','Monthly','Daily','Hourly'] as $f)
                                                <option value="{{ $f }}">{{ $f }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">Start date <span class="text-[#ef4444]">*</span></label>
                                    <input type="date" name="start_date" x-model="startDate" @input="syncEnd()" required
                                        class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10">
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">End date <span class="text-[#ef4444]">*</span></label>
                                    <input type="date" name="end_date" x-model="endDate" @input="endOverridden = true" required
                                        class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10">
                                </div>
                                <div class="col-span-2">
                                    <label class="block text-xs font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">Diagnoses (ICD-10)</label>
                                    <div class="space-y-2">
                                        <template x-for="(r, i) in dxRows" :key="i">
                                            <div class="flex items-start gap-2">
                                                <div class="flex-1 grid grid-cols-2 gap-2">
                                                    <input type="text" :name="'diagnoses['+i+'][code]'" x-model="r.code" @input="syncDx(i)"
                                                        list="michDxCodeList" placeholder="e.g. Z74.1"
                                                        class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white outline-none focus:border-[#E569B6]">
                                                    <input type="text" :name="'diagnoses['+i+'][description]'" x-model="r.description" placeholder="Description — auto-fills from code"
                                                        class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white outline-none focus:border-[#E569B6]">
                                                </div>
                                                <button type="button" @click="removeDx(i)" x-show="dxRows.length > 1" class="mt-2.5 text-[#94a3b8] hover:text-[#dc2626] shrink-0" title="Remove diagnosis">
                                                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/></svg>
                                                </button>
                                            </div>
                                        </template>
                                        <datalist id="michDxCodeList">
                                            @foreach($michIcd10List as $c)<option value="{{ $c['code'] }}">{{ $c['description'] }}</option>@endforeach
                                        </datalist>
                                        <button type="button" @click="addDx()" class="inline-flex items-center gap-1.5 bg-[#eff4ff] text-[#E569B6] text-xs font-bold rounded-lg px-3 py-1.5 hover:bg-[#dbe6ff] transition-colors">
                                            <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                                            Add diagnosis
                                        </button>
                                        <p class="text-[11px] text-[#94a3b8]">The first row is the primary diagnosis. All rows flow to the client chart and onto the CMS-1500 / 837P claim.</p>
                                    </div>
                                </div>
                                <div class="col-span-2">
                                    <label class="block text-xs font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">Authorized by</label>
                                    <input type="text" name="authorized_by" x-model="fields.authorized_by" list="authorizedByList" placeholder="Case Coordinator / ASW"
                                        class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white outline-none focus:border-[#E569B6]">
                                    <datalist id="authorizedByList">
                                        @foreach($authorizedByOptions as $abc)
                                            <option value="{{ $abc->name }}">{{ $abc->type }}{{ $abc->county ? ' · '.$abc->county : '' }}</option>
                                        @endforeach
                                    </datalist>
                                    <p class="text-[11px] text-[#94a3b8] mt-1">Defaults to the Case Coordinator on the chart. Pick another Case Coordinator / ASW from your Directory, or type a new name.</p>
                                </div>
                            </div>
                        </div>
                        <div class="flex items-center justify-end gap-3 px-6 py-4 border-t border-[#eef2f9] shrink-0 bg-white">
                            <button type="button" @click="addAuth = false" class="px-4 py-2 text-sm font-semibold text-[#475569] border border-[#e2e8f0] rounded-[9px] hover:bg-gray-50 transition">Cancel</button>
                            <button type="submit" class="px-5 py-2 text-sm font-semibold text-white bg-[#E569B6] border border-[#E569B6] rounded-[9px] hover:bg-[#C94A9A] transition shadow-sm"><span x-text="editingId ? 'Save changes' : 'Save authorization'">Save authorization</span></button>
                        </div>
                    </form>
                    @include('pages.clients.tabs.partials.auth-status-controls')
                </div>
            @endif
        </div>
    </template>

    @if($isDhsAuth)
        {{-- Reassessment / updated-authorization request — editable email, staged as a draft --}}
        @php $reassessTpl = \App\Support\ReassessmentEmailTemplate::renderFor($client); @endphp
        <template x-teleport="body">
            <div x-show="reassessOpen" x-cloak class="fixed inset-0 z-[999999] flex items-center justify-center p-4">
                <div class="fixed inset-0 bg-black/40 backdrop-blur-sm" @click="reassessOpen = false"></div>
                <div class="relative bg-white rounded-2xl shadow-2xl w-full max-w-lg max-h-[90vh] flex flex-col" @click.stop>
                    <div class="flex items-center justify-between px-6 py-5 border-b border-[#eef2f9] shrink-0">
                        <h3 class="text-base font-bold text-[#0f172a]">Request updated authorization</h3>
                        <button type="button" @click="reassessOpen = false" class="text-[#94a3b8] hover:text-[#475569] text-xl leading-none">&times;</button>
                    </div>
                    <form method="POST" action="{{ route('clients.request-reassessment', $client->id) }}" class="overflow-y-auto flex-1">
                        @csrf
                        <div class="px-6 py-5 space-y-4">
                            <div class="grid grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-[11px] font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">To (coordinator)</label>
                                    <div class="px-3 py-2.5 rounded-[9px] border border-[#e2e8f0] bg-[#f8fafc] text-sm font-medium text-[#0f172a]">
                                        @if($reassessCoord){{ $reassessCoord->name }}<div class="text-[11px] text-[#64748b] font-normal">{{ $reassessCoord->email ?: 'No email on file' }}</div>@else<span class="text-[#b45309]">No coordinator on file</span>@endif
                                    </div>
                                </div>
                                <div>
                                    <label class="block text-[11px] font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">CC (supervisor)</label>
                                    <input type="email" name="cc_email" value="{{ $reassessSupervisor?->email }}" placeholder="Supervisor email"
                                        class="w-full px-3 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white outline-none focus:border-[#E569B6]">
                                    <p class="text-[10px] text-[#94a3b8] mt-1">@if($reassessSupervisor){{ $reassessSupervisor->name }} — from the ASW's supervisor. @else No supervisor linked — set one under Directory → DHS Supervisors. @endif</p>
                                </div>
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">Subject</label>
                                <input type="text" name="subject" value="{{ $reassessTpl['subject'] }}" required
                                    class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white outline-none focus:border-[#E569B6]">
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">Message</label>
                                <textarea name="body" rows="9" required
                                    class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white outline-none focus:border-[#E569B6] leading-relaxed">{{ $reassessTpl['body'] }}</textarea>
                            </div>
                        </div>
                        <div class="flex items-center justify-end gap-3 px-6 py-4 border-t border-[#eef2f9] shrink-0 bg-white">
                            <button type="button" @click="reassessOpen = false" class="px-4 py-2 text-sm font-semibold text-[#475569] border border-[#e2e8f0] rounded-[9px] hover:bg-gray-50 transition">Cancel</button>
                            <button type="submit" 
                                class="px-5 py-2 text-sm font-semibold text-white rounded-[9px] transition shadow-sm bg-[#E569B6] hover:bg-[#C94A9A]">Send &amp; log</button>
                        </div>
                    </form>
                </div>
            </div>
        </template>
    @endif

    {{-- Request updated Time & Task sheet — editable email draft to the worker on
         file (ASW for DHS, Case Coordinator for MICH). Staged; nothing auto-sends. --}}
    @php
        $ttWorker = $isDhsAuth ? $client->aswContact() : $client->caseCoordinator();
        $ttRole   = $isDhsAuth ? 'Adult Services Worker' : 'Case Coordinator';
        $ttTpl    = \App\Support\TimeTaskRequestEmailTemplate::renderFor($client, optional($ttWorker)->name, $ttRole);
            $paTpl    = \App\Support\PriorAuthorizationRequestEmailTemplate::renderFor($client, optional($ttWorker)->name, $ttRole);
    @endphp
    <template x-teleport="body">
        <div x-show="ttOpen" x-cloak class="fixed inset-0 z-[999999] flex items-center justify-center p-4">
            <div class="fixed inset-0 bg-black/40 backdrop-blur-sm" @click="ttOpen = false"></div>
            <div class="relative bg-white rounded-2xl shadow-2xl w-full max-w-lg max-h-[90vh] flex flex-col" @click.stop>
                <div class="flex items-center justify-between px-6 py-5 border-b border-[#eef2f9] shrink-0">
                    <h3 class="text-base font-bold text-[#0f172a]">Request updated Time &amp; Task sheet</h3>
                    <button type="button" @click="ttOpen = false" class="text-[#94a3b8] hover:text-[#475569] text-xl leading-none">&times;</button>
                </div>
                <form method="POST" action="{{ route('clients.request-time-task', $client->id) }}" class="overflow-y-auto flex-1">
                    @csrf
                    <div class="px-6 py-5 space-y-4">
                        <div>
                            <label class="block text-[11px] font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">To ({{ $ttRole }})</label>
                            <div class="px-3 py-2.5 rounded-[9px] border border-[#e2e8f0] bg-[#f8fafc] text-sm font-medium text-[#0f172a]">
                                @if($ttWorker){{ $ttWorker->name }}<div class="text-[11px] text-[#64748b] font-normal">{{ $ttWorker->email ?: 'No email on file' }}</div>@else<span class="text-[#b45309]">No {{ $ttRole }} on file</span>@endif
                            </div>
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">Subject</label>
                            <input type="text" name="subject" value="{{ $ttTpl['subject'] }}" required maxlength="250"
                                class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white outline-none focus:border-[#E569B6]">
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">Message</label>
                            <textarea name="body" rows="9" required maxlength="5000"
                                class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white outline-none focus:border-[#E569B6] leading-relaxed">{{ $ttTpl['body'] }}</textarea>
                        </div>
                        <p class="text-[11px] text-[#94a3b8]">Logged in-app — recorded on the chart and synced to the activity log. No external email is sent in this demo. The template lives in Settings → Time &amp; Task sheet request email.</p>
                    </div>
                    <div class="flex items-center justify-end gap-3 px-6 py-4 border-t border-[#eef2f9] shrink-0 bg-white">
                        <button type="button" @click="ttOpen = false" class="px-4 py-2 text-sm font-semibold text-[#475569] border border-[#e2e8f0] rounded-[9px] hover:bg-gray-50 transition">Cancel</button>
                        <button type="submit" 
                            class="px-5 py-2 text-sm font-semibold text-white rounded-[9px] transition shadow-sm bg-[#E569B6] hover:bg-[#C94A9A]">Send &amp; log</button>
                    </div>
                </form>
            </div>
        </div>
    </template>

    <template x-teleport="body">
        <div x-show="paOpen" x-cloak class="fixed inset-0 z-[999999] flex items-center justify-center p-4">
            <div class="fixed inset-0 bg-black/40 backdrop-blur-sm" @click="paOpen = false"></div>
            <div class="relative bg-white rounded-2xl shadow-2xl w-full max-w-lg max-h-[90vh] flex flex-col" @click.stop>
                <div class="flex items-center justify-between px-6 py-5 border-b border-[#eef2f9] shrink-0">
                    <h3 class="text-base font-bold text-[#0f172a]">Request Prior Authorization</h3>
                    <button type="button" @click="paOpen = false" class="text-[#94a3b8] hover:text-[#475569] text-xl leading-none">&times;</button>
                </div>
                <form method="POST" action="{{ route('clients.request-prior-auth', $client->id) }}" class="overflow-y-auto flex-1">
                    @csrf
                    <div class="px-6 py-5 space-y-4">
                        <div>
                            <label class="block text-[11px] font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">To ({{ $ttRole }})</label>
                            <div class="px-3 py-2.5 rounded-[9px] border border-[#e2e8f0] bg-[#f8fafc] text-sm font-medium text-[#0f172a]">
                                @if($ttWorker){{ $ttWorker->name }}<div class="text-[11px] text-[#64748b] font-normal">{{ $ttWorker->email ?: 'No email on file' }}</div>@else<span class="text-[#b45309]">No {{ $ttRole }} on file</span>@endif
                            </div>
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">Subject</label>
                            <input type="text" name="subject" value="{{ $paTpl['subject'] }}" required maxlength="250"
                                class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white outline-none focus:border-[#E569B6]">
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">Message</label>
                            <textarea name="body" rows="9" required maxlength="5000"
                                class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white outline-none focus:border-[#E569B6] leading-relaxed">{{ $paTpl['body'] }}</textarea>
                        </div>
                        <p class="text-[11px] text-[#94a3b8]">Logged in-app — recorded on the chart and synced to the Prior Authorization tab. No external email is sent in this demo. The template lives in Settings → Prior Authorization request email.</p>
                    </div>
                    <div class="flex items-center justify-end gap-3 px-6 py-4 border-t border-[#eef2f9] shrink-0 bg-white">
                        <button type="button" @click="paOpen = false" class="px-4 py-2 text-sm font-semibold text-[#475569] border border-[#e2e8f0] rounded-[9px] hover:bg-gray-50 transition">Cancel</button>
                        <button type="submit" 
                            class="px-5 py-2 text-sm font-semibold text-white rounded-[9px] transition shadow-sm bg-[#E569B6] hover:bg-[#C94A9A]">Send &amp; log</button>
                    </div>
                </form>
            </div>
        </div>
    </template>

                {{-- Change Program / Coverage — a coverage boundary, not an in-place edit.
         Prior billing stays locked to the old program; the prior authorization is
         auto-suspended as of the effective date and a new one is required. --}}
    <template x-teleport="body">
        <div x-show="changeProgramOpen" x-cloak class="fixed inset-0 z-[999999] flex items-center justify-center p-4">
            <div class="fixed inset-0 bg-black/40 backdrop-blur-sm" @click="changeProgramOpen = false"></div>
            <div class="relative bg-white rounded-2xl shadow-2xl w-full max-w-lg max-h-[90vh] flex flex-col" @click.stop>
                <div class="flex items-center justify-between px-6 py-5 border-b border-[#eef2f9] shrink-0">
                    <h3 class="text-base font-bold text-[#0f172a]">Change program / coverage</h3>
                    <button type="button" @click="changeProgramOpen = false" class="text-[#94a3b8] hover:text-[#475569] text-xl leading-none">&times;</button>
                </div>
                <form method="POST" action="{{ route('clients.change-program', $client->id) }}" class="overflow-y-auto flex-1">
                    @csrf
                    <div class="px-6 py-5 space-y-4">
                        <div class="rounded-lg bg-[#fffbeb] border border-[#fde68a] px-3.5 py-3 text-[12px] text-[#92400e] leading-relaxed">
                            Changing the program starts new coverage from the effective date. Everything billed before that date stays <b>locked to {{ $program }}</b> and keeps showing in billing history. The current authorization is <b>suspended as of the effective date</b> — you'll request a new {{ $isDhsAuth ? 'Prior Authorization (MICH)' : 'Time & Task sheet (DHS)' }} after switching.
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">New program</label>
                            <select name="coverage_type_id" required class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white outline-none focus:border-[#E569B6]">
                                <option value="">Select program…</option>
                                @foreach($coverageTypes as $ct)
                                    <option value="{{ $ct->id }}" @selected($ct->id === $client->coverage_type_id)>{{ $ct->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">Insurance / MCO <span class="font-normal normal-case">(for managed care)</span></label>
                            <select name="mco_name" class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white outline-none focus:border-[#E569B6]">
                                <option value="">— None (DHS) —</option>
                                @foreach($mcoOptions as $mco)
                                    <option value="{{ $mco }}" @selected($mco === $client->mco_name)>{{ $mco }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label class="block text-[11px] font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">Medicaid ID</label>
                                <input type="text" name="member_id" value="{{ $client->member_id }}" class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white outline-none focus:border-[#E569B6]">
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">Health plan ID</label>
                                <input type="text" name="health_plan_id" value="{{ $client->health_plan_id }}" placeholder="if applicable" class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white outline-none focus:border-[#E569B6]">
                            </div>
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">Effective date</label>
                            <input type="date" name="effective_date" value="{{ now()->format('Y-m-d') }}" required class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white outline-none focus:border-[#E569B6]">
                            <p class="text-[11px] text-[#94a3b8] mt-1.5">Prior months stay under {{ $program }}; the new program applies from this date forward.</p>
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">Reason <span class="font-normal normal-case">(optional)</span></label>
                            <input type="text" name="reason" maxlength="255" placeholder="e.g. Lost Medicaid managed care, moved to Home Help" class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white outline-none focus:border-[#E569B6]">
                        </div>
                    </div>
                    <div class="flex items-center justify-end gap-3 px-6 py-4 border-t border-[#eef2f9] shrink-0 bg-white">
                        <button type="button" @click="changeProgramOpen = false" class="px-4 py-2 text-sm font-semibold text-[#475569] border border-[#e2e8f0] rounded-[9px] hover:bg-gray-50 transition">Cancel</button>
                        <button type="submit" class="px-5 py-2 text-sm font-semibold text-white rounded-[9px] transition shadow-sm bg-[#E569B6] hover:bg-[#C94A9A]">Change program</button>
                    </div>
                </form>
            </div>
        </div>
    </template>
</div>

@if($isDhsAuth)
@push('scripts')
<script>
function dhsTaskSheet(taskOptions, effectiveInit, reassessInit, parseUrl, csrf) {
    let counter = 0;
    const WEEKS_PER_MONTH = 4.345;
    const blank = () => ({ uid: ++counter, task: '', minutes_per_day: '', count: '', unit: 'week' });
    const rowFrom = (t) => ({ uid: ++counter, task: t.task || '', minutes_per_day: t.minutes_per_day ?? '', count: t.count ?? '', unit: t.unit === 'month' ? 'month' : 'week' });
    return {
        taskOptions,
        parseUrl, csrf,
        tasks: [blank()],
            monthlyHours: 0,
            monthlyHM: '',
            sheets: [],
            sheetNote: '',
            autoFollow: false,
        requiredDays: '',
        scheduleJson: '[]',
        docName: '',
        docNameField: '',
        parsing: false,
        parsedNote: '',
        editingId: null,
        editingStatus: 'Active',
        editingSuspended: false, editingSuspendedAt: '', editingResumedAt: '',
        effectiveDate: effectiveInit || '',
        reassessDate: reassessInit || '',
        reassessOverridden: false,
        loadEdit(cd) {
            // Pre-fill from an existing sheet so it can be edited in place (item 3).
            if (!cd) return;
            this.editingId = cd.id || null;
            this.editingStatus = cd.status || 'Active';
            this.editingSuspended = !!cd.is_suspended;
            this.editingSuspendedAt = cd.suspended_at || '';
            this.editingResumedAt = cd.resumed_at || '';
            this.parsedNote = ''; this.docName = ''; if (this.$refs.fileInput) { this.$refs.fileInput.value = ''; }
            if (cd.start_date) { this.effectiveDate = cd.start_date; }
            if (cd.end_date) { this.reassessOverridden = true; this.reassessDate = cd.end_date; }
            this.tasks = (Array.isArray(cd.task_schedule) && cd.task_schedule.length) ? cd.task_schedule.map(rowFrom) : [blank()];
                if (cd.monthly_hours != null) { this.autoFollow = false; this.monthlyHours = cd.monthly_hours; this.monthlyHM = this.decToHm(cd.monthly_hours); }
                this.requiredDays = (cd.required_days_per_week != null) ? cd.required_days_per_week : '';
        },
        resetForm() {
            // "New Time & Task Sheet" must always be a blank entry — never carry
            // over a previously-edited sheet (it would overwrite that one).
            this.editingId = null;
            this.editingStatus = 'Active';
            this.editingSuspended = false; this.editingSuspendedAt = ''; this.editingResumedAt = '';
            this.parsedNote = ''; this.docName = ''; if (this.$refs.fileInput) { this.$refs.fileInput.value = ''; } this.docNameField = '';
            this.tasks = [blank()];
                this.autoFollow = false; this.monthlyHours = 0; this.monthlyHM = ''; this.sheets = []; this.sheetNote = '';
            this.requiredDays = '';
            this.reassessOverridden = false;
            this.effectiveDate = effectiveInit || '';
            this.reassessDate = reassessInit || '';
        },
        attachDroppedFile(file) {
            // A file dragged onto (or picked from) the table dropzone: put it into
            // the modal's real file input so it submits, then parse it like a pick.
            if (!file) return;
            try {
                const dt = new DataTransfer();
                dt.items.add(file);
                if (this.$refs.fileInput) { this.$refs.fileInput.files = dt.files; }
            } catch (e) { /* older browsers: parse still runs, user re-picks to attach */ }
            this.parseAndFill(file);
        },
        async parseAndFill(file) {
            if (!file) return;
            this.docName = file.name;
            this.docNameField = file.name.replace(/\.[^.]+$/, '');
            this.parsedNote = '';
            this.parsing = true;
            try {
                const fd = new FormData();
                fd.append('auth_document', file);
                fd.append('_token', this.csrf);
                const res = await fetch(this.parseUrl, { method: 'POST', headers: { 'X-CSRF-TOKEN': this.csrf, 'Accept': 'application/json' }, body: fd });
                const data = await res.json();
                    const f = (data && data.fields) || {};
                    if (Array.isArray(f.sheets) && f.sheets.length > 1) {
                        // More than one sheet in this PDF — ask, don't guess.
                        this.sheets = f.sheets;
                        this.sheetNote = 'Heads up: this PDF contains ' + f.sheets.length + ' different Time & Task sheets. Pick the one to use — nothing has been filled in yet.';
                        this.parsedNote = 'Multiple sheets found — choose one below.';
                        return;
                    }
                    this.applySheet(f, data);
            } catch (e) {
                this.parsedNote = 'Couldn’t read this sheet automatically — fill it in below.';
            } finally {
                this.parsing = false;
            }
        },
            applySheet(f, data) {
                const filled = [];
                if (Array.isArray(f.task_schedule) && f.task_schedule.length) { this.tasks = f.task_schedule.map(rowFrom); filled.push(f.task_schedule.length + ' tasks'); }
                // Sheet's printed monthly total is source of truth — do not overwrite from task rollup.
                if (f.monthly_hours != null) { this.autoFollow = false; this.monthlyHours = f.monthly_hours; this.monthlyHM = this.decToHm(f.monthly_hours); filled.push('monthly hours ' + this.monthlyHM); }
                if (f.start_date) { this.effectiveDate = f.start_date; this.syncReassess(); filled.push('effective date'); }
                if (f.end_date) { this.reassessOverridden = true; this.reassessDate = f.end_date; }
                if (filled.length) {
                    this.parsedNote = 'Read from the sheet: ' + filled.join(', ') + ' — review below. The sheet total is used for billing when present.';
                } else if (data && data.ai_reader === false) {
                    this.parsedNote = 'This looks like a scanned sheet. Reading scans needs the AI reader connected — fill it in below for now.';
                } else {
                    this.parsedNote = 'Couldn’t read this sheet automatically — fill it in below.';
                }
            },
            pickSheet(i) {
                const s = this.sheets[i];
                this.sheets = []; this.sheetNote = '';
                if (s) { this.applySheet(s); this.parsedNote = 'Using sheet ' + (i + 1) + '. ' + this.parsedNote; }
            },
            // T&T sheets print hours as hours:minutes (28:45, or 28.45 meaning 28 h 45 m).
            hmToDec(v) {
                const s = String(v ?? '').trim();
                let m = s.match(/^(\d{1,3})\s*[:.]\s*(\d{1,2})$/);
                if (m) { return Math.round((parseInt(m[1], 10) + parseInt(m[2], 10) / 60) * 10000) / 10000; }
                m = s.match(/^(\d{1,3})$/);
                return m ? parseInt(m[1], 10) : 0;
            },
            decToHm(v) {
                const mins = Math.round((parseFloat(v) || 0) * 60);
                return Math.floor(mins / 60) + ':' + String(mins % 60).padStart(2, '0');
            },
            minToHm(mins) { return this.decToHm((mins || 0) / 60); },
            addMonths(dateStr, n) {
            if (!dateStr) return '';
            const parts = dateStr.split('-').map(Number);
            if (parts.length !== 3) return '';
            const base = new Date(parts[0], parts[1] - 1, parts[2]);
            base.setMonth(base.getMonth() + n);
            const yy = base.getFullYear();
            const mm = String(base.getMonth() + 1).padStart(2, '0');
            const dd = String(base.getDate()).padStart(2, '0');
            return `${yy}-${mm}-${dd}`;
        },
        syncReassess() {
            // No auto-fill: the estimated assessment date is entered from the sheet
// (Ali: never auto-enter a value that isn't read off the document).
        },
        rowMinutes(row) {
            const min = parseFloat(row.minutes_per_day) || 0;
            const count = parseFloat(row.count) || 0;
            const per = row.unit === 'month' ? count : count * WEEKS_PER_MONTH;
            return min * per;
        },
        get autoMinutes() {
            return this.tasks.reduce((sum, r) => sum + this.rowMinutes(r), 0);
        },
        get autoHours() {
            return Math.round((this.autoMinutes / 60) * 100) / 100;
        },
        fmtMin(mins) {
            mins = Math.round(mins || 0);
            const h = Math.floor(mins / 60), m = mins % 60;
            return (h ? h + 'h ' : '') + m + 'm';
        },
        addTask() { this.tasks.push(blank()); },
        removeTask(i) { this.tasks.splice(i, 1); },
        syncHidden() {
            this.scheduleJson = JSON.stringify(this.tasks.map(r => ({
                task: r.task,
                minutes_per_day: parseFloat(r.minutes_per_day) || 0,
                count: parseFloat(r.count) || 0,
                unit: r.unit,
            })));
            // Write straight to the DOM node too: Alpine flushes the :value
            // binding on a later microtask, which can be *after* the browser has
            // already serialized the form on submit — leaving task_schedule stale
            // ("[]") and failing validation. Setting .value here is synchronous.
            if (this.$refs.taskScheduleInput) {
                this.$refs.taskScheduleInput.value = this.scheduleJson;
            }
        },
            init() {
                // Approved monthly hours come from the sheet (PDF) or are typed in —
                // never silently replaced by the task total.
            },
    };
}
</script>
@endpush
@endif

@if(! $isDhsAuth)
@push('scripts')
<script>
function michAuthForm(parseUrl, csrf, olds, dxConfig) {
    olds = olds || {};
    dxConfig = dxConfig || {};
    const _dxSeed = (dxConfig.rows && dxConfig.rows.length)
        ? dxConfig.rows.map(r => ({ code: r.code || '', description: r.description || '' }))
        : [{ code: '', description: '' }];
    return {
        startDate: '', endDate: '', endOverridden: false,
        docName: '', docNameField: '', parsing: false, parsedNote: '', editingId: null,
        editingStatus: 'Active',
        editingSuspended: false, editingSuspendedAt: '', editingResumedAt: '',
        periodTotal: false,
        _defaultAuthorizedBy: olds.authorized_by || '',
        parseUrl: parseUrl, csrf: csrf,
        // Multiple diagnoses (ICD-10) — the full list persists to the client chart
        // and drives the CMS-1500 / 837P claim. The first row is the primary.
        dxMap: dxConfig.map || {},
        dxRows: JSON.parse(JSON.stringify(_dxSeed)),
        _dxSeed: _dxSeed,
        syncDx(i) {
            const d = this.dxMap[this.dxRows[i].code];
            if (d) { this.dxRows[i].description = d; }
        },
        addDx() { this.dxRows.push({ code: '', description: '' }); },
        removeDx(i) {
            this.dxRows.splice(i, 1);
            if (!this.dxRows.length) { this.dxRows.push({ code: '', description: '' }); }
        },
        setPrimaryDx(code, description) {
            // Called when a PA letter is parsed — set the first (primary) row.
            if (!code && !description) return;
            if (!this.dxRows.length) { this.dxRows.push({ code: '', description: '' }); }
            if (code) { this.dxRows[0].code = code; }
            if (description) { this.dxRows[0].description = description; }
        },
        onPeriodTotalToggle() {
            // A custom-period total overrides per-period frequency, so clear those
            // fields when it's turned on (they're hidden too).
            if (this.periodTotal) {
                this.fields.units_per_period = '';
                this.fields.frequency = '';
            }
        },
        get rangeDays() {
            if (!this.startDate || !this.endDate) return 0;
            const s = new Date(this.startDate), e = new Date(this.endDate);
            if (isNaN(s) || isNaN(e) || e < s) return 0;
            return Math.round((e - s) / 86400000) + 1;
        },
        get periodWeeks() {
            const d = this.rangeDays;
            return d ? Math.max(1, Math.round(d / 7)) : 0;
        },
        get weeklyEquiv() {
            const tu = parseFloat(this.fields.total_units) || 0;
            const d = this.rangeDays;
            if (!tu || !d) return '';
            return Math.round((tu / (d / 7)) * 10) / 10;
        },
        fields: {
            authorization_number: olds.authorization_number || '',
            billing_code: olds.billing_code || 'T1019',
            billing_modifier: olds.billing_modifier || '',
            service_description: olds.service_description || 'Personal Care Services, per 15 minutes',
            total_units: olds.total_units || '',
            units_per_period: olds.units_per_period || '',
            frequency: olds.frequency || '',
            diagnosis_code: olds.diagnosis_code || '',
            diagnosis_description: olds.diagnosis_description || '',
            authorized_by: olds.authorized_by || '',
        },
        loadEdit(cd) {
            if (!cd) return;
            this.editingId = cd.id || null; this.editingStatus = cd.status || 'Active'; this.parsedNote = ''; this.docName = ''; if (this.$refs.fileInput) { this.$refs.fileInput.value = ''; }
            this.editingSuspended = !!cd.is_suspended;
            this.editingSuspendedAt = cd.suspended_at || '';
            this.editingResumedAt = cd.resumed_at || '';
            this.periodTotal = (cd.units_basis === 'period_total');
            ['authorization_number','billing_code','service_description','billing_modifier','total_units','units_per_period','frequency','diagnosis_code','diagnosis_description','authorized_by'].forEach(k => { this.fields[k] = (cd[k] != null ? cd[k] : ''); });
            // The units field edits weekly units (or the period total) — see total_units_field.
            if (cd.total_units_field != null) { this.fields.total_units = cd.total_units_field; }
            if (cd.start_date) { this.startDate = cd.start_date; }
            if (cd.end_date) { this.endOverridden = true; this.endDate = cd.end_date; }
            // Diagnoses are a client-level list — always show the client's current set.
            this.dxRows = JSON.parse(JSON.stringify(this._dxSeed));
        },
        resetForm() {
            this.editingId = null; this.editingStatus = 'Active'; this.parsedNote = ''; this.docName = ''; if (this.$refs.fileInput) { this.$refs.fileInput.value = ''; } this.docNameField = '';
            this.editingSuspended = false; this.editingSuspendedAt = ''; this.editingResumedAt = '';
            this.periodTotal = false;
            this.startDate = ''; this.endDate = ''; this.endOverridden = false;
            this.fields = {
                authorization_number: '', billing_code: 'T1019', billing_modifier: '',
                service_description: 'Personal Care Services, per 15 minutes',
                total_units: '', units_per_period: '', frequency: '',
                diagnosis_code: '', diagnosis_description: '', authorized_by: this._defaultAuthorizedBy || '',
            };
            // Restore the client's current diagnosis list for a fresh entry.
            this.dxRows = JSON.parse(JSON.stringify(this._dxSeed));
        },
        addMonths(d, n) {
            if (!d) return '';
            const p = d.split('-').map(Number);
            if (p.length !== 3) return '';
            const b = new Date(p[0], p[1] - 1, p[2]);
            b.setMonth(b.getMonth() + n);
            return b.getFullYear() + '-' + String(b.getMonth() + 1).padStart(2, '0') + '-' + String(b.getDate()).padStart(2, '0');
        },
        // No auto-fill: the PA end date comes from the authorization letter.
syncEnd() { },
        setField(name, val) { if (val != null && val !== '' && name in this.fields) { this.fields[name] = val; } },
        attachDroppedFile(file) {
            // A file dragged onto (or picked from) the table dropzone: put it into
            // the modal's real file input so it submits, then parse it like a pick.
            if (!file) return;
            try {
                const dt = new DataTransfer();
                dt.items.add(file);
                if (this.$refs.fileInput) { this.$refs.fileInput.files = dt.files; }
            } catch (e) { /* older browsers: parse still runs, user re-picks to attach */ }
            this.parseAndFill(file);
        },
        async parseAndFill(file) {
            if (!file) return;
            this.docName = file.name;
            this.docNameField = file.name.replace(/\.[^.]+$/, '');
            this.parsedNote = '';
            const isPdf = /\.pdf$/i.test(file.name) || file.type === 'application/pdf';
            if (!isPdf) return;
            this.parsing = true;
            try {
                const fd = new FormData();
                fd.append('auth_document', file);
                fd.append('_token', this.csrf);
                const res = await fetch(this.parseUrl, { method: 'POST', headers: { 'X-CSRF-TOKEN': this.csrf, 'Accept': 'application/json' }, body: fd });
                const data = await res.json();
                const f = Object.assign({}, (data && data.fields) || {});
const filled = [];
// "Units per week" (total_units on this form) must be the WEEKLY figure.
// A letter that gives units per week (Molina: 61 / Week) fills it with
// that; its whole-span total (1,456) must never land in the weekly box.
// A letter with only a whole-span total switches the form to period-total.
const wk = String(f.frequency || '').toLowerCase() === 'weekly' && f.units_per_period ? f.units_per_period : null;
if (wk) { this.periodTotal = false; f.total_units = wk; }
else if (f.total_units && !f.units_per_period) { this.periodTotal = true; }
['authorization_number','billing_code','service_description','billing_modifier','total_units','units_per_period','frequency','diagnosis_code','diagnosis_description'].forEach(k => { if (f[k] != null && f[k] !== '') { this.setField(k, f[k]); filled.push(k); } });
                // A parsed diagnosis fills the primary (first) diagnosis row.
                if (f.diagnosis_code || f.diagnosis_description) { this.setPrimaryDx(f.diagnosis_code, f.diagnosis_description); }
                if (f.start_date) { this.startDate = f.start_date; this.syncEnd(); filled.push('start_date'); }
                if (f.end_date) { this.endOverridden = true; this.endDate = f.end_date; filled.push('end_date'); }
                this.parsedNote = filled.length ? ('Read from the letter: ' + filled.length + ' fields — review below.') : (data && data.ai_reader === false ? 'This looks like a scanned / faxed letter. Reading scans needs the AI reader connected — fill it in below for now.' : 'Couldn’t read this letter automatically — fill it in below.');
            } catch (e) {
                this.parsedNote = 'Couldn’t read this letter automatically — fill it in below.';
            } finally {
                this.parsing = false;
            }
        },
    };
}
</script>
@endpush
@endif