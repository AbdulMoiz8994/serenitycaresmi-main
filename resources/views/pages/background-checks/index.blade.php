@extends('layouts.app')

@section('content')
@php
    $ico = [
        'alert' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 4 2.8 19.5h18.4z"/><path d="M12 10v4.5M12 17.2v.3"/></svg>',
        'clock' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/></svg>',
        'search' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="6.5"/><path d="M20 20l-4.2-4.2"/></svg>',
        'down' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 4v11M7 10l5 5 5-5M5 20h14"/></svg>',
    ];
    $bgMeta = [
        'recordBase' => url('/caregivers'),
        'bulkUrl' => route('background-checks.bulk-run'),
        'exportUrl' => route('background-checks.export'),
        'csrf' => csrf_token(),
        'today' => now()->toDateString(),
    ];
@endphp
<div class="vx-page vb" x-data="bgPage(@js($rows), @js($bgMeta))">

    <div class="vx-lhead">
        <div class="vb-titlewrap">
            <h1 class="vx-h1">Background Checks <button type="button" class="vb-info" @click.stop="info = !info" :aria-expanded="info ? 'true' : 'false'" aria-label="About the five checks">i</button></h1>
            <p class="vb-sub">Who is cleared to serve clients, and which check each caregiver is missing.</p>
            <div class="vb-infopop" x-show="info" x-cloak @click.outside="info = false">
                <b>The five checks</b>
                <ul>
                    <li><b>CHAMPS</b> Provider ID and association date on file. Once.</li>
                    <li><b>ICHAT</b> Every year, once a client is assigned. Reminder 30 days before it expires.</li>
                    <li><b>SAM.gov</b> Monthly, automatic on the 1st.</li>
                    <li><b>OIG</b> Monthly, automatic on the 1st.</li>
                    <li><b>Sex-offender registry</b> Monthly, automatic on the 1st.</li>
                </ul>
                <span>Fully cleared = all required checks done and no open flag. A flag never puts anyone on hold by itself; it must be reviewed within 7 days. Reminders go to Workflow Queues.</span>
            </div>
        </div>
        <div class="vx-acts">
            <a class="va-btn" :href="exportUrl">{!! $ico['down'] !!} Export list</a>
        </div>
    </div>

    @if($errors->any())
        <div class="vb-err" role="alert"><b>That didn't save.</b> @foreach($errors->all() as $e)<span>{{ $e }}</span>@endforeach</div>
    @endif

    <div class="vb-gtabs" role="tablist">
        <template x-for="G in ['active', 'pending']" :key="G">
            <button type="button" role="tab" :class="g === G && 'is-on'" :aria-selected="g === G ? 'true' : 'false'" @click="setG(G)">
                <span class="vb-gt-t" x-text="G === 'active' ? 'Active Caregivers' : 'Pending Caregivers'"></span>
                <b class="vb-gt-n" x-text="groupRows(G).length"></b>
                <small class="vb-gt-s" x-text="G === 'active' ? 'Serving an active client' : 'Onboarding or waiting on a client'"></small>
                <em class="vb-gt-bar">
                    <span class="vb-gtb">
                        <i class="k-ok" :style="'flex:' + stat(G).ok" x-show="stat(G).ok"></i>
                        <i class="k-fl" :style="'flex:' + stat(G).flag" x-show="stat(G).flag"></i>
                        <i class="k-mi" :style="'flex:' + stat(G).miss" x-show="stat(G).miss"></i>
                    </span>
                    <span class="vb-gtl"><b x-text="stat(G).ok + ' of ' + groupRows(G).length + ' fully cleared'"></b><span x-text="' · ' + stat(G).flag + (stat(G).flag === 1 ? ' flag' : ' flags') + ' · ' + stat(G).miss + ' missing a check'"></span></span>
                </em>
            </button>
        </template>
    </div>

    @if($monthly['missed'])
        <div class="vb-mline">
            <span class="vb-mi">{!! $ico['clock'] !!}</span>
            @if($monthly['state'] === 'waiting')
                <div><b>This month's automatic run is waiting for results.</b> <span>The screenings aren't connected yet, so the runs are queued. Last results {{ $monthly['last'] ?? 'never' }}.</span></div>
            @else
                <div><b>Automatic monthly run missed {{ $monthly['month'] }}.</b> <span>SAM.gov, OIG and the sex-offender registry last came back {{ $monthly['last'] ?? 'never' }}. Next automatic run {{ $monthly['next'] }}.</span></div>
            @endif
            <form method="POST" action="{{ route('background-checks.bulk-run') }}">
                @csrf
                <template x-for="r in groupRows(g)" :key="'m' + r.id"><input type="hidden" name="employee_ids[]" :value="r.id"></template>
                <button type="submit" class="va-btn va-btn-sm" x-text="'Run now for ' + groupRows(g).length"></button>
            </form>
        </div>
    @endif

    <div class="vb-flagbar" x-show="flags.length" x-cloak>
        <span class="vb-fic">{!! $ico['alert'] !!}</span>
        <div class="vb-ft"><b x-text="flags.length + (flags.length === 1 ? ' flag to review' : ' flags to review')"></b><span>Possible match. Review within 7 days; nothing is on hold until you decide.</span></div>
        <div class="vb-fl">
            <template x-for="r in flags" :key="'f' + r.id">
                <span class="vb-fp"><b x-text="r.name"></b><span x-text="' · ' + r.flag.label"></span><em class="vb-due" :class="r.flag.overdue_days && 'is-late'" x-text="r.flag.overdue_days ? 'overdue ' + r.flag.overdue_days + 'd' : 'review by ' + r.flag.review_by"></em><button type="button" class="va-btn va-btn-sm va-btn-pri" @click="open('flag', r)">Review</button></span>
            </template>
        </div>
    </div>

    <div class="vx-filters vb-filters">
        <span class="vb-flbl">Missing</span>
        <div class="vx-seg vb-seg" role="group" aria-label="Filter by check">
            <template x-for="F in FILTERS" :key="F.k">
                <button type="button" :class="f === F.k && 'is-on'" @click="f = F.k">
                    <span x-text="F.chip"></span>
                    <em class="vb-fc" :class="fcount(F.k) ? F.tone : ''" x-text="fcount(F.k)"></em>
                </button>
            </template>
        </div>
        <label class="vx-search">{!! $ico['search'] !!}<input type="search" x-model="q" placeholder="Search caregiver…" autocomplete="off"></label>
    </div>

    <section class="va-card vb-card">
        <div class="va-lh vb-lh">
            <h2 x-text="title"></h2><span x-text="'· ' + shown.length + (shown.length === 1 ? ' caregiver' : ' caregivers')"></span>
            <p class="vb-ld" x-text="desc"></p>
        </div>
        <div class="vx-tablewrap">
            <table class="vx-table va-table vb-table">
                <thead><tr><th>Caregiver</th><th>CHAMPS</th><th>ICHAT</th><th>SAM.gov</th><th>OIG</th><th>Sex-offender</th><th class="va-right">Next step</th></tr></thead>
                <tbody>
                    <template x-for="r in shown" :key="r.id">
                        <tr class="vx-row" @click="window.location = r.url">
                            <td><div class="vx-who"><template x-if="r.photo"><img class="vx-av" :src="r.photo" alt=""></template><template x-if="!r.photo"><span class="vx-av vx-av-i" x-text="r.initials"></span></template><div><b x-text="r.name"></b><span><em class="vb-hold" x-show="r.hold">On Hold</em><span x-text="r.why"></span></span></div></div></td>
                            <td :class="f === 'champs' && 'vb-hl'"><div class="vb-cell" :class="tone(r.champs.state)"><b x-text="r.champs.label"></b><span x-text="r.champs.sub"></span></div></td>
                            <td :class="f === 'ichat' && 'vb-hl'"><div class="vb-cell" :class="tone(r.ichat.state)"><b x-text="r.ichat.label"></b><span x-text="r.ichat.sub"></span></div></td>
                            <td :class="f === 'sam' && 'vb-hl'"><div class="vb-cell" :class="tone(r.sam.state)"><b x-text="r.sam.label"></b><span x-text="r.sam.sub"></span></div></td>
                            <td :class="f === 'oig' && 'vb-hl'"><div class="vb-cell" :class="tone(r.oig.state)"><b x-text="r.oig.label"></b><span x-text="r.oig.sub"></span></div></td>
                            <td :class="f === 'nsopw' && 'vb-hl'"><div class="vb-cell" :class="tone(r.nsopw.state)"><b x-text="r.nsopw.label"></b><span x-text="r.nsopw.sub"></span></div></td>
                            <td class="va-right" @click.stop>
                                <template x-if="next(r).kind === 'open'"><a class="va-btn va-btn-sm va-btn-ghost" :href="r.url">Open</a></template>
                                <template x-if="next(r).kind === 'run'">
                                    <form method="POST" :action="bulkUrl" class="vb-inl"><input type="hidden" name="_token" :value="csrf"><input type="hidden" name="employee_ids[]" :value="r.id"><button type="submit" class="va-btn va-btn-sm">Run now</button></form>
                                </template>
                                <template x-if="['open', 'run'].indexOf(next(r).kind) === -1"><button type="button" class="va-btn va-btn-sm va-btn-pri" @click="open(next(r).kind, r)" x-text="next(r).label"></button></template>
                            </td>
                        </tr>
                    </template>
                    <tr x-show="shown.length === 0"><td colspan="7" class="vx-empty"><b x-text="f === 'cleared' ? 'Nobody is fully cleared yet' : 'Nobody is missing this check'"></b><span x-text="f === 'cleared' ? 'Caregivers appear here once every required check is done.' : 'Every caregiver in this list is current.'"></span></td></tr>
                </tbody>
            </table>
        </div>
        <div class="vb-foot" x-text="g === 'active' ? 'Active = serving at least one active client. Caregivers with no client are inactive and not listed.' : 'Pending = onboarding, or assigned only to a client who isn\'t active yet. With no client assigned, ICHAT isn\'t needed yet; CHAMPS, SAM.gov and OIG still are.'"></div>
    </section>

    {{-- Drawer: one form per action, each saves for real --}}
    <template x-teleport="body">
        <div class="va-drawer-wrap" x-show="kind" x-cloak @keydown.escape.window="close()">
            <div class="va-scrim" @click="close()"></div>
            <aside class="va-drawer">
                {{-- Review a flag --}}
                <template x-if="kind === 'flag' && drawer">
                    <form method="POST" class="va-dform" :action="recordBase + '/' + drawer.id + '/checks/' + drawer.flag.type + '/review-flag'">
                        <input type="hidden" name="_token" :value="csrf">
                        <div class="va-dh"><div><h3 x-text="'Review flag · ' + drawer.name"></h3><p x-text="drawer.flag.label + ' possible match · since ' + drawer.flag.on"></p></div><button type="button" class="va-dx" @click="close()" aria-label="Close">×</button></div>
                        <div class="va-db"><div class="va-dstack">
                            <div class="vb-note info" x-text="drawer.hold ? drawer.name.split(' ')[0] + ' is already On Hold.' : drawer.name.split(' ')[0] + ' stays on the schedule while you review. Nothing is put on hold automatically.'"></div>
                            <div class="vb-cmp">
                                <div><span class="vb-eb">On the match</span><b x-text="drawer.flag.result"></b><template x-if="drawer.flag.report"><a class="vc-lk" :href="drawer.flag.report" target="_blank">Open the result</a></template><template x-if="!drawer.flag.report"><span>No result file attached</span></template></div>
                                <div><span class="vb-eb">On file for the caregiver</span><b x-text="drawer.name"></b><a class="vc-lk" :href="drawer.url">Open caregiver chart</a></div>
                            </div>
                            <div class="vb-note warn">A matching name isn't the same person. Compare the address and date of birth first. Your decision and your name are saved to Check History.</div>
                            <div class="va-fld"><label for="bg-flag-note">Note <small>optional</small></label><input id="bg-flag-note" type="text" name="note" maxlength="255" placeholder="e.g. different address and date of birth"></div>
                        </div></div>
                        <div class="va-df">
                            <button type="submit" name="decision" value="same" class="va-btn vb-danger">Same person · put on hold</button>
                            <button type="submit" name="decision" value="clear" class="va-btn va-btn-pri">Not the same person</button>
                        </div>
                    </form>
                </template>

                {{-- CHAMPS: Provider ID + association date --}}
                <template x-if="(kind === 'champs' || kind === 'pid') && drawer">
                    <form method="POST" class="va-dform" :action="recordBase + '/' + drawer.id + '/checks/record'" enctype="multipart/form-data">
                        <input type="hidden" name="_token" :value="csrf">
                        <input type="hidden" name="type" value="CHAMPS"><input type="hidden" name="status" value="Clear"><input type="hidden" name="back" value="bc">
                        <div class="va-dh"><div><h3 x-text="'CHAMPS · ' + drawer.name"></h3><p x-text="drawer.champs.label + ' · ' + drawer.champs.sub"></p></div><button type="button" class="va-dx" @click="close()" aria-label="Close">×</button></div>
                        <div class="va-db"><div class="va-dstack">
                            <div class="vb-note info">A caregiver passes CHAMPS once the Provider ID is on file. The association date sets when pay can start (the later of the case start and this date).</div>
                            <div class="va-fld"><label for="bg-pid">CHAMPS Provider ID</label><input id="bg-pid" type="text" name="provider_id" required maxlength="20" pattern="[A-Za-z0-9\-]+" inputmode="numeric" :value="drawer.pid_value || ''" placeholder="e.g. 3019988"></div>
                            <div class="va-fld"><label for="bg-assoc">Association date to the agency</label><input id="bg-assoc" type="date" name="association_date" required :max="today" :value="drawer.assoc_value || ''"></div>
                            <div class="va-fld"><label for="bg-cdate">Date verified</label><input id="bg-cdate" type="date" name="last_run" :max="today" :value="today"></div>
                            <div class="va-fld"><label for="bg-cfile">CHAMPS screenshot <small>optional</small></label><input id="bg-cfile" type="file" name="report" accept=".pdf,.jpg,.jpeg,.png"></div>
                            <div class="va-fld"><label for="bg-cnote">Note <small>optional</small></label><input id="bg-cnote" type="text" name="note" maxlength="255"></div>
                        </div></div>
                        <div class="va-df">
                            <a class="va-btn" :href="drawer.url">Open caregiver chart</a>
                            <button type="submit" class="va-btn va-btn-pri">Save Provider ID</button>
                        </div>
                    </form>
                </template>

                {{-- ICHAT: record the result --}}
                <template x-if="kind === 'ichat' && drawer">
                    <div class="va-dform">
                        <div class="va-dh"><div><h3 x-text="'ICHAT · ' + drawer.name"></h3><p x-text="'Michigan State Police criminal history · ' + drawer.ichat.label"></p></div><button type="button" class="va-dx" @click="close()" aria-label="Close">×</button></div>
                        <div class="va-db"><div class="va-dstack">
                            <ol class="vb-steps">
                                <li><i>1</i><div>Run the search on the State Police ICHAT site<small>Reason: Employment. The $10 fee is paid at checkout; the system never pays on its own.</small></div></li>
                                <li><i>2</i><div>Record the result here with the PDF<small>"No record found" = clear. Anything else is a possible match to review, never an automatic fail.</small></div></li>
                                <li><i>3</i><div>Renewal is set one year from the run date</div></li>
                            </ol>
                            <form method="POST" id="bg-ichat-form" :action="recordBase + '/' + drawer.id + '/checks/record'" enctype="multipart/form-data" class="va-dstack">
                                <input type="hidden" name="_token" :value="csrf"><input type="hidden" name="type" value="ICHAT"><input type="hidden" name="back" value="bc">
                                <div class="va-fld"><label for="bg-istat">Result</label><select id="bg-istat" name="status" required><option value="Clear">No record found (clear)</option><option value="Flagged">Record found (possible match)</option></select></div>
                                <div class="va-fld"><label for="bg-idate">Date run</label><input id="bg-idate" type="date" name="last_run" required :max="today" :value="today"></div>
                                <div class="va-fld"><label for="bg-ifile">ICHAT result PDF</label><input id="bg-ifile" type="file" name="report" required accept=".pdf,.jpg,.jpeg,.png"></div>
                                <div class="va-fld"><label for="bg-inote">Note <small>optional</small></label><input id="bg-inote" type="text" name="note" maxlength="255"></div>
                            </form>
                        </div></div>
                        <div class="va-df">
                            <form method="POST" :action="recordBase + '/' + drawer.id + '/checks/ICHAT/trigger'" class="vb-inl"><input type="hidden" name="_token" :value="csrf"><input type="hidden" name="back" value="bc"><button type="submit" class="va-btn">Queue for the agent</button></form>
                            <button type="submit" form="bg-ichat-form" class="va-btn va-btn-pri">Save ICHAT result</button>
                        </div>
                    </div>
                </template>
            </aside>
        </div>
    </template>
</div>

@push('scripts')
<script>
function bgPage(rows, meta) {
    const need = {
        flag: r => !!r.flag,
        champs: r => r.missing.indexOf('champs') !== -1,
        ichat: r => r.missing.indexOf('ichat') !== -1 || r.ichat_due,
        sam: r => r.missing.indexOf('sam') !== -1,
        oig: r => r.missing.indexOf('oig') !== -1,
        nsopw: r => r.missing.indexOf('nsopw') !== -1,
        cleared: r => r.cleared,
    };
    const FILTERS = [
        { k: 'flag', chip: 'Flags to review', t: 'Flags to review', tone: 'is-r', d: 'A possible match on a check. Compare before deciding. Nothing is put on hold automatically.' },
        { k: 'champs', chip: 'CHAMPS', t: 'Missing CHAMPS', tone: 'is-a', d: 'No CHAMPS Provider ID on file. Enter the Provider ID and association date to pass.' },
        { k: 'ichat', chip: 'ICHAT', t: 'ICHAT missing or due', tone: 'is-r', d: 'Has a client but no valid ICHAT, or it expires within 30 days. Caregivers without a client don\'t need ICHAT yet.' },
        { k: 'sam', chip: 'SAM.gov', t: 'Missing SAM.gov', tone: 'is-a', d: 'Runs automatically on the 1st. Listed only when a run was missed, never happened, or found a possible match.' },
        { k: 'oig', chip: 'OIG', t: 'Missing OIG', tone: 'is-a', d: 'Runs automatically on the 1st. Listed only when a run was missed, never happened, or found a possible match.' },
        { k: 'nsopw', chip: 'Sex-offender', t: 'Missing sex-offender registry', tone: 'is-a', d: 'Runs automatically on the 1st. Listed only when a run was missed, never happened, or found a possible match.' },
        { k: 'cleared', chip: 'Cleared', t: 'Cleared', tone: 'is-g', d: 'Every required check done and no open flag.' },
        { k: 'all', chip: 'All', t: '', d: 'Every caregiver in this list, most urgent first.' },
    ];
    const rank = r => r.flag ? 0 : (r.missing.indexOf('ichat') !== -1 ? 1 : (need.champs(r) ? 2 : (r.ichat_due ? 3 : (r.cleared ? 5 : 4))));
    return {
        rows: rows || [], g: 'active', f: 'flag', q: '', kind: null, drawer: null, info: false,
        FILTERS: FILTERS,
        recordBase: meta.recordBase, bulkUrl: meta.bulkUrl, csrf: meta.csrf, today: meta.today,
        init() {
            const p = new URLSearchParams(location.search);
            if (p.get('g') === 'pending') this.g = 'pending';
            if (FILTERS.some(x => x.k === p.get('f'))) this.f = p.get('f');
            else this.f = this.defaultF(this.g);
            this.$watch('g', () => this.sync());
            this.$watch('f', () => this.sync());
        },
        sync() { const u = new URL(location.href); u.searchParams.set('g', this.g); u.searchParams.set('f', this.f); history.replaceState(null, '', u); },
        groupRows(G) { return this.rows.filter(r => r.group === G); },
        stat(G) {
            const R = this.groupRows(G);
            const ok = R.filter(r => r.cleared).length, flag = R.filter(r => r.flag).length;
            return { ok: ok, flag: flag, miss: Math.max(0, R.length - ok - flag) };
        },
        setG(G) { this.g = G; this.f = this.defaultF(G); },
        // Open on Flags to review when this list has a flag; otherwise All.
        defaultF(G) { return this.groupRows(G).some(r => r.flag) ? 'flag' : 'all'; },
        get flags() { return this.groupRows(this.g).filter(r => r.flag); },
        fcount(k) { const R = this.groupRows(this.g); return k === 'all' ? R.length : R.filter(need[k]).length; },
        get F() { return FILTERS.find(x => x.k === this.f) || FILTERS.find(x => x.k === 'all'); },
        get title() { return this.f === 'all' ? (this.g === 'active' ? 'Active Caregivers' : 'Pending Caregivers') : this.F.t; },
        get desc() { return this.F.d; },
        get shown() {
            const q = this.q.trim().toLowerCase();
            return this.groupRows(this.g)
                .filter(r => (this.f === 'all' || need[this.f](r)) && (!q || r.name.toLowerCase().indexOf(q) !== -1))
                .sort((a, b) => rank(a) - rank(b) || b.assigned - a.assigned || a.name.localeCompare(b.name));
        },
        get exportUrl() { return meta.exportUrl + '?g=' + this.g + '&f=' + this.f; },
        tone(s) { return ({ pass: 'is-good', ok: 'is-good', notneeded: 'is-mute', overdue: 'is-warn', sub: 'is-warn', nopid: 'is-warn', queued: 'is-warn', due: 'is-warn' })[s] || 'is-crit'; },
        next(r) {
            const f = this.f;
            if (f === 'champs') return r.champs.state === 'flag' ? { kind: 'flag', label: 'Review flag' } : { kind: r.champs.state === 'nopid' ? 'pid' : 'champs', label: r.champs.state === 'nopid' ? 'Add Provider ID' : 'Enter Provider ID' };
            if (f === 'ichat') return r.ichat.state === 'flag' ? { kind: 'flag', label: 'Review flag' } : { kind: 'ichat', label: 'Record ICHAT' };
            if (f === 'sam') return r.sam.state === 'flag' ? { kind: 'flag', label: 'Review flag' } : { kind: 'run', label: 'Run now' };
            if (f === 'oig') return r.oig.state === 'flag' ? { kind: 'flag', label: 'Review flag' } : { kind: 'run', label: 'Run now' };
            if (f === 'nsopw') return r.nsopw.state === 'flag' ? { kind: 'flag', label: 'Review flag' } : { kind: 'run', label: 'Run now' };
            if (r.flag) return { kind: 'flag', label: 'Review flag' };
            if (r.missing.indexOf('ichat') !== -1) return { kind: 'ichat', label: 'Record ICHAT' };
            if (need.champs(r)) return { kind: r.champs.state === 'nopid' ? 'pid' : 'champs', label: r.champs.state === 'nopid' ? 'Add Provider ID' : 'Enter Provider ID' };
            if (r.ichat_due) return { kind: 'ichat', label: 'Renew ICHAT' };
            if (need.sam(r) || need.oig(r) || need.nsopw(r)) return { kind: 'run', label: 'Run now' };
            return { kind: 'open', label: 'Open' };
        },
        open(kind, r) { this.drawer = r; this.kind = kind; },
        close() { this.kind = null; this.drawer = null; },
    };
}
</script>
@endpush
@endsection
