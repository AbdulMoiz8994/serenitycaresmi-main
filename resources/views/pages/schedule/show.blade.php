@extends('layouts.app')

@section('content')
    <x-common.page-breadcrumb pageTitle="Schedule Event" />

    @if (session('success'))
        <div class="mb-4 rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm font-medium text-green-700">
            {{ session('success') }}
        </div>
    @endif
    @if (session('error'))
        <div class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700">
            {{ session('error') }}
        </div>
    @endif

    @php
        use App\Models\Schedule;

        $vr = app(\App\Services\VisitReportService::class);
        $isCareVisit = $schedule->event_type === Schedule::EVENT_CARE_VISIT;
        $rs = $isCareVisit ? $vr->resolveReportStatus($schedule) : null;

        $statusMeta = [
            'complete'     => ['label' => 'Verified',     'variant' => 'green'],
            'in_progress'  => ['label' => 'In progress',  'variant' => 'blue'],
            'needs_review' => ['label' => 'Needs review', 'variant' => 'amber'],
            'missed'       => ['label' => 'Missed',        'variant' => 'red'],
            'scheduled'    => ['label' => 'Scheduled',     'variant' => 'gray'],
        ];
        $meta = $rs ? ($statusMeta[$rs] ?? ['label' => ucfirst($rs), 'variant' => 'gray']) : null;

        $loc = $isCareVisit ? $vr->locationMatches($schedule) : null;
        $rawLoc = $isCareVisit ? $vr->rawLocationMatches($schedule) : null;
        $locationOverridden = $isCareVisit && $vr->hasApprovedLocationOverride($schedule);
        $worked = $isCareVisit ? $vr->effectiveHours($schedule) : null;
        $billable = $isCareVisit && $vr->isBillable($schedule);
        $exempt = $schedule->client?->isEvvExempt();

        $tasks = $schedule->relationLoaded('visitTasks') ? $schedule->visitTasks : $schedule->visitTasks()->get();
        $normStatus = Schedule::normalizeStatus((string) $schedule->status);
        $fmtHours = fn ($h) => $h !== null && $h > 0 ? rtrim(rtrim(number_format($h, 2), '0'), '.').'h' : '—';
    @endphp

    <div class="rounded-xl border border-gray-100 bg-white p-6 shadow-[0_1px_3px_rgba(15,23,42,0.04)] border-gray-100 bg-white">
        <div class="mb-8 flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <h2 class="text-2xl font-bold text-gray-800 text-[#0F172A]">{{ $schedule->title }}</h2>
                <p class="mt-1 text-sm text-gray-500">{{ $schedule->event_type_label }} · {{ ($schedule->start_at ?? $schedule->date)?->format('M j, Y') }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                @if($meta)
                    <x-ui.pill :variant="$meta['variant']" size="sm">{{ $meta['label'] }}</x-ui.pill>
                @else
                    <span class="rounded-full bg-orange-100 px-3 py-1 text-xs font-black uppercase tracking-widest text-orange-700">{{ $schedule->status }}</span>
                @endif
                @can('update', $schedule)
                    <a href="{{ route('schedule.edit', $schedule->id) }}" class="rounded-full bg-[#E569B6] px-4 py-2 text-sm font-bold text-white hover:bg-[#A63A7F]">Edit</a>
                @endcan
                <a href="{{ route('schedule.index') }}" class="rounded-lg border border-gray-200 px-4 py-2 text-sm font-bold text-gray-600">Back</a>
            </div>
        </div>

        <div class="grid grid-cols-1 gap-6 md:grid-cols-2">
            <div class="rounded-2xl border border-gray-100 p-5 border-gray-100">
                <h3 class="mb-4 text-xs font-black uppercase tracking-widest text-gray-400">Schedule Details</h3>
                <dl class="space-y-3 text-sm">
                    <div><dt class="font-bold text-gray-500">Date</dt><dd class="text-gray-800 text-[#0F172A]">{{ ($schedule->start_at ?? $schedule->date)?->format('l, M j, Y') }}</dd></div>
                    <div><dt class="font-bold text-gray-500">Time</dt><dd class="text-gray-800 text-[#0F172A]">{{ optional($schedule->start_at)->format('g:i A') }} – {{ optional($schedule->end_at)->format('g:i A') }}</dd></div>
                    <div><dt class="font-bold text-gray-500">Timezone</dt><dd class="text-gray-800 text-[#0F172A]">{{ $schedule->timezone ?: config('app.timezone') }}</dd></div>
                    <div><dt class="font-bold text-gray-500">Location</dt><dd class="text-gray-800 text-[#0F172A]">{{ $schedule->address ?: '—' }}</dd></div>
                </dl>
            </div>

            <div class="rounded-2xl border border-gray-100 p-5 border-gray-100">
                <h3 class="mb-4 text-xs font-black uppercase tracking-widest text-gray-400">Assignments</h3>
                <dl class="space-y-3 text-sm">
                    <div><dt class="font-bold text-gray-500">Client</dt><dd class="text-gray-800 text-[#0F172A]">
                        @if ($schedule->client)
                            <a href="{{ route('clients.show', $schedule->client->id) }}" class="font-semibold text-[#C94A9A] hover:text-[#A63A7F] hover:underline">{{ $schedule->client->first_name }} {{ $schedule->client->last_name }}</a>
                        @else
                            —
                        @endif
                    </dd></div>
                    <div><dt class="font-bold text-gray-500">Caregiver</dt><dd class="text-gray-800 text-[#0F172A]">
                        @if ($schedule->employee)
                            @if ($schedule->employee->position === 'Caregiver')
                                <a href="{{ route('caregivers.show', $schedule->employee->id) }}" class="font-semibold text-[#C94A9A] hover:text-[#A63A7F] hover:underline">{{ $schedule->employee->first_name }} {{ $schedule->employee->last_name }}</a>
                            @else
                                <a href="{{ route('employees.show', $schedule->employee->id) }}" class="font-semibold text-[#C94A9A] hover:text-[#A63A7F] hover:underline">{{ $schedule->employee->first_name }} {{ $schedule->employee->last_name }}</a>
                            @endif
                        @else
                            —
                        @endif
                    </dd></div>
                    <div><dt class="font-bold text-gray-500">Created By</dt><dd class="text-gray-800 text-[#0F172A]">{{ $schedule->creator?->name ?? '—' }}</dd></div>
                </dl>
            </div>

            @if ($schedule->description)
                <div class="rounded-2xl border border-gray-100 p-5 md:col-span-2 border-gray-100">
                    <h3 class="mb-4 text-xs font-black uppercase tracking-widest text-gray-400">Description</h3>
                    <p class="whitespace-pre-wrap text-sm text-gray-700 dark:text-gray-300">{{ $schedule->description }}</p>
                </div>
            @endif

            {{-- SMS reminder status --}}
            @if ($schedule->reminder_enabled)
                @php
                    $recipientLabel = match ($schedule->reminder_recipient) {
                        Schedule::REMINDER_CAREGIVER => 'the caregiver',
                        Schedule::REMINDER_BOTH => 'the client and caregiver',
                        default => 'the client',
                    };
                @endphp
                <div class="rounded-2xl border border-gray-100 p-5 md:col-span-2 border-gray-100">
                    <h3 class="mb-3 text-xs font-black uppercase tracking-widest text-gray-400">Reminder</h3>
                    <div class="flex flex-wrap items-center gap-2">
                        <x-ui.pill variant="blue" size="sm">SMS 1 day before</x-ui.pill>
                        @switch($schedule->reminder_status)
                            @case('sent')
                                <x-ui.pill variant="green" size="sm">Texted {{ $recipientLabel }}{{ $schedule->reminder_sent_at ? ' · '.$schedule->reminder_sent_at->format('M j, g:i A') : '' }}</x-ui.pill>
                                @break
                            @case('partial')
                                <x-ui.pill variant="amber" size="sm">Partially sent</x-ui.pill>
                                @break
                            @case('failed')
                                <x-ui.pill variant="red" size="sm">Send failed</x-ui.pill>
                                @break
                            @case('skipped_no_phone')
                                <x-ui.pill variant="amber" size="sm">No phone on file</x-ui.pill>
                                @break
                            @default
                                <x-ui.pill variant="gray" size="sm">Staged — will text {{ $recipientLabel }} the day before</x-ui.pill>
                        @endswitch
                    </div>
                    @if (! in_array($schedule->reminder_status, ['sent', 'partial'], true))
                        <p class="mt-2 text-xs text-gray-400">Reminders send automatically the day before once RingCentral is connected in Integrations.</p>
                    @endif
                </div>
            @endif

            {{-- EVV & Visit Outcome ---------------------------------------------------- --}}
            @if ($isCareVisit)
                <div class="rounded-2xl border border-gray-100 p-5 md:col-span-2 border-gray-100">
                    <div class="mb-4 flex items-center justify-between">
                        <h3 class="text-xs font-black uppercase tracking-widest text-gray-400">EVV &amp; Visit Outcome</h3>
                        <a href="{{ route('visit-reports.show', $schedule->id) }}" class="text-sm font-semibold text-[#C94A9A] hover:text-[#A63A7F] hover:underline">Full visit report &rsaquo;</a>
                    </div>

                    @if ($exempt)
                        <div class="mb-4 flex items-start gap-2 rounded-xl border border-[#e0e7ff] bg-[#eef2ff] px-4 py-3">
                            <svg class="mt-0.5 h-4 w-4 flex-shrink-0 text-[#4338ca]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            <p class="text-sm font-medium text-[#3730a3]">EVV exempt (live-in) — hours are verified by the monthly wellness call, not by clock-in/out.</p>
                        </div>
                    @endif

                    <div class="grid grid-cols-2 gap-4 sm:grid-cols-4">
                        <div>
                            <p class="text-[11px] font-bold uppercase tracking-widest text-gray-400">Scheduled</p>
                            <p class="mt-1 text-lg font-bold text-gray-800 text-[#0F172A]">{{ $fmtHours($schedule->scheduled_hours) }}</p>
                        </div>
                        <div>
                            <p class="text-[11px] font-bold uppercase tracking-widest text-gray-400">Worked</p>
                            <p class="mt-1 text-lg font-bold text-gray-800 text-[#0F172A]">{{ $fmtHours($worked) }}</p>
                        </div>
                        <div>
                            <p class="text-[11px] font-bold uppercase tracking-widest text-gray-400">Clock in</p>
                            <p class="mt-1 text-lg font-bold text-gray-800 text-[#0F172A]">{{ $schedule->actual_clock_in?->format('g:i A') ?? '—' }}</p>
                        </div>
                        <div>
                            <p class="text-[11px] font-bold uppercase tracking-widest text-gray-400">Clock out</p>
                            <p class="mt-1 text-lg font-bold text-gray-800 text-[#0F172A]">{{ $schedule->actual_clock_out?->format('g:i A') ?? '—' }}</p>
                        </div>
                    </div>

                    <div class="mt-5 flex flex-wrap items-center gap-2">
                        @if ($meta)
                            <x-ui.pill :variant="$meta['variant']" size="sm">EVV: {{ $meta['label'] }}</x-ui.pill>
                        @endif
                        @if ($locationOverridden)
                            <x-ui.pill variant="green" size="sm">Location cleared (approved override)</x-ui.pill>
                        @elseif ($loc === true)
                            <x-ui.pill variant="green" size="sm">Location verified (on-site)</x-ui.pill>
                        @elseif ($loc === false)
                            <x-ui.pill variant="red" size="sm">Location mismatch (off-site GPS)</x-ui.pill>
                        @else
                            <x-ui.pill variant="gray" size="sm">Location not captured</x-ui.pill>
                        @endif
                        @if ($billable)
                            <x-ui.pill variant="green" size="sm">Billable</x-ui.pill>
                        @elseif ($rs === 'complete')
                            <x-ui.pill variant="amber" size="sm">Not yet billable</x-ui.pill>
                        @endif
                    </div>

                    {{-- Approve a genuine off-site clock-in (GPS preserved, mismatch cleared) --}}
                    @if ($isCareVisit && $rawLoc === false && ! $locationOverridden)
                        @can('approveLocation', $schedule)
                            <div class="mt-5 rounded-xl border border-[#fdecc8] bg-[#fff8eb] p-4">
                                <p class="text-sm font-bold text-[#92400e]">Location mismatch on this visit</p>
                                <p class="mt-1 text-xs text-[#b54708]">The clock GPS fell outside the client's geofence. If this was a legitimate visit (e.g. an appointment in the community, or a known GPS drift), you can clear the mismatch. The original GPS is never changed — the clearance is recorded with your name and reason for the audit trail.</p>
                                <form method="POST" action="{{ route('visit-reports.approve-location', $schedule->id) }}" class="mt-3 flex flex-col gap-2 sm:flex-row sm:items-end">
                                    @csrf
                                    <label class="flex-1">
                                        <span class="mb-1 block text-[11px] font-bold uppercase tracking-widest text-[#b54708]">Reason (required)</span>
                                        <input type="text" name="reason" required maxlength="500" placeholder="e.g. Approved community outing with client — GPS expected off-site"
                                            class="w-full rounded-lg border border-[#fdecc8] bg-white px-3 py-2 text-sm text-gray-800 focus:border-[#b54708] focus:outline-none" />
                                    </label>
                                    <button type="submit" style="background-color:#b54708;color:#fff" class="rounded-lg px-4 py-2 text-sm font-bold hover:opacity-90">Approve location</button>
                                </form>
                            </div>
                        @endcan
                    @elseif ($isCareVisit && $locationOverridden)
                        <div class="mt-5 rounded-xl border border-[#d1fadf] bg-[#ecfdf3] px-4 py-3">
                            <p class="text-sm font-medium text-[#067647]">Location mismatch was reviewed and cleared by office staff. Original GPS pins are preserved in the audit trail.</p>
                        </div>
                    @endif

                    @if ($schedule->clock_in_latitude || $schedule->clock_out_latitude)
                        <dl class="mt-5 grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                            @if ($schedule->clock_in_latitude)
                                <div><dt class="font-bold text-gray-500">Clock-in GPS</dt><dd class="text-gray-800 text-[#0F172A]">{{ number_format((float) $schedule->clock_in_latitude, 5) }}, {{ number_format((float) $schedule->clock_in_longitude, 5) }}</dd></div>
                            @endif
                            @if ($schedule->clock_out_latitude)
                                <div><dt class="font-bold text-gray-500">Clock-out GPS</dt><dd class="text-gray-800 text-[#0F172A]">{{ number_format((float) $schedule->clock_out_latitude, 5) }}, {{ number_format((float) $schedule->clock_out_longitude, 5) }}</dd></div>
                            @endif
                        </dl>
                    @endif

                    {{-- Location map: real street map (Leaflet + OSM, keyless) with a
                         schematic SVG fallback that stays put if tiles can't load. --}}
                    @php
                        $home = $vr->homeCoordinates($schedule);
                        $geo = $vr->geofenceMiles();
                        $pins = [];
                        if ($home) {
                            if ($schedule->clock_in_latitude !== null) {
                                $pins[] = ['label' => 'Clock in', 'lat' => (float) $schedule->clock_in_latitude, 'lng' => (float) $schedule->clock_in_longitude];
                            }
                            if ($schedule->clock_out_latitude !== null) {
                                $pins[] = ['label' => 'Clock out', 'lat' => (float) $schedule->clock_out_latitude, 'lng' => (float) $schedule->clock_out_longitude];
                            }
                        }
                        $mapPins = [];
                        if ($home && $pins) {
                            $cosLat = cos(deg2rad($home['lat']));
                            $maxDist = $geo;
                            foreach ($pins as $p) {
                                $dLatMi = ($p['lat'] - $home['lat']) * 69.0;
                                $dLngMi = ($p['lng'] - $home['lng']) * 69.0 * $cosLat;
                                $dist = sqrt($dLatMi ** 2 + $dLngMi ** 2);
                                $maxDist = max($maxDist, $dist);
                                $mapPins[] = ['label' => $p['label'], 'lat' => $p['lat'], 'lng' => $p['lng'], 'xMi' => $dLngMi, 'yMi' => $dLatMi, 'dist' => $dist, 'onsite' => $dist <= $geo];
                            }
                            $scale = 90 / max(0.15, $maxDist); // px per mile, keep everything inside r=90
                        }
                        $mapDomId = 'visit-map-'.$schedule->id;
                        $mapPayload = $home && $mapPins ? [
                            'home' => $home,
                            'geofenceMiles' => $geo,
                            'pins' => array_map(fn ($mp) => ['label' => $mp['label'], 'lat' => $mp['lat'], 'lng' => $mp['lng'], 'onsite' => $mp['onsite']], $mapPins),
                        ] : null;
                    @endphp
                    @if ($home && $mapPins)
                        <div class="mt-5">
                            <p class="mb-2 text-[11px] font-bold uppercase tracking-widest text-gray-400">Location vs. client home</p>
                            <div class="flex flex-col gap-4 sm:flex-row sm:items-start">
                                <div class="relative w-full max-w-sm flex-shrink-0 overflow-hidden rounded-xl border border-gray-100" style="height:224px">
                                    {{-- Real street map target --}}
                                    <div id="{{ $mapDomId }}" class="absolute inset-0 z-10 bg-[#f8fafc]" style="display:none;height:224px"></div>
                                    {{-- Schematic fallback (shown until the map is ready) --}}
                                    <svg id="{{ $mapDomId }}-fallback" viewBox="0 0 240 240" class="absolute inset-0 h-full w-full bg-[#f8fafc]" xmlns="http://www.w3.org/2000/svg">
                                        <circle cx="120" cy="120" r="{{ round($geo * $scale, 1) }}" fill="#E4F5EF" stroke="#2BA88F" stroke-width="1.5" stroke-dasharray="4 3"/>
                                        <line x1="120" y1="20" x2="120" y2="220" stroke="#DCEAE5" stroke-width="1"/>
                                        <line x1="20" y1="120" x2="220" y2="120" stroke="#DCEAE5" stroke-width="1"/>
                                        <rect x="114" y="114" width="12" height="12" rx="2" fill="#0f172a"/>
                                        <text x="120" y="108" text-anchor="middle" font-size="9" font-weight="700" fill="#0f172a">Home</text>
                                        @foreach ($mapPins as $mp)
                                            @php
                                                $sx = max(10, min(230, 120 + $mp['xMi'] * $scale));
                                                $sy = max(10, min(230, 120 - $mp['yMi'] * $scale));
                                                $color = $mp['onsite'] ? '#E569B6' : '#d92d20';
                                            @endphp
                                            <circle cx="{{ round($sx, 1) }}" cy="{{ round($sy, 1) }}" r="6" fill="{{ $color }}" stroke="#fff" stroke-width="2"/>
                                            <text x="{{ round($sx, 1) }}" y="{{ round($sy - 9, 1) }}" text-anchor="middle" font-size="8" font-weight="700" fill="{{ $color }}">{{ $mp['label'] }}</text>
                                        @endforeach
                                    </svg>
                                </div>
                                <div class="space-y-2 text-sm">
                                    <p class="flex items-center gap-2 text-gray-600"><span class="inline-block h-3 w-3 rounded-full border-2 border-dashed border-[#12b76a] bg-[#ecfdf3]"></span> Geofence — {{ rtrim(rtrim(number_format($geo, 2), '0'), '.') }} mi from the client's home</p>
                                    @foreach ($mapPins as $mp)
                                        <p class="flex items-center gap-2 text-gray-600">
                                            <span class="inline-block h-3 w-3 rounded-full" style="background-color: {{ $mp['onsite'] ? '#E569B6' : '#d92d20' }}"></span>
                                            {{ $mp['label'] }} — {{ $mp['onsite'] ? 'on-site' : 'off-site' }} ({{ number_format($mp['dist'], 2) }} mi away)
                                        </p>
                                    @endforeach
                                    <p class="text-xs text-gray-400">Live street map from OpenStreetMap. Original GPS pins shown; drag to pan, scroll to zoom.</p>
                                </div>
                            </div>
                        </div>

                        @push('scripts')
                            <script>
                                (function () {
                                    var data = @json($mapPayload);
                                    var domId = @json($mapDomId);
                                    if (!data || !data.home) return;

                                    function ensureLeaflet() {
                                        if (window.L) return Promise.resolve(window.L);
                                        return new Promise(function (resolve, reject) {
                                            if (!document.getElementById('leaflet-css')) {
                                                var link = document.createElement('link');
                                                link.id = 'leaflet-css';
                                                link.rel = 'stylesheet';
                                                link.href = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css';
                                                document.head.appendChild(link);
                                            }
                                            if (document.getElementById('leaflet-js')) {
                                                var wait = function () { window.L ? resolve(window.L) : setTimeout(wait, 40); };
                                                wait();
                                                return;
                                            }
                                            var s = document.createElement('script');
                                            s.id = 'leaflet-js';
                                            s.src = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js';
                                            s.onload = function () { resolve(window.L); };
                                            s.onerror = reject;
                                            document.head.appendChild(s);
                                        });
                                    }

                                    function init() {
                                        ensureLeaflet().then(function (L) {
                                            var el = document.getElementById(domId);
                                            if (!el || el.dataset.mapReady === '1') return;
                                            el.dataset.mapReady = '1';
                                            el.style.display = 'block';
                                            var fb = document.getElementById(domId + '-fallback');
                                            if (fb) fb.style.display = 'none';

                                            var map = L.map(el, { zoomControl: true, attributionControl: true });
                                            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                                                maxZoom: 19,
                                                attribution: '&copy; OpenStreetMap',
                                            }).addTo(map);

                                            var home = [Number(data.home.lat), Number(data.home.lng)];
                                            var bounds = [home];

                                            L.circle(home, {
                                                radius: Number(data.geofenceMiles) * 1609.34,
                                                color: '#2BA88F', weight: 1.5, dashArray: '5 4',
                                                fillColor: '#2BA88F', fillOpacity: 0.08,
                                            }).addTo(map);

                                            L.marker(home).addTo(map).bindPopup('<strong>Client home</strong>');

                                            (data.pins || []).forEach(function (p) {
                                                var lat = Number(p.lat), lng = Number(p.lng);
                                                var color = p.onsite ? '#E569B6' : '#d92d20';
                                                L.circleMarker([lat, lng], {
                                                    radius: 8, color: '#fff', weight: 2,
                                                    fillColor: color, fillOpacity: 0.95,
                                                }).addTo(map).bindPopup('<strong>' + p.label + '</strong><br>' + (p.onsite ? 'On-site' : 'Off-site') + '<br>' + lat.toFixed(5) + ', ' + lng.toFixed(5));
                                                bounds.push([lat, lng]);
                                            });

                                            if (bounds.length === 1) {
                                                map.setView(bounds[0], 15);
                                            } else {
                                                map.fitBounds(bounds, { padding: [30, 30], maxZoom: 16 });
                                            }
                                            setTimeout(function () { map.invalidateSize(); }, 60);
                                        }).catch(function (e) {
                                            console.warn('Visit street map failed; keeping schematic.', e);
                                        });
                                    }

                                    if (document.readyState === 'loading') {
                                        document.addEventListener('DOMContentLoaded', init);
                                    } else {
                                        init();
                                    }
                                })();
                            </script>
                        @endpush
                    @endif

                    @if ($tasks->isNotEmpty())
                        <div class="mt-5">
                            <p class="mb-2 text-[11px] font-bold uppercase tracking-widest text-gray-400">Care task checklist</p>
                            <ul class="space-y-1.5">
                                @foreach ($tasks as $task)
                                    <li class="flex items-center gap-2 text-sm">
                                        @if ($task->is_completed)
                                            <svg class="h-4 w-4 flex-shrink-0 text-[#067647]" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                            <span class="text-gray-700 dark:text-gray-300">{{ $task->label }}</span>
                                        @else
                                            <span class="h-4 w-4 flex-shrink-0 rounded-full border border-gray-300"></span>
                                            <span class="text-gray-400">{{ $task->label }}</span>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    @php($visitNote = data_get($schedule->visit_notes, 'note') ?: data_get($schedule->visit_notes, 'caregiver_note'))
                    @if ($visitNote)
                        <div class="mt-5">
                            <p class="mb-1 text-[11px] font-bold uppercase tracking-widest text-gray-400">Visit note</p>
                            <p class="whitespace-pre-wrap text-sm text-gray-700 dark:text-gray-300">{{ $visitNote }}</p>
                        </div>
                    @endif
                </div>
            @endif
        </div>

        {{-- Office EVV actions + lifecycle ------------------------------------------- --}}
        @can('update', $schedule)
            <div class="mt-8 flex flex-wrap items-center gap-3 border-t border-gray-100 pt-6 border-gray-100">
                @if ($isCareVisit && ! $exempt)
                    @if (in_array($normStatus, [Schedule::STATUS_SCHEDULED], true) && ! $schedule->actual_clock_in)
                        <form method="POST" action="{{ route('schedule.clock-in', $schedule->id) }}">
                            @csrf
                            <button type="submit" class="rounded-xl bg-green-600 px-5 py-3 text-sm font-bold text-white hover:bg-green-700">Clock In (office)</button>
                        </form>
                    @elseif ($schedule->actual_clock_in && ! $schedule->actual_clock_out)
                        <form method="POST" action="{{ route('schedule.clock-out', $schedule->id) }}">
                            @csrf
                            <button type="submit" style="background-color:#b42318;color:#fff" class="rounded-xl px-5 py-3 text-sm font-bold hover:opacity-90">Clock Out (office)</button>
                        </form>
                    @endif
                @endif

                @if ($isCareVisit && ! in_array($normStatus, [Schedule::STATUS_COMPLETED, Schedule::STATUS_MISSED, Schedule::STATUS_NO_SHOW, Schedule::STATUS_CANCELLED], true) && ! $schedule->actual_clock_in)
                    <form method="POST" action="{{ route('schedule.no-show', $schedule->id) }}" onsubmit="return confirm('Mark this visit as a no-show? A follow-up task will be created.')">
                        @csrf
                        <button type="submit" class="rounded-xl border border-red-200 px-5 py-3 text-sm font-bold text-red-700 hover:bg-red-50">Mark No-Show</button>
                    </form>
                @endif

                @if (! $schedule->isCancelled())
                    <form method="POST" action="{{ route('schedule.cancel', $schedule->id) }}" onsubmit="return confirm('Cancel this schedule event?')">
                        @csrf
                        <button type="submit" class="rounded-xl border border-orange-200 px-5 py-3 text-sm font-bold text-orange-700 hover:bg-orange-50">Cancel Event</button>
                    </form>
                @endif
                @can('delete', $schedule)
                    <form method="POST" action="{{ route('schedule.destroy', $schedule->id) }}" onsubmit="return confirm('Remove this schedule event?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="rounded-xl border border-red-200 px-5 py-3 text-sm font-bold text-red-700 hover:bg-red-50">Delete</button>
                    </form>
                @endcan
            </div>
        @endcan
    </div>
@endsection
