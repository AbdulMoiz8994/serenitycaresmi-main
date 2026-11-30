@php
    $c = $caregiver;
    $cc = collect($caregiverCompliance ?? []);
    $firstClientId = optional($cc->first())['client']?->id;

    // Caregiver's own attestation (kept from before).
    $acks = $c->complianceAttestationList();
    $cgInitials = strtoupper(substr($c->first_name ?? '', 0, 1).substr($c->last_name ?? '', 0, 1)) ?: '—';
    $attestation = $c->compliance_attestation;
    $attSigned   = $c->hasSignedComplianceAttestation();
    $attInitials = $attSigned ? ($attestation['initials'] ?? $cgInitials) : null;
    $attDate     = ($attSigned && ! empty($attestation['signed_at'])) ? \Carbon\Carbon::parse($attestation['signed_at'])->format('M j, Y') : null;
    $attBy       = $attSigned ? ($attestation['signed_by'] ?? null) : null;

    // Month selector options (rolling 13 months), reused across all clients.
    $viewMonth = optional($cc->first())['data']['month'] ?? now()->format('Y-m');
    $monthOptions = [];
    $cursor = \Carbon\Carbon::now()->startOfMonth();
    for ($i = 0; $i < 13; $i++) { $monthOptions[] = ['key' => $cursor->format('Y-m'), 'label' => $cursor->format('F Y')]; $cursor->subMonth(); }

    $pillTone = [
        'green' => 'bg-[#ecfdf3] text-[#067647] border-[#d1fadf]',
        'amber' => 'bg-[#fff8eb] text-[#b54708] border-[#fdecc8]',
        'red'   => 'bg-[#fef3f2] text-[#b42318] border-[#fecdca]',
        'gray'  => 'bg-[#f1f5f9] text-[#475569] border-[#e2e8f0]',
        'blue'  => 'bg-[#eff4ff] text-[#E569B6] border-[#dbe6ff]',
    ];
@endphp

<div class="space-y-4" @if($firstClientId) x-data="{ selClient: '{{ $firstClientId }}' }" @endif>
@include('pages.caregivers.tabs._evv')

    

    @if($cc->isEmpty())
        <div class="rounded-2xl border border-dashed border-[#e2e8f0] bg-[#fafcff] px-4 py-8 text-center">
            <p class="text-[13px] font-bold text-[#0f172a]">No clients assigned</p>
            <p class="text-[12px] text-[#94a3b8] mt-1">Assign this caregiver to a client (Client Assignments tab) and their monthly compliance log will appear here.</p>
        </div>
    @else
        {{-- Client picker + month selector --}}
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap gap-2">
                @foreach($cc as $row)
                    @php $rc = $row['client']; @endphp
                    <button type="button" @click="selClient = '{{ $rc->id }}'"
                        :class="selClient === '{{ $rc->id }}' ? 'bg-[#E569B6] text-white border-[#E569B6]' : 'bg-white text-[#475569] border-[#e2e8f0]'"
                        class="rounded-lg border px-3 py-1.5 text-[12px] font-bold transition">{{ $rc->first_name }} {{ $rc->last_name }}</button>
                @endforeach
            </div>
            <div class="flex items-center gap-2">
                <span class="text-[12px] font-bold text-[#0f172a]">Month</span>
                <div class="relative">
                    <select onchange="if (this.value) window.location.href = this.value"
                        class="appearance-none pl-3 pr-8 py-1.5 rounded-lg border border-[#e2e8f0] bg-white text-[12px] font-semibold text-[#0f172a] outline-none focus:border-[#E569B6] cursor-pointer">
                        @foreach($monthOptions as $opt)
                            <option value="{{ route('caregivers.show', ['id' => $c->id, 'tab' => 'compliance', 'complianceMonth' => $opt['key']]) }}"
                                @if($opt['key'] === $viewMonth) selected @endif>{{ $opt['label'] }}@if($opt['key'] === now()->format('Y-m')) (current)@endif</option>
                        @endforeach
                    </select>
                    <svg class="w-4 h-4 text-[#94a3b8] absolute right-2.5 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
                </div>
            </div>
        </div>

        @foreach($cc as $row)
            @php $client = $row['client']; $cd = $row['data']; @endphp
            <div x-show="selClient === '{{ $client->id }}'" x-cloak class="space-y-4">

                {{-- Compliance summary --}}
                <div class="bg-white rounded-2xl border vcg-minis vcg-cminis">
<div class="rounded-xl border border-[#e2e8f0] bg-white px-4 py-3">
<p class="text-[10px] font-bold uppercase tracking-widest text-[#94a3b8]">Status</p>
                        <span class="mt-1.5 inline-flex px-2 py-0.5 rounded-full border text-[11px] font-bold {{ $pillTone[$cd['statusTone'] ?? 'gray'] ?? $pillTone['gray'] }}">{{ $cd['status'] }}</span>
                    </div>
                    <div class="rounded-xl border {{ ($cd['payrollReady'] ?? false) ? 'border-[#d1fadf] bg-[#ecfdf3]' : 'border-[#e2e8f0] bg-white' }} px-4 py-3">
                        <p class="text-[10px] font-bold uppercase tracking-widest text-[#94a3b8]">Payroll</p>
                        <p class="mt-1 text-[13px] font-bold {{ ($cd['payrollReady'] ?? false) ? 'text-[#067647]' : 'text-[#b54708]' }}">{{ ($cd['payrollReady'] ?? false) ? 'Cleared' : 'Not cleared' }}</p>
                    </div>
                    <div class="rounded-xl border border-[#e2e8f0] bg-white px-4 py-3">
                        <p class="text-[10px] font-bold uppercase tracking-widest text-[#94a3b8]">Hours delivered</p>
                        <p class="mt-1 text-[15px] font-black text-[#0f172a]">{{ $cd['deliveredHours'] ?? 0 }}<span class="text-[12px] font-bold text-[#94a3b8]"> / {{ $cd['authorizedHours'] ?? '—' }} auth</span></p>
                    </div>
                    <div class="rounded-xl border border-[#e2e8f0] bg-white px-4 py-3">
                        <p class="text-[10px] font-bold uppercase tracking-widest text-[#94a3b8]">EVV clock-ins</p>
                        <p class="mt-1 text-[15px] font-black text-[#0f172a]">{{ $cd['evvClockInCount'] ?? 0 }}</p>
                    </div>
                </div>

                @if($cd['isExempt'] ?? false)
                    <div class="rounded-xl border px-4 py-3 text-[12px] font-medium vcg-info">EVV exempt (live-in) — hours are verified by the monthly wellness call, not clock-in/out.</div>
                @endif

                {{-- Daily visit log calendar + day drawer --}}
                <div x-data="dailyVisitLog(@js($cd['dayVisits']))" class="grid grid-cols-1 lg:grid-cols-2 gap-4 items-start">
                    <div class="rounded-2xl border border-[#e2e8f0] bg-white p-5">
                        <h3 class="text-base font-bold text-[#0f172a] mb-4">{{ $cd['monthLabel'] }} — Daily Visit Log</h3>
                        @php
                            $servedDays = $cd['servedDays'] ?? []; $missedDays = $cd['missedDays'] ?? []; $manualDays = $cd['manualDays'] ?? [];
                        @endphp
                        <div class="grid grid-cols-7 gap-1.5 text-center">
                            @foreach(['S','M','T','W','T','F','S'] as $d)<div class="text-xs font-bold text-[#94a3b8] py-1">{{ $d }}</div>@endforeach
                            @for($i = 0; $i < ($cd['startDow'] ?? 0); $i++)<div></div>@endfor
                            @for($day = 1; $day <= ($cd['daysInMonth'] ?? 0); $day++)
                                @php
                                    $served = in_array($day, $servedDays); $manual = in_array($day, $manualDays); $missed = in_array($day, $missedDays);
                                    $hasVisit = $served || $manual || $missed;
                                    if ($served) { $cellClr = 'border-[#d1fadf] bg-[#ecfdf3] text-[#067647]'; $dotClr = 'bg-[#E569B6]'; }
                                    elseif ($manual) { $cellClr = 'border-[#dbe6ff] bg-[#f3f8ff] text-[#E569B6]'; $dotClr = 'bg-[#E569B6]'; }
                                    elseif ($missed) { $cellClr = 'border-[#fdecc8] bg-[#fffaf0] text-[#b54708]'; $dotClr = 'bg-[#f79009]'; }
                                    else { $cellClr = 'border-[#eef2f9] bg-[#fafcff] text-[#94a3b8]'; $dotClr = ''; }
                                @endphp
                                <button type="button" @if($hasVisit) @click="openDay({{ $day }})" @else disabled @endif
                                    class="relative aspect-square rounded-lg border flex items-center justify-center text-sm font-semibold transition {{ $cellClr }} {{ $hasVisit ? 'cursor-pointer hover:ring-2 hover:ring-[#E569B6]/40' : 'cursor-default' }} {{ $day === ($cd['todayDay'] ?? null) ? 'outline outline-1 outline-[#E569B6]/40' : '' }}"
                                    :class="selectedDay === {{ $day }} ? 'ring-2 ring-[#E569B6]' : ''">
                                    {{ $day }}
                                    @if($hasVisit)<span class="absolute bottom-1 left-1/2 -translate-x-1/2 w-1.5 h-1.5 rounded-full {{ $dotClr }}"></span>@endif
                                </button>
                            @endfor
                        </div>
                        <div class="flex items-center gap-4 mt-4 text-xs font-medium text-[#64748b] flex-wrap">
                            <span class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full bg-[#E569B6]"></span> Visit logged (EVV)</span>
                            <span class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full bg-[#E569B6]"></span> Manually added</span>
                            <span class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full bg-[#f79009]"></span> Missed / cancelled</span>
                            <span class="text-[#94a3b8]">Click a highlighted day for clock-in / out</span>
                        </div>
                        @if(($cd['servedCount'] ?? 0) === 0)
                            <p class="text-xs text-[#94a3b8] mt-3 pt-3 border-t border-[#eef2f9]">No visits recorded this month yet — days fill in automatically from the schedule (EVV clock-in / completed visits).</p>
                        @endif
                    </div>

                    {{-- Day drawer --}}
                    <div x-show="selectedDay" x-cloak class="rounded-2xl border border-[#e2e8f0] bg-white p-5">
                        <div class="flex items-center justify-between mb-3">
                            <h3 class="text-base font-bold text-[#0f172a]" x-text="selectedLabel"></h3>
                            <button type="button" @click="selectedDay = null" class="text-[#94a3b8] hover:text-[#475569]" title="Close"><svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg></button>
                        </div>
                        <div class="space-y-3">
                            <template x-for="v in selectedVisits" :key="v.id">
                                <div class="rounded-xl border border-[#e6eef9] bg-[#fafcff] px-4 py-3.5">
                                    <div class="flex items-center justify-between gap-2">
                                        <div class="text-sm font-bold text-[#0f172a]" x-text="v.caregiver || v.title"></div>
                                        <span class="inline-flex items-center gap-1 text-[11px] font-bold rounded-full border px-2 py-0.5"
                                            :class="{ 'bg-[#ecfdf3] text-[#067647] border-[#d1fadf]': v.state === 'served', 'bg-[#fff8eb] text-[#b54708] border-[#fdecc8]': v.state === 'missed', 'bg-[#eff4ff] text-[#E569B6] border-[#dbe6ff]': v.state === 'manual', 'bg-[#eff4ff] text-[#E569B6] border-[#dbe6ff]': v.state === 'scheduled' }" x-text="v.status"></span>
                                    </div>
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
                                        <span class="inline-flex items-center gap-1.5 font-semibold text-[#475569]"><span x-text="v.hours ? v.hours + ' hrs' : 'Hours not clocked'"></span></span>
                                        <span class="inline-flex items-center gap-1 font-semibold" :class="v.evvVerified ? 'text-[#067647]' : 'text-[#b54708]'">
                                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" x-show="v.evvVerified"><polyline points="20 6 9 17 4 12"/></svg>
                                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" x-show="!v.evvVerified"><circle cx="12" cy="12" r="9"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                                            <span x-text="v.evvVerified ? 'EVV verified' : 'No EVV clock-in'"></span>
                                        </span>
                                        <span class="inline-flex items-center gap-1 text-[#64748b]" x-show="v.hasGps">
                                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 12-9 12s-9-5-9-12a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>GPS captured
                                        </span>
                                    </div>
                                    <div class="mt-3" x-show="v.tasksTotal > 0">
                                        <div class="text-[11px] font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">Tasks logged <span x-text="'(' + v.tasksDone + '/' + v.tasksTotal + ')'"></span></div>
                                        <div class="space-y-1">
                                            <template x-for="(t, ti) in v.tasks" :key="ti">
                                                <div class="flex items-center gap-2 text-sm">
                                                    <svg class="w-3.5 h-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" :class="t.done ? 'text-[#E569B6]' : 'text-[#cbd5e1]'" x-show="t.done"><polyline points="20 6 9 17 4 12"/></svg>
                                                    <span class="w-3.5 h-3.5 shrink-0 rounded-full border border-[#cbd5e1]" x-show="!t.done"></span>
                                                    <span :class="t.done ? 'text-[#334155]' : 'text-[#94a3b8]'" x-text="t.label"></span>
                                                </div>
                                            </template>
                                        </div>
                                    </div>
                                    <div class="mt-3" x-show="v.notes">
                                        <div class="text-[11px] font-bold text-[#94a3b8] uppercase tracking-wide mb-1">Notes</div>
                                        <div class="rounded-lg bg-white border border-[#eef2f9] px-3 py-2 text-sm text-[#475569] leading-relaxed" x-text="v.notes"></div>
                                    </div>
                                </div>
                            </template>
                            <div x-show="selectedVisits.length === 0" class="text-sm text-[#94a3b8] py-4 text-center">No visit detail recorded for this day.</div>
                        </div>
                    </div>
                </div>

                {{-- Wellness / compliance call log — the monthly verification step.
                     Reads the SAME Communication log this client's own Compliance tab
                     reads (passed in from the controller), so logging or editing a
                     check here keeps both charts in sync. --}}
                @php
                    $cgComm      = collect($row['communications'] ?? []);
                    $evvExempt   = $cd['isExempt'] ?? false;
                    $evvClockIns = $cd['evvClockInCount'] ?? 0;
                    $authHrs     = $cd['authorizedHours'];
                    $delivHrs    = $cd['deliveredHours'];
                    $hoursMet    = $authHrs === null ? true : ($delivHrs >= $authHrs);
                    $wellnessNeeded = ! $evvExempt && ($evvClockIns === 0 || ! $hoursMet);

                    $viewMonthKey = $cd['month'];
                    $callDate = fn ($x) => optional(method_exists($x, 'communication') ? $x->communication() : $x)->sent_at
                        ?? optional(method_exists($x, 'communication') ? $x->communication() : $x)->created_at;
                    $monthCalls = $cgComm->filter(function ($x) use ($viewMonthKey, $callDate) {
                        $isW = method_exists($x, 'isWellnessCall') ? $x->isWellnessCall() : false;
                        return $isW && optional($callDate($x))->format('Y-m') === $viewMonthKey;
                    });
                    $wellnessCall = $monthCalls->first();

                    $daysInMonth = $cd['daysInMonth'];
                    $missedDays  = $cd['missedDays'] ?? [];
                    $periods = [
                        ['label' => '1st – 15th', 'from' => 1, 'to' => 15],
                        ['label' => '16th – '.$daysInMonth.'th', 'from' => 16, 'to' => $daysInMonth],
                    ];
                    $periodCall = fn ($from, $to) => $monthCalls->first(fn ($x) => ($d = (int) optional($callDate($x))->day) >= $from && $d <= $to);
                    $missedIn   = fn ($from, $to) => collect($missedDays)->filter(fn ($d) => $d >= $from && $d <= $to)->count();

                    $wellnessEdit = function ($x) use ($callDate, $client) {
                        if (! $x) { return null; }
                        $u = method_exists($x, 'communication') ? $x->communication() : $x;
                        if (! $u) { return null; }
                        $meta = $u->metadata ?? [];
                        $recId = $meta['recording_doc_id'] ?? null;
                        return [
                            'id' => $u->id,
                            'clientId' => $client->id,
                            'wellness' => true,
                            'channel' => $u->channel ?? 'call',
                            'direction' => $u->direction ?? 'outbound',
                            'occurred_on' => optional($callDate($x))->format('Y-m-d'),
                            'party' => $meta['party_name'] ?? (method_exists($x, 'partyName') ? $x->partyName() : ''),
                            'subject' => $u->subject ?? 'Monthly wellness check',
                            'body' => $u->body ?? '',
                            'missedDates' => array_values($meta['missed_dates'] ?? []),
                            'recordingUrl' => $recId ? route('documents.download', $recId) : '',
                            'recordingName' => $recId ? 'Call recording' : '',
                        ];
                    };
                @endphp

                @if($evvExempt)
                    {{-- Live-in EVV-exempt: verified by a wellness check each half-month. --}}
                    <div class="rounded-2xl border border-[#e2e8f0] bg-white p-5">
                        <div class="flex items-center justify-between mb-3 gap-2 flex-wrap">
                            <h3 class="text-base font-bold text-[#0f172a]">Wellness Call Log — {{ $cd['monthNameOnly'] }}</h3>
                            <div class="flex items-center gap-1.5">
                                @if(! empty($cd['payrollReady']))
                                    <x-ui.pill variant="green">Cleared for payroll</x-ui.pill>
                                @endif
                                <x-ui.pill variant="blue">Live-in · twice a month</x-ui.pill>
                            </div>
                        </div>
                        <div class="space-y-2.5" x-data="{ openP: null }">
                            @foreach($periods as $pi => $p)
                                @php $call = $periodCall($p['from'], $p['to']); $verified = (bool) $call; $miss = $missedIn($p['from'], $p['to']); @endphp
                                <div class="rounded-xl border {{ $verified ? 'border-[#d1fadf] bg-[#ecfdf3]' : 'border-[#e6eef9] bg-[#fafcff]' }} px-4 py-3">
                                    <div class="flex items-center justify-between gap-2 {{ $verified ? 'cursor-pointer' : '' }}"
                                        @if($verified) @click="openP = openP === {{ $pi }} ? null : {{ $pi }}" @endif>
                                        <div class="text-sm font-bold text-[#0f172a]">{{ \Carbon\Carbon::parse($viewMonthKey.'-01')->format('F') }} · {{ $p['label'] }}</div>
                                        <div class="flex items-center gap-2">
                                            <x-ui.pill :variant="$verified ? 'green' : 'gray'">{{ $verified ? 'Verified — services completed' : 'Pending wellness check' }}</x-ui.pill>
                                            @if($verified)
                                                <svg class="w-4 h-4 text-[#067647] transition-transform" :class="openP === {{ $pi }} ? 'rotate-180' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"/></svg>
                                            @endif
                                        </div>
                                    </div>
                                    <div class="flex items-center gap-4 mt-2 text-xs flex-wrap">
                                        <span class="text-[#64748b]">Missed / hospital days: <span class="font-bold {{ $miss ? 'text-[#b54708]' : 'text-[#067647]' }}">{{ $miss }}</span>{{ $miss ? ' — deducted' : '' }}</span>
                                        @if($verified)
                                            <button type="button" @click="openP = openP === {{ $pi }} ? null : {{ $pi }}" class="text-[#E569B6] font-semibold hover:text-[#C94A9A]">View check summary</button>
                                        @else
                                            <button type="button" x-on:click="$dispatch('open-log-comm', { wellness: true, clientId: {{ $client->id }} })" class="text-[#E569B6] font-semibold hover:text-[#C94A9A]">Log wellness check →</button>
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
                                            <div class="rounded-lg bg-white border border-[#d1fadf] px-3 py-2 text-sm text-[#475569] leading-relaxed">{{ $call->summary() ?: 'No summary recorded for this check.' }}</div>
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                @else
                    {{-- Non-exempt: one wellness check for the whole month. --}}
                    @php $miss = count($missedDays); @endphp
                    <div class="rounded-2xl border border-[#e2e8f0] bg-white p-5">
                        <div class="flex items-center justify-between mb-3 gap-2 flex-wrap">
                            <h3 class="text-base font-bold text-[#0f172a]">Wellness Call Log — {{ $cd['monthNameOnly'] }}</h3>
                            <div class="flex items-center gap-1.5">
                                @if(! empty($cd['payrollReady']))
                                    <x-ui.pill variant="green">Cleared for payroll</x-ui.pill>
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
                                        @if($wellnessCall)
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
                                    @elseif($wellnessNeeded)
                                        <button type="button" x-on:click="$dispatch('open-log-comm', { wellness: true, clientId: {{ $client->id }} })" class="text-[#E569B6] font-semibold hover:text-[#C94A9A]">Log wellness check →</button>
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
                    </div>
                @endif
            </div>
        @endforeach
    @endif

    {{-- Caregiver's own attestation (kept) --}}
    <div class="bg-white rounded-2xl border border-[#e2e8f0] p-6" x-data="{ signForm: {{ $attSigned ? 'false' : 'true' }}, showAck: false }">
        <div class="flex items-center justify-between mb-1">
            <h3 class="text-base font-bold text-[#0f172a]">Caregiver Attestation</h3>
            @if($attSigned)
                <span class="px-2.5 py-1 rounded-full text-[10px] font-bold bg-green-100 text-green-700">Signed · {{ $attInitials }} · {{ $attDate }}</span>
            @else
                <span class="px-2.5 py-1 rounded-full text-[10px] font-bold bg-amber-100 text-amber-700">Awaiting signature</span>
            @endif
        </div>
        <p class="text-[11px] text-[#94a3b8] mb-4">
            @if($attSigned && $attBy) Recorded by {{ $attBy }} on {{ $attDate }}. @else Not yet signed. Record the caregiver's initials below once they have reviewed and agreed. @endif
        </p>
        <div class="vcg-kv" style="border-bottom:0"><span>{{ count($acks) }} statements</span><b><button type="button" class="vx-rq-lk" @click="showAck = !showAck" x-text="showAck ? 'Hide' : 'View'">View</button></b></div>
<div class="space-y-2.5" x-show="showAck" x-cloak>
            @foreach($acks as $i => $ack)
                @php $isEvvExempt = $i === (count($acks) - 1) && $c->evv_exempt; @endphp
                <div class="flex items-center gap-3 px-3 py-2.5 rounded-lg border border-[#f1f5f9]">
                    <span class="w-7 h-7 rounded-md flex items-center justify-center text-[10px] font-bold {{ $isEvvExempt ? 'bg-gray-100 text-gray-500' : ($attSigned ? 'bg-green-100 text-green-700' : 'border border-[#cbd5e1] text-[#cbd5e1]') }}">{{ $isEvvExempt ? 'N/A' : ($attSigned ? $attInitials : '') }}</span>
                    <span class="text-[12px] text-[#475569]">{{ $ack }}</span>
                </div>
            @endforeach
        </div>
        @if($attSigned)
            <button type="button" x-show="!signForm" @click="signForm = true" class="mt-4 text-[11px] font-bold text-[#E569B6] hover:text-[#C94A9A]">Re-sign / update attestation</button>
        @endif
        <div x-show="signForm" x-cloak class="mt-4 rounded-xl border border-[#dbe6ff] bg-[#f7faff] p-4">
            <form method="POST" action="{{ route('caregivers.attestation.record', $c->id) }}">
                @csrf
                <input type="hidden" name="method" value="office">
                <p class="text-[12px] text-[#475569] mb-3">Confirm the caregiver has reviewed and agreed to every statement above, then enter their initials to record a dated signature.</p>
                <div class="flex flex-wrap items-end gap-4">
                    <div>
                        <label class="block text-[10px] font-black text-[#94a3b8] uppercase tracking-wider mb-1.5">Initials</label>
                        <input type="text" name="initials" maxlength="4" required value="{{ $attInitials ?? '' }}" placeholder="{{ $cgInitials !== '—' ? $cgInitials : 'AS' }}"
                            class="w-24 px-3 py-2 rounded-lg border border-[#cbd5e1] bg-white text-[13px] font-bold uppercase tracking-widest text-[#1e293b] outline-none focus:border-[#E569B6]">
                    </div>
                    <label class="flex items-center gap-2 text-[12px] text-[#475569] font-medium max-w-sm">
                        <input type="checkbox" name="consent" value="1" required class="w-4 h-4 rounded border-[#cbd5e1] text-[#E569B6] shrink-0">
                        Caregiver reviewed and agreed to all statements above
                    </label>
                    <button type="submit" class="ml-auto px-4 py-2 bg-[#E569B6] text-white rounded-lg text-[12px] font-bold hover:bg-[#C94A9A]">Record signature</button>
                </div>
            </form>
        </div>
    </div>
</div>

@once
@push('scripts')
<script>
function dailyVisitLog(days) {
    return {
        days: days || {},
        selectedDay: null,
        openDay(d) { this.selectedDay = (this.selectedDay === d) ? null : d; },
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
@endonce