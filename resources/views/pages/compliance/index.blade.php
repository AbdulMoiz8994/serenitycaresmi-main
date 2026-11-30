@extends('layouts.app')

@section('content')
@php
    $ico = [
        'check' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>',
        'clock' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/></svg>',
        'file' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h4"/></svg>',
        'alert' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 4 2.8 19.5h18.4z"/><path d="M12 10v4.5M12 17.2v.3"/></svg>',
        'users' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.6-3.6 3.3-5.5 6.5-5.5s5.9 1.9 6.5 5.5"/><path d="M16 4.6a3.5 3.5 0 0 1 0 6.8M18 14.8c2 .7 3.2 2.4 3.5 5.2"/></svg>',
        'dollar' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v18M16.5 7.5c-.7-1.4-2.4-2.3-4.5-2.3-2.6 0-4.3 1.3-4.3 3.2 0 4.4 9 2.3 9 6.8 0 2-1.9 3.4-4.7 3.4-2.3 0-4.1-1-4.8-2.6"/></svg>',
        'cal' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3.5" y="5" width="17" height="15.5" rx="2.5"/><path d="M3.5 10h17M8 3v4M16 3v4"/></svg>',
        'search' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="6.5"/><path d="M20 20l-4.2-4.2"/></svg>',
        'plus' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>',
    ];
    $k = $monthlyKpis;
    $pctV = $k['total'] ? round($k['received'] / $k['total'] * 100, 1) : 0;
    $evvTone = $evv['rate'] === null ? 'mute' : ($evv['rate'] >= 85 ? 'good' : 'crit');
$etRate = ($evvTracker ?? null) ? ($evvTracker['quarter_rate'] ?? null) : $evv['rate'];
    $visitUrl = fn ($status) => route('visit-reports', array_filter(['report_status' => $status, 'date_preset' => 'custom', 'date_from' => $evv['from'], 'date_to' => $evv['to']]));
@endphp
<div class="vx-page vc"
     x-data="{
        section: (new URLSearchParams(location.search)).get('section') || 'ci',
        showUploadModal: false,
        showSearchModal: false,
        docName: '',
        subjectType: 'Client',
        subjectId: '',
        subjectQuery: '',
        showSubjectOptions: false,
        subjects: { Client: @js($clientSubjects ?? []), Employee: @js($caregiverSubjects ?? []) },
        get activeSubjects() { return this.subjects[this.subjectType] || []; },
        get filteredSubjects() {
            const q = this.subjectQuery.trim().toLowerCase();
            if (!q) return this.activeSubjects.slice(0, 25);
            return this.activeSubjects.filter(s =>
                (s.label || '').toLowerCase().includes(q) || (s.meta || '').toLowerCase().includes(q) || String(s.id).includes(q)
            ).slice(0, 25);
        },
        resetSubject() { this.subjectId = ''; this.subjectQuery = ''; this.showSubjectOptions = false; },
        selectSubject(s) { this.subjectId = String(s.id); this.subjectQuery = s.label + ' (#' + s.id + ')'; this.showSubjectOptions = false; },
        attachFor(ds) { this.subjectType = ds.type; this.subjectId = String(ds.id); this.subjectQuery = ds.name + ' (#' + ds.id + ')'; this.docName = ds.doc || ''; this.showSubjectOptions = false; this.showUploadModal = true; },
        onSubjectTypeChange() { this.resetSubject(); },
        go(s) { this.section = s; const u = new URL(location.href); u.searchParams.set('section', s); history.replaceState(null, '', u); }
     }">

    <div class="vx-lhead">
        <div>
            <h1 class="vx-h1">Compliance &amp; Documents</h1>
            <p class="vc-sub">Check-ins, EVV and paperwork. What has to be true before we bill and pay.</p>
        </div>
        <div class="vx-acts">
            <a href="{{ route('forms-library.index') }}" class="va-btn">{!! $ico['file'] !!} Blank forms</a>
            <button type="button" class="va-btn" @click="showSearchModal = true">{!! $ico['search'] !!} Search documents</button>
            <button type="button" class="va-btn va-btn-pri" @click="showUploadModal = true">{!! $ico['plus'] !!} Upload document</button>
        </div>
    </div>

    @php
    // Live-in exemption audit (Sep 2026)
    $liRows = app(\App\Services\Evv\LiveInExemptionService::class)->rows();
    $liNeeds = $liRows->where('group', 'action')->count();
// Monthly wellness / compliance calls (moved from the Communications tab, Sep 28 2026)
$wc = app(\App\Services\Inbox\WellnessCampaignService::class)->forPeriod(auth()->user()?->isSuperAdmin() ? null : auth()->user()?->organization_id, \Illuminate\Support\Carbon::createFromFormat('!Y-m', $periodValue));
@endphp
<div class="vc-tabs" role="tablist">
        <button type="button" :class="section === 'ci' && 'is-on'" @click="go('ci')">{!! $ico['check'] !!} Monthly check-ins <span class="vc-c {{ $k['pending'] ? 'is-r' : '' }}">{{ $k['pending'] }}</span></button>
        <button type="button" :class="section === 'evv' && 'is-on'" @click="go('evv')">{!! $ico['clock'] !!} EVV <span class="vc-c {{ $etRate !== null && $etRate < 85 ? 'is-r' : '' }}">{{ $etRate !== null ? $etRate.'%' : '—' }}</span></button>
        <button type="button" :class="section === 'docs' && 'is-on'" @click="go('docs')">{!! $ico['file'] !!} Documents <span class="vc-c {{ $needsAttention['pending_review'] ? 'is-a' : '' }}">{{ $needsAttention['pending_review'] }}</span></button>
<button type="button" :class="section === 'livein' && 'is-on'" @click="go('livein')">{!! $ico['users'] !!} Live-in exemptions <span class="vc-c {{ $liNeeds ? 'is-r' : '' }}">{{ $liNeeds }}</span></button>
<button type="button" :class="section === 'wellness' && 'is-on'" @click="go('wellness')">{!! $ico['users'] !!} Wellness calls <span class="vc-c {{ $wc['concerns'] ? 'is-r' : ($wc['pending'] ? 'is-a' : '') }}">{{ $wc['reached'] }}/{{ $wc['total'] }}</span></button>
    </div>

    {{-- ════════════════ MONTHLY CHECK-INS ════════════════ --}}
    <section x-show="section === 'ci'" x-data="checkinBoard(@js($tracker))">
        <div class="vc-cycle">
            <div class="vc-cycle-l">
                <div class="vc-cyc-top">
                    <span class="vc-eyebrow">{{ $cycleLabel }} cycle{{ $k['pending'] ? ' · still open' : ' · complete' }}</span>
                    <span class="vc-cyc-nav">
                        <a href="{{ route('compliance', ['period' => $prevPeriod]) }}" aria-label="Previous month">‹</a>
                        <select onchange="window.location='{{ route('compliance') }}?period='+this.value" aria-label="Choose cycle">
                            @foreach($periodOptions as $opt)
                                <option value="{{ $opt['value'] }}" @selected($opt['value'] === $periodValue)>{{ $opt['label'] }}</option>
                            @endforeach
                            @if(! collect($periodOptions)->pluck('value')->contains($periodValue))
                                <option value="{{ $periodValue }}" selected>{{ $cycleLabel }}</option>
                            @endif
                        </select>
                        @if($canGoNext)
                            <a href="{{ route('compliance', ['period' => $nextPeriod]) }}" aria-label="Next month">›</a>
                        @else
                            <span class="is-off">›</span>
                        @endif
                    </span>
                </div>
                <h2>{{ $k['received'] }} of {{ $k['total'] }} verified <small>{{ $k['received_pct'] }}%</small></h2>
                <p>{{ $k['prev_label'] }} closed at {{ $k['prev_received'] }} of {{ $k['prev_total'] }}.</p>
                <div class="vc-bar"><i style="width: {{ $pctV }}%; background: #fff"></i><i style="width: {{ 100 - $pctV }}%; background: #F2C86A"></i></div>
                <div class="vc-leg"><span><i style="background:#fff"></i>Verified {{ $k['received'] }}</span><span><i style="background:#F2C86A"></i>Not verified {{ $k['pending'] }}</span></div>
            </div>
            <div class="vc-cycle-r">
                @if($k['pending'])
                    <div class="vc-gate"><span class="vc-gi is-r">{!! $ico['alert'] !!}</span><div><b>{{ $k['pending'] }} {{ $k['pending'] === 1 ? 'client' : 'clients' }} can't be billed for {{ $cycleMonth }}</b><span>No verified check-in yet. Billing waits for it.</span></div></div>
                @else
                    <div class="vc-gate"><span class="vc-gi is-g">{!! $ico['check'] !!}</span><div><b>Every client is verified for {{ $cycleMonth }}</b><span>Clear to bill.</span></div></div>
                @endif
                @if($k['no_caregiver'])
                    <div class="vc-gate"><span class="vc-gi is-a">{!! $ico['users'] !!}</span><div><b>{{ $k['no_caregiver'] }} of them {{ $k['no_caregiver'] === 1 ? 'has' : 'have' }} no caregiver on the chart</b><span>A check-in needs a caregiver. Assign one first.</span></div></div>
                @endif
                <div class="vc-gate"><span class="vc-gi is-g">{!! $ico['dollar'] !!}</span><div><b>Next payroll batch: {{ $k['pay_day'] }}</b><span>Check-ins verified by {{ $k['pay_cutoff'] }} night make this batch.</span></div></div>
            </div>
        </div>

        <div class="vx-alertbar va-alerts">
            <button type="button" class="vx-al vx-al-exp" :class="f === 'missing' && 'is-on'" @click="set('missing')">
                <span class="vx-al-ic">{!! $ico['alert'] !!}</span>
                <span class="vx-al-body"><span class="vx-al-top"><span class="vx-al-n">{{ $k['missing'] }}</span><span class="vx-al-t">Not checked in</span></span><span class="vx-al-s">Blocking billing and payroll</span></span>
            </button>
            <button type="button" class="vx-al vx-al-soon" :class="f === 'review' && 'is-on'" @click="set('review')">
                <span class="vx-al-ic">{!! $ico['clock'] !!}</span>
                <span class="vx-al-body"><span class="vx-al-top"><span class="vx-al-n">{{ $k['review'] }}</span><span class="vx-al-t">Needs review</span></span><span class="vx-al-s">Started but not verified yet</span></span>
            </button>
            <button type="button" class="vx-al vc-al-good" :class="f === 'verified' && 'is-on'" @click="set('verified')">
                <span class="vx-al-ic">{!! $ico['check'] !!}</span>
                <span class="vx-al-body"><span class="vx-al-top"><span class="vx-al-n">{{ $k['received'] }}</span><span class="vx-al-t">Verified</span></span><span class="vx-al-s">Cleared to bill and pay</span></span>
            </button>
        </div>

        <div class="vx-filters">
            <label class="vx-search">{!! $ico['search'] !!}<input type="search" x-model="q" @input="page = 1" placeholder="Search client or caregiver…" autocomplete="off"></label>
            <div class="vx-seg" role="group" aria-label="Program">
                <span class="vx-seg-l">Program</span>
                <template x-for="p in ['all','DHS','MICH']" :key="p"><button type="button" :class="prog === p && 'is-on'" @click="prog = p; page = 1" x-text="p === 'all' ? 'All' : p"></button></template>
            </div>
            <button type="button" class="vx-chipbtn" :class="f === 'all' && 'is-on'" @click="set(f === 'all' ? 'missing' : 'all')">All clients</button>
        </div>

        <section class="va-card">
            <div class="va-lh"><h2 x-text="title + ' · {{ $cycleMonth }}'"></h2><span x-text="'· ' + filtered.length + (filtered.length === 1 ? ' client' : ' clients')"></span></div>
            <div class="vx-tablewrap">
                <table class="vx-table va-table">
                    <thead><tr><th>Client</th><th>Caregiver</th><th>How verified</th><th>Hours</th><th>Status</th><th class="va-right">Action</th></tr></thead>
                    <tbody>
                        <template x-for="r in paged" :key="r.id">
                            <tr class="vx-row" @click="window.location = '/clients/' + r.id + '?tab=compliance'">
                                <td><div class="vx-who"><template x-if="r.photo"><img class="vx-av" :src="r.photo" alt=""></template><template x-if="!r.photo"><span class="vx-av vx-av-i" x-text="r.initials"></span></template><div><b x-text="r.client"></b><span><em class="va-prog" :class="r.program === 'MICH' && 'is-mich'" x-text="r.program_display || r.program"></em></span></div></div></td>
                                <td>
                                    <template x-if="r.caregiver"><a class="vc-lk" :href="'/caregivers/' + r.caregiver_id" @click.stop x-text="r.caregiver"></a></template>
                                    <template x-if="!r.caregiver"><span class="vc-nocg">No caregiver on the chart</span></template>
                                </td>
                                <td><span class="vc-how" x-text="r.how"></span><span class="vc-days" x-show="r.days_missing" x-text="' · ' + r.days_missing + ' day' + (r.days_missing === 1 ? '' : 's') + ' not worked'"></span></td>
                                <td><span class="vc-hrs" x-text="r.hours || '—'"></span></td>
                                <td><span class="vc-st" :class="'is-' + r.state" x-text="r.state === 'verified' ? 'Verified' : (r.state === 'review' ? 'Needs review' : 'Not checked in')"></span></td>
                                <td class="va-right vc-act" @click.stop>
                                    <template x-if="r.state === 'missing' && !r.caregiver"><a class="va-btn va-btn-sm va-btn-pri" :href="'/clients/' + r.id + '?tab=caregiver'">Assign caregiver</a></template>
                                    <template x-if="r.state === 'missing'"><a class="va-btn va-btn-sm" :class="r.caregiver ? 'va-btn-pri' : ''" :href="'/clients/' + r.id + '?tab=compliance'">Log check-in</a></template>
                                    <template x-if="r.state === 'review'"><a class="va-btn va-btn-sm va-btn-pri" :href="'/clients/' + r.id + '?tab=compliance'">Review</a></template>
                                    <template x-if="r.state === 'verified'"><a class="va-btn va-btn-sm va-btn-ghost" :href="'/clients/' + r.id + '?tab=compliance'">Open</a></template>
                                </td>
                            </tr>
                        </template>
                        <tr x-show="filtered.length === 0"><td colspan="6" class="vx-empty"><b>Nothing here</b><span>No clients match this view.</span></td></tr>
                    </tbody>
                </table>
            </div>
            <div class="vx-pager">
                <div class="vx-pager-l"><span>Showing <b x-text="filtered.length ? (page - 1) * per + 1 : 0"></b>–<b x-text="Math.min(page * per, filtered.length)"></b> of <b x-text="filtered.length"></b></span></div>
                <div class="vx-pager-r">
                    <button type="button" @click="page = Math.max(1, page - 1)" :disabled="page <= 1" aria-label="Previous page">‹</button>
                    <span x-text="page + ' / ' + pages"></span>
                    <button type="button" @click="page = Math.min(pages, page + 1)" :disabled="page >= pages" aria-label="Next page">›</button>
                </div>
            </div>
        </section>
    </section>

    @include('pages.compliance.partials.wellness-calls')

{{-- ════════════════ EVV ════════════════ --}}
    <section x-show="section === 'evv'" x-cloak>
<div x-data="{ evv: (new URLSearchParams(location.search)).get('evv') === 'log' ? 'log' : 'tracker', setEvv(v) { this.evv = v; const u = new URL(location.href); u.searchParams.set('evv', v); if (v !== 'log') u.searchParams.delete('open'); history.replaceState(null, '', u); if (v === 'log') this.$nextTick(() => window.vxLog && window.vxLog.boot()); } }" x-init="if (evv === 'log') $nextTick(() => window.vxLog && window.vxLog.boot())">
<style>.evx-sw{display:inline-flex;gap:4px;background:#fff;border:1px solid #e3e8e6;border-radius:10px;padding:3px;margin:0 0 14px;max-width:100%}.evx-sw button{border:0;background:transparent;padding:6px 14px;border-radius:8px;font-weight:600;font-size:13px;color:#5d6b68;cursor:pointer}.evx-sw button.on{background:#E569B6;color:#fff}</style>
<div class="evx-sw" role="tablist" aria-label="EVV view">
  <button type="button" role="tab" x-on:click="setEvv('tracker')" :class="evv === 'tracker' && 'on'">Tracker (client · caregiver)</button>
  <button type="button" role="tab" x-on:click="setEvv('log')" :class="evv === 'log' && 'on'">Visit log</button>
</div>
<div x-show="evv === 'tracker'">
@if(! empty($evvTracker))
@include('pages.compliance.partials.evv-tracker')
<details class="vc-more" style="margin-top:18px"><summary style="cursor:pointer;font-weight:700;padding:8px 2px">More EVV lists from the visit log (open visits, never clocked in, missed, no-shows)</summary>

        <div class="vc-evv">
            <div class="va-card vc-gauge">
                <span class="vc-eyebrow">Michigan requires 85% of visits on EVV</span>
                <h2>{{ $evv['month'] }} EVV rate</h2>
                @if($evv['rate'] !== null)
                    <div class="vc-big is-{{ $evvTone }}">{{ $evv['rate'] }}%<small>{{ $evv['on_evv'] }} of {{ $evv['visits'] }} visits clocked in and out</small></div>
                    <div class="vc-track"><i class="is-{{ $evvTone }}" style="width: {{ min(100, $evv['rate']) }}%"></i><b style="left: 85%"><span>State line 85%</span></b></div>
                @else
                    <div class="vc-big is-mute">—<small>No visits recorded for {{ $evv['month'] }}</small></div>
                @endif
                <div class="vc-m3">
                    <div><b>{{ $evv['all_rate'] !== null ? $evv['all_rate'].'%' : '—' }}</b><span>All visits on file ({{ $evv['all_on_evv'] }} of {{ $evv['all_visits'] }})</span></div>
                    <div><b>{{ $evv['exempt_clients'] }}</b><span>Live-in clients excluded (approved exemption)</span></div>
                    <div><b>{{ $evv['gap'] ? $evv['gap'].' pts' : 'On track' }}</b><span>{{ $evv['gap'] ? 'Short of the 85% line' : 'At or above 85%' }}</span></div>
                </div>
            </div>
            <div class="va-card vc-exc">
                <h2>Fix first</h2>
                <div class="vc-exrow"><span class="vc-n is-crit">{{ $evv['open'] }}</span><div><b>Open visits</b><span>Clocked in, never clocked out</span></div><a class="va-btn va-btn-sm" href="{{ route('visit-reports', ['report_status' => 'in_progress', 'date_preset' => 'all']) }}">Review</a></div>
                <div class="vc-exrow"><span class="vc-n is-crit">{{ $evv['unclocked'] }}</span><div><b>Never clocked in</b><span>Past {{ $evv['month'] }} visits still marked Scheduled, no EVV record</span></div><a class="va-btn va-btn-sm" href="{{ $visitUrl(null) }}">Review</a></div>
                <div class="vc-exrow"><span class="vc-n is-crit">{{ $evv['missed'] }}</span><div><b>Missed visits</b><span>Marked missed in {{ $evv['month'] }}; confirm with the caregiver</span></div><a class="va-btn va-btn-sm" href="{{ $visitUrl('missed') }}">Review</a></div>
                <div class="vc-exrow"><span class="vc-n is-warn">{{ $evv['no_show'] }}</span><div><b>No-shows</b><span>Caregiver didn't arrive in {{ $evv['month'] }}</span></div><a class="va-btn va-btn-sm" href="{{ $visitUrl(null) }}">Review</a></div>
                @php $liveIn = collect($missingDocs)->firstWhere('key', 'live_in'); @endphp
                <div class="vc-exrow"><span class="vc-n is-warn">{{ $liveIn['count'] ?? 0 }}</span><div><b>Live-in exemptions lapsed or expiring</b><span>Not exempt until the renewal is approved{{ ! empty($liveIn['people']) ? ': '.collect($liveIn['people'])->pluck('name')->take(6)->implode(', ') : '' }}</span></div><button type="button" class="va-btn va-btn-sm" @click="go('docs')">Renew</button></div>
            </div>
        </div>
        <div class="vc-note">EVV never holds up a bill. It counts toward the state's 85% line, so caregivers who miss clock-ins get a reminder, and the rate is tracked here month by month.</div>
    </details>
@else
        <div class="vc-evv">
            <div class="va-card vc-gauge">
                <span class="vc-eyebrow">Michigan requires 85% of visits on EVV</span>
                <h2>{{ $evv['month'] }} EVV rate</h2>
                @if($evv['rate'] !== null)
                    <div class="vc-big is-{{ $evvTone }}">{{ $evv['rate'] }}%<small>{{ $evv['on_evv'] }} of {{ $evv['visits'] }} visits clocked in and out</small></div>
                    <div class="vc-track"><i class="is-{{ $evvTone }}" style="width: {{ min(100, $evv['rate']) }}%"></i><b style="left: 85%"><span>State line 85%</span></b></div>
                @else
                    <div class="vc-big is-mute">—<small>No visits recorded for {{ $evv['month'] }}</small></div>
                @endif
                <div class="vc-m3">
                    <div><b>{{ $evv['all_rate'] !== null ? $evv['all_rate'].'%' : '—' }}</b><span>All visits on file ({{ $evv['all_on_evv'] }} of {{ $evv['all_visits'] }})</span></div>
                    <div><b>{{ $evv['exempt_clients'] }}</b><span>Live-in clients excluded (approved exemption)</span></div>
                    <div><b>{{ $evv['gap'] ? $evv['gap'].' pts' : 'On track' }}</b><span>{{ $evv['gap'] ? 'Short of the 85% line' : 'At or above 85%' }}</span></div>
                </div>
            </div>
            <div class="va-card vc-exc">
                <h2>Fix first</h2>
                <div class="vc-exrow"><span class="vc-n is-crit">{{ $evv['open'] }}</span><div><b>Open visits</b><span>Clocked in, never clocked out</span></div><a class="va-btn va-btn-sm" href="{{ route('visit-reports', ['report_status' => 'in_progress', 'date_preset' => 'all']) }}">Review</a></div>
                <div class="vc-exrow"><span class="vc-n is-crit">{{ $evv['unclocked'] }}</span><div><b>Never clocked in</b><span>Past {{ $evv['month'] }} visits still marked Scheduled, no EVV record</span></div><a class="va-btn va-btn-sm" href="{{ $visitUrl(null) }}">Review</a></div>
                <div class="vc-exrow"><span class="vc-n is-crit">{{ $evv['missed'] }}</span><div><b>Missed visits</b><span>Marked missed in {{ $evv['month'] }}; confirm with the caregiver</span></div><a class="va-btn va-btn-sm" href="{{ $visitUrl('missed') }}">Review</a></div>
                <div class="vc-exrow"><span class="vc-n is-warn">{{ $evv['no_show'] }}</span><div><b>No-shows</b><span>Caregiver didn't arrive in {{ $evv['month'] }}</span></div><a class="va-btn va-btn-sm" href="{{ $visitUrl(null) }}">Review</a></div>
                @php $liveIn = collect($missingDocs)->firstWhere('key', 'live_in'); @endphp
                <div class="vc-exrow"><span class="vc-n is-warn">{{ $liveIn['count'] ?? 0 }}</span><div><b>Live-in exemptions lapsed or expiring</b><span>Not exempt until the renewal is approved{{ ! empty($liveIn['people']) ? ': '.collect($liveIn['people'])->pluck('name')->take(6)->implode(', ') : '' }}</span></div><button type="button" class="va-btn va-btn-sm" @click="go('docs')">Renew</button></div>
            </div>
        </div>
        <div class="vc-note">EVV never holds up a bill. It counts toward the state's 85% line, so caregivers who miss clock-ins get a reminder, and the rate is tracked here month by month.</div>
    @endif
</div>
<div x-show="evv === 'log'" x-cloak>
@include('pages.compliance.partials.evv-visit-log')
</div>
</div>
</section>

    {{-- ════════════════ LIVE-IN EXEMPTIONS (Sep 2026) ════════════════ --}}
<section x-show="section === 'livein'" x-cloak x-data="liveInBoard(@js($liRows), @js(csrf_token()))" @keydown.escape.window="close()">
    @if (session('success'))
        <div class="li-note g" role="status" style="margin-bottom:12px">{{ session('success') }}</div>
    @endif
    @if (session('warning') || session('error'))
        <div class="li-note r" role="alert" style="margin-bottom:12px">{{ session('warning') ?: session('error') }}</div>
    @endif
    @if ($errors->any())
        <div class="li-note r" role="alert" style="margin-bottom:12px">{{ $errors->first() }}</div>
    @endif
    <div class="li-rule">
        <span class="li-ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3 4 6v6c0 4.5 3.4 8.3 8 9 4.6-.7 8-4.5 8-9V6z"/><path d="m9 12 2 2 4-4"/></svg></span>
        <div>
            <b>A live-in caregiver is EVV-exempt only once the exemption is approved.</b>
            <p>Until it's approved (or after it expires) they clock in and out like everyone else. Approval lasts 6 months. The AI follows up at 7 and 14 days with no answer and flags renewals 30 days before they expire. Only pairs marked live-in, already filed, flagged exempt, or at the same address show here.</p>
            <div class="li-who"><span>DHS · approved by the ASW</span><span>MICH / ICO · approved by the Case Coordinator</span><span>DAAA · approved by the care manager</span></div>
        </div>
    </div>

    <div class="li-tiles">
        <button type="button" class="li-tile t-r" :class="tab === 'action' && 'on'" @click="tab = 'action'"><span class="n" x-text="count('action')"></span><b>Needs action</b><span>Not sent, no proof, expired, same address</span></button>
        <button type="button" class="li-tile t-a" :class="tab === 'waiting' && 'on'" @click="tab = 'waiting'"><span class="n" x-text="count('waiting')"></span><b>Waiting on reply</b><span>Sent to the ASW / coordinator</span></button>
        <button type="button" class="li-tile t-o" :class="tab === 'renew' && 'on'" @click="tab = 'renew'"><span class="n" x-text="count('renew')"></span><b>Renew in 30 days</b><span>Send the renewal before it lapses</span></button>
        <button type="button" class="li-tile t-g" :class="tab === 'approved' && 'on'" @click="tab = 'approved'"><span class="n" x-text="count('approved')"></span><b>Exempt now</b><span>Approved and current</span></button>
    </div>

    <div class="li-bar">
        <div class="li-seg">
            <template x-for="t in tabs" :key="t[0]">
                <button type="button" :class="tab === t[0] && 'on'" @click="tab = t[0]"><span x-text="t[1]"></span> <em x-text="count(t[0])"></em></button>
            </template>
        </div>
        <div class="li-seg">
            <template x-for="p in [['all','All programs'],['DHS','DHS'],['MICH','MICH / ICO'],['DAAA','DAAA']]" :key="p[0]">
                <button type="button" :class="prog === p[0] && 'on'" @click="prog = p[0]" x-text="p[1]"></button>
            </template>
        </div>
        <input type="search" class="li-search" x-model="q" placeholder="Search client or caregiver…" aria-label="Search live-in pairs">
    </div>

    <div class="li-list">
        <div class="li-lh"><h2 x-text="tabLabel()"></h2><p x-text="tabDesc()"></p></div>
        <div class="li-tw">
            <table class="li-t">
                <thead><tr><th>Client &amp; caregiver</th><th>Program · who approves</th><th>Status</th><th>Waiting</th><th>EVV right now</th><th class="r">Next step</th></tr></thead>
                <tbody>
                    <template x-for="r in list()" :key="r.id">
                        <tr class="row" tabindex="0" @click="open(r)" @keydown.enter="open(r)">
                            <td><div class="li-who2">
                                <template x-if="r.photo"><img class="li-av" :src="r.photo" alt=""></template>
                                <template x-if="!r.photo"><span class="li-av i" x-text="r.initials"></span></template>
                                <div><b x-text="r.client"></b><small x-text="r.caregiver + (r.rel ? ' · ' + r.rel : '')"></small></div>
                            </div></td>
                            <td><em class="li-prog" :class="r.program" x-text="r.program === 'MICH' ? 'MICH / ICO' : r.program"></em><small x-text="r.approver_role + ': ' + (r.approver || 'not on file')"></small></td>
                            <td><span class="li-st" :class="tone(r)" x-text="r.label"></span><small x-text="r.why"></small></td>
                            <td>
                                <template x-if="r.state === 'renew' || r.state === 'approved'"><div><b class="li-age" :class="r.state === 'renew' && 'a'" x-text="r.renew_left + ' days left'"></b><small x-text="'Renews ' + r.renew"></small></div></template>
                                <template x-if="r.state !== 'renew' && r.state !== 'approved'"><div><b class="li-age" :class="ageTone(r)" x-text="r.days !== null ? r.days + ' days' : '—'"></b><small x-text="r.state === 'waiting' ? (r.sent ? 'Sent ' + r.sent : 'Sent date not recorded') : (r.state === 'denied' ? 'Denied ' + (r.denied || '') : '')"></small></div></template>
                            </td>
                            <td><div class="li-evv"><b :class="r.exempt ? 'ok' : 'must'" x-text="r.exempt ? 'Exempt' : 'Must clock in'"></b><small x-text="r.exempt ? 'No clock-in needed' : 'Reminders on (app → text → call)'"></small></div></td>
                            <td class="r" @click.stop><button type="button" class="li-btn" :class="btnTone(r)" @click="open(r)" x-text="btnLabel(r)"></button></td>
                        </tr>
                    </template>
                    <tr x-show="list().length === 0"><td colspan="6" class="li-empty"><b>Nothing here.</b> <span x-text="tab === 'action' ? 'Every live-in pair is sent, waiting, or approved.' : 'Try All.'"></span></td></tr>
                </tbody>
            </table>
        </div>
    </div>

    {{-- Drawer --}}
    <div class="li-scrim" x-show="cur" x-cloak @click="close()"></div>
    <aside class="li-drawer" x-show="cur" x-cloak>
        <template x-if="cur">
            <div class="in">
                <div class="dh">
                    <div><h3 x-text="cur.client + ' · ' + cur.caregiver"></h3><p x-text="(cur.program === 'MICH' ? 'MICH / ICO' : cur.program) + (cur.payer ? ' · ' + cur.payer : '') + (cur.rel ? ' · ' + cur.rel : '')"></p></div>
                    <button type="button" class="dx" @click="close()" aria-label="Close">×</button>
                </div>
                <div class="db">
                    <div><span class="li-st" :class="tone(cur)" x-text="cur.label"></span> <small class="li-why" x-text="cur.why"></small></div>
                    <div class="li-note" :class="cur.exempt ? 'g' : 'r'">
                        <template x-if="cur.exempt"><span><b>Exempt.</b> <span x-text="cur.caregiver + ' doesn\'t clock in for ' + cur.client + ' until ' + cur.renew + '. The monthly compliance check-in still confirms the days.'"></span></span></template>
                        <template x-if="!cur.exempt"><span><b>Not exempt.</b> <span x-text="cur.caregiver + ' must clock in and out for every visit. EVV reminders stay on until this is approved.'"></span></span></template>
                    </div>

                    <div>
                        <span class="li-eb">Address check</span>
                        <div class="li-addr"><div><b>Client</b><span x-text="cur.caddr || 'No address on file'"></span></div><div><b>Caregiver</b><span x-text="cur.gaddr || 'No address on file'"></span></div></div>
                        <p class="li-match" :class="!cur.same && 'no'" x-text="cur.same ? '✓ Same address' : (cur.caddr && cur.gaddr ? 'Different addresses on file' : 'Can\'t compare: an address is missing')"></p>
                    </div>

                    <div>
                        <span class="li-eb">Who approves</span>
                        <div class="li-kv"><span x-text="cur.approver_role"></span><b x-text="cur.approver || 'Not on file (add on the client chart)'"></b><span>Email</span><b x-text="cur.approver_email || '—'"></b></div>
                    </div>

                    <div>
                        <span class="li-eb">Progress</span>
                        <ul class="li-tl">
                            <li :class="cur.state === 'address' ? 'now' : 'done'"><i></i><span x-text="cur.state === 'address' ? 'Same address found' : 'Live-in on file'"></span><small></small></li>
                            <li :class="cur.sent ? 'done' : (cur.group === 'action' ? 'now' : '')"><i></i><span x-text="'Request sent to ' + cur.approver_role"></span><small x-text="cur.sent || 'Not sent'"></small></li>
                            <template x-for="(f, i) in cur.followups" :key="i"><li class="done"><i></i><span x-text="'Follow-up ' + (i + 1)"></span><small x-text="f"></small></li></template>
                            <li x-show="cur.state === 'waiting'" class="now"><i></i><span x-text="'Waiting on ' + (cur.approver || 'the ' + cur.approver_role)"></span><small x-text="(cur.days ?? '—') + ' days'"></small></li>
                            <li x-show="cur.state === 'denied'" class="bad"><i></i><span>Denied</span><small x-text="cur.denied || ''"></small></li>
                            <li x-show="cur.state !== 'denied'" :class="cur.approved ? 'done' : ''"><i></i><span x-text="'Approved' + (cur.has_approval ? ' · letter on file' : '')"></span><small x-text="cur.approved || '—'"></small></li>
                            <li x-show="cur.renew" :class="cur.state === 'expired' ? 'bad' : (cur.state === 'renew' ? 'now' : '')"><i></i><span x-text="cur.state === 'expired' ? 'Expired' : 'Renews (6 months)'"></span><small x-text="cur.renew"></small></li>
                        </ul>
                    </div>

                    {{-- Address match: confirm or dismiss --}}
                    <template x-if="cur.state === 'address'">
                        <div class="li-form">
                            <span class="li-eb">Does the caregiver live with the client?</span>
                            <p>The addresses match. Confirm before requesting an exemption.</p>
                            <div class="li-row2">
                                <form method="POST" :action="cur.urls.confirm"><input type="hidden" name="_token" :value="csrf"><button class="li-btn pri w">Yes, they live together</button></form>
                                <form method="POST" :action="cur.urls.not_live_in"><input type="hidden" name="_token" :value="csrf"><button class="li-btn w">No, lives elsewhere</button></form>
                            </div>
                        </div>
                    </template>

                    {{-- Send request / renewal (uses the chart's exemption email) --}}
                    <template x-if="['not_sent', 'no_proof', 'expired', 'renew', 'denied'].includes(cur.state)">
                        <form method="POST" :action="cur.urls.send" class="li-form">
                            <input type="hidden" name="_token" :value="csrf">
                            <span class="li-eb" x-text="cur.state === 'expired' || cur.state === 'renew' ? 'Send the renewal' : (cur.state === 'denied' ? 'Send a new request' : 'Send the exemption request')"></span>
                            <p x-text="'Stages the exemption email to ' + (cur.approver || 'the ' + cur.approver_role) + (cur.approver_email ? ' (' + cur.approver_email + ')' : '') + ' in Communications, using the template in Settings → Live-in exemption email. It sends once email delivery is set up.'"></p>
                            <p class="warn" x-show="cur.state === 'expired' && !cur.has_letter">An expired exemption needs a newly signed form. Upload it on the client chart first.</p>
                            <p class="warn" x-show="!cur.approver_email" x-text="'No ' + cur.approver_role + ' email on file. Add one on the client chart first.'"></p>
                            <button class="li-btn pri" :disabled="!cur.approver_email" x-text="cur.state === 'expired' || cur.state === 'renew' ? 'Send renewal' : 'Send request'"></button>
                        </form>
                    </template>

                    {{-- Record the answer --}}
                    <template x-if="['waiting', 'no_proof', 'renew', 'expired'].includes(cur.state)">
                        <div class="li-form" x-data="{ mode: 'approve' }">
                            <span class="li-eb" x-text="cur.state === 'no_proof' ? 'Add the approval we already have' : 'Record the answer'"></span>
                            <div class="li-seg sm"><button type="button" :class="mode === 'approve' && 'on'" @click="mode = 'approve'">Approved</button><button type="button" :class="mode === 'deny' && 'on'" @click="mode = 'deny'">Denied</button></div>
                            <form method="POST" :action="cur.urls.approve" enctype="multipart/form-data" x-show="mode === 'approve'" x-data="{ ap: today(), rn: plus6(today()) }">
                                <input type="hidden" name="_token" :value="csrf">
                                <div class="li-row2">
                                    <label>Approved on<input type="date" name="approved_on" x-model="ap" @change="rn = plus6(ap)" :max="today()" required></label>
                                    <label>Renews on (6 months)<input type="date" name="renew_on" x-model="rn" required></label>
                                </div>
                                <label>Approval letter or email (PDF or photo)<input type="file" name="approval" accept=".pdf,.jpg,.jpeg,.png"></label>
                                <button class="li-btn pri">Mark approved</button>
                            </form>
                            <form method="POST" :action="cur.urls.deny" x-show="mode === 'deny'">
                                <input type="hidden" name="_token" :value="csrf">
                                <div class="li-row2">
                                    <label>Denied on<input type="date" name="denied_on" :value="today()" :max="today()" required></label>
                                    <label>Reason<input name="reason" placeholder="e.g. caregiver doesn't live there"></label>
                                </div>
                                <button class="li-btn">Mark denied</button>
                            </form>
                        </div>
                    </template>

                    <template x-if="cur.state === 'waiting'">
                        <form method="POST" :action="cur.urls.follow" class="li-form">
                            <input type="hidden" name="_token" :value="csrf">
                            <span class="li-eb">Follow up</span>
                            <p>The AI follows up automatically at 7 and 14 days. Send one now if you need an answer sooner.</p>
                            <button class="li-btn">Follow up now</button>
                        </form>
                    </template>
                </div>
                <div class="df"><button type="button" class="li-btn" @click="close()">Close</button><a class="li-btn" :href="cur.urls.client">Open client chart</a></div>
            </div>
        </template>
    </aside>
</section>

{{-- ════════════════ DOCUMENTS ════════════════ --}}
    <section x-show="section === 'docs'" x-cloak x-data="docInbox(@js($reviewQueue), @js($missingByPerson))">
        <div class="vx-alertbar va-alerts">
            <button type="button" class="vx-al vx-al-soon" @click="$refs.rq.scrollIntoView({ behavior: 'smooth', block: 'start' })">
                <span class="vx-al-ic">{!! $ico['clock'] !!}</span>
                <span class="vx-al-body"><span class="vx-al-top"><span class="vx-al-n">{{ $needsAttention['pending_review'] }}</span><span class="vx-al-t">Waiting for review</span></span><span class="vx-al-s">Uploaded, not approved yet</span></span>
            </button>
            <button type="button" class="vx-al vx-al-exp" @click="$refs.mp.scrollIntoView({ behavior: 'smooth', block: 'start' })">
                <span class="vx-al-ic">{!! $ico['alert'] !!}</span>
                <span class="vx-al-body"><span class="vx-al-top"><span class="vx-al-n">{{ $missingKpis['items'] }}</span><span class="vx-al-t">Missing required</span></span><span class="vx-al-s">{{ $missingKpis['people'] }} people · {{ $missingKpis['cant_bill'] }} can't be billed</span></span>
            </button>
            <button type="button" class="vx-al vx-al-mute" @click="$refs.exp.scrollIntoView({ behavior: 'smooth', block: 'start' })">
                <span class="vx-al-ic">{!! $ico['cal'] !!}</span>
                <span class="vx-al-body"><span class="vx-al-top"><span class="vx-al-n">{{ $missingKpis['live_in'] + $expiringDocs->count() }}</span><span class="vx-al-t">Expiring that matter</span></span><span class="vx-al-s">Live-in exemptions and dated documents</span></span>
            </button>
        </div>

        <div class="vc-dstack">
            {{-- Review queue, grouped by person --}}
            <section class="va-card" x-ref="rq">
                <div class="va-lh vc-lh">
                    <h2>Waiting for review</h2><span>· grouped by person</span>
                    <form method="POST" action="{{ route('documents.verify-bulk') }}" class="vc-bulkform" x-show="selectedDocIds.length" x-cloak>
                        @csrf
                        <template x-for="id in selectedDocIds" :key="id"><input type="hidden" name="ids[]" :value="id"></template>
                        <button type="submit" class="va-btn va-btn-sm va-btn-pri" x-text="'Approve ' + selectedDocIds.length + ' selected'"></button>
                    </form>
                </div>
                <div class="vx-tablewrap">
                    <table class="vx-table va-table">
                        <thead><tr><th class="va-cbcol"><input type="checkbox" class="va-cb" :checked="queue.length && selectedPeople.length === queue.length" @change="selectedPeople = $event.target.checked ? queue.map(p => p.key) : []" title="Select everyone"></th><th>Person</th><th>Documents</th><th class="va-right"></th></tr></thead>
                        <tbody>
                            <template x-for="p in queueShown" :key="p.key">
                                <tr>
                                    <td class="va-cbcol"><input type="checkbox" class="va-cb" :checked="selectedPeople.includes(p.key)" @change="togglePerson(p.key)" :aria-label="'Select ' + p.name"></td>
                                    <td><div class="vx-who"><template x-if="p.photo"><img class="vx-av" :src="p.photo" alt=""></template><template x-if="!p.photo"><span class="vx-av vx-av-i" x-text="p.initials"></span></template><div><b><a class="vc-lk" :href="p.url" x-text="p.name"></a></b><span x-text="p.meta"></span></div></div></td>
                                    <td><div class="vc-chips">
                                        <template x-for="d in p.docs.slice(0, 4)" :key="d.id"><span x-text="d.name"></span></template>
                                        <template x-for="dup in p.dupes" :key="dup"><span class="is-dup" x-text="dup + ' (duplicates)'"></span></template>
                                        <span x-show="p.docs.length > 4" x-text="'+' + (p.docs.length - 4) + ' more'"></span>
                                    </div></td>
                                    <td class="va-right"><button type="button" class="va-btn va-btn-sm va-btn-ghost" @click="open(p)" x-text="'Review ' + p.count"></button></td>
                                </tr>
                            </template>
                            <tr x-show="queue.length === 0"><td colspan="4" class="vx-empty"><b>All caught up</b><span>No documents are waiting for review.</span></td></tr>
                        </tbody>
                    </table>
                </div>
                <div class="vc-more" x-show="queue.length > 8"><button type="button" class="vx-chipbtn" @click="showAllQueue = !showAllQueue" x-text="showAllQueue ? 'Show fewer' : 'Show all ' + queue.length + ' people'"></button></div>
            </section>

            {{-- Missing required documents, by person --}}
            <section class="va-card" x-ref="mp">
                <div class="va-lh vc-lh">
                    <h2>Missing required documents</h2><span x-text="'· ' + missingShown.length + ' people, ' + missingShown.reduce((s, p) => s + p.count, 0) + ' documents'"></span>
                    <div class="vx-seg vc-right" role="group" aria-label="Who">
                        <button type="button" :class="who === 'all' && 'is-on'" @click="who = 'all'">Everyone</button>
                        <button type="button" :class="who === 'Client' && 'is-on'" @click="who = 'Client'">Clients</button>
                        <button type="button" :class="who === 'Caregiver' && 'is-on'" @click="who = 'Caregiver'">Caregivers</button>
                    </div>
                </div>
                <div class="vc-legend"><span><i class="k-bill"></i>Stops billing</span><span><i class="k-evv"></i>EVV exemption</span><span><i class="k-file"></i>Chart paperwork</span></div>
                <div class="vx-tablewrap">
                    <table class="vx-table va-table">
                        <thead><tr><th>Person</th><th>What's missing</th><th class="va-right">Action</th></tr></thead>
                        <tbody>
                            <template x-for="p in missingShown" :key="p.key">
                                <tr>
                                    <td><div class="vx-who"><template x-if="p.photo"><img class="vx-av" :src="p.photo" alt=""></template><template x-if="!p.photo"><span class="vx-av vx-av-i" x-text="p.name.split(' ').map(w => w[0]).slice(0, 2).join('')"></span></template><div><b><a class="vc-lk" :href="p.url + '?tab=documents'" x-text="p.name"></a><em class="vc-cnt" x-text="p.count + ' missing'"></em></b><span x-text="p.kind"></span></div></div></td>
                                    <td><div class="vc-need">
                                        <template x-for="it in p.items" :key="it.key"><span :class="'is-' + it.impact"><span x-text="it.label"></span><small x-show="it.detail" x-text="it.detail"></small></span></template>
                                    </div></td>
                                    <td class="va-right vc-act">
                                        <button type="button" class="va-btn va-btn-sm va-btn-pri" @click="attachFor({ type: p.type, id: p.id, name: p.name, doc: p.items[0].doc })">Upload</button>
                                        <a class="va-btn va-btn-sm" :href="p.url + '?tab=documents'">Open chart</a>
                                    </td>
                                </tr>
                            </template>
                            <tr x-show="missingShown.length === 0"><td colspan="3" class="vx-empty"><b>Nothing missing</b><span>Every required document is on file.</span></td></tr>
                        </tbody>
                    </table>
                </div>
            </section>

            {{-- Expiring documents that matter --}}
            <section class="va-card" x-ref="exp">
                <div class="va-lh"><h2>Expiring that matter</h2><span>· live-in exemptions and dated documents (Medicaid cards and skilled-nursing papers aren't tracked)</span></div>
                <div class="vx-tablewrap">
                    <table class="vx-table va-table">
                        <thead><tr><th>Document</th><th>Person</th><th>When</th><th class="va-right"></th></tr></thead>
                        <tbody>
                            @foreach(($liveIn['people'] ?? []) as $p)
                                <tr>
                                    <td><b>Live-in exemption</b></td>
                                    <td><a class="vc-lk" href="{{ $p['url'] }}">{{ $p['name'] }}</a></td>
                                    <td><span class="vc-st {{ str_starts_with($p['detail'], 'lapsed') ? 'is-missing' : 'is-review' }}">{{ ucfirst($p['detail']) }}</span></td>
                                    <td class="va-right"><button type="button" class="va-btn va-btn-sm" @click="attachFor({ type: 'Client', id: {{ (int) $p['id'] }}, name: @js($p['name']), doc: 'Live-in Caregiver Exemption' })">Upload renewal</button></td>
                                </tr>
                            @endforeach
                            @foreach($expiringDocs as $d)
                                <tr>
                                    <td><b>{{ $d['name'] }}</b></td>
                                    <td><a class="vc-lk" href="{{ $d['url'] }}">{{ $d['subject'] }}</a></td>
                                    <td><span class="vc-st {{ $d['expired'] ? 'is-missing' : 'is-review' }}">{{ $d['when'] }}</span></td>
                                    <td class="va-right"><a class="va-btn va-btn-sm va-btn-ghost" href="{{ $d['download'] }}">Download</a></td>
                                </tr>
                            @endforeach
                            @if(empty($liveIn['people']) && $expiringDocs->isEmpty())
                                <tr><td colspan="4" class="vx-empty"><b>Nothing expiring</b><span>No tracked documents expire in the next 30 days.</span></td></tr>
                            @endif
                        </tbody>
                    </table>
                </div>
            </section>

            @if($signedComplianceForms->count())
                <section class="va-card">
                    <div class="va-lh"><h2>Signed e-forms</h2><span>· {{ $signedComplianceForms->count() }}</span></div>
                    <div class="vx-tablewrap">
                        <table class="vx-table va-table">
                            <thead><tr><th>Form</th><th>Person</th><th>Signed</th><th class="va-right"></th></tr></thead>
                            <tbody>
                                @foreach($signedComplianceForms as $submission)
                                    <tr>
                                        <td><b>{{ $submission->template?->name }}</b></td>
                                        <td>{{ $submission->subjectName() }}</td>
                                        <td>{{ $submission->signed_at?->format('M j, Y') ?? '—' }}</td>
                                        <td class="va-right">@if($submission->document_id)<a class="va-btn va-btn-sm va-btn-ghost" href="{{ route('forms.download', $submission->id) }}">Download</a>@else<span class="vc-muted">—</span>@endif</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endif
        </div>

        {{-- Review drawer: one person's pending documents --}}
        <template x-teleport="body">
            <div class="va-drawer-wrap" x-show="drawer" x-cloak @keydown.escape.window="drawer = null">
                <div class="va-scrim" @click="drawer = null"></div>
                <aside class="va-drawer">
                    <div class="va-dform">
                        <div class="va-dh">
                            <div><h3 x-text="drawer ? 'Review ' + drawer.name + '’s documents' : ''"></h3><p x-text="drawer ? drawer.count + ' waiting for review · ' + drawer.meta : ''"></p></div>
                            <button type="button" class="va-dx" @click="drawer = null" aria-label="Close">×</button>
                        </div>
                        <div class="va-db">
                            <div class="va-dstack">
                                <template x-if="drawer && drawer.dupes.length"><div class="va-flash va-flash-warn" x-text="'Possible duplicates: ' + drawer.dupes.join(', ') + '. Approve one and archive the rest from the chart.'"></div></template>
                                <template x-for="d in (drawer ? drawer.docs : [])" :key="d.id">
                                    <div class="vc-doc">
                                        <div><b x-text="d.name"></b><span x-text="(d.category ? d.category + ' · ' : '') + 'Uploaded ' + (d.uploaded || '')"></span></div>
                                        <a class="va-btn va-btn-sm" :href="d.download">Open</a>
                                        <form method="POST" :action="d.verify">@csrf<button type="submit" class="va-btn va-btn-sm va-btn-pri">Approve</button></form>
                                    </div>
                                </template>
                            </div>
                        </div>
                        <div class="va-df">
                            <small>Open each document before approving it.</small>
                            <a class="va-btn" :href="drawer ? drawer.url : '#'">Open chart</a>
                            <form method="POST" action="{{ route('documents.verify-bulk') }}">
                                @csrf
                                <template x-for="d in (drawer ? drawer.docs : [])" :key="'b' + d.id"><input type="hidden" name="ids[]" :value="d.id"></template>
                                <button type="submit" class="va-btn va-btn-pri" x-text="drawer ? 'Approve all ' + drawer.count : 'Approve all'"></button>
                            </form>
                        </div>
                    </div>
                </aside>
            </div>
        </template>
    </section>

            {{-- Global document search --}}
        <div x-show="showSearchModal" x-cloak @keydown.escape.window="showSearchModal=false" class="fixed inset-0 z-[999] flex items-start justify-center p-4 pt-14 bg-gray-900/50 backdrop-blur-sm" @click.self="showSearchModal=false">
            <div id="doc-search" x-data="documentHub(@js($hubDocuments))" class="w-full max-w-4xl bg-white border border-[#e2e8f0] rounded-2xl p-5 max-h-[85vh] overflow-y-auto shadow-2xl relative"><button type="button" @click="showSearchModal=false" class="absolute top-4 right-5 text-gray-400 hover:text-gray-600 text-2xl leading-none z-10">&times;</button>
            <div class="flex items-center justify-between gap-3 mb-4 flex-wrap">
                <h4 class="text-[15px] font-bold text-[#0f172a]">Browse all documents</h4>
                <span class="text-[11px] text-[#94a3b8]" x-text="filtered.length + ' of ' + docs.length + ' shown'"></span>
            </div>
            <div class="flex flex-wrap items-center gap-2 mb-4">
                <div class="relative flex-1 min-w-[240px]">
                    <svg class="w-4 h-4 text-[#94a3b8] absolute left-3.5 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    <input type="text" x-model="q" @input="page=1" placeholder="Search by document, person, type, or status…"
                        class="w-full pl-10 pr-4 py-2 bg-white border border-[#e2e8f0] rounded-xl text-[12px] font-semibold text-[#1e293b] placeholder:text-[#94a3b8] outline-none focus:ring-2 focus:ring-blue-500/10">
                </div>
                @foreach([['All','all'],['Clients','client'],['Caregivers','employee']] as [$lbl, $key])
                    <button @click="type='{{ $key }}'; page=1"
                        :class="type === '{{ $key }}' ? 'bg-[#E569B6] text-white border-[#E569B6]' : 'bg-white text-[#475569] border-[#e2e8f0] hover:bg-gray-50'"
                        class="px-3.5 py-2 rounded-full border text-[11px] font-bold transition-all">{{ $lbl }}</button>
                @endforeach
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left">
                    <thead><tr class="border-b border-[#f1f5f9] text-[10px] font-black text-[#94a3b8] uppercase tracking-wider">
                        <th class="pb-3">Document</th><th class="pb-3">Subject</th><th class="pb-3">Type</th><th class="pb-3">Category</th><th class="pb-3">Status</th><th class="pb-3 text-right">Download</th>
                    </tr></thead>
                    <tbody class="divide-y divide-[#f8fafc]">
                        <template x-for="d in paginated" :key="d.id">
                            <tr class="hover:bg-gray-50/50">
                                <td class="py-3 text-[12px] font-bold text-[#0f172a]" x-text="d.name"></td>
                                <td class="py-3 text-[12px] text-[#475569]" x-text="d.subject"></td>
                                <td class="py-3 text-[12px] text-[#64748b]" x-text="d.subject_type"></td>
                                <td class="py-3 text-[12px] text-[#64748b]" x-text="d.category"></td>
                                <td class="py-3">
                                    <span class="px-2 py-0.5 text-[10px] font-bold rounded-full"
                                        :class="{ 'bg-red-50 text-red-700': d.status_tone==='red', 'bg-amber-50 text-amber-700': d.status_tone==='amber', 'bg-emerald-50 text-emerald-700': d.status_tone==='green' }"
                                        x-text="d.status"></span>
                                </td>
                                <td class="py-3 text-right"><a :href="d.download" class="text-[#E569B6] hover:text-[#C94A9A] text-[11px] font-bold uppercase tracking-wider">Download</a></td>
                            </tr>
                        </template>
                        <tr x-show="filtered.length === 0">
                            <td colspan="6" class="py-10 text-center text-[#94a3b8] italic text-[12px]">No documents match your search.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="flex items-center justify-between gap-3 pt-4 mt-1 border-t border-[#f1f5f9]" x-show="filtered.length > perPage">
                <p class="text-[12px] font-bold text-[#94a3b8]">
                    Showing <span class="text-[#1e293b]" x-text="filtered.length ? ((page-1)*perPage+1) : 0"></span>–<span class="text-[#1e293b]" x-text="Math.min(page*perPage, filtered.length)"></span> of <span class="text-[#1e293b]" x-text="filtered.length"></span>
                </p>
                <div class="flex items-center gap-2">
                    <button @click="page>1 && page--" :disabled="page===1" class="px-3 py-1.5 rounded-lg border border-[#e2e8f0] bg-white text-[12px] font-bold disabled:opacity-40">Prev</button>
                    <span class="text-[12px] font-bold text-[#475569]" x-text="page + ' / ' + totalPages"></span>
                    <button @click="page<totalPages && page++" :disabled="page===totalPages" class="px-3 py-1.5 rounded-lg border border-[#e2e8f0] bg-white text-[12px] font-bold disabled:opacity-40">Next</button>
                </div>
            </div>
            @if(($hubDocumentsTotal ?? 0) > 500)
                <p class="text-[11px] text-[#94a3b8] mt-3">Showing the first 500 of {{ number_format($hubDocumentsTotal) }} documents — narrow with search, or open a profile for the rest.</p>
            @endif
        </div>

        </div>

    {{-- ════════════════ UPLOAD MODAL (preserved, with subject picker) ════════════════ --}}
    <div x-show="showUploadModal" x-cloak class="fixed inset-0 z-[999] flex items-center justify-center p-4 bg-gray-900/50 backdrop-blur-sm" style="display:none;">
        <div class="w-full max-w-lg bg-white rounded-3xl shadow-2xl p-8" @click.away="showUploadModal = false">
            <div class="flex items-center justify-between mb-6">
                <h3 class="text-xl font-bold text-[#0f172a]">Upload Compliance Document</h3>
                <button @click="showUploadModal = false" class="text-gray-400 hover:text-gray-600 text-2xl leading-none">&times;</button>
            </div>
            <form action="{{ route('documents.store') }}" method="POST" enctype="multipart/form-data">
                @csrf
                <div class="space-y-5">
                    @if ($errors->any())
                        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-xs font-semibold text-red-700">{{ collect($errors->all())->first() }}</div>
                    @endif
                    <div>
                        <label class="block mb-2 text-xs font-bold text-gray-400 uppercase">Document Name</label>
                        <input type="text" name="name" x-model="docName" required placeholder="e.g. Drivers License, Medical Clearance" class="w-full p-3 bg-gray-50 border border-gray-100 rounded-xl focus:border-[#E569B6]">
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block mb-2 text-xs font-bold text-gray-400 uppercase">Subject Type</label>
                            <select name="documentable_type" x-model="subjectType" @change="onSubjectTypeChange()" required class="w-full p-3 bg-gray-50 border border-gray-100 rounded-xl">
                                <option value="Client">Client</option>
                                <option value="Employee">Caregiver</option>
                            </select>
                        </div>
                        <div>
                            <label class="block mb-2 text-xs font-bold text-gray-400 uppercase">Subject</label>
                            <input type="hidden" name="documentable_id" :value="subjectId">
                            <div class="relative">
                                <input type="text" x-model="subjectQuery" @focus="showSubjectOptions = true" @input="subjectId = ''; showSubjectOptions = true" @click.away="showSubjectOptions = false" required placeholder="Search by name or ID" class="w-full p-3 bg-gray-50 border border-gray-100 rounded-xl">
                                <div x-show="showSubjectOptions" x-cloak class="absolute z-20 mt-1 max-h-52 w-full overflow-y-auto rounded-xl border border-gray-100 bg-white shadow-xl">
                                    <template x-if="filteredSubjects.length === 0"><div class="px-3 py-2 text-xs text-gray-500">No matching records</div></template>
                                    <template x-for="subject in filteredSubjects" :key="subjectType + '-' + subject.id">
                                        <button type="button" @click="selectSubject(subject)" class="w-full px-3 py-2 text-left hover:bg-gray-50">
                                            <div class="text-xs font-semibold text-[#0f172a]" x-text="subject.label"></div>
                                            <div class="text-[11px] text-gray-500" x-text="(subject.meta || '') + (subject.meta ? ' · ' : '') + 'ID #' + subject.id"></div>
                                        </button>
                                    </template>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div>
                        <label class="block mb-2 text-xs font-bold text-gray-400 uppercase">Select File</label>
                        <div class="relative flex items-center justify-center p-8 border-2 border-dashed border-gray-100 rounded-2xl bg-gray-50 hover:border-[#E569B6] transition-all cursor-pointer">
                            <input type="file" name="file" required class="absolute inset-0 opacity-0 cursor-pointer">
                            <div class="text-center">
                                <svg class="w-10 h-10 mx-auto text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"/></svg>
                                <p class="mt-2 text-xs text-gray-500">Drop file here or click to browse</p>
                            </div>
                        </div>
                    </div>
                    <div class="pt-2">
                        <button type="submit" class="w-full py-4 text-sm font-bold text-white bg-[#E569B6] rounded-2xl hover:bg-[#C94A9A] transition-all uppercase tracking-widest">Securely Upload</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

</div>

@push('scripts')
<script>
function checkinBoard(rows) {
    const TITLES = { missing: 'Not checked in', review: 'Needs review', verified: 'Verified', all: 'All clients' };
    const has = s => (rows || []).some(r => r.state === s);
    return {
        rows: rows || [], q: '', prog: 'all', page: 1, per: 25,
        f: has('missing') ? 'missing' : (has('review') ? 'review' : 'verified'),
        set(f) { this.f = this.f === f ? 'all' : f; this.page = 1; },
        get title() { return TITLES[this.f] || 'Clients'; },
        get filtered() {
            const q = this.q.trim().toLowerCase();
            return this.rows.filter(r => (this.f === 'all' || r.state === this.f)
                && (this.prog === 'all' || r.program === this.prog)
                && (!q || (r.client + ' ' + (r.caregiver || '')).toLowerCase().includes(q)));
        },
        get pages() { return Math.max(1, Math.ceil(this.filtered.length / this.per)); },
        get paged() { const p = Math.min(this.page, this.pages); return this.filtered.slice((p - 1) * this.per, p * this.per); },
    };
}

function liveInBoard(rows, csrf) {
    const TABS = [
        ['action', 'Needs action', 'Something is on us: nothing sent, no approval on file, expired, or a same-address match to review. The caregiver clocks in until it\'s approved.'],
        ['waiting', 'Waiting on reply', 'Sent to the approver. The AI follows up at 7 and 14 days; red after 14 days with no answer.'],
        ['renew', 'Renew soon', 'Approved, but it expires in the next 30 days. Send the renewal now so there\'s no gap.'],
        ['denied', 'Denied', 'The approver said no. The caregiver clocks in for every visit.'],
        ['approved', 'Exempt', 'Approved and current. No clock-in needed until the renewal date.'],
        ['all', 'All', 'Every live-in, filed, flagged-exempt or same-address pair.'],
    ];
    return {
        rows, csrf, tabs: TABS, tab: 'action', prog: 'all', q: '', cur: null,
        match(r) {
            if (this.prog !== 'all' && r.program !== this.prog) return false;
            const q = this.q.trim().toLowerCase();
            return !q || (r.client + ' ' + r.caregiver).toLowerCase().includes(q);
        },
        count(t) { return this.rows.filter(r => (t === 'all' || r.group === t) && this.match(r)).length; },
        list() {
            return this.rows.filter(r => (this.tab === 'all' || r.group === this.tab) && this.match(r))
                .sort((a, b) => (b.days ?? -1) - (a.days ?? -1));
        },
        tabLabel() { return (TABS.find(t => t[0] === this.tab) || TABS[0])[1]; },
        tabDesc() { return (TABS.find(t => t[0] === this.tab) || TABS[0])[2]; },
        tone(r) { return { no_proof: 'r', not_sent: 'r', expired: 'r', address: 'a', waiting: 'a', renew: 'a', denied: 'm', approved: 'g' }[r.state] || 'm'; },
        ageTone(r) { if (r.days === null) return ''; return r.days > 14 ? 'r' : (r.days > 7 ? 'a' : ''); },
        btnLabel(r) { return { no_proof: 'Add approval', not_sent: 'Send request', address: 'Review', expired: 'Send renewal', waiting: 'Record answer', renew: 'Send renewal', denied: 'View', approved: 'View' }[r.state] || 'View'; },
        btnTone(r) { return r.group === 'action' ? 'pri' : (r.group === 'renew' ? 'amb' : ''); },
        open(r) { this.cur = r; },
        close() { this.cur = null; },
        today() { const d = new Date(); return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); },
        plus6(s) { if (!s) return ''; const d = new Date(s + 'T12:00:00'); d.setMonth(d.getMonth() + 6); return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); },
    };
}

function docInbox(queue, missing) {
    return {
        queue: queue || [], missing: missing || [], who: 'all',
        selectedPeople: [], showAllQueue: false, drawer: null,
        get queueShown() { return this.showAllQueue ? this.queue : this.queue.slice(0, 8); },
        get selectedDocIds() {
            const ids = [];
            this.queue.forEach(p => { if (this.selectedPeople.includes(p.key)) p.docs.forEach(d => ids.push(d.id)); });
            return ids;
        },
        togglePerson(k) { this.selectedPeople = this.selectedPeople.includes(k) ? this.selectedPeople.filter(x => x !== k) : [...this.selectedPeople, k]; },
        get missingShown() { return this.missing.filter(p => this.who === 'all' || p.kind === this.who); },
        open(p) { this.drawer = p; },
    };
}

function documentHub(docs) {
    return {
        docs: docs || [], q: '', type: 'all', page: 1, perPage: 12,
        get filtered() {
            const s = this.q.trim().toLowerCase();
            return this.docs.filter(d => {
                const typeOk = this.type === 'all' || (d.subject_type || '').toLowerCase() === this.type;
                const searchOk = !s || (d.name + ' ' + d.subject + ' ' + d.category + ' ' + d.status + ' ' + d.subject_type).toLowerCase().includes(s);
                return typeOk && searchOk;
            });
        },
        get totalPages() { return Math.max(1, Math.ceil(this.filtered.length / this.perPage)); },
        get paginated() { const start = (this.page - 1) * this.perPage; return this.filtered.slice(start, start + this.perPage); },
    };
}
</script>
@endpush
@endsection
