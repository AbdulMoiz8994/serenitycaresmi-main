@props([
    'schedules',        // Collection<Schedule>
    'context' => 'client', // 'client' | 'caregiver'
    'client' => null,   // App\Models\Client|null  (used for EVV-exemption + authorization)
    'createUrl' => null, // string|null  ("New Event" button target)
    'personName' => null, // string|null (used in copy)
])

@php
    use App\Models\Schedule;

    $vr = app(\App\Services\VisitReportService::class);
    $rows = collect($schedules ?? []);

    $isCare = fn ($s) => $s->event_type === Schedule::EVENT_CARE_VISIT;
    $reportStatus = fn ($s) => $isCare($s) ? $vr->resolveReportStatus($s) : null;

    $statusMeta = [
        'complete'     => ['label' => 'Verified',     'variant' => 'green'],
        'in_progress'  => ['label' => 'In progress',  'variant' => 'blue'],
        'needs_review' => ['label' => 'Needs review', 'variant' => 'amber'],
        'missed'       => ['label' => 'Missed',        'variant' => 'red'],
        'scheduled'    => ['label' => 'Scheduled',     'variant' => 'gray'],
    ];

    $apptStatusMeta = function ($s) {
        return match (Schedule::normalizeStatus((string) $s->status)) {
            Schedule::STATUS_COMPLETED => ['label' => 'Completed', 'variant' => 'green'],
            Schedule::STATUS_CANCELLED => ['label' => 'Cancelled', 'variant' => 'gray'],
            Schedule::STATUS_MISSED, Schedule::STATUS_NO_SHOW => ['label' => 'Missed', 'variant' => 'red'],
            default => ['label' => 'Scheduled', 'variant' => 'blue'],
        };
    };

    $evvExempt = $client && $client->isEvvExempt();
    $auth = $client?->currentAuthorization();
    $weeklyAuth = $auth?->hours_per_week_value;

    $startOfToday = now()->startOfDay();
    $closedStatuses = ['complete', 'missed'];

    // --- Care visits ---------------------------------------------------------
    $careRows = $rows->filter($isCare);
    $careUpcoming = $careRows->filter(function ($s) use ($reportStatus, $startOfToday, $closedStatuses) {
        $when = $s->start_at ?? $s->date;
        if (in_array($reportStatus($s), $closedStatuses, true)) return false;
        if (in_array($s->status, [Schedule::STATUS_CANCELLED, 'cancelled', Schedule::STATUS_COMPLETED, Schedule::STATUS_MISSED, Schedule::STATUS_NO_SHOW], true)) return false;
        return $when && $when->gte($startOfToday);
    })->sortBy(fn ($s) => $s->start_at ?? $s->date);
    $careUpcomingIds = $careUpcoming->pluck('id')->all();
    $carePast = $careRows->reject(fn ($s) => in_array($s->id, $careUpcomingIds, true))->sortByDesc(fn ($s) => $s->start_at ?? $s->date);

    // --- Appointments --------------------------------------------------------
    $apptRows = $rows->reject($isCare);
    $apptUpcoming = $apptRows->filter(function ($s) use ($startOfToday) {
        $when = $s->start_at ?? $s->date;
        if (in_array(Schedule::normalizeStatus((string) $s->status), [Schedule::STATUS_CANCELLED, Schedule::STATUS_COMPLETED, Schedule::STATUS_MISSED, Schedule::STATUS_NO_SHOW], true)) return false;
        return $when && $when->gte($startOfToday);
    })->sortBy(fn ($s) => $s->start_at ?? $s->date);
    $apptUpcomingIds = $apptUpcoming->pluck('id')->all();
    $apptPast = $apptRows->reject(fn ($s) => in_array($s->id, $apptUpcomingIds, true))->sortByDesc(fn ($s) => $s->start_at ?? $s->date);

    // --- Signals we keep -----------------------------------------------------
    $needsReviewCount = $careRows->filter(fn ($s) => $reportStatus($s) === 'needs_review')->count();
    $weekStart = now()->startOfWeek();
    $weekEnd = now()->endOfWeek();
    $scheduledWeekHours = round($careRows->filter(function ($s) use ($weekStart, $weekEnd) {
        $when = $s->start_at ?? $s->date;
        return $when && $when->betweenIncluded($weekStart, $weekEnd);
    })->sum(fn ($s) => (float) $s->scheduled_hours), 2);
    $overAuth = $weeklyAuth !== null && $weeklyAuth > 0 && $scheduledWeekHours > $weeklyAuth + 0.01;

    // Overlap detection across all timed rows.
    $conflictIds = [];
    $timed = $rows->filter(fn ($s) => $s->start_at && $s->end_at && ! in_array($s->status, [Schedule::STATUS_CANCELLED, 'cancelled'], true))->values();
    foreach ($timed as $i => $a) {
        foreach ($timed as $j => $b) {
            if ($j <= $i) continue;
            if ($a->start_at->lt($b->end_at) && $a->end_at->gt($b->start_at)) { $conflictIds[$a->id] = true; $conflictIds[$b->id] = true; }
        }
    }

    $otherLabel = $context === 'client' ? 'Caregiver' : 'Client';
    $fmt = fn ($h) => $h !== null && $h > 0 ? rtrim(rtrim(number_format($h, 1), '0'), '.') : '0';

    $timeWindow = function ($s) {
        if ($s->start_at && $s->end_at) return $s->start_at->format('g:i A').' – '.$s->end_at->format('g:i A');
        if ($s->start_time && $s->end_time) return \Carbon\Carbon::parse($s->start_time)->format('g:i A').' – '.\Carbon\Carbon::parse($s->end_time)->format('g:i A');
        return null;
    };

    // Person shown next to an appointment's type ("Intake · John Doe").
    $apptPerson = function ($s) {
        if ($s->client) return trim($s->client->first_name.' '.$s->client->last_name);
        if ($s->employee) return trim($s->employee->first_name.' '.$s->employee->last_name);
        return null;
    };
@endphp

<div x-data="{ st: 'appointments' }" {{ $attributes }}>
    <div class="rounded-2xl border border-[#e6eef9] bg-white p-5">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h3 class="text-base font-bold text-[#0f172a]">Schedule / Visits</h3>
                <p class="text-sm text-[#64748b]">Care visits (EVV) and appointments{{ $personName ? ' for '.$personName : '' }}.</p>
            </div>
            @if($createUrl)
                <a href="{{ $createUrl }}" class="rounded-lg bg-[#E569B6] px-3 py-2 text-sm font-bold text-white">New Event</a>
            @endif
        </div>

        @if($evvExempt)
            <div class="mb-4 flex items-start gap-2 rounded-xl border border-[#e0e7ff] bg-[#eef2ff] px-4 py-3">
                <svg class="mt-0.5 h-4 w-4 flex-shrink-0 text-[#4338ca]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <p class="text-sm font-medium text-[#3730a3]">EVV exempt (live-in) — hours are verified by the monthly wellness call, not by clock-in/out.</p>
            </div>
        @endif

        {{-- Subtabs (Appointments first / default) --}}
        <div class="mb-4 flex items-center gap-1 rounded-xl border border-[#e6eef9] bg-[#f8fafc] p-1">
            <button type="button" @click="st = 'appointments'"
                :class="st === 'appointments' ? 'bg-white text-[#0f172a] shadow-[0_1px_2px_rgba(15,23,42,0.06)]' : 'text-[#64748b]'"
                class="flex flex-1 items-center justify-center gap-2 rounded-lg px-3 py-2 text-sm font-bold">
                <span class="inline-block h-2 w-2 rounded-full" style="background-color:#db2777"></span>
                Appointments
                <span class="rounded-full bg-[#fdf2f8] px-1.5 py-0.5 text-[10px] font-bold text-[#be185d]">{{ $apptRows->count() }}</span>
            </button>
            <button type="button" @click="st = 'care'"
                :class="st === 'care' ? 'bg-white text-[#0f172a] shadow-[0_1px_2px_rgba(15,23,42,0.06)]' : 'text-[#64748b]'"
                class="flex flex-1 items-center justify-center gap-2 rounded-lg px-3 py-2 text-sm font-bold">
                <span class="inline-block h-2 w-2 rounded-full" style="background-color:#E569B6"></span>
                Care visits
                <span class="rounded-full bg-[#f0fdfa] px-1.5 py-0.5 text-[10px] font-bold text-[#0f766e]">{{ $careRows->count() }}</span>
                @if($needsReviewCount)
                    <span class="rounded-full bg-[#fff8eb] px-1.5 py-0.5 text-[10px] font-bold text-[#b54708]">{{ $needsReviewCount }} need review</span>
                @endif
            </button>
        </div>

        {{-- ============================ CARE VISITS ============================ --}}
        <div x-show="st === 'care'" x-cloak>
            @if($overAuth)
                <div class="mb-4 flex items-start gap-2 rounded-xl border border-[#fdecc8] bg-[#fff8eb] px-4 py-3">
                    <svg class="mt-0.5 h-4 w-4 flex-shrink-0 text-[#b54708]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>
                    <p class="text-sm font-medium text-[#92400e]">Scheduled hours this week ({{ $fmt($scheduledWeekHours) }}h) exceed the authorized {{ $fmt($weeklyAuth) }}h/week. Review the schedule or the authorization before billing.</p>
                </div>
            @endif

            @if($careRows->isEmpty())
                <p class="py-6 text-sm text-[#94a3b8]">No care visits recorded yet.</p>
            @else
                @foreach ([['Upcoming', $careUpcoming], ['Past & completed', $carePast]] as [$sectionLabel, $sectionRows])
                    @continue($sectionRows->isEmpty())
                    <div class="mb-2 mt-3 flex items-center gap-2">
                        <h5 class="text-xs font-bold uppercase tracking-widest text-[#94a3b8]">{{ $sectionLabel }}</h5>
                        <span class="rounded-full bg-[#f1f5f9] px-2 py-0.5 text-[10px] font-bold text-[#64748b]">{{ $sectionRows->count() }}</span>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-left text-sm">
                            <thead>
                                <tr class="border-b border-[#e6eef9] text-xs uppercase tracking-widest text-[#94a3b8]">
                                    <th class="px-3 py-2">Date / Time</th>
                                    <th class="px-3 py-2">Visit</th>
                                    <th class="px-3 py-2">{{ $otherLabel }}</th>
                                    <th class="px-3 py-2">Sched / Worked</th>
                                    <th class="px-3 py-2">EVV</th>
                                    <th class="px-3 py-2"></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($sectionRows as $s)
                                    @php
                                        $rs = $reportStatus($s);
                                        $meta = $rs ? ($statusMeta[$rs] ?? ['label' => ucfirst($rs), 'variant' => 'gray']) : null;
                                        $loc = $vr->locationMatches($s);
                                        $billable = $vr->isBillable($s);
                                        $worked = $vr->effectiveHours($s);
                                        $when = $s->start_at ?? $s->date;
                                        $tw = $timeWindow($s);
                                        $hasConflict = isset($conflictIds[$s->id]);
                                    @endphp
                                    <tr class="cursor-pointer border-b border-[#f1f5f9] hover:bg-[#f8fafc]" onclick="window.location='{{ route('schedule.show', $s->id) }}'">
                                        <td class="px-3 py-3 align-top">
                                            <p class="font-semibold text-[#0f172a]">{{ $when?->format('M j, Y') ?? '—' }}</p>
                                            <p class="text-xs text-[#94a3b8]">{{ $tw ?? 'All day' }}</p>
                                        </td>
                                        <td class="px-3 py-3 align-top">
                                            <p class="font-semibold text-[#0f172a]">{{ $s->title ?? '—' }}</p>
                                            <p class="text-xs text-[#94a3b8]">{{ $s->event_type_label }}</p>
                                            @if($hasConflict)<span class="mt-1 inline-flex items-center gap-1 rounded-full border border-[#fdecc8] bg-[#fff8eb] px-2 py-0.5 text-[10px] font-bold text-[#b54708]">Overlaps another visit</span>@endif
                                        </td>
                                        <td class="px-3 py-3 align-top">
                                            @if($context === 'client')
                                                @if($s->employee)<a href="{{ $s->employee->position === 'Caregiver' ? route('caregivers.show', $s->employee->id) : route('employees.show', $s->employee->id) }}" onclick="event.stopPropagation()" class="font-semibold text-[#E569B6] hover:underline">{{ $s->employee->first_name }} {{ $s->employee->last_name }}</a>@else<span class="text-[#94a3b8]">Unassigned</span>@endif
                                            @else
                                                @if($s->client)<a href="{{ route('clients.show', $s->client->id) }}" onclick="event.stopPropagation()" class="font-semibold text-[#E569B6] hover:underline">{{ $s->client->first_name }} {{ $s->client->last_name }}</a>@else<span class="text-[#94a3b8]">—</span>@endif
                                            @endif
                                        </td>
                                        <td class="px-3 py-3 align-top text-[#475569]">
                                            <span class="font-semibold text-[#0f172a]">{{ $s->scheduled_hours > 0 ? $fmt($s->scheduled_hours).'h' : '—' }}</span>
                                            <span class="text-[#94a3b8]">/ {{ $worked !== null && $worked > 0 ? $fmt($worked).'h' : '—' }}</span>
                                        </td>
                                        <td class="px-3 py-3 align-top">
                                            @if($meta)
                                                <div class="flex flex-col gap-1">
                                                    <x-ui.pill :variant="$meta['variant']" size="xs">{{ $meta['label'] }}</x-ui.pill>
                                                    <div class="flex flex-wrap items-center gap-1">
                                                        @if($loc === true)<span class="inline-flex items-center gap-0.5 text-[10px] font-semibold text-[#067647]"><svg class="h-3 w-3" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>On-site</span>
                                                        @elseif($loc === false)<span class="inline-flex items-center gap-0.5 text-[10px] font-semibold text-[#d92d20]"><svg class="h-3 w-3" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>Off-site GPS</span>@endif
                                                        @if($billable)<span class="text-[10px] font-semibold text-[#067647]">· Billable</span>@endif
                                                    </div>
                                                </div>
                                            @endif
                                        </td>
                                        <td class="px-3 py-3 align-top text-right">
                                            <div class="flex flex-col items-end gap-1">
                                                <a href="{{ route('schedule.show', $s->id) }}" onclick="event.stopPropagation()" class="font-semibold text-[#E569B6] hover:text-[#C94A9A]">View</a>
                                                @if($rs === 'needs_review')<a href="{{ route('visit-reports.show', $s->id) }}" onclick="event.stopPropagation()" class="text-[11px] font-semibold text-[#b54708] hover:underline">Fix EVV &rsaquo;</a>@endif
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endforeach
            @endif
        </div>

        {{-- ============================ APPOINTMENTS ============================ --}}
        <div x-show="st === 'appointments'" x-cloak>
            @if($apptRows->isEmpty())
                <div class="flex flex-col items-center py-10 text-center">
                    <div class="mb-3 flex h-12 w-12 items-center justify-center rounded-full bg-[#fdf2f8]">
                        <svg class="h-6 w-6 text-[#db2777]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                    </div>
                    <p class="text-sm font-bold text-[#0f172a]">No appointments scheduled</p>
                    <p class="mt-1 text-sm text-[#94a3b8]">Use “New Event” and pick a type other than Care visit (intake, reassessment, wellness call, internal…).</p>
                </div>
            @else
                @foreach ([['Upcoming', $apptUpcoming], ['Past', $apptPast]] as [$sectionLabel, $sectionRows])
                    @continue($sectionRows->isEmpty())
                    <div class="mb-2 mt-3 flex items-center gap-2">
                        <h5 class="text-xs font-bold uppercase tracking-widest text-[#94a3b8]">{{ $sectionLabel }}</h5>
                        <span class="rounded-full bg-[#f1f5f9] px-2 py-0.5 text-[10px] font-bold text-[#64748b]">{{ $sectionRows->count() }}</span>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-left text-sm">
                            <thead>
                                <tr class="border-b border-[#e6eef9] text-xs uppercase tracking-widest text-[#94a3b8]">
                                    <th class="px-3 py-2">Date / Time</th>
                                    <th class="px-3 py-2">Appointment</th>
                                    <th class="px-3 py-2">{{ $otherLabel }}</th>
                                    <th class="px-3 py-2">Reminder</th>
                                    <th class="px-3 py-2">Status</th>
                                    <th class="px-3 py-2"></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($sectionRows as $s)
                                    @php
                                        $when = $s->start_at ?? $s->date;
                                        $tw = $timeWindow($s);
                                        $am = $apptStatusMeta($s);
                                        $hasConflict = isset($conflictIds[$s->id]);
                                        $person = $apptPerson($s);
                                        $showTitle = $s->title && ! str_contains(strtolower($s->title), strtolower($s->event_type_label));
                                    @endphp
                                    <tr class="cursor-pointer border-b border-[#f1f5f9] hover:bg-[#f8fafc]" onclick="window.location='{{ route('schedule.show', $s->id) }}'">
                                        <td class="px-3 py-3 align-top">
                                            <p class="font-semibold text-[#0f172a]">{{ $when?->format('M j, Y') ?? '—' }}</p>
                                            <p class="text-xs text-[#94a3b8]">{{ $tw ?? 'All day' }}</p>
                                        </td>
                                        <td class="px-3 py-3 align-top">
                                            <p class="text-sm font-semibold text-[#0f172a]">{{ $s->event_type_label }}@if($person)<span class="font-medium text-[#64748b]"> · {{ $person }}</span>@endif</p>
                                            @if($showTitle)<p class="mt-0.5 text-xs text-[#94a3b8]">{{ $s->title }}</p>@endif
                                            @if($hasConflict)<span class="mt-1 inline-flex items-center gap-1 rounded-full border border-[#fdecc8] bg-[#fff8eb] px-2 py-0.5 text-[10px] font-bold text-[#b54708]">Overlaps another event</span>@endif
                                        </td>
                                        <td class="px-3 py-3 align-top">
                                            @if($context === 'client')
                                                @if($s->employee)<a href="{{ $s->employee->position === 'Caregiver' ? route('caregivers.show', $s->employee->id) : route('employees.show', $s->employee->id) }}" onclick="event.stopPropagation()" class="font-semibold text-[#E569B6] hover:underline">{{ $s->employee->first_name }} {{ $s->employee->last_name }}</a>@else<span class="text-[#94a3b8]">—</span>@endif
                                            @else
                                                @if($s->client)<a href="{{ route('clients.show', $s->client->id) }}" onclick="event.stopPropagation()" class="font-semibold text-[#E569B6] hover:underline">{{ $s->client->first_name }} {{ $s->client->last_name }}</a>@else<span class="text-[#94a3b8]">—</span>@endif
                                            @endif
                                        </td>
                                        <td class="px-3 py-3 align-top">
                                            @if($s->reminder_enabled)
                                                <span class="inline-flex items-center gap-1 rounded-full border border-[#dbe6ff] bg-[#eff4ff] px-2 py-0.5 text-[10px] font-semibold text-[#E569B6]">SMS 1d before</span>
                                                @if($s->reminder_status)<p class="mt-0.5 text-[10px] text-[#94a3b8]">{{ $s->reminder_status === 'sent' ? 'Sent' : ($s->reminder_status === 'staged' ? 'Staged' : ucfirst(str_replace('_',' ',$s->reminder_status))) }}</p>@endif
                                            @else
                                                <span class="text-[10px] text-[#cbd5e1]">Off</span>
                                            @endif
                                        </td>
                                        <td class="px-3 py-3 align-top"><x-ui.pill :variant="$am['variant']" size="xs">{{ $am['label'] }}</x-ui.pill></td>
                                        <td class="px-3 py-3 align-top text-right"><a href="{{ route('schedule.show', $s->id) }}" onclick="event.stopPropagation()" class="font-semibold text-[#E569B6] hover:text-[#C94A9A]">View</a></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endforeach
            @endif
        </div>
    </div>
</div>
