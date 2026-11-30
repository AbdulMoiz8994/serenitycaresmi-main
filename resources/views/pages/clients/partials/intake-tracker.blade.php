{{-- ════════ Clients → Pending → Intake Tracker (Sep 2026) ════════
     Rows come from App\Services\Intake\IntakeTrackerService (read-only view
     over the chart's onboarding steps, faxes, documents, contacts and notes).
     Actions post to the chart's existing endpoints. --}}
<div class="it" x-data="intakeTracker(@js($itRows), @js(csrf_token()))" @keydown.escape.window="close()">

    <section class="it-pipe" aria-label="Pending stages">
        <template x-for="(s, i) in stages" :key="i">
            <button type="button" class="it-stage" :class="stage === i && 'on'" @click="pickStage(i)" :aria-pressed="stage === i">
                <span class="k" x-text="(i + 1) + ' · ' + s.d"></span>
                <span class="n" x-text="inStage(i).length"></span>
                <b x-text="s.n"></b>
                <span class="sub">
                    <template x-if="inStage(i).length === 0"><span>—</span></template>
                    <template x-if="inStage(i).length > 0">
                        <span><span :class="usIn(i) ? 'hot' : ''" x-text="usIn(i) ? usIn(i) + ' on us' : 'none on us'"></span><template x-if="stuckIn(i)"><span> · <span class="bad" x-text="stuckIn(i) + ' stuck'"></span></span></template></span>
                    </template>
                </span>
            </button>
        </template>
    </section>

    <div class="it-bar">
        <div class="it-seg" role="group" aria-label="Waiting on">
            <span class="lab">Waiting on</span>
            <template x-for="w in woList" :key="w.k">
                <button type="button" :class="wo === w.k && 'on'" @click="wo = w.k"><span x-text="w.n"></span> <em x-text="woCount(w.k)"></em></button>
            </template>
        </div>
        <div class="it-seg" role="group" aria-label="Program">
            <template x-for="p in [['all','All programs'],['DHS','DHS'],['MICH','MICH / ICO']]" :key="p[0]">
                <button type="button" :class="pg === p[0] && 'on'" @click="pg = p[0]" x-text="p[1]"></button>
            </template>
        </div>
        <input class="it-search" type="search" x-model="q" placeholder="Search client, doctor, ASW…" aria-label="Search pending clients">
    </div>

    <div class="it-quick" aria-label="Quick lists">
        <span class="lab">Quick lists</span>
        <template x-for="x in quick" :key="x.k">
            <button type="button" class="it-ql" :class="[x.cls, ql === x.k ? 'on' : '']" @click="pickQuick(x.k)" :disabled="!quickCount(x) && ql !== x.k">
                <span x-text="x.n"></span> <i x-text="quickCount(x)"></i>
            </button>
        </template>
    </div>

    <section class="it-list">
        <div class="it-lh">
            <div><h2 x-text="heading()"></h2><p x-text="visible().length + (visible().length === 1 ? ' client' : ' clients') + ' · items on us first, then longest waiting'"></p></div>
            <button type="button" class="it-clear" x-show="filtered()" @click="clearAll()">Clear filters</button>
        </div>
        <div class="it-tw">
            <table class="it-t">
                <thead><tr><th>Client</th><th>Stage</th><th>What's pending</th><th>Waiting on</th><th>Days pending</th><th class="r">Next step</th></tr></thead>
                <tbody>
                    <template x-for="r in visible()" :key="r.id">
                        <tr class="row" tabindex="0" @click="open(r)" @keydown.enter="open(r)">
                            <td>
                                <div class="it-who">
                                    <template x-if="r.photo"><img class="it-av" :src="r.photo" alt=""></template>
                                    <template x-if="!r.photo"><span class="it-av i" x-text="r.initials"></span></template>
                                    <div><b x-text="r.name"></b><small><span x-show="r.ssn_last4" class="it-prog" style="background:#EEF2FF;color:#3730A3" x-text="'SSN •••-••-' + r.ssn_last4"></span><span class="it-prog" :class="r.program" x-text="r.program_display || r.program"></span><span x-text="(r.county || '—') + ' · ' + (r.caregiver || 'no caregiver yet')"></span></small></div>
                                </div>
                            </td>
                            <td>
                                <div class="it-stg">
                                    <div class="it-segs" aria-hidden="true"><template x-for="k in 5" :key="k"><span :class="k - 1 < r.stage ? 'd' : (k - 1 === r.stage ? 'c' : '')"></span></template></div>
                                    <small><b x-text="stages[r.stage].n"></b> · step <span x-text="r.step_no"></span> of <span x-text="r.step_total"></span></small>
                                </div>
                            </td>
                            <td class="it-pend">
                                <b x-text="r.title"></b>
                                <small x-text="r.detail"></small>
                                <template x-if="r.note"><small class="it-note">Note · <span x-text="r.note.at + ' · ' + r.note.by + ': ' + r.note.body"></span></small></template>
                                <template x-if="r.tags.length"><div class="it-tags"><template x-for="t in r.tags" :key="t[0]"><span class="it-tag" :class="t[1]" x-text="t[0]"></span></template></div></template>
                            </td>
                            <td><span class="it-wo" :class="r.wo === 'us' && 'us'" x-text="woLong(r.wo)"></span></td>
                            <td class="it-time">
                                <b x-text="r.pend_days === null ? 'Not sent to DHS yet' : r.pend_days + (r.pend_days === 1 ? ' day' : ' days')"></b>
                                <small x-show="r.pend_days !== null" x-text="r.pend_from"></small>
                                <template x-if="r.clock !== null"><div class="it-clock"><span class="bar"><i :class="r.clock >= 40 ? 'bad' : (r.clock >= 30 ? 'warn' : '')" :style="'width:' + Math.min(100, r.clock / 45 * 100) + '%'"></i></span><small x-text="'Day ' + r.clock + ' of 45'"></small></div></template>
                                <small class="it-age" :class="r.days >= 14 ? 'bad' : (r.days >= 7 ? 'warn' : '')" x-text="r.days + (r.days === 1 ? ' day' : ' days') + ' at this step'"></small>
                            </td>
                            <td class="r"><button type="button" class="it-btn sm" :class="r.wo === 'us' && 'pri'" @click.stop="open(r)" x-text="r.action.label"></button></td>
                        </tr>
                    </template>
                    <tr x-show="visible().length === 0"><td colspan="6" class="it-empty"><b>Nothing here</b><span x-text="rows.length ? 'No pending client matches these filters.' : 'No pending clients right now.'"></span></td></tr>
                </tbody>
            </table>
        </div>
    </section>

    {{-- Drawer --}}
    <div class="it-scrim" x-show="cur" x-cloak @click="close()"></div>
    <aside class="it-drawer" x-show="cur" x-cloak role="dialog" aria-modal="true" aria-labelledby="it-d-name">
        <template x-if="cur">
            <div class="in">
                <div class="dh">
                    <template x-if="cur.photo"><img class="it-av" :src="cur.photo" alt=""></template>
                    <template x-if="!cur.photo"><span class="it-av i" x-text="cur.initials"></span></template>
                    <div><h3 id="it-d-name"><span x-text="cur.name"></span><template x-if="cur.ssn_last4"><span class="it-prog" style="background:#EEF2FF;color:#3730A3;margin-left:8px" x-text="'SSN •••-••-' + cur.ssn_last4"></span></template></h3><p><span class="it-prog" :class="cur.program" x-text="cur.program_display || cur.program"></span><span x-text="[cur.payer, cur.county ? cur.county + ' County' : null].filter(Boolean).join(' · ')"></span></p></div>
                    <button class="dx" type="button" @click="close()" aria-label="Close">×</button>
                </div>
                <div class="db">
                    <div class="it-now">
                        <span class="eb">Pending right now · <span x-text="stages[cur.stage].n"></span>, step <span x-text="cur.step_no"></span> of <span x-text="cur.step_total"></span></span>
                        <div class="t" x-text="cur.title"></div>
                        <p x-text="cur.detail"></p>
                        <div class="row">
                            <span class="it-wo" :class="cur.wo === 'us' && 'us'" x-text="cur.wo === 'us' ? 'On us: our move' : 'Waiting on ' + woLong(cur.wo).toLowerCase()"></span>
                            <template x-for="t in cur.tags" :key="t[0]"><span class="it-tag" :class="t[1]" x-text="t[0]"></span></template>
                        </div>

                        {{-- The one next action --}}
                        <div class="it-act">
                            <template x-if="cur.action.type === 'post'">
                                <form method="POST" :action="cur.urls[cur.action.url]">
                                    <input type="hidden" name="_token" :value="csrf">
                                    <button type="submit" class="it-btn pri" x-text="cur.action.label"></button>
                                </form>
                            </template>
                            <template x-if="cur.action.type === 'county'">
                                <form method="POST" :action="cur.urls.fax_county" class="it-inline">
                                    <input type="hidden" name="_token" :value="csrf">
                                    <label>County office fax<input type="tel" name="recipient_fax" required placeholder="(313) 555-0000" :value="cur.county_fax || ''"></label>
                                    <button type="submit" class="it-btn pri">Fax to county</button>
                                    <a class="it-link" x-show="!cur.county_fax" :href="cur.urls.directory">Add this county's office to the Directory</a>
                                </form>
                            </template>
                            <template x-if="cur.action.type === 'assess'">
                                <form method="POST" :action="cur.urls.assess" class="it-inline">
                                    <input type="hidden" name="_token" :value="csrf">
                                    <label><span x-text="cur.program === 'MICH' ? 'Health Risk Assessment date' : 'Assessment date'"></span><input type="date" name="date" :value="cur.assess_iso || ''" required></label>
                                    <button type="submit" class="it-btn pri">Save date</button>
                                </form>
                            </template>
                            <template x-if="cur.action.type === 'mark'">
                                <button type="button" class="it-btn pri" :disabled="busy" @click="markDone(cur)" x-text="busy ? 'Saving…' : 'Mark “' + cur.step_label + '” done'"></button>
                            </template>
                            <template x-if="cur.action.type === 'activate'">
                                <div class="it-confirm">
                                    <button type="button" class="it-btn pri" x-show="!confirming" @click="confirming = true">Activate client</button>
                                    <div x-show="confirming"><p>This marks the last step done and sets the client to <b>Active</b>.</p><div class="row"><button type="button" class="it-btn" @click="confirming = false">Cancel</button><button type="button" class="it-btn pri" :disabled="busy" @click="markDone(cur)" x-text="busy ? 'Activating…' : 'Yes, activate'"></button></div></div>
                                </div>
                            </template>
                            <template x-if="cur.action.type === 'note'">
                                <button type="button" class="it-btn pri" @click="focusNote(cur.action.label === 'Log a call' ? 'Called ' : 'Followed up: ')" x-text="cur.action.label"></button>
                            </template>
                            <template x-if="cur.action.type === 'contacts'">
                                <a class="it-btn pri" :href="cur.urls.contacts">Add PCP fax on the chart</a>
                            </template>
                            <template x-if="cur.action.type === 'docs'">
                                <a class="it-btn pri" :href="cur.urls.docs">Open documents</a>
                            </template>
                            <template x-if="cur.action.type === 'chart'">
                                <a class="it-btn pri" :href="cur.urls.chart" x-text="cur.action.label"></a>
                            </template>
                            <template x-if="cur.can_mark && cur.action.type !== 'mark'">
                                <button type="button" class="it-btn" :disabled="busy" @click="markDone(cur)">Mark step done</button>
                            </template>
                        </div>
                        <p class="it-err" x-show="err" x-text="err"></p>
                    </div>

                    <div>
                        <span class="eb">Notes</span>
                        <form method="POST" :action="cur.urls.note" class="it-noteform">
                            <input type="hidden" name="_token" :value="csrf">
                            <textarea name="body" rows="2" required maxlength="2000" x-ref="note" placeholder="e.g. Called Dr. Haddad's office, they'll fax it back Friday"></textarea>
                            <button type="submit" class="it-btn sm">Save note</button>
                        </form>
                        <ul class="it-notes" x-show="cur.notes.length">
                            <template x-for="(n, k) in cur.notes" :key="k"><li><span x-text="n.body"></span><small x-text="n.by + ' · ' + n.at"></small></li></template>
                        </ul>
                    </div>

                    <div x-show="cur.activity.length">
                        <span class="eb">Faxes &amp; requests</span>
                        <ul class="it-act-log"><template x-for="(a, k) in cur.activity" :key="k"><li><span x-text="a.what"></span><small x-text="a.at + ' · ' + a.status"></small></li></template></ul>
                    </div>

                    <div>
                        <span class="eb" x-text="cur.program + ' client packet'"></span>
                        <ul class="it-miss"><template x-for="p in cur.packet" :key="p.name"><li :class="p.ok && 'ok'" x-text="p.name + (p.ok ? '' : ' — missing')"></li></template></ul>
                    </div>

                    <div>
                        <span class="eb">Contacts &amp; dates</span>
                        <div class="it-kv">
                            <template x-for="(ct, k) in cur.contacts" :key="'c' + k"><div class="kvr"><span x-text="ct.role"></span><b><span x-text="ct.name"></span><small x-text="ct.line"></small></b></div></template>
                            <template x-for="(v, k) in cur.dates" :key="'d' + k"><div class="kvr"><span x-text="k"></span><b x-text="v"></b></div></template>
                            <div class="kvr"><span>Caregiver</span><b x-text="cur.caregiver || 'Not linked yet'"></b></div>
                        </div>
                    </div>

                    <div>
                        <span class="eb" x-text="cur.program + ' steps'"></span>
                        <ul class="it-steps">
                            <template x-for="(s, k) in cur.steps" :key="k">
                                <li :class="stepCls(s, k)">
                                    <template x-if="k === 0 || cur.steps[k - 1].stage !== s.stage"><span class="sh" x-text="(s.stage + 1) + ' · ' + stages[s.stage].n"></span></template>
                                    <div class="st"><i></i><div><span x-text="s.label"></span><small x-text="s.sub"></small></div><span class="dt" x-text="s.status === 'complete' ? ('Done' + (s.when ? ' ' + s.when : '')) : (s.status === 'n_a' ? 'N/A' : (k === cur.step_index ? cur.days + ' days' : ''))"></span></div>
                                </li>
                            </template>
                        </ul>
                    </div>
                </div>
                <div class="df"><button class="it-btn" type="button" @click="close()">Close</button><a class="it-btn" :href="cur.urls.chart">Open client chart</a></div>
            </div>
        </template>
    </aside>
</div>

<script>
function intakeTracker(rows, csrf) {
    return {
        rows, csrf,
        stages: [
            { n: 'Paperwork', d: 'Eligibility & application' },
            { n: 'Medical Needs', d: 'Form from the doctor' },
            { n: 'Submitted', d: 'County / plan & coordinator' },
            { n: 'Assessment', d: 'Date set & completed' },
            { n: 'Authorization', d: 'Time & Task / PA' },
        ],
        woList: [
            { k: 'all', n: 'Anyone' }, { k: 'us', n: 'Us' }, { k: 'doctor', n: 'Doctor' },
            { k: 'county', n: 'DHS / ASW' }, { k: 'plan', n: 'Insurer' }, { k: 'client', n: 'Client' },
        ],
        quick: [
            { k: 'mn-none', n: 'Medical Needs · not requested', cls: 'bad', f: r => r.mn === 'none' },
            { k: 'mn-faxed', n: 'Medical Needs · waiting on doctor', cls: 'warn', f: r => r.mn === 'faxed' },
            { k: 'mn-rec', n: 'Medical Needs · received, not sent', cls: '', f: r => r.mn === 'received' && !r.mn_sent_county && r.program === 'DHS' },
            { k: 'assess-week', n: 'Assessments this week', cls: 'warn', f: r => r.assess_week },
            { k: 'assess-none', n: 'No assessment date', cls: '', f: r => r.assess_open },
            { k: 'docs', n: 'Missing documents', cls: 'bad', f: r => r.missing.length > 0 },
            { k: 'day30', n: 'Past day 30 of 45', cls: 'warn', f: r => (r.clock || 0) >= 30 },
            { k: 'stuck', n: 'Stuck 14+ days', cls: 'bad', f: r => r.days >= 14 },
        ],
        stage: null, wo: 'all', pg: 'all', q: '', ql: null,
        cur: null, busy: false, err: '', confirming: false,

        base() {
            const q = this.q.trim().toLowerCase();
            return this.rows.filter(r => (this.pg === 'all' || r.program === this.pg)
                && (!q || [r.name, r.ssn_last4, r.title, r.detail, r.county, r.caregiver, ...(r.contacts || []).map(c => c.name)].filter(Boolean).join(' ').toLowerCase().includes(q)));
        },
        inStage(i) { return this.base().filter(r => r.stage === i); },
        usIn(i) { return this.inStage(i).filter(r => r.wo === 'us').length; },
        stuckIn(i) { return this.inStage(i).filter(r => r.days >= 14).length; },
        woCount(k) { const b = this.base().filter(r => this.stage === null || r.stage === this.stage); return k === 'all' ? b.length : b.filter(r => r.wo === k).length; },
        quickCount(x) { return this.base().filter(x.f).length; },
        visible() {
            let r = this.base();
            if (this.stage !== null) r = r.filter(x => x.stage === this.stage);
            if (this.wo !== 'all') r = r.filter(x => x.wo === this.wo);
            if (this.ql) { const x = this.quick.find(y => y.k === this.ql); r = r.filter(x.f); }
            return r;
        },
        pickStage(i) { this.stage = this.stage === i ? null : i; this.wo = 'all'; },
        pickQuick(k) { this.ql = this.ql === k ? null : k; if (this.ql) { this.stage = null; this.wo = 'all'; } },
        filtered() { return this.stage !== null || this.wo !== 'all' || this.ql || this.pg !== 'all' || this.q; },
        clearAll() { this.stage = null; this.wo = 'all'; this.pg = 'all'; this.q = ''; this.ql = null; },
        heading() {
            const p = [];
            if (this.stage !== null) p.push(this.stages[this.stage].n);
            if (this.wo !== 'all') p.push('waiting on ' + this.woLong(this.wo).toLowerCase());
            if (this.ql) p.push(this.quick.find(x => x.k === this.ql).n);
            if (this.pg !== 'all') p.push(this.pg);
            if (!p.length) return 'All pending';
            const s = p.join(' · ');
            return s.charAt(0).toUpperCase() + s.slice(1);
        },
        woLong(k) { return ({ us: 'On us', doctor: 'Doctor', county: 'DHS / ASW', plan: 'Insurer / coordinator', client: 'Client' })[k] || 'On us'; },
        stepCls(s, k) { return (s.status === 'complete' || s.status === 'n_a') ? 'd' : (k === this.cur.step_index ? 'c' : ''); },
        open(r) { this.cur = r; this.err = ''; this.confirming = false; this.$nextTick(() => this.$root.querySelector('.it-drawer .dx')?.focus()); },
        close() { this.cur = null; this.confirming = false; },
        focusNote(prefix) { const t = this.$refs.note; if (!t) return; if (!t.value) t.value = prefix; t.focus(); t.setSelectionRange(t.value.length, t.value.length); },
        async markDone(r) {
            this.busy = true; this.err = '';
            try {
                const res = await fetch(r.urls.step, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrf, 'X-Requested-With': 'XMLHttpRequest' },
                    body: JSON.stringify({ step_index: r.step_index, status: 'complete' }),
                });
                const j = await res.json().catch(() => ({}));
                if (!res.ok || j.success === false) throw new Error(j.message || 'Could not save the step.');
                const u = new URL(window.location.href); u.searchParams.set('tab', 'pending'); u.searchParams.set('view', 'tracker');
                window.location.href = u.toString();
            } catch (e) { this.err = e.message; this.busy = false; }
        },
    };
}
</script>
