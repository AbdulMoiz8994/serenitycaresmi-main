{{-- Compliance Forms --}}
@php
    // The HHAeXchange edit-panel below only persists when it is given a form
    // action. $updateUrl is defined on the Demographics tab but not here, so
    // without this line the panel falls back to "interactive-only" mode and the
    // EVV status Save silently does nothing. Define it here so the Save writes
    // to the client record (route + PUT match clients.update).
    $updateUrl = $updateUrl ?? route('clients.update', $client->id);

    // Whether this client is EVV-exempt (drives the honest read-only summary
    // fields below instead of a hard-coded "N/A (exempt)" string).
    $evvIsExempt = \Illuminate\Support\Str::contains(strtolower((string) ($client->evv_status ?? '')), 'exempt');

    // Caregivers to choose from when manually adding a visit — the client's
    // assigned caregiver(s), de-duplicated.
    $visitCaregivers = collect();
    if ($client->relationLoaded('caregiverAssignments')) {
        $visitCaregivers = $client->caregiverAssignments
            ->map(fn ($a) => $a->employee)
            ->filter();
    }
    if ($caregiver) {
        $visitCaregivers = $visitCaregivers->push($caregiver);
    }
    $visitCaregivers = $visitCaregivers->unique('id')->values();

    // Compliance can only be logged for a month a Time & Task sheet / PA covers
    // (nothing before its effective date) and once a caregiver is assigned.
    // DHS sheets stay in force past the estimated assessment date.
    $cxMonth = \Carbon\Carbon::createFromFormat('!Y-m', $clientCompliance['month']);
    $cxCoveredDays = [];
    for ($cxD = $cxMonth->copy()->startOfMonth(); $cxD->lte($cxMonth->copy()->endOfMonth()); $cxD->addDay()) {
        if ($client->authorizationForDate($cxD->copy())) { $cxCoveredDays[] = (int) $cxD->day; }
    }
    $cxSheetWord = $client->program_label === 'DHS' ? 'Time & Task sheet' : 'prior authorization';
    $cxFirstStart = $client->careDetails->whereNotNull('start_date')->sortBy('start_date')->first()?->start_date;
    $cxBlock = null;
    if (empty($cxCoveredDays)) {
        $cxBlock = 'No '.$cxSheetWord.' covers '.$cxMonth->format('F Y').' — compliance calls and visits can\'t be logged for this month.'
            .($cxFirstStart ? ' Coverage starts '.\Carbon\Carbon::parse($cxFirstStart)->format('M j, Y').'.' : '');
    } elseif (! $client->primary_caregiver) {
        $cxBlock = 'Assign a caregiver on the Caregiver tab before logging compliance calls or visits.';
    }
    $cxPartial = ! empty($cxCoveredDays) && count($cxCoveredDays) < $cxMonth->daysInMonth;
    // A check logged from a month's view is dated inside that month (today for the
    // current month, else the month's last day) so it verifies the month you're on.
    $cxDefaultDate = $cxMonth->isSameMonth(now()) ? now()->toDateString() : $cxMonth->copy()->endOfMonth()->toDateString();
@endphp
<div x-show="activeTab === 'compliance'" x-cloak class="space-y-4">
    @if($cxBlock)
        <div class="rounded-xl border px-4 py-3 text-sm font-semibold" style="background:#fff8eb;border-color:#fdecc8;color:#8a4b06">
            {{ $cxBlock }}
            @if(str_contains($cxBlock, 'No '.$cxSheetWord))
                <button type="button" class="ml-2 underline font-bold" x-on:click="switchTab('authorization')">Open Program &amp; Auth →</button>
            @elseif(str_contains($cxBlock, 'Assign a caregiver'))
                <button type="button" class="ml-2 underline font-bold" x-on:click="switchTab('caregiver')">Open Caregiver →</button>
            @endif
        </div>
        <div class="rounded-xl border border-[#e2ece7] bg-[#f4f8f6] px-4 py-3 text-sm text-[#33564d]">
            Compliance voice recordings upload when you <span class="font-semibold">Log compliance call</span> below (not on the Documents tab). After logging, use <span class="font-semibold">Play / download recording</span> on the check, or open Documents → Compliance Forms.
        </div>
    @elseif($cxPartial)
        <div class="rounded-xl border px-4 py-3 text-sm" style="background:#f4f8f6;border-color:#e2ece7;color:#33564d">The {{ $cxSheetWord }} covers {{ $cxMonth->format('F') }} {{ min($cxCoveredDays) }}–{{ max($cxCoveredDays) }} only. Days outside that range can't be logged or billed.</div>
    @endif


    {{-- Process strip --}}
    <div style="display:none" aria-hidden="true"><x-ui.panel bodyClass="px-5 py-3.5">
        <div class="flex items-center gap-2 overflow-x-auto no-scrollbar">
            @foreach([
                'Monthly wellness check (AI/VA)',
                'Verify hours/days met (program-aware)',
                'Pay-eligible once check completed',
                'Weekly Tuesday payroll batch',
                'Invoice (DHS monthly / MICH twice)',
            ] as $i => $step)
                <div class="flex items-center gap-2 shrink-0">
                    <span class="w-5 h-5 rounded-full bg-[#eff4ff] text-[#E569B6] text-xs font-bold flex items-center justify-center">{{ $i + 1 }}</span>
                    <span class="text-sm font-medium text-[#475569] whitespace-nowrap">{{ $step }}</span>
                    @if(! $loop->last)<svg class="w-3.5 h-3.5 text-[#cbd5e1]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="9 18 15 12 9 6"/></svg>@endif
                </div>
            @endforeach
        </div>
    </x-ui.panel></div>

    {{-- Month selector — pick which month's calendar to view (default = current). --}}
    @php
        $viewMonth = $clientCompliance['month']; // 'Y-m'
        // A rolling 13-month list (current back one year) so any recent month is selectable.
        $monthOptions = [];
        $cursor = \Carbon\Carbon::now()->startOfMonth();
        for ($i = 0; $i < 13; $i++) {
            $monthOptions[] = ['key' => $cursor->format('Y-m'), 'label' => $cursor->format('F Y')];
            $cursor->subMonth();
        }
        // Include the viewed month even if it falls outside the rolling window.
        if (! collect($monthOptions)->firstWhere('key', $viewMonth)) {
            $monthOptions[] = ['key' => $viewMonth, 'label' => \Carbon\Carbon::parse($viewMonth.'-01')->format('F Y')];
        }
    @endphp
    <x-ui.panel bodyClass="px-5 py-4">
        <div class="flex items-center gap-3 flex-wrap">
            <span class="text-sm font-bold text-[#0f172a] whitespace-nowrap">Compliance month</span>
            <div class="relative">
                <select onchange="if (this.value) window.location.href = this.value"
                    class="appearance-none pl-3.5 pr-9 py-2 rounded-[9px] border border-[#e2e8f0] bg-white text-sm font-semibold text-[#0f172a] outline-none focus:border-[#E569B6] cursor-pointer">
                    @foreach($monthOptions as $opt)
                        <option value="{{ route('clients.show', ['id' => $client->id, 'tab' => 'compliance', 'complianceMonth' => $opt['key']]) }}#compliance-visit-log"
                            @if($opt['key'] === $viewMonth) selected @endif>
                            {{ $opt['label'] }}@if($opt['key'] === \Carbon\Carbon::now()->format('Y-m')) (current){{-- --}}@endif
                        </option>
                    @endforeach
                </select>
                <svg class="w-4 h-4 text-[#94a3b8] absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
            </div>
        </div>
    </x-ui.panel>

    {{-- Visit log + compliance check --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 items-start">
        {{-- Daily visit log calendar — click any day to see what was logged --}}
        <div x-data="dailyVisitLog(@js($clientCompliance['dayVisits']))" class="space-y-4">
        <x-ui.panel>
            <div id="compliance-visit-log" class="flex items-center justify-between mb-4">
                <div class="flex items-center gap-2">
                    <a href="{{ route('clients.show', ['id' => $client->id, 'tab' => 'compliance', 'complianceMonth' => $clientCompliance['prevMonth']]) }}#compliance-visit-log"
                        class="w-7 h-7 shrink-0 rounded-lg border border-[#e2e8f0] flex items-center justify-center text-[#475569] hover:border-[#E569B6] hover:text-[#E569B6] transition" title="Previous month">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="15 18 9 12 15 6"/></svg>
                    </a>
                    <h3 class="text-base font-bold text-[#0f172a]">{{ $clientCompliance['monthLabel'] }} — Daily Visit Log</h3>
                    @if($clientCompliance['canGoNext'])
                        <a href="{{ route('clients.show', ['id' => $client->id, 'tab' => 'compliance', 'complianceMonth' => $clientCompliance['nextMonth']]) }}#compliance-visit-log"
                            class="w-7 h-7 shrink-0 rounded-lg border border-[#e2e8f0] flex items-center justify-center text-[#475569] hover:border-[#E569B6] hover:text-[#E569B6] transition" title="Next month">
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="9 18 15 12 9 6"/></svg>
                        </a>
                    @else
                        <span class="w-7 h-7 shrink-0 rounded-lg border border-[#f1f5f9] flex items-center justify-center text-[#cbd5e1]" title="No future months">
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="9 18 15 12 9 6"/></svg>
                        </span>
                    @endif
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    <x-ui.pill :variant="$clientCompliance['servedCount'] > 0 ? 'green' : 'gray'">{{ $clientCompliance['servedCount'] }} visit{{ $clientCompliance['servedCount'] == 1 ? '' : 's' }}</x-ui.pill>
                    @if(! $cxBlock)
                    <button type="button" @click="addVisit = true"
                        class="inline-flex items-center gap-1 text-xs font-bold text-[#E569B6] border border-[#dbe6ff] bg-[#f3f8ff] rounded-lg px-2.5 py-1.5 hover:bg-[#e7f0ff] transition">
                        <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                        Add visit
                    </button>
                    @endif
                </div>
            </div>
            @php
                $daysInMonth = $clientCompliance['daysInMonth'];
                $startDow = $clientCompliance['startDow']; // 0=Sun
                $servedDays = $clientCompliance['servedDays'];
                $missedDays = $clientCompliance['missedDays'];
                $manualDays = $clientCompliance['manualDays'] ?? []; // manually-added, pending verification
                $todayDay = $clientCompliance['todayDay']; // null when not viewing the current month
            @endphp
            <div class="grid grid-cols-7 gap-1.5 text-center">
                @foreach(['S','M','T','W','T','F','S'] as $d)
                    <div class="text-xs font-bold text-[#94a3b8] py-1">{{ $d }}</div>
                @endforeach
                @for($i = 0; $i < $startDow; $i++)<div></div>@endfor
                @for($day = 1; $day <= $daysInMonth; $day++)
                    @php
                        $served = in_array($day, $servedDays);
                        $manual = in_array($day, $manualDays);
                        $missed = in_array($day, $missedDays);
                        $hasVisit = $served || $manual || $missed;
                        // Colour priority: verified served (green) > manual pending (indigo) > missed (amber).
                        if ($served) {
                            $cellClr = 'border-[#d1fadf] bg-[#ecfdf3] text-[#067647]'; $dotClr = 'bg-[#E569B6]';
                        } elseif ($manual) {
                            $cellClr = 'border-[#dbe6ff] bg-[#f3f8ff] text-[#E569B6]'; $dotClr = 'bg-[#6366f1]';
                        } elseif ($missed) {
                            $cellClr = 'border-[#fdecc8] bg-[#fffaf0] text-[#b54708]'; $dotClr = 'bg-[#f79009]';
                        } else {
                            $cellClr = 'border-[#eef2f9] bg-[#fafcff] text-[#94a3b8]'; $dotClr = '';
                        }
                    @endphp
                    <button type="button"
                        @if($hasVisit) @click="openDay({{ $day }})" @else disabled @endif
                        class="relative aspect-square rounded-lg border flex items-center justify-center text-sm font-semibold transition
                        {{ $cellClr }}
                        {{ $hasVisit ? 'cursor-pointer hover:ring-2 hover:ring-[#E569B6]/40' : 'cursor-default' }}
                        {{ $day === $todayDay ? 'outline outline-1 outline-[#E569B6]/40' : '' }}"
                        :class="selectedDay === {{ $day }} ? 'ring-2 ring-[#E569B6]' : ''">
                        {{ $day }}
                        @if($hasVisit)
                            <span class="absolute bottom-1 left-1/2 -translate-x-1/2 w-1.5 h-1.5 rounded-full {{ $dotClr }}"></span>
                        @endif
                    </button>
                @endfor
            </div>
            <div class="flex items-center gap-4 mt-4 text-xs font-medium text-[#64748b] flex-wrap">
                <span class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full bg-[#E569B6]"></span> Visit logged (EVV)</span>
                <span class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full bg-[#6366f1]"></span> Manually added</span>
                <span class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full bg-[#f79009]"></span> Missed / cancelled</span>
                <span class="text-[#94a3b8]">Click a highlighted day to see the visit log</span>
            </div>
            @if($clientCompliance['servedCount'] === 0)
                <p class="text-xs text-[#94a3b8] mt-3 pt-3 border-t border-[#eef2f9]">No visits recorded this month yet — days fill in automatically from the schedule (EVV clock-in / completed visits).</p>
            @endif
        </x-ui.panel>

        {{-- Day-view drawer: the actual visits logged on the selected day --}}
        <div x-show="selectedDay" x-cloak>
        <x-ui.panel>
            <div class="flex items-center justify-between mb-3">
                <h3 class="text-base font-bold text-[#0f172a]" x-text="selectedLabel"></h3>
                <button type="button" @click="selectedDay = null" class="text-[#94a3b8] hover:text-[#475569]" title="Close">
                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                </button>
            </div>
            <div class="space-y-3">
                <template x-for="v in selectedVisits" :key="v.id">
                    <div class="rounded-xl border border-[#e6eef9] bg-[#fafcff] px-4 py-3.5">
                        <div class="flex items-center justify-between gap-2">
                            <div class="text-sm font-bold text-[#0f172a]" x-text="v.caregiver || v.title"></div>
                            <span class="inline-flex items-center gap-1 text-[11px] font-bold rounded-full border px-2 py-0.5"
                                :class="{
                                    'bg-[#ecfdf3] text-[#067647] border-[#d1fadf]': v.state === 'served',
                                    'bg-[#fff8eb] text-[#b54708] border-[#fdecc8]': v.state === 'missed',
                                    'bg-[#eef2ff] text-[#4338ca] border-[#dbe6ff]': v.state === 'manual',
                                    'bg-[#eff4ff] text-[#E569B6] border-[#dbe6ff]': v.state === 'scheduled'
                                }" x-text="v.status"></span>
                        </div>

                        {{-- Clock-in / out (EVV) vs scheduled --}}
                        <div class="grid grid-cols-2 gap-2 mt-3">
                            <div class="rounded-lg bg-white border border-[#eef2f9] px-3 py-2">
                                <div class="text-[10px] font-bold text-[#94a3b8] uppercase tracking-wide">Clock in</div>
                                <div class="text-sm font-bold text-[#0f172a]" x-text="v.clockIn || '—'"></div>
                                <div class="text-[11px] text-[#94a3b8]" x-show="v.scheduledStart"><span>Sched </span><span x-text="v.scheduledStart"></span></div>
                            </div>
                            <div class="rounded-lg bg-white border border-[#eef2f9] px-3 py-2">
                                <div class="text-[10px] font-bold text-[#94a3b8] uppercase tracking-wide">Clock out</div>
                                <div class="text-sm font-bold text-[#0f172a]" x-text="v.clockOut || '—'"></div>
                                <div class="text-[11px] text-[#94a3b8]" x-show="v.scheduledEnd"><span>Sched </span><span x-text="v.scheduledEnd"></span></div>
                            </div>
                        </div>

                        <div class="flex items-center gap-3 mt-3 flex-wrap text-xs">
                            <span class="inline-flex items-center gap-1.5 font-semibold text-[#475569]">
                                <span x-text="v.hours ? v.hours + ' hrs' : 'Hours not clocked'"></span>
                            </span>
                            <span class="inline-flex items-center gap-1 font-semibold"
                                :class="v.evvVerified ? 'text-[#067647]' : 'text-[#b54708]'">
                                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" x-show="v.evvVerified"><polyline points="20 6 9 17 4 12"/></svg>
                                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" x-show="!v.evvVerified"><circle cx="12" cy="12" r="9"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                                <span x-text="v.evvVerified ? 'EVV verified' : 'No EVV clock-in'"></span>
                            </span>
                            <span class="inline-flex items-center gap-1 text-[#64748b]" x-show="v.hasGps">
                                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 12-9 12s-9-5-9-12a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                                GPS captured
                            </span>
                        </div>

                        {{-- Logged care tasks --}}
                        <div class="mt-3" x-show="v.tasksTotal > 0">
                            <div class="text-[11px] font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">
                                Tasks logged <span x-text="'(' + v.tasksDone + '/' + v.tasksTotal + ')'"></span>
                            </div>
                            <div class="space-y-1">
                                <template x-for="(t, ti) in v.tasks" :key="ti">
                                    <div class="flex items-center gap-2 text-sm">
                                        <svg class="w-3.5 h-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"
                                            :class="t.done ? 'text-[#E569B6]' : 'text-[#cbd5e1]'" x-show="t.done"><polyline points="20 6 9 17 4 12"/></svg>
                                        <span class="w-3.5 h-3.5 shrink-0 rounded-full border border-[#cbd5e1]" x-show="!t.done"></span>
                                        <span :class="t.done ? 'text-[#334155]' : 'text-[#94a3b8]'" x-text="t.label"></span>
                                    </div>
                                </template>
                            </div>
                        </div>

                        {{-- Visit notes --}}
                        <div class="mt-3" x-show="v.notes">
                            <div class="text-[11px] font-bold text-[#94a3b8] uppercase tracking-wide mb-1">Notes</div>
                            <div class="rounded-lg bg-white border border-[#eef2f9] px-3 py-2 text-sm text-[#475569] leading-relaxed" x-text="v.notes"></div>
                        </div>

                        {{-- Clock-out questionnaire — the form the caregiver submits after clocking out. --}}
                        <div class="mt-3">
                            <div class="text-[11px] font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5 flex items-center gap-1.5">
                                <svg class="w-3.5 h-3.5 text-[#E569B6]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 12h6M9 16h6M9 8h6M5 3h14a1 1 0 0 1 1 1v16a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1z"/></svg>
                                Clock-out questionnaire
                            </div>
                            <template x-if="v.questionnaire && v.questionnaire.length">
                                <div class="space-y-1.5">
                                    <template x-for="(qa, qi) in v.questionnaire" :key="qi">
                                        <div class="rounded-lg bg-white border border-[#eef2f9] px-3 py-2">
                                            <div class="text-[11px] font-semibold text-[#64748b]" x-text="qa.q"></div>
                                            <div class="text-sm font-medium text-[#0f172a]" x-text="qa.a || '—'"></div>
                                        </div>
                                    </template>
                                </div>
                            </template>
                        </div>
                    </div>
                </template>
                <div x-show="selectedVisits.length === 0" class="text-sm text-[#94a3b8] py-4 text-center">No visit detail recorded for this day.</div>
            </div>
        </x-ui.panel>
        </div>

        {{-- Add-visit modal: manual backfill for a visit EVV/HHAeXchange missed --}}
        <div x-show="addVisit" x-cloak class="fixed inset-0 z-50 flex items-center justify-center px-4" style="background: rgba(15,23,42,.45)" @click="addVisit = false" @keydown.escape.window="addVisit = false">
            <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md max-h-[90vh] flex flex-col" @click.stop x-data="{ vstatus: 'Completed' }">
                <div class="flex items-center justify-between px-6 py-5 border-b border-[#eef2f9] shrink-0">
                    <h3 class="text-base font-bold text-[#0f172a]">Add a visit manually</h3>
                    <button type="button" @click="addVisit = false" class="text-[#94a3b8] hover:text-[#475569] text-xl leading-none">&times;</button>
                </div>
                <form method="POST" action="{{ route('clients.visits.store', $client->id) }}" class="overflow-y-auto flex-1">
                    @csrf
                    <div class="px-6 py-5 space-y-4">
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">Date <span class="text-[#ef4444]">*</span></label>
                                <input type="date" name="date" required max="{{ now()->toDateString() }}"
                                    value="{{ min($clientCompliance['month'].'-01', now()->toDateString()) }}"
                                    class="w-full px-3 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white outline-none focus:border-[#E569B6]">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">Status <span class="text-[#ef4444]">*</span></label>
                                <select name="status" x-model="vstatus" class="w-full px-3 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white outline-none focus:border-[#E569B6]">
                                    <option value="Completed">Completed</option>
                                    <option value="Missed">Missed / cancelled</option>
                                </select>
                            </div>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">Caregiver</label>
                            <select name="employee_id" class="w-full px-3 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white outline-none focus:border-[#E569B6]">
                                <option value="">— Select caregiver —</option>
                                @foreach($visitCaregivers as $cg)
                                    <option value="{{ $cg->id }}" @selected($caregiver && $caregiver->id === $cg->id)>{{ trim($cg->first_name.' '.$cg->last_name) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="grid grid-cols-2 gap-4" x-show="vstatus === 'Completed'" x-cloak>
                            <div>
                                <label class="block text-xs font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">Clock in</label>
                                <input type="time" name="clock_in" class="w-full px-3 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white outline-none focus:border-[#E569B6]">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">Clock out</label>
                                <input type="time" name="clock_out" class="w-full px-3 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white outline-none focus:border-[#E569B6]">
                            </div>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">Notes</label>
                            <textarea name="notes" rows="2" placeholder="What was done, why it was logged manually…"
                                class="w-full px-3 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm text-[#0f172a] bg-white outline-none focus:border-[#E569B6] resize-none"></textarea>
                        </div>
                    </div>
                    <div class="flex items-center justify-end gap-3 px-6 py-4 border-t border-[#eef2f9] shrink-0 bg-white">
                        <button type="button" @click="addVisit = false" class="px-4 py-2 text-sm font-semibold text-[#475569] border border-[#e2e8f0] rounded-[9px] hover:bg-gray-50 transition">Cancel</button>
                        <button type="submit" class="px-5 py-2 text-sm font-semibold text-white bg-[#E569B6] border border-[#E569B6] rounded-[9px] hover:bg-[#C94A9A] transition shadow-sm">Add visit</button>
                    </div>
                </form>
            </div>
        </div>
        </div>

        <div class="space-y-4">
            {{-- Compliance check --}}
            <x-ui.panel>
                <div class="flex items-center justify-between mb-3">
                    <h3 class="text-base font-bold text-[#0f172a]">Compliance Check — {{ $clientCompliance['monthLabel'] }}</h3>
                    <x-ui.pill variant="blue">{{ $program }} · {{ ($clientCompliance['daysBasis'] ?? false) ? 'days-based' : 'hours-based' }}</x-ui.pill>
                </div>
                @php
                    $complMonth = \Carbon\Carbon::createFromFormat('!Y-m', $clientCompliance['month'] ?? now()->format('Y-m'));
                    $midMonthProgramChange = $client->coverageChanges()
                        ->where('field', 'program')->get()
                        ->first(function ($ch) use ($complMonth) {
                            if (! $ch->effective_date) { return false; }
                            $eff = \Carbon\Carbon::parse($ch->effective_date);
                            return $eff->gt($complMonth->copy()->startOfMonth()) && $eff->lte($complMonth->copy()->endOfMonth());
                        });
                @endphp
                @if($midMonthProgramChange)
                    <div class="rounded-xl border border-[#fde68a] bg-[#fffbeb] px-4 py-3 mb-3 flex items-start gap-2.5">
                        <svg class="w-4 h-4 shrink-0 mt-0.5 text-[#b45309]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                        <div class="text-[12px] text-[#92400e] leading-relaxed">
                            <span class="font-bold">Program changed mid-month</span> — {{ \Illuminate\Support\Str::of((string) $midMonthProgramChange->old_value)->limit(30) }} → {{ \Illuminate\Support\Str::of((string) $midMonthProgramChange->new_value)->limit(30) }} on {{ \Carbon\Carbon::parse($midMonthProgramChange->effective_date)->format('M j, Y') }}. This month spans <b>two separate authorizations under two programs</b> — each authorization applies to its own days, and the days before/after the switch bill and verify separately.
                        </div>
                    </div>
                @endif
                @php
                    $statusTextClr = $clientCompliance['statusTone'] === 'green' ? 'text-[#067647]' : ($clientCompliance['statusTone'] === 'amber' ? 'text-[#b54708]' : 'text-[#64748b]');
                @endphp
                <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:8px;margin:2px 0 10px"><div style="background:#F4F8F6;border:1px solid #E2ECE7;border-radius:11px;padding:9px 11px"><div style="font-size:10.5px;font-weight:600;letter-spacing:.04em;text-transform:uppercase;color:#5A6B65">Authorized</div><div style="font-size:15px;font-weight:700;color:#132A24;margin-top:3px">{{ empty($cxCoveredDays) ? '—' : (($client->program_label !== 'DHS' && ($clientCompliance['daysBasis'] ?? false)) ? ($clientCompliance['requiredDaysPerWeek'].' d/wk') : ($clientCompliance['authorizedHours'] !== null ?$clientCompliance['authorizedHours'].' hrs' : '-')) }}</div></div><div style="background:#F4F8F6;border:1px solid #E2ECE7;border-radius:11px;padding:9px 11px"><div style="font-size:10.5px;font-weight:600;letter-spacing:.04em;text-transform:uppercase;color:#5A6B65">Delivered</div><div style="font-size:15px;font-weight:700;color:#132A24;margin-top:3px">{{ ($clientCompliance['deliveredHours'] ?? 0) }} hrs</div></div><div style="background:#F4F8F6;border:1px solid #E2ECE7;border-radius:11px;padding:9px 11px"><div style="font-size:10.5px;font-weight:600;letter-spacing:.04em;text-transform:uppercase;color:#5A6B65">Missed</div><div style="font-size:15px;font-weight:700;color:#132A24;margin-top:3px">{{ count($clientCompliance['missedDays'] ?? []) }}</div></div><div style="background:#F4F8F6;border:1px solid #E2ECE7;border-radius:11px;padding:9px 11px"><div style="font-size:10.5px;font-weight:600;letter-spacing:.04em;text-transform:uppercase;color:#5A6B65">Payroll</div><div style="font-size:13px;font-weight:700;color:{{ !empty($clientCompliance['payrollReady']) ? '#C94A9A' : '#B54708' }};margin-top:3px">{{ !empty($clientCompliance['payrollReady']) ? ($clientCompliance['payrollReadyLabel'] ?? 'Cleared') : (!empty($clientCompliance['isReversed']) ? 'Reversed' : 'Not cleared') }}</div></div></div><div style="font-size:12px;color:#8A6D1E;background:#FFF8EB;border:1px solid #F5E4BC;border-radius:9px;padding:8px 11px;margin-bottom:10px">{{ trim($clientCompliance['status'] ?? '') !== '' ? $clientCompliance['status'] : 'Compliance summary for the month.' }}</div><div class="rounded-xl border border-[#dbe6ff] bg-[#f3f8ff] px-4 py-3.5 space-y-2.5" style="display:none">
                    <div class="flex items-center justify-between text-sm"><span class="text-[#E569B6] font-medium">Authorized this month</span><span class="font-bold text-[#0f172a]">{{ $clientCompliance['authorizedHours'] !== null ? $clientCompliance['authorizedHours'].' hrs' : '—' }}</span></div>
                    @if(count($clientCompliance['authBreakdown'] ?? []) > 1)
                        {{-- Mid-month authorization change: show how the month prorates by days. --}}
                        <div class="rounded-lg border border-[#dbe6ff] bg-white px-3 py-2 space-y-1">
                            <div class="text-[10px] font-bold text-[#E569B6] uppercase tracking-wide">Prorated — authorization changed mid-month</div>
                            @foreach($clientCompliance['authBreakdown'] as $seg)
                                <div class="flex items-center justify-between text-[12px]">
                                    <span class="text-[#475569] font-medium">{{ $seg['ref'] }} <span class="text-[#94a3b8]">· {{ $seg['days'] }} day{{ $seg['days'] == 1 ? '' : 's' }}</span></span>
                                    <span class="font-semibold text-[#0f172a]">{{ $seg['hours'] }} hrs</span>
                                </div>
                            @endforeach
                        </div>
                    @endif
                    <div class="flex items-center justify-between text-sm"><span class="text-[#E569B6] font-medium">Missed / cancelled days</span><span class="font-bold text-[#0f172a]">{{ count($clientCompliance['missedDays']) }}</span></div>
                    <div class="flex items-center justify-between text-sm"><span class="text-[#E569B6] font-medium">Hours delivered (EVV / visits)</span><span class="font-bold text-[#0f172a]">{{ $clientCompliance['deliveredHours'] }} hrs</span></div>
                    @if(($clientCompliance['manualPendingCount'] ?? 0) > 0)
                        <div class="flex items-center justify-between text-sm"><span class="text-[#4338ca] font-medium">Manually added (pending verification)</span><span class="font-bold text-[#4338ca]">{{ $clientCompliance['manualPendingCount'] }} — not counted</span></div>
                    @endif
                    @if($clientCompliance['daysBasis'] ?? false)
                        {{-- DHS days-based: required days/week + per-week served counts. --}}
                        <div class="flex items-center justify-between text-sm"><span class="text-[#E569B6] font-medium">Required days / week</span><span class="font-bold text-[#0f172a]">{{ $clientCompliance['requiredDaysPerWeek'] }} days</span></div>
                        @if(count($clientCompliance['weekBreakdown'] ?? []))
                            <div class="rounded-lg border border-[#dbe6ff] bg-white px-3 py-2 space-y-1">
                                <div class="text-[10px] font-bold text-[#E569B6] uppercase tracking-wide">Days met this month</div>
                                @foreach($clientCompliance['weekBreakdown'] as $wk)
                                    <div class="flex items-center justify-between text-[12px]">
                                        <span class="text-[#475569] font-medium">{{ $wk['label'] }}</span>
                                        <span class="font-semibold {{ $wk['state'] === 'future' ? 'text-[#94a3b8]' : (($wk['met'] || ! empty($wk['partial'])) ? 'text-[#067647]' : 'text-[#b54708]') }}">
                                            {{ $wk['served'] }} / {{ $wk['required'] }} days
                                            @if($wk['state'] === 'future') · upcoming
                                            @elseif($wk['met']) · met
                                            @elseif(! empty($wk['partial'])) · partial wk
                                            @elseif($wk['state'] === 'current') · in progress
                                            @else · short
                                            @endif
                                        </span>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    @endif
                    <div class="flex items-center justify-between text-sm pt-2 border-t border-[#dbe6ff]"><span class="text-[#E569B6] font-medium">Status</span><span class="font-bold {{ $statusTextClr }}">{{ $clientCompliance['status'] }}</span></div>
                    <div class="flex items-center justify-between text-sm">
                        <span class="text-[#E569B6] font-medium">Payroll</span>
                        @if(! empty($clientCompliance['payrollReady']))
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-[#ecfdf3] border border-[#d1fadf] text-[#067647] text-xs font-bold px-2.5 py-1">
                                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M20 6 9 17l-5-5"/></svg>
                                {{ $clientCompliance['payrollReadyLabel'] }}
                            </span>
                        @elseif(! empty($clientCompliance['isReversed']))
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-[#fef3f2] border border-[#fecdca] text-[#b42318] text-xs font-bold px-2.5 py-1">Reversed — off payroll</span>
                        @else
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-[#fff8eb] border border-[#fdecc8] text-[#b54708] text-xs font-bold px-2.5 py-1">Not cleared — compliance incomplete</span>
                        @endif
                    </div>

                    {{-- Reverse / reopen a month's compliance. Reversing drops it off
                         billing + payroll until reopened; the wellness checks are kept. --}}
                    @if(! empty($clientCompliance['isReversed']))
                        <div class="mt-1 rounded-lg border border-[#fecdca] bg-[#fef3f2] px-3 py-2">
                            <div class="text-[11px] font-bold text-[#b42318]">Compliance reversed</div>
                            @if(! empty($clientCompliance['reversalReason']))
                                <div class="text-[11px] text-[#7a271a] mt-0.5">{{ $clientCompliance['reversalReason'] }}</div>
                            @endif
                            <form method="POST" action="{{ route('clients.compliance.reopen', $client->id) }}" class="mt-2">
                                @csrf
                                <input type="hidden" name="period" value="{{ $clientCompliance['month'] }}">
                                <button type="submit" class="text-[11px] font-bold text-[#E569B6] hover:text-[#C94A9A]">Reopen &amp; re-verify →</button>
                            </form>
                        </div>
                    @elseif(! empty($clientCompliance['canReverse']))
                        <div x-data="{ open: false }" class="mt-1">
                            <button type="button" @click="open = !open" class="text-[11px] font-semibold text-[#b42318] hover:text-[#7a271a]">Reverse this month's compliance</button>
                            <form x-show="open" x-cloak method="POST" action="{{ route('clients.compliance.reverse', $client->id) }}" class="mt-2 space-y-2">
                                @csrf
                                <input type="hidden" name="period" value="{{ $clientCompliance['month'] }}">
                                <input type="text" name="reason" maxlength="255" placeholder="Reason (e.g. hours corrected, service dispute)" class="w-full px-3 py-2 rounded-lg border border-[#fecdca] text-xs text-[#0f172a] bg-white outline-none focus:border-[#dc2626]">
                                <div class="flex items-center gap-2">
                                    <button type="submit" class="text-[11px] font-bold text-white bg-[#dc2626] hover:bg-[#b91c1c] rounded-lg px-3 py-1.5">Reverse compliance</button>
                                    <button type="button" @click="open = false" class="text-[11px] font-semibold text-[#64748b]">Cancel</button>
                                </div>
                                <p class="text-[10px] text-[#94a3b8]">This removes the month from billing and payroll until you reopen it. The wellness checks are kept so you can edit and re-verify.</p>
                            </form>
                        </div>
                    @endif
                </div>
            </x-ui.panel>

            {{-- HHAeXchange --}}
            @php $lastVisit = $clientCompliance['lastVisit'] ?? null; @endphp
            <x-ui.panel title="HHAeXchange Verification" class="cl-kvf">
                <div class="grid grid-cols-1 gap-3 pt-1">
                    <x-clients.field label="EVV status" :value="$client->evv_status ?: '—'" />
                    @if($lastVisit)
                        <x-clients.field label="Last verified visit"
                            :value="trim(($lastVisit['dateLabel'] ?? '—').' · '.($lastVisit['clockIn'] ?? '—').' → '.($lastVisit['clockOut'] ?? 'open')).($lastVisit['caregiver'] ? ' · '.$lastVisit['caregiver'] : '')" />
                    @else
                        <x-clients.field label="Last verified visit"
                            :value="$evvIsExempt ? 'N/A (exempt) — hours confirmed via compliance form' : 'No EVV clock-in recorded yet'" />
                    @endif
                </div>
            </x-ui.panel>
        </div>
    </div>

    {{-- Acknowledgments + verification call --}}
    @php
        // The monthly verification CALL (agent CP-15) is the compliance gate —
        // there is no separate paper form. When the call is logged, the caregiver
        // has run through and confirmed these acknowledgments on the call.
        $verificationCall = ($clientCommunications ?? collect())->first(fn ($c) => method_exists($c, 'isWellnessCall') ? $c->isWellnessCall() : false);
        $callConfirmed = (bool) $verificationCall;
    @endphp
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 items-start">
        <x-ui.panel>
            <div class="flex items-center justify-between mb-1">
                <h3 class="text-base font-bold text-[#0f172a]">Monthly Compliance Attestations</h3>
                <x-ui.pill :variant="$callConfirmed ? 'green' : 'amber'">{{ $callConfirmed ? 'Confirmed on wellness check' : 'Pending wellness check' }}</x-ui.pill>
            </div>
            <div x-data="{ open: false }"><button type="button" @click="open = !open" class="vx-linkbtn" x-text="open ? 'Hide statements' : 'View all 8 statements'"></button><div x-show="open" x-cloak><div class="divide-y divide-[#f1f5f9]">
                @foreach([
                    'I personally provided all services and was physically present the entire time; I did not delegate my duties.',
                    'All services followed the MDHHS-approved care plan (Time & Task); I won\'t be paid for hours outside that schedule.',
                    'I did not claim hours for any day the client was hospitalized, admitted, or otherwise unavailable.',
                    'I did not submit or request payment for services that were not performed.',
                    'All timesheets, electronic logs, and entries were submitted accurately and truthfully.',
                    'I reported any changes in the client\'s condition, hospitalizations, or address in a timely manner.',
                    'I understand false/fraudulent claims may result in termination, repayment, and legal prosecution.',
                    'HHAeXchange clock-in/out completed for every visit (unless exempt as a live-in caregiver).',
                ] as $ack)
                    <div class="flex items-start gap-2.5 py-2.5">
                        @if($callConfirmed)
                            <span class="w-4 h-4 rounded-[5px] bg-[#ecfdf3] text-[#067647] shrink-0 mt-0.5 flex items-center justify-center">
                                <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg>
                            </span>
                        @else
                            <span class="w-4 h-4 rounded-[5px] border border-[#cbd5e1] shrink-0 mt-0.5"></span>
                        @endif
                        <span class="text-sm text-[#475569] leading-relaxed">{{ $ack }}</span>
                    </div>
                @endforeach
            </div></div></div>
        </x-ui.panel>

        <div class="space-y-4">
            @php
                $evvExempt = $clientCompliance['isExempt'] ?? $evvIsExempt;
                $evvClockIns = $clientCompliance['evvClockInCount'] ?? 0;
                $authHrs = $clientCompliance['authorizedHours'];
                $delivHrs = $clientCompliance['deliveredHours'];
                $hoursMet = $authHrs === null ? true : ($delivHrs >= $authHrs);
                // A wellness call is only NEEDED for a non-exempt client when there
                // was no EVV clock-in this month, or the authorized hours weren't met.
                $wellnessNeeded = ! $evvExempt && ($evvClockIns === 0 || ! $hoursMet);

                // Wellness/compliance calls logged in the VIEWED month.
                $viewMonthKey = $clientCompliance['month'];
                $callDate = fn ($c) => optional(method_exists($c, 'communication') ? $c->communication() : $c)->sent_at
                    ?? optional(method_exists($c, 'communication') ? $c->communication() : $c)->created_at;
                $monthCalls = ($clientCommunications ?? collect())->filter(function ($c) use ($viewMonthKey, $callDate) {
                    $isW = method_exists($c, 'isWellnessCall') ? $c->isWellnessCall() : false;
                $cst = strtolower((string) optional(method_exists($c, 'communication') ? $c->communication() : $c)->status);
                // Only a COMPLETED check counts — a queued/failed AI call verifies nothing.
                return $isW && ! in_array($cst, ['queued', 'failed', 'draft'], true)
                    && optional($callDate($c))->format('Y-m') === $viewMonthKey;
                });
                $wellnessCall = $monthCalls->first();

// MICH (and live-in) are verified twice a month: one compliance call for each
// half that carries authorized service. DHS is one call for the whole month.
$halfMonthly = $evvExempt || $client->program_label === 'MICH';
$halfHas = fn ($from, $to) => count(array_filter($cxCoveredDays, fn ($d) => $d >= $from && $d <= $to)) > 0;
// Default date for logging a half's call: the half's last covered day (today
// in the current month); null when that half hasn't started yet.
$halfDate = function ($from, $to) use ($cxMonth, $cxCoveredDays) {
$days = array_values(array_filter($cxCoveredDays, fn ($d) => $d >= $from && $d <= $to));
if (! $days) { return null; }
$last = max($days);
if ($cxMonth->isSameMonth(now())) {
if ((int) now()->day < min($days)) { return null; }
$last = min($last, (int) now()->day);
}
return $cxMonth->copy()->day($last)->toDateString();
};

                $daysInMonth = $clientCompliance['daysInMonth'];
                $missedDays = $clientCompliance['missedDays'];
                $periods = [
                    ['label' => '1st – 15th', 'from' => 1, 'to' => 15],
                    ['label' => '16th – '.$daysInMonth.($daysInMonth === 31 ? 'st' : 'th'), 'from' => 16, 'to' => $daysInMonth],
                ];
                $callDayIn = fn ($from, $to) => $monthCalls->contains(fn ($c) => ($d = (int) optional($callDate($c))->day) >= $from && $d <= $to);
                $periodCall = fn ($from, $to) => $monthCalls->first(fn ($c) => ($d = (int) optional($callDate($c))->day) >= $from && $d <= $to);
                $missedIn = fn ($from, $to) => collect($missedDays)->filter(fn ($d) => $d >= $from && $d <= $to)->count();

                // Build the edit payload for a wellness check — feeds the log-communication
                // modal in edit mode ($dispatch('open-log-comm', payload)), including the
                // stored recording so opening a check shows it and everything.
                $wellnessEdit = function ($c) use ($callDate) {
                    if (! $c) { return null; }
                    $u = method_exists($c, 'communication') ? $c->communication() : $c;
                    if (! $u) { return null; }
                    $meta = $u->metadata ?? [];
                    $recId = $meta['recording_doc_id'] ?? null;
                    return [
                        'id' => $u->id,
                        'wellness' => true,
                        'channel' => $u->channel ?? 'call',
                        'direction' => $u->direction ?? 'outbound',
                        'occurred_on' => optional($callDate($c))->format('Y-m-d'),
                        'party' => $meta['party_name'] ?? (method_exists($c, 'partyName') ? $c->partyName() : ''),
                        'subject' => $u->subject ?? 'Monthly wellness check',
                        'body' => $u->body ?? '',
                        'missedDates' => array_values($meta['missed_dates'] ?? []),
                        'recordingUrl' => $recId ? route('documents.download', $recId) : '',
                        'recordingName' => $recId ? 'Call recording' : '',
                    ];
                };
            @endphp

            @if($halfMonthly)
{{-- Live-in and MICH: verified by a compliance call each half-month (twice a month). --}}
                <x-ui.panel>
                    <div class="flex items-center justify-between mb-1 gap-2 flex-wrap">
                        <h3 class="text-base font-bold text-[#0f172a]">Wellness Check — {{ $clientCompliance['monthNameOnly'] }}</h3>
                        <div class="flex items-center gap-1.5">
                            @if(! empty($clientCompliance['payrollReady']))
                                <x-ui.pill variant="green">✓ {{ $clientCompliance['payrollReadyLabel'] }}</x-ui.pill>
                            @endif
                            <x-ui.pill variant="blue">{{ $evvExempt ? 'Live-in · twice a month' : 'Twice a month' }}</x-ui.pill>
                        </div>
                    </div>
                    <div class="space-y-2.5" x-data="{ openP: null }">
                        @foreach($periods as $pi => $p)
                            @php $call = $periodCall($p['from'], $p['to']); $verified = (bool) $call; $miss = $missedIn($p['from'], $p['to']); $pHas = $halfHas($p['from'], $p['to']); $pDate = $halfDate($p['from'], $p['to']); @endphp
                            <div class="rounded-xl border {{ $verified ? 'border-[#d1fadf] bg-[#ecfdf3]' : 'border-[#e6eef9] bg-[#fafcff]' }} px-4 py-3">
                                <div class="flex items-center justify-between gap-2 {{ $verified ? 'cursor-pointer' : '' }}"
                                    @if($verified) @click="openP = openP === {{ $pi }} ? null : {{ $pi }}" @endif>
                                    <div class="text-sm font-bold text-[#0f172a]">{{ \Carbon\Carbon::parse($viewMonthKey.'-01')->format('F') }} · {{ $p['label'] }}</div>
                                    <div class="flex items-center gap-2">
                                        <x-ui.pill :variant="$verified ? 'green' : 'gray'">{{ $verified ? 'Verified — services completed' : ($pHas ? ($pDate ? 'Compliance call needed' : 'Not started yet') : 'No service — no call needed') }}</x-ui.pill>
                                        @if($verified)
                                            <svg class="w-4 h-4 text-[#067647] transition-transform" :class="openP === {{ $pi }} ? 'rotate-180' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"/></svg>
                                        @endif
                                    </div>
                                </div>
                                <div class="flex items-center gap-4 mt-2 text-xs flex-wrap">
                                    <span class="text-[#64748b]">Missed / hospital days: <span class="font-bold {{ $miss ? 'text-[#b54708]' : 'text-[#067647]' }}">{{ $miss }}</span>{{ $miss ? ' — deducted' : '' }}</span>
                                    @if($verified)
                                        <button type="button" @click="openP = openP === {{ $pi }} ? null : {{ $pi }}" class="text-[#E569B6] font-semibold hover:text-[#C94A9A]">View check summary</button>
                                    @elseif(! $cxBlock && $pDate)
<button type="button" x-on:click="$dispatch('open-log-comm', { wellness: true, occurred_on: @js($pDate) })" class="text-[#E569B6] font-semibold hover:text-[#C94A9A]">Log compliance call →</button>
                                    @endif
                                </div>
                                @if($verified)
                                    <div x-show="openP === {{ $pi }}" x-cloak class="mt-3 pt-3 border-t border-[#d1fadf] space-y-1.5">
                                        <div class="flex items-center justify-between">
                                            <div class="text-[11px] font-bold text-[#94a3b8] uppercase tracking-wide">Wellness check</div>
                                            <button type="button" x-on:click.stop="$dispatch('open-log-comm', {{ \Illuminate\Support\Js::from($wellnessEdit($call)) }})" class="text-xs font-semibold text-[#E569B6] hover:text-[#C94A9A]">Edit</button>
                                        </div>
                                        <div class="text-xs text-[#475569]"><span class="font-semibold text-[#0f172a]">{{ $call->whenLabel() ?: '—' }}</span> · {{ $call->partyName() ?: 'Staff' }}</div>
                                        @php $recId = optional(method_exists($call, 'communication') ? $call->communication() : $call)->metadata['recording_doc_id'] ?? null; @endphp
                                        @if($recId)
                                            <a href="{{ route('documents.download', $recId) }}" target="_blank" class="inline-flex items-center gap-1.5 text-xs font-semibold text-[#E569B6] hover:text-[#C94A9A]">
                                                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/></svg>
                                                Play / download recording
                                            </a>
                                        @endif
                                        <div class="rounded-lg bg-white border border-[#d1fadf] px-3 py-2 text-sm text-[#475569] leading-relaxed">{{ $call->summary() ?: 'No summary recorded for this call.' }}</div>
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </x-ui.panel>
            @else
                {{-- Non-exempt: same Wellness Check look as the live-in panel, but ONE
                     check for the whole month (vs MICH live-in's twice-a-month). --}}
                @php $miss = count($missedDays); @endphp
                <x-ui.panel>
                    <div class="flex items-center justify-between mb-1 gap-2 flex-wrap">
                        <h3 class="text-base font-bold text-[#0f172a]">Wellness Check — {{ $clientCompliance['monthNameOnly'] }}</h3>
                        <div class="flex items-center gap-1.5">
                            @if(! empty($clientCompliance['payrollReady']))
                                <x-ui.pill variant="green">✓ {{ $clientCompliance['payrollReadyLabel'] }}</x-ui.pill>
                            @endif
                            <x-ui.pill variant="blue">Monthly</x-ui.pill>
                        </div>
                    </div>
                    <div class="space-y-2.5" x-data="{ openP: false }">
                        <div class="rounded-xl border {{ $wellnessCall ? 'border-[#d1fadf] bg-[#ecfdf3]' : 'border-[#e6eef9] bg-[#fafcff]' }} px-4 py-3">
                            <div class="flex items-center justify-between gap-2 {{ $wellnessCall ? 'cursor-pointer' : '' }}"
                                @if($wellnessCall) @click="openP = !openP" @endif>
                                <div class="text-sm font-bold text-[#0f172a]">{{ \Carbon\Carbon::parse($viewMonthKey.'-01')->format('F') }} · full month</div>
                                <div class="flex items-center gap-2">
                                @if($wellnessCall && empty($clientCompliance['payrollReady']))
                                    <x-ui.pill variant="amber">Call logged — not cleared</x-ui.pill>
                                @elseif($wellnessCall)
                                    <x-ui.pill variant="green">Verified — services completed</x-ui.pill>
                                        <svg class="w-4 h-4 text-[#067647] transition-transform" :class="openP ? 'rotate-180' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"/></svg>
                                    @elseif($wellnessNeeded)
                                        <x-ui.pill variant="amber">Wellness check needed</x-ui.pill>
                                    @else
                                        <x-ui.pill variant="green">Met via EVV clock-ins</x-ui.pill>
                                    @endif
                                </div>
                            </div>
                            <div class="flex items-center gap-4 mt-2 text-xs flex-wrap">
                                <span class="text-[#64748b]">Missed / hospital days: <span class="font-bold {{ $miss ? 'text-[#b54708]' : 'text-[#067647]' }}">{{ $miss }}</span>{{ $miss ? ' — deducted' : '' }}</span>
                                @if($wellnessCall)
                                    <button type="button" @click="openP = !openP" class="text-[#E569B6] font-semibold hover:text-[#C94A9A]">View check summary</button>
                                @elseif($wellnessNeeded && ! $cxBlock)
                                    <button type="button" x-on:click="$dispatch('open-log-comm', { wellness: true, occurred_on: @js($cxDefaultDate) })" class="text-[#E569B6] font-semibold hover:text-[#C94A9A]">Log wellness check →</button>
                                    <form action="{{ route('clients.wellness-call', $client->id) }}" method="POST" class="inline">
                                        @csrf
                                        <button type="submit" class="text-[#64748b] font-semibold hover:text-[#475569]">Trigger wellness check (AI)</button>
                                    </form>
                                @endif
                            </div>
                            @if($wellnessCall)
                                <div x-show="openP" x-cloak class="mt-3 pt-3 border-t border-[#d1fadf] space-y-1.5">
                                    <div class="flex items-center justify-between">
                                        <div class="text-[11px] font-bold text-[#94a3b8] uppercase tracking-wide">Wellness check</div>
                                        <button type="button" x-on:click.stop="$dispatch('open-log-comm', {{ \Illuminate\Support\Js::from($wellnessEdit($wellnessCall)) }})" class="text-xs font-semibold text-[#E569B6] hover:text-[#C94A9A]">Edit</button>
                                    </div>
                                    <div class="text-xs text-[#475569]"><span class="font-semibold text-[#0f172a]">{{ $wellnessCall->whenLabel() ?: '—' }}</span> · {{ $wellnessCall->partyName() ?: 'Staff' }}</div>
                                    @php $recIdM = optional(method_exists($wellnessCall, 'communication') ? $wellnessCall->communication() : $wellnessCall)->metadata['recording_doc_id'] ?? null; @endphp
                                    @if($recIdM)
                                        <a href="{{ route('documents.download', $recIdM) }}" target="_blank" class="inline-flex items-center gap-1.5 text-xs font-semibold text-[#E569B6] hover:text-[#C94A9A]">
                                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/></svg>
                                            Play / download recording
                                        </a>
                                    @endif
                                    <div class="rounded-lg bg-white border border-[#d1fadf] px-3 py-2 text-sm text-[#475569] leading-relaxed">{{ $wellnessCall->summary() ?: 'No summary recorded for this check.' }}</div>
                                </div>
                            @endif
                        </div>
                    </div>
                </x-ui.panel>
            @endif
        </div>
    </div>
</div>

@push('scripts')
<script>
function dailyVisitLog(days) {
    return {
        // days: { "5": [visit, …], "12": [visit, …] } keyed by day-of-month
        days: days || {},
        selectedDay: null,
        addVisit: false,
        openDay(d) {
            this.selectedDay = (this.selectedDay === d) ? null : d;
        },
        get selectedVisits() {
            if (!this.selectedDay) return [];
            return this.days[this.selectedDay] || this.days[String(this.selectedDay)] || [];
        },
        get selectedLabel() {
            const v = this.selectedVisits[0];
            if (v && v.dateLabel) return v.dateLabel + ' — Visit log';
            return 'Day ' + this.selectedDay + ' — Visit log';
        },
    };
}
</script>
@endpush