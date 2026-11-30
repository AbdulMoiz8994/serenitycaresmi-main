{{-- Clients → Pending → Intake board (Oct 2026, Ali). Cards load as JSON from IntakeBoardController; every button posts one action id. --}}
<style>
.ib{--g:#0E4A3B;--g2:#17624E;--ink:#0F1F1A;--mut:#5B6B64;--line:#E3EAE6;--soft:#F7FAF8;--amb:#F2B33D;font-family:inherit;color:var(--ink)}
.ib *{box-sizing:border-box}
.ib button{font-family:inherit;transition:transform .12s ease,box-shadow .15s ease,background-color .15s ease,border-color .15s ease}
.ib button:not(:disabled):hover{transform:translateY(-1px);box-shadow:0 6px 16px rgba(14,74,59,.14)}
.ib button:disabled{cursor:not-allowed;opacity:.6}
.ib button:focus-visible,.ib input:focus-visible,.ib select:focus-visible{outline:3px solid var(--amb);outline-offset:2px}
.ib input,.ib select{font-family:inherit}
.ib-hero{background:linear-gradient(135deg,#0B3B2F 0%,#0E4A3B 55%,#17624E 100%);color:#fff;border-radius:22px;padding:26px 26px 80px;display:flex;flex-wrap:wrap;gap:16px;align-items:flex-end;justify-content:space-between}
.ib-hero h2{margin:0;font-size:30px;font-weight:800;letter-spacing:-.02em}
.ib-hero p{margin:6px 0 0;opacity:.85;font-size:15px}
.ib-stat{background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.18);border-radius:14px;padding:10px 16px;min-width:110px}
.ib-stat b{display:block;font-size:24px;font-weight:800;line-height:1}
.ib-stat span{font-size:13px;opacity:.8}
.ib-wrap{margin-top:-58px;padding:0 14px;display:flex;flex-direction:column;gap:16px}
.ib-tabs{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px}
@media (max-width:900px){.ib-tabs{grid-template-columns:repeat(2,minmax(0,1fr))}}
.ib-tab{display:flex;flex-direction:column;align-items:flex-start;gap:6px;text-align:left;padding:16px 18px;border-radius:18px;cursor:pointer;box-shadow:0 4px 14px rgba(15,31,26,.08);border:1px solid var(--line);background:#fff;color:var(--ink)}
.ib-tab .n{font-size:32px;font-weight:800;line-height:1}
.ib-tab .l{font-size:16px;font-weight:800}
.ib-tab .s{font-size:13px;opacity:.85;line-height:1.35}
.ib-panel{background:#fff;border:1px solid var(--line);border-radius:18px;padding:16px 18px;display:flex;flex-direction:column;gap:12px}
.ib-row{display:flex;flex-wrap:wrap;gap:12px;align-items:center}
.ib-lbl{width:92px;font-size:12px;font-weight:800;letter-spacing:.06em;text-transform:uppercase;color:var(--mut)}
.ib-seg{display:flex;flex-wrap:wrap;gap:4px;background:#F1F4F2;border-radius:12px;padding:4px}
.ib-seg button{display:flex;align-items:center;gap:8px;padding:9px 15px;border-radius:9px;border:0;cursor:pointer;font-size:14px;font-weight:700;background:transparent;color:#33433D}
.ib-seg button.on{background:var(--g);color:#fff}
.ib-cnt{font-size:12px;font-weight:800;padding:2px 8px;border-radius:999px;background:#fff;color:var(--mut)}
.ib-seg button.on .ib-cnt{background:rgba(255,255,255,.22);color:#fff}
.ib-chip{display:flex;align-items:center;gap:8px;padding:6px 12px 6px 6px;border-radius:999px;cursor:pointer;font-size:14px;font-weight:700;border:1.5px solid var(--line);background:#fff;color:var(--ink);min-height:40px}
.ib-chip.nonum{padding-left:14px}
.ib-chip.on{border-color:var(--g);background:#E6F2EC}
.ib-chip i{font-style:normal;width:26px;height:26px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:13px;font-weight:800;background:#EDF1EF;color:#33433D}
.ib-chip.on i{background:var(--g);color:#fff}
.ib-chip em{font-style:normal;font-size:12px;font-weight:800;padding:2px 8px;border-radius:999px;background:#F1F4F2;color:var(--mut)}
.ib-chip.on em{background:var(--g);color:#fff}
.ib-search{flex:1 1 260px;max-width:360px;min-width:200px;padding:11px 14px;border-radius:12px;border:1px solid #D5DED9;font-size:15px}
.ib-card{position:relative;overflow:hidden;background:#fff;border-radius:22px;padding:20px 22px 20px 28px;display:flex;flex-direction:column;gap:13px;border:1px solid var(--line);box-shadow:0 2px 6px rgba(15,31,26,.05)}
.ib-accent{position:absolute;left:0;top:0;bottom:0;width:6px}
.ib-av{flex:none;width:50px;height:50px;border-radius:16px;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:18px}
.ib-name{font-weight:800;font-size:22px}
.ib-pill{padding:4px 10px;border-radius:999px;font-size:13px;font-weight:800}
.ib-steps{list-style:none;margin:0;padding:0;display:flex;gap:4px;flex-wrap:wrap;justify-content:flex-end}
.ib-steps li{display:flex;align-items:center;gap:6px;padding:4px 10px 4px 4px;border-radius:999px;font-size:12px;font-weight:700;background:#fff;color:#7A8A83;border:1px solid var(--line)}
.ib-steps li b{width:20px;height:20px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:11px;background:#EDF1EF;color:#7A8A83}
.ib-steps li.done{background:#E6F2EC;color:var(--g);border-color:#CFE4DA}.ib-steps li.done b{background:var(--g);color:#fff}
.ib-steps li.now{background:#FCEFD0;color:#3A2800;border-color:var(--amb)}.ib-steps li.now b{background:var(--amb);color:#3A2800}
.ib-bar{width:100%;max-width:420px;height:6px;border-radius:999px;background:#EDF1EF;overflow:hidden}
.ib-bar div{height:100%;border-radius:999px;background:linear-gradient(90deg,#17624E,#2FA37F)}
.ib-clock{padding:6px 11px;border-radius:999px;font-size:13px;font-weight:700}
.t-gray{background:#F1F4F2;color:#33433D}.t-amber{background:#FCEFD0;color:#5A3E00}.t-red{background:#F8E1DD;color:#8A2A1F}.t-green{background:#E6F2EC;color:#0E4A3B}.t-blue{background:#E7EEF8;color:#1E4E8C}.t-purple{background:#EEE9F6;color:#4C2E83}.t-orange{background:#FBEAE3;color:#8A3A17}
.ib-why{display:flex;gap:10px;align-items:center;padding:11px 14px;border-radius:12px;font-size:15px;font-weight:700}
.ib-body{display:flex;flex-wrap:wrap;gap:16px;align-items:stretch}
.ib-now{flex:999 1 420px;min-width:0;background:var(--soft);border:1px solid var(--line);border-radius:16px;padding:16px 18px;display:flex;flex-direction:column;gap:8px}
.ib-kick{font-size:12px;font-weight:800;letter-spacing:.06em;text-transform:uppercase;color:var(--mut)}
.ib-say{font-size:18px;font-weight:700;line-height:1.4}
.ib-acts{flex:1 1 320px;display:flex;flex-direction:column;gap:10px;justify-content:center}
.ib-big{width:100%;padding:17px;border-radius:14px;border:0;font-size:17px;font-weight:800;cursor:pointer;min-height:60px;color:#fff;background:var(--g)}
.ib-big.amber{background:#0F766E}.ib-big.red{background:#9A3B2E}
.ib-line{width:100%;padding:12px 14px;border-radius:12px;border:1.5px solid #C9D4CE;background:#fff;color:var(--ink);font-size:15px;font-weight:800;cursor:pointer}
.ib-hint{font-size:13px;color:var(--mut);text-align:center;margin-top:-4px}
.ib-form{display:flex;flex-direction:column;gap:8px;padding:14px;border-radius:14px;background:var(--soft);border:1px dashed #C9D4CE}
.ib-form.main{background:#E6F2EC;border:1.5px solid #9CCBB6}
.ib-form input[type=text],.ib-form input[type=tel],.ib-form input[type=email],.ib-form input[type=date]{padding:11px 12px;border-radius:12px;border:1px solid #C9D4CE;font-size:15px;min-width:0}
.ib-fbtn{padding:11px 16px;border-radius:12px;font-size:15px;font-weight:800;cursor:pointer;border:1.5px solid var(--g);background:#fff;color:var(--g)}
.ib-form.main .ib-fbtn{border:0;background:var(--g);color:#fff}
.ib-ai li{display:flex;gap:10px;align-items:center;font-size:15px}
.ib-ai li b{flex:none;width:24px;height:24px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:12px;background:#E3EAE6;color:var(--mut)}
.ib-ai li.done b{background:var(--g);color:#fff}.ib-ai li.now b{background:var(--amb);color:#3A2800;animation:ibpulse 1.2s infinite}
.ib-ai li.done span,.ib-ai li.now span{font-weight:700}.ib-ai li.todo span{color:var(--mut)}
@keyframes ibpulse{0%{box-shadow:0 0 0 0 rgba(242,179,61,.6)}70%{box-shadow:0 0 0 8px rgba(242,179,61,0)}100%{box-shadow:0 0 0 0 rgba(242,179,61,0)}}
.ib-worker{display:flex;gap:12px;align-items:center;background:#fff;border:1px solid #DCE6E1;border-radius:12px;padding:10px 12px;margin-top:4px}
.ib-notes{border-top:1px solid #EDF1EF;padding-top:13px;display:flex;flex-direction:column;gap:8px}
.ib-note{display:flex;gap:12px;padding:10px 0}
.ib-note+.ib-note{border-top:1px solid #EDF1EF}
.ib-nav{flex:none;width:32px;height:32px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:800}
.ib-link{border:0;background:none;padding:6px 0;color:var(--g);font-weight:700;font-size:14px;cursor:pointer;text-decoration:underline}
.ib-tag{font-size:12px;font-weight:700;color:var(--mut);background:#EDF1EF;padding:2px 8px;border-radius:999px}
.ib-toast{position:fixed;left:50%;bottom:28px;transform:translateX(-50%);background:#0F1F1A;color:#fff;padding:14px 20px;border-radius:14px;font-size:15px;font-weight:600;box-shadow:0 10px 30px rgba(0,0,0,.25);z-index:80;max-width:90vw}
.ib-toast.bad{background:#8A2A1F}
.ib-modal{position:fixed;inset:0;background:rgba(15,31,26,.45);z-index:70;display:flex;align-items:center;justify-content:center;padding:16px}
.ib-drawer{position:fixed;inset:0;background:rgba(15,31,26,.35);z-index:70;display:flex;justify-content:flex-end}
.ib-empty{background:#fff;border:2px dashed #C9D4CE;border-radius:18px;padding:40px;text-align:center}
</style>

<script>
window.intakeBoard = function () {
    return {
        loading: true, error: '', cards: [], filter: 'us', program: 'all', step: '', q: '',
        busy: {}, run: {}, notesOpen: {}, note: {}, date: {}, file: {}, w: {}, champs: {}, editW: {}, moveTo: {},
        drawer: null, emailFor: null, toast: '', toastBad: false, tt: null,
        dataUrl: @json(route('intake-board.data')), actBase: @json(url('/intake-board')),
        csrf: (document.querySelector('meta[name="csrf-token"]') || {}).content || '',
        FLOWS: {
            DHS: [['paper', 'Paperwork'], ['mn', 'Medical Needs'], ['sd', 'Sent to DHS'], ['asw', 'Adult Services worker'], ['hv', 'Home visit'], ['tt', 'Time & Task']],
            MICH: [['paper', 'Paperwork'], ['cc', 'Case coordinator'], ['hra', 'HRA visit'], ['pa', 'Prior authorization']],
            DAAA: [['paper', 'Paperwork'], ['iw', 'Insurance worker'], ['ph', 'Plan HRA'], ['sdaaa', 'Sent to DAAA'], ['da', 'DAAA assessment'], ['dap', 'DAAA approval']]
        },
        PROG: { DHS: ['#E7EEF8', '#1E4E8C', '#3B74C4'], MICH: ['#EEE9F6', '#4C2E83', '#7B57C2'], ICO: ['#EEE9F6', '#4C2E83', '#7B57C2'], DAAA: ['#FBEAE3', '#8A3A17', '#D06A3A'], '—': ['#F1F4F2', '#33433D', '#7A8A83'] },
        WAIT: { us: 'To do today', doctor: 'Waiting for doctor', dhs: 'Waiting for DHS', plan: 'Waiting for plan', daaa: 'Waiting for DAAA', client: 'Waiting for client', done: 'Approved' },
        others: ['doctor', 'dhs', 'plan', 'daaa', 'client'],

        init() {
            try { const v = localStorage.getItem('ibFilter'); if (v) { this.filter = v; } } catch (e) {}
            this.load();
        },
        async load() {
            this.loading = true; this.error = '';
            try {
                const r = await fetch(this.dataUrl, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' });
                if (!r.ok) { throw new Error('HTTP ' + r.status); }
                const j = await r.json();
                this.cards = j.cards || [];
            } catch (e) { this.error = 'Could not load the pending clients (' + e.message + '). Refresh the page.'; }
            this.loading = false;
        },
        say(msg, bad) { this.toast = msg; this.toastBad = !!bad; clearTimeout(this.tt); this.tt = setTimeout(() => { this.toast = ''; }, 4200); },
        setFilter(k) { this.filter = k; try { localStorage.setItem('ibFilter', k); } catch (e) {} },
        inP(c, k) { return k === 'all' || c.program === k || (k === 'MICH' && (c.program === 'ICO' || c.program === '—')); },
        get live() { return this.cards.filter(c => !c.done && this.inP(c, this.program)); },
        get counts() {
            const l = this.live;
            return { us: l.filter(c => c.wait === 'us').length, others: l.filter(c => this.others.includes(c.wait)).length, stuck: l.filter(c => c.stuck).length, all: l.length };
        },
        get tabs() {
            return [
                ['us', 'To do today', 'Your move. Press the button on each card.', '⚡', '#F2B33D', '#3A2800'],
                ['others', 'Waiting for a reply', 'We did our part. Each card comes back on its follow-up day.', '⏳', '#1E4E8C', '#fff'],
                ['stuck', 'Stuck 2+ weeks', 'Same step for 14 days or more.', '⚠', '#9A3B2E', '#fff'],
                ['all', 'All pending', 'Everyone in intake.', '☰', '#0E4A3B', '#fff']
            ];
        },
        tabStyle(t) { return this.filter === t[0] ? 'background:' + t[4] + ';color:' + t[5] + ';border-color:transparent' : ''; },
        get programs() {
            return [['all', 'All', '#0E4A3B'], ['DHS', 'DHS', '#3B74C4'], ['MICH', 'MICH / ICO', '#7B57C2'], ['DAAA', 'DAAA', '#D06A3A']].map(p => ({
                k: p[0], label: p[1], dot: p[2], count: this.cards.filter(c => !c.done && this.inP(c, p[0])).length
            }));
        },
        get stepGroups() {
            const chip = (key, label, num) => ({ key, label, num, count: key ? this.live.filter(c => c.step === key).length : this.live.length });
            if (this.program === 'all') {
                return [
                    { label: 'Steps', color: '', chips: [chip('', 'All steps'), chip('paper', 'Paperwork', 1)] },
                    { label: 'DHS', color: '#1E4E8C', chips: this.FLOWS.DHS.slice(1).map((s, i) => chip(s[0], s[1], i + 2)) },
                    { label: 'MICH / ICO', color: '#4C2E83', chips: this.FLOWS.MICH.slice(1).map((s, i) => chip(s[0], s[1], i + 2)) },
                    { label: 'DAAA', color: '#8A3A17', chips: this.FLOWS.DAAA.slice(1).map((s, i) => chip(s[0], s[1], i + 2)) }
                ];
            }
            return [{ label: 'Steps', color: '', chips: [chip('', 'All steps')].concat(this.FLOWS[this.program].map((s, i) => chip(s[0], s[1], i + 1))) }];
        },
        urgency(c) { return (c.late ? 1000 : 0) + (c.overdue ? 400 : 0) + c.at_step * 2 + c.last_upd; },
        get shown() {
            const q = this.q.trim().toLowerCase();
            return this.cards.filter(c => {
                if (!this.inP(c, this.program)) { return false; }
                if (c.done) { return this.filter === 'all' || this.filter === 'us'; }
                if (this.filter === 'us' && c.wait !== 'us') { return false; }
                if (this.filter === 'others' && !this.others.includes(c.wait)) { return false; }
                if (this.filter === 'stuck' && !c.stuck) { return false; }
                if (this.step && c.step !== this.step) { return false; }
                if (q) {
                    const hay = (c.name + ' ' + c.sub + ' ' + (c.ssn_last4 || '') + ' ' + (c.worker ? c.worker.name : '')).toLowerCase();
                    if (!hay.includes(q)) { return false; }
                }
                return true;
            }).sort((a, b) => (a.done !== b.done ? (a.done ? 1 : -1) : (this.filter === 'others' ? b.last_upd - a.last_upd : this.urgency(b) - this.urgency(a))));
        },
        get listNote() {
            const n = this.shown.length;
            return { us: (n === 1 ? 'client needs' : 'clients need') + ' you today. Most urgent first.', others: 'waiting for a reply. Longest without an update first.', stuck: 'stuck at the same step for 14+ days.', all: 'pending clients.' }[this.filter];
        },
        get stats() {
            const l = this.cards.filter(c => !c.done);
            return [[l.length, 'Pending'], [l.filter(c => c.wait === 'us').length, 'To do today'], [l.filter(c => c.stuck).length, 'Stuck 2+ weeks']];
        },

        // ── card helpers ──
        accent(c) { return c.late || c.stuck ? '#C0574A' : (c.done ? '#0E4A3B' : (c.wait === 'us' ? '#F2B33D' : '#9DB8E0')); },
        prog(c, i) { return (this.PROG[c.program] || this.PROG['—'])[i]; },
        waitClass(c) { return c.done ? 't-green' : (c.wait === 'us' ? 't-amber' : 't-blue'); },
        whyClass(c) { return c.late || c.stuck ? 't-red' : (c.wait === 'us' ? 't-amber' : 't-blue'); },
        whyIcon(c) { return c.late || c.stuck ? '⚠' : (c.wait === 'us' ? '⚡' : '⏳'); },
        plural(n, w) { return n + ' ' + w + (n === 1 ? '' : 's'); },
        clocks(c) {
            if (c.done) { return [['✓ Approved', 't-green']]; }
            const out = [['At this step ' + this.plural(c.at_step, 'day'), c.at_step >= 14 ? 't-red' : (c.at_step >= 7 ? 't-amber' : 't-gray')]];
            if (c.due !== null) { out.push(c.overdue ? ['Follow-up due today', 't-amber'] : [c.due_label || ('Follow-up in ' + this.plural(c.due, 'day')), 't-blue']); }
            if (c.packet_biz !== null) { out.push(['Packet at DHS ' + this.plural(c.packet_biz, 'business day'), c.packet_biz > 5 ? 't-red' : (c.packet_biz >= 3 ? 't-amber' : 't-gray')]); }
            return out;
        },
        aiRows(c) {
            const r = this.run[c.id];
            const lines = r ? r.lines : (c.ai_lines || []);
            return lines.map((label, i) => ({ label, st: !r ? 'todo' : (i < r.i ? 'done' : (i === r.i ? 'now' : 'todo')), i }));
        },
        noteRows(c) { return this.notesOpen[c.id] ? c.notes : c.notes.slice(0, 3); },
        noteIni(n) { if (n.who === 'AI assistant') { return 'AI'; } const p = (n.who || '?').split(' '); return ((p[0] || '')[0] || '') + ((p[1] || '')[0] || ''); },
        formIsMain(c) { return c.form && (!c.main || c.main.length === 0); },
        showWForm(c) { return this.editW[c.id] || (c.form && c.form.type === 'worker'); },
        openEditW(c) { this.editW[c.id] = true; this.w[c.id] = { name: c.worker ? c.worker.name : '', phone: c.worker ? c.worker.phone : '', email: c.worker ? c.worker.email : '' }; },
        wv(c) { if (!this.w[c.id]) { this.w[c.id] = { name: '', phone: '', email: '' }; } return this.w[c.id]; },
        fv(c) { const key = 'f' + c.id + c.form.id; if (!this.w[key]) { const o = {}; (c.form.fields || []).forEach(f => { o[f.k] = f.v || ''; }); this.w[key] = o; } return this.w[key]; },
        async saveFields(c) {
            const v = this.fv(c);
            if ((c.form.fields || []).some(f => !String(v[f.k] || '').trim())) { this.say('Fill in every box first.', true); return; }
            if (await this.post(c, c.form.id, Object.assign({}, v), c.form.id === 'county_fax' ? ['Putting the packet together (cover sheet, DHS-390, MSA-4676, Medical Needs)', 'Staging the fax to the county office'] : ['Saving the doctor on the chart', 'Staging the Medical Needs fax'])) { delete this.w['f' + c.id + c.form.id]; }
        },
        replace(card) { if (!card) { return; } const i = this.cards.findIndex(x => x.id === card.id); if (i >= 0) { this.cards.splice(i, 1, card); } },
        get drawerCard() { return this.cards.find(c => c.id === this.drawer) || null; },
        get emailCard() { return this.cards.find(c => c.id === this.emailFor) || null; },

        // ── actions ──
        press(c, a) {
            if (a.link) { window.location.href = c.urls[a.link] || c.urls.chart; return; }
            if (a.email) { this.emailFor = c.id; return; }
            this.post(c, a.id, {}, a.lines || null);
        },
        async post(c, action, extra, lines) {
            if (this.busy[c.id]) { return; }
            this.busy[c.id] = true;
            let timer = null;
            if (lines && lines.length) {
                this.run[c.id] = { i: 0, lines };
                timer = setInterval(() => { const r = this.run[c.id]; if (r && r.i < r.lines.length - 1) { r.i++; } }, 700);
            }
            const started = Date.now();
            try {
                const fd = new FormData();
                fd.append('action', action);
                Object.keys(extra || {}).forEach(k => { if (extra[k] !== null && extra[k] !== undefined) { fd.append(k, extra[k]); } });
                const r = await fetch(this.actBase + '/' + c.id + '/act', { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': this.csrf, 'Accept': 'application/json' } });
                let j = {};
                try { j = await r.json(); } catch (e) { j = { ok: false, message: r.status === 419 ? 'Your session expired. Refresh the page.' : 'Server error (' + r.status + ').' }; }
                if (!j.message && j.errors) { j.message = Object.values(j.errors).flat()[0]; }
                const wait = lines && lines.length ? Math.max(0, lines.length * 700 - (Date.now() - started)) : 0;
                await new Promise(res => setTimeout(res, wait));
                if (j.card) { this.replace(j.card); }
                this.say(j.message || (j.ok ? 'Saved.' : 'Could not do that.'), !j.ok);
                return j.ok;
            } catch (e) {
                this.say('Network problem — nothing was saved. Try again.', true);
                return false;
            } finally {
                if (timer) { clearInterval(timer); }
                delete this.run[c.id];
                this.busy[c.id] = false;
            }
        },
        async upload(c) {
            const f = this.file[c.id];
            if (!f) { this.say('Choose the file first, then press Upload.', true); return; }
            if (await this.post(c, c.form.id, { file: f })) { this.file[c.id] = null; const el = document.getElementById('ibf' + c.id); if (el) { el.value = ''; } }
        },
        async saveDate(c) {
            if (!this.date[c.id]) { this.say('Pick the date first.', true); return; }
            if (await this.post(c, c.form.id, { date: this.date[c.id] })) { this.date[c.id] = ''; }
        },
        async saveWorker(c) {
            const v = this.wv(c);
            if (!v.name || v.name.trim().length < 3) { this.say('Type the worker\'s name first.', true); return; }
            const action = this.editW[c.id] ? 'edit_worker' : c.form.id;
            if (await this.post(c, action, { name: v.name, phone: v.phone, email: v.email })) { this.w[c.id] = { name: '', phone: '', email: '' }; this.editW[c.id] = false; }
        },
        async saveChamps(c) {
            const v = (this.champs[c.id] || '').trim();
            if (!/^\d{5,10}$/.test(v)) { this.say('A CHAMPS provider ID is 5–10 numbers.', true); return; }
            if (await this.post(c, c.form.id, { champs: v })) { this.champs[c.id] = ''; }
        },
        async saveNote(c) {
            const v = (this.note[c.id] || '').trim();
            if (!v) { this.say('Type the note first.', true); return; }
            if (await this.post(c, 'note', { body: v })) { this.note[c.id] = ''; }
        },
        async sendEmail() {
            const c = this.emailCard;
            if (!c || !c.email || c.email.blocked) { return; }
            if (await this.post(c, 'intro_email', {}, ['Staging the intro email to ' + c.worker.name, 'Caregiver CHAMPS ' + c.email.cg_id + ' · agency CHAMPS ' + c.email.agency_id])) { this.emailFor = null; }
        },
        async move(c) {
            const to = this.moveTo[c.id];
            if (!to) { this.say('Pick a step first.', true); return; }
            if (await this.post(c, 'move', { step: to })) { this.moveTo[c.id] = ''; }
        }
    };
};
</script>

<div class="ib" x-data="intakeBoard()" x-init="init()">
    <div class="ib-hero">
        <div>
            <h2>Pending clients</h2>
            <p>Open <b>To do today</b> and press the action button on each card. Faxes and emails are staged for you, and every action writes a note.</p>
        </div>
        <div style="display:flex;gap:10px;flex-wrap:wrap">
            <template x-for="s in stats" :key="s[1]">
                <div class="ib-stat"><b x-text="s[0]"></b><span x-text="s[1]"></span></div>
            </template>
        </div>
    </div>

    <div class="ib-wrap">
        <div class="ib-tabs">
            <template x-for="t in tabs" :key="t[0]">
                <button type="button" class="ib-tab" :style="tabStyle(t)" :aria-pressed="filter === t[0]" @click="setFilter(t[0])">
                    <span style="display:flex;align-items:center;gap:10px"><span style="font-size:18px" x-text="t[3]"></span><span class="n" x-text="counts[t[0]]"></span></span>
                    <span class="l" x-text="t[1]"></span>
                    <span class="s" x-text="t[2]"></span>
                </button>
            </template>
        </div>

        <div class="ib-panel">
            <div class="ib-row" style="justify-content:space-between">
                <div class="ib-row">
                    <span class="ib-lbl">Program</span>
                    <div class="ib-seg">
                        <template x-for="p in programs" :key="p.k">
                            <button type="button" :class="program === p.k && 'on'" @click="program = p.k; step = ''">
                                <span :style="'width:9px;height:9px;border-radius:50%;background:' + (program === p.k ? '#fff' : p.dot)"></span>
                                <span x-text="p.label"></span><span class="ib-cnt" x-text="p.count"></span>
                            </button>
                        </template>
                    </div>
                </div>
                <label class="sr-only" for="ibq">Search</label>
                <input id="ibq" class="ib-search" type="search" placeholder="Search client, doctor, caregiver or worker" x-model="q">
            </div>
            <div style="height:1px;background:#EDF1EF"></div>
            <template x-for="g in stepGroups" :key="g.label">
                <div class="ib-row">
                    <span class="ib-lbl" :style="g.color ? 'color:' + g.color : ''" x-text="g.label"></span>
                    <div class="ib-row" style="gap:8px;flex:1">
                        <template x-for="ch in g.chips" :key="g.label + ch.key">
                            <button type="button" class="ib-chip" :class="[step === ch.key ? 'on' : '', ch.num ? '' : 'nonum']" @click="step = ch.key">
                                <template x-if="ch.num"><i x-text="ch.num"></i></template>
                                <span x-text="ch.label"></span><em x-text="ch.count"></em>
                            </button>
                        </template>
                    </div>
                </div>
            </template>
        </div>

        <div class="ib-row" style="justify-content:space-between">
            <div style="font-size:15px;color:#33433D" x-show="!loading"><b x-text="shown.length"></b> <span x-text="listNote"></span></div>
            <button type="button" class="ib-link" x-show="program !== 'all' || step || q" @click="program = 'all'; step = ''; q = ''">Clear filters</button>
        </div>

        <div class="ib-empty" x-show="loading"><b>Loading pending clients…</b></div>
        <div class="ib-empty" x-show="error" x-cloak><b style="color:#8A2A1F" x-text="error"></b></div>
        <div class="ib-empty" x-show="!loading && !error && shown.length === 0" x-cloak>
            <div style="font-size:18px;font-weight:800">Nothing here.</div>
            <div style="font-size:15px;color:#5B6B64;margin-top:4px">Pick another box or step above.</div>
        </div>

        <template x-for="c in shown" :key="c.id">
            <div class="ib-card">
                <div class="ib-accent" :style="'background:' + accent(c)"></div>

                <div class="ib-row" style="justify-content:space-between;gap:16px">
                    <div class="ib-row" style="gap:14px;min-width:260px;flex-wrap:nowrap">
                        <div class="ib-av" :style="'background:' + prog(c, 0) + ';color:' + prog(c, 1)" x-text="c.initials"></div>
                        <div style="display:flex;flex-direction:column;gap:6px">
                            <div class="ib-row" style="gap:8px">
                                <a class="ib-name" :href="c.urls.chart" style="color:inherit;text-decoration:none" x-text="c.name"></a>
                                <span class="ib-pill" x-show="c.ssn_last4" x-cloak style="background:#EEF2FF;color:#3730A3" x-text="'SSN •••-••-' + c.ssn_last4" title="Last 4 for DHS phone ID"></span>
                                <span class="ib-pill" :style="'background:' + prog(c, 0) + ';color:' + prog(c, 1)" x-text="c.prog_label"></span>
                                <span class="ib-pill" :class="waitClass(c)" x-text="WAIT[c.wait] || ''"></span>
                            </div>
                            <div style="font-size:14px;color:#5B6B64" x-text="c.sub"></div>
                        </div>
                    </div>
                    <div style="display:flex;flex-direction:column;gap:8px;align-items:flex-end">
                        <ol class="ib-steps" aria-label="Steps">
                            <template x-for="(st, n) in c.steps" :key="n">
                                <li :class="st.state"><b x-text="st.state === 'done' ? '✓' : n + 1"></b><span x-text="st.label"></span></li>
                            </template>
                        </ol>
                        <div class="ib-bar"><div :style="'width:' + Math.round((c.done ? 1 : (c.step_no - 1) / c.step_total) * 100) + '%'"></div></div>
                    </div>
                </div>

                <div class="ib-row" style="gap:8px">
                    <template x-for="k in clocks(c)" :key="k[0]"><span class="ib-clock" :class="k[1]" x-text="k[0]"></span></template>
                </div>
                <template x-if="c.why"><div class="ib-why" :class="whyClass(c)"><span style="font-size:17px" x-text="whyIcon(c)"></span><span x-text="c.why"></span></div></template>

                <div class="ib-body">
                    <div class="ib-now">
                        <div class="ib-kick" x-text="'Step ' + c.step_no + ' of ' + c.step_total + ' · ' + c.step_name"></div>
                        <div class="ib-say" x-text="c.say"></div>
                        <template x-if="c.show_worker && c.worker && !editW[c.id]">
                            <div class="ib-worker">
                                <div style="width:38px;height:38px;border-radius:50%;background:#E7EEF8;color:#1E4E8C;display:flex;align-items:center;justify-content:center;font-weight:800" x-text="c.worker.initials"></div>
                                <div style="flex:1;min-width:0">
                                    <div class="ib-kick" x-text="c.worker.role"></div>
                                    <div style="font-size:16px;font-weight:800" x-text="c.worker.name"></div>
                                    <div style="font-size:14px;color:#33433D" x-text="[c.worker.phone, c.worker.email].filter(Boolean).join(' · ') || 'No phone or email yet'"></div>
                                </div>
                                <button type="button" class="ib-fbtn" style="padding:8px 12px;font-size:14px" @click="openEditW(c)">Edit</button>
                            </div>
                        </template>
                        <template x-if="aiRows(c).length">
                            <div>
                                <div style="font-size:13px;font-weight:800;color:#5B6B64;margin:8px 0 6px" x-text="run[c.id] ? 'Working on it…' : c.ai_title"></div>
                                <ul class="ib-ai" style="list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:7px">
                                    <template x-for="l in aiRows(c)" :key="l.i">
                                        <li :class="l.st"><b x-text="l.st === 'done' ? '✓' : (l.st === 'now' ? '…' : l.i + 1)"></b><span x-text="l.label"></span></li>
                                    </template>
                                </ul>
                            </div>
                        </template>
                    </div>

                    <div class="ib-acts">
                        <template x-if="c.done"><div style="padding:18px;border-radius:14px;background:#E6F2EC;color:#0E4A3B;font-size:17px;font-weight:800;text-align:center">✓ Approved. Moved to Active clients.</div></template>

                        <template x-for="a in (c.done ? [] : c.main)" :key="a.id">
                            <div style="display:flex;flex-direction:column;gap:8px">
                                <button type="button" class="ib-big" :class="a.tone" :disabled="!!busy[c.id]" @click="press(c, a)" x-text="busy[c.id] ? 'Working on it…' : a.label"></button>
                                <template x-if="a.hint && !busy[c.id]"><div class="ib-hint" x-text="a.hint"></div></template>
                            </div>
                        </template>

                        <template x-if="!c.done && c.form && c.form.type === 'upload'">
                            <div class="ib-form" :class="formIsMain(c) && 'main'">
                                <label :for="'ibf' + c.id" style="font-size:15px;font-weight:800" x-text="c.form.label"></label>
                                <input :id="'ibf' + c.id" type="file" accept=".pdf,.jpg,.jpeg,.png,.heic,.tif,.tiff" @change="file[c.id] = $event.target.files[0] || null" style="font-size:14px">
                                <button type="button" class="ib-fbtn" :disabled="!!busy[c.id]" @click="upload(c)" x-text="c.form.btn"></button>
                            </div>
                        </template>

                        <template x-if="!c.done && c.form && c.form.type === 'date'">
                            <div class="ib-form" :class="formIsMain(c) && 'main'">
                                <label :for="'ibd' + c.id" style="font-size:15px;font-weight:800" x-text="c.form.label"></label>
                                <div style="display:flex;gap:8px"><input :id="'ibd' + c.id" type="date" style="flex:1" x-model="date[c.id]"><button type="button" class="ib-fbtn" :disabled="!!busy[c.id]" @click="saveDate(c)">Save date</button></div>
                            </div>
                        </template>

                        <template x-if="!c.done && showWForm(c)">
                            <div class="ib-form" :class="(formIsMain(c) || editW[c.id]) && 'main'">
                                <div style="font-size:15px;font-weight:800" x-text="editW[c.id] ? 'Edit ' + (c.worker ? c.worker.role : 'worker') : c.form.label"></div>
                                <input type="text" placeholder="Name" aria-label="Name" x-model="wv(c).name">
                                <div style="display:flex;gap:8px;flex-wrap:wrap">
                                    <input type="tel" placeholder="Phone" aria-label="Phone" style="flex:1 1 120px" x-model="wv(c).phone">
                                    <input type="email" placeholder="Email" aria-label="Email" style="flex:1 1 160px" x-model="wv(c).email">
                                </div>
                                <div style="display:flex;gap:8px">
                                    <button type="button" class="ib-fbtn" :disabled="!!busy[c.id]" @click="saveWorker(c)" x-text="editW[c.id] ? 'Save changes' : c.form.btn"></button>
                                    <button type="button" class="ib-fbtn" style="border-color:#D5DED9;color:#33433D;background:#fff" x-show="editW[c.id]" @click="editW[c.id] = false">Cancel</button>
                                </div>
                            </div>
                        </template>

                        <template x-if="!c.done && c.form && c.form.type === 'fields'">
                            <div class="ib-form main">
                                <div style="font-size:15px;font-weight:800" x-text="c.form.label"></div>
                                <template x-for="f in c.form.fields" :key="f.k">
                                    <input type="text" :placeholder="f.ph" :aria-label="f.ph" x-model="fv(c)[f.k]">
                                </template>
                                <button type="button" class="ib-fbtn" :disabled="!!busy[c.id]" @click="saveFields(c)" x-text="c.form.btn"></button>
                            </div>
                        </template>

                        <template x-if="!c.done && c.form && c.form.type === 'champs'">
                            <div class="ib-form">
                                <label :for="'ibc' + c.id" style="font-size:15px;font-weight:800" x-text="c.form.label"></label>
                                <div style="display:flex;gap:8px"><input :id="'ibc' + c.id" type="text" inputmode="numeric" placeholder="e.g. 4410023" style="flex:1" x-model="champs[c.id]"><button type="button" class="ib-fbtn" @click="saveChamps(c)">Save ID</button></div>
                            </div>
                        </template>

                        <template x-for="a in (c.done ? [] : c.more)" :key="a.id">
                            <button type="button" class="ib-line" :disabled="!!busy[c.id]" @click="press(c, a)" x-text="a.label"></button>
                        </template>
                    </div>
                </div>

                <div class="ib-notes">
                    <div class="ib-row" style="justify-content:space-between">
                        <div style="font-size:16px;font-weight:800">Notes <span style="font-weight:500;color:#5B6B64" x-text="'· last update ' + c.last_upd_text"></span></div>
                        <div class="ib-row" style="gap:16px">
                            <button type="button" class="ib-link" @click="drawer = c.id">Contacts &amp; papers</button>
                            <a class="ib-link" :href="c.urls.chart">Open chart</a>
                            <button type="button" class="ib-link" style="color:#9A3B2E" x-show="c.can_undo && !c.done" :disabled="!!busy[c.id]" @click="post(c, 'undo', {})">↶ Undo last step</button>
                        </div>
                    </div>
                    <template x-for="(n, k) in noteRows(c)" :key="k">
                        <div class="ib-note">
                            <div class="ib-nav" :style="n.who === 'AI assistant' ? 'background:#0E4A3B;color:#fff' : 'background:#FCEFD0;color:#5A3E00'" x-text="noteIni(n)"></div>
                            <div style="flex:1;min-width:0;display:flex;flex-direction:column;gap:3px">
                                <div class="ib-row" style="gap:8px;align-items:baseline">
                                    <span style="font-size:15px;font-weight:800" x-text="n.who"></span>
                                    <span style="font-size:14px;color:#7A8A83" x-text="n.when"></span>
                                    <span class="ib-tag" x-show="n.step" x-text="n.step"></span>
                                </div>
                                <div style="font-size:15px;color:#33433D;line-height:1.45;white-space:pre-line" x-text="n.text"></div>
                            </div>
                        </div>
                    </template>
                    <div x-show="c.notes.length === 0" style="font-size:14px;color:#7A8A83">No notes yet.</div>
                    <button type="button" class="ib-link" style="align-self:flex-start" x-show="c.notes.length > 3" @click="notesOpen[c.id] = !notesOpen[c.id]" x-text="notesOpen[c.id] ? 'Show fewer notes' : 'Show all ' + c.notes.length + ' notes'"></button>
                    <div style="display:flex;gap:8px">
                        <input type="text" placeholder="Add a note… (Enter saves)" aria-label="Add a note" style="flex:1;min-width:0;padding:11px 12px;border-radius:12px;border:1px solid #D5DED9;font-size:15px" x-model="note[c.id]" @keydown.enter.prevent="saveNote(c)">
                        <button type="button" class="ib-fbtn" :disabled="!!busy[c.id]" @click="saveNote(c)">Save note</button>
                    </div>
                </div>
            </div>
        </template>
    </div>

    {{-- Intro email preview --}}
    <template x-if="emailCard && emailCard.email">
        <div class="ib-modal" @keydown.escape.window="emailFor = null">
            <div role="dialog" aria-label="Intro email" style="width:620px;max-width:100%;max-height:92vh;overflow:auto;background:#fff;border-radius:20px;box-shadow:0 20px 60px rgba(0,0,0,.3)">
                <div style="padding:20px 24px;border-bottom:1px solid #EDF1EF;display:flex;justify-content:space-between;align-items:center;gap:12px">
                    <div><div class="ib-kick">Intro email · check it, then send</div><div style="font-weight:800;font-size:22px;margin-top:2px">To the Adult Services worker</div></div>
                    <button type="button" class="ib-fbtn" style="border-color:#D5DED9;color:#33433D" @click="emailFor = null">Close</button>
                </div>
                <div style="padding:18px 24px;display:flex;flex-direction:column;gap:8px;font-size:15px">
                    <div><span style="color:#5B6B64;display:inline-block;width:70px">To</span><b x-text="emailCard.email.to"></b></div>
                    <div><span style="color:#5B6B64;display:inline-block;width:70px">Subject</span><b x-text="emailCard.email.subject"></b></div>
                </div>
                <div style="margin:0 24px;padding:18px;background:#F7FAF8;border:1px solid #E3EAE6;border-radius:14px;font-size:15px;line-height:1.6;display:flex;flex-direction:column;gap:10px">
                    <div x-text="emailCard.email.hi"></div>
                    <div x-text="emailCard.email.p1"></div>
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
                        <div style="background:#fff;border:1px solid #DCE6E1;border-radius:12px;padding:12px">
                            <div class="ib-kick">Caregiver</div><div style="font-weight:800" x-text="emailCard.email.cg"></div>
                            <div style="font-weight:700" :style="emailCard.email.blocked ? 'color:#8A2A1F' : 'color:#0E4A3B'" x-text="'CHAMPS ID ' + emailCard.email.cg_id"></div>
                        </div>
                        <div style="background:#fff;border:1px solid #DCE6E1;border-radius:12px;padding:12px">
                            <div class="ib-kick">Agency</div><div style="font-weight:800" x-text="emailCard.email.agency"></div>
                            <div style="font-weight:700;color:#0E4A3B" x-text="'CHAMPS ID ' + emailCard.email.agency_id"></div>
                        </div>
                    </div>
                    <div x-text="emailCard.email.p2"></div>
                    <div>Thank you,<br><span x-text="'Intake team · ' + emailCard.email.agency"></span></div>
                </div>
                <div x-show="emailCard.email.blocked" style="margin:12px 24px 0;padding:12px 14px;border-radius:12px;background:#F8E1DD;color:#8A2A1F;font-weight:700;font-size:14px">The caregiver's CHAMPS ID is missing. Add it on the card first.</div>
                <div x-show="!emailCard.email.blocked && emailCard.email.no_email" style="margin:12px 24px 0;padding:12px 14px;border-radius:12px;background:#FCEFD0;color:#5A3E00;font-weight:700;font-size:14px">No email on file for the worker. It will be staged; add their email (Edit on the card) before it can send.</div>
                <div style="padding:18px 24px 22px;display:flex;justify-content:flex-end;gap:10px">
                    <button type="button" class="ib-fbtn" style="border-color:#D5DED9;color:#33433D" @click="emailFor = null">Not yet</button>
                    <button type="button" class="ib-big" style="width:auto;min-height:0;padding:13px 22px;font-size:15px" :disabled="!!(emailCard.email.blocked || busy[emailCard.id])" @click="sendEmail()">Send email</button>
                </div>
            </div>
        </div>
    </template>

    {{-- Contacts & papers --}}
    <template x-if="drawerCard">
        <div class="ib-drawer" @click.self="drawer = null" @keydown.escape.window="drawer = null">
            <div role="dialog" aria-label="Contacts and papers" style="width:440px;max-width:100%;height:100%;overflow:auto;background:#fff;padding:24px;display:flex;flex-direction:column;gap:14px;box-shadow:-10px 0 40px rgba(0,0,0,.15)">
                <div style="display:flex;justify-content:space-between;align-items:center;gap:12px">
                    <div><div class="ib-kick">Contacts &amp; papers</div><div style="font-weight:800;font-size:22px" x-text="drawerCard.name"></div></div>
                    <button type="button" class="ib-fbtn" style="border-color:#D5DED9;color:#33433D" @click="drawer = null">Close</button>
                </div>
                <div class="ib-kick">Who to call</div>
                <template x-for="(ct, k) in drawerCard.contacts" :key="k">
                    <div style="border:1px solid #E3EAE6;border-radius:12px;padding:12px 14px">
                        <div style="font-size:13px;color:#5B6B64" x-text="ct.role"></div>
                        <div style="font-size:16px;font-weight:700" x-text="ct.name"></div>
                        <div style="font-size:14px;color:#33433D" x-text="ct.detail"></div>
                    </div>
                </template>
                <div class="ib-kick">Papers</div>
                <template x-for="(pp, k) in drawerCard.papers" :key="k">
                    <div style="display:flex;gap:10px;align-items:center;font-size:15px">
                        <span style="flex:none;width:24px;height:24px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:800" :style="pp.ok ? 'background:#0E4A3B;color:#fff' : 'background:#EDF1EF;color:#7A8A83'" x-text="pp.ok ? '✓' : '•'"></span>
                        <span x-text="pp.label + (pp.ok ? '' : ' — not yet')"></span>
                    </div>
                </template>
                <template x-if="!drawerCard.done">
                    <div style="border-top:1px solid #EDF1EF;padding-top:14px;display:flex;flex-direction:column;gap:8px">
                        <div class="ib-kick">Card on the wrong step?</div>
                        <div style="display:flex;gap:8px">
                            <select style="flex:1;padding:11px 12px;border-radius:12px;border:1px solid #C9D4CE;font-size:15px;background:#fff" x-model="moveTo[drawerCard.id]" aria-label="Move to step">
                                <option value="">Move to step…</option>
                                <template x-for="(fs, k) in drawerCard.flow_steps" :key="fs.key"><option :value="fs.key" x-text="(k + 1) + '. ' + fs.label"></option></template>
                            </select>
                            <button type="button" class="ib-fbtn" @click="move(drawerCard)">Move</button>
                        </div>
                    </div>
                </template>
                <a class="ib-big" style="text-align:center;text-decoration:none;display:block" :href="drawerCard.urls.chart">Open the full chart</a>
            </div>
        </div>
    </template>

    <div class="ib-toast" :class="toastBad && 'bad'" x-show="toast" x-transition x-cloak role="status" x-text="toast"></div>
</div>