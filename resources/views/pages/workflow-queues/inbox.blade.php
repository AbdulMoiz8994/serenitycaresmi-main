@extends('layouts.app')

@section('content')
<style>
.wq{--v:#E569B6;--vd:#C94A9A;--vt:#FDF5FA;--vm:#F5C6E4;--vl:#FCE8F5;--a:#0F766E;--ad:#8a6516;--at:#fdf3de;--al:#fdf8ec;--bad:#b42318;--badt:#fdecea;--ink:#0f172a;--ink2:#334155;--mut:#64748b;--line:#e2e8f0;--soft:#F8F9FB;color:var(--ink)}
.wq [x-cloak]{display:none!important}
.wq button{font-family:inherit;cursor:pointer;color:inherit;line-height:1.35}
.wq button:focus-visible,.wq a:focus-visible,.wq input:focus-visible,.wq select:focus-visible{outline:2px solid var(--v);outline-offset:2px}
.wq-top{display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end;justify-content:space-between;margin-bottom:16px}
.wq-top h1{font-size:28px;font-weight:800;letter-spacing:-.02em;line-height:1.1;margin:0}
.wq-top p{margin:6px 0 0;color:var(--mut);font-size:13px}
.wq-meta{display:flex;gap:8px;align-items:center;flex-wrap:wrap}
.wq-chip{display:inline-flex;gap:6px;align-items:center;border:1px solid var(--line);background:#fff;border-radius:999px;padding:6px 12px;font-size:12.5px;font-weight:600;color:var(--ink2);text-decoration:none}
.wq-chip:hover{border-color:var(--vm)}
.wq-chip.on{background:var(--vd,#C94A9A);border-color:var(--vd,#C94A9A);color:#fff}
.wq-todo-bar{display:flex;gap:6px;flex-wrap:wrap;align-items:center;padding:8px 12px;border-bottom:1px solid var(--line)}
.wq-add{padding:12px;border-bottom:1px solid var(--line);background:var(--soft);display:grid;grid-template-columns:1fr 1fr;gap:8px}
.wq-add input,.wq-add select,.wq-add textarea{border:1px solid var(--line);border-radius:9px;padding:7px 10px;font-size:13px;background:#fff;width:100%}
.wq-add .w{grid-column:1/-1}
.wq-add label{font-size:11.5px;color:var(--mut);display:flex;flex-direction:column;gap:3px}
.wq-box{display:grid;grid-template-columns:190px minmax(0,1fr) minmax(0,1.2fr);background:#fff;border:1px solid var(--line);border-radius:16px;overflow:hidden;height:clamp(520px,calc(100vh - 215px),940px);box-shadow:0 1px 2px rgba(15,23,42,.04)}
@media (max-width:1180px){.wq-box{grid-template-columns:minmax(0,1fr) minmax(0,1.2fr)}.wq-lanes{grid-column:1/-1;flex-direction:row!important;overflow-x:auto;border-right:0!important;border-bottom:1px solid var(--line)}.wq-lanes .wq-hint,.wq-lanes .wq-sep{display:none}}
@media (max-width:760px){.wq-box{grid-template-columns:1fr;height:auto}.wq-rows{max-height:420px}.wq-pane{border-left:0!important;border-top:1px solid var(--line)}}
.wq-lanes{display:flex;flex-direction:column;gap:2px;padding:12px 10px;border-right:1px solid var(--line);background:var(--soft)}
.wq-lane{border:0;background:transparent;text-align:left;padding:9px 10px;border-radius:9px;display:flex;justify-content:space-between;gap:10px;align-items:center;font-weight:600;font-size:13.5px;color:var(--ink2);white-space:nowrap}
.wq-lane:hover{background:#FCE8F5}
.wq-lane.on{background:#fff;color:var(--vd);box-shadow:0 1px 2px rgba(201,74,154,.12)}
.wq-lane .n{font-family:ui-monospace,Menlo,monospace;font-size:12px;color:var(--mut);min-width:18px;text-align:right}
.wq-lane.on .n{color:var(--vd);font-weight:700}
.wq-sep{height:1px;background:var(--line);margin:8px 6px}
.wq-hint{font-size:11.5px;color:var(--mut);padding:4px 10px;line-height:1.5}
.wq-list{display:flex;flex-direction:column;min-width:0;min-height:0;border-right:1px solid var(--line)}
.wq-lh{display:flex;gap:8px;padding:12px;border-bottom:1px solid var(--line);align-items:center}
.wq-search{flex:1;display:flex;align-items:center;gap:8px;background:var(--soft);border:1px solid var(--line);border-radius:9px;padding:0 10px;height:36px;min-width:0}
.wq-search input{border:0;background:transparent;outline:0;font-size:13px;width:100%;padding:0;box-shadow:none}
.wq-select{height:36px;border:1px solid var(--line);border-radius:9px;background:#fff;font-size:12.5px;font-weight:600;padding:0 28px 0 10px;color:var(--ink2);max-width:150px}
.wq-rows{overflow:auto;flex:1;min-height:0}
.wq-row{display:grid;grid-template-columns:32px minmax(0,1fr) auto;gap:10px;padding:12px 14px;border:0;border-bottom:1px solid var(--line);border-left:3px solid transparent;background:#fff;width:100%;text-align:left;align-items:start}
.wq-row:hover{background:var(--soft)}
.wq-row.on{background:var(--vt);border-left-color:var(--v)}
.wq-av{width:32px;height:32px;border-radius:8px;display:grid;place-items:center;font-weight:800;font-size:11px;flex:none}
.wq-av.ag{background:var(--vd);color:#fff}
.wq-av.sys{background:#e8edf0;color:var(--ink2)}
.wq-t{font-weight:700;font-size:13.5px;line-height:1.3}
.wq-s{font-size:12px;color:var(--mut);margin-top:2px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.wq-r{display:flex;flex-direction:column;align-items:flex-end;gap:5px}
.wq-due{font-family:ui-monospace,Menlo,monospace;font-size:11.5px;color:var(--mut);white-space:nowrap}
.wq-due.hot{color:var(--bad);font-weight:600}
.wq-dot{width:8px;height:8px;border-radius:50%;background:var(--vm)}
.wq-dot.crit{background:var(--bad)}.wq-dot.high{background:var(--a)}
.wq-empty{display:grid;place-items:center;text-align:center;padding:56px 20px;color:var(--mut);font-size:13px}
.wq-empty .i{width:52px;height:52px;border-radius:14px;background:var(--vt);display:grid;place-items:center;margin:0 auto 10px}
.wq-pane{display:flex;flex-direction:column;min-width:0;min-height:0}
.wq-pb{padding:22px 24px;display:flex;flex-direction:column;gap:16px;flex:1;overflow:auto;min-height:0}
.wq-pb h2{margin:0;font-size:20px;font-weight:800;letter-spacing:-.015em;line-height:1.25}
.wq-pills{display:flex;gap:6px;flex-wrap:wrap}
.wq-pill{display:inline-flex;align-items:center;gap:5px;border-radius:999px;padding:2px 9px;font-size:11.5px;font-weight:700}
.wq-pill .d{width:6px;height:6px;border-radius:50%;background:currentColor}
.p-v{background:var(--vt);color:var(--vd)}.p-a{background:var(--at);color:var(--ad)}.p-r{background:var(--badt);color:var(--bad)}.p-g{background:#eef1f4;color:var(--ink2)}
.wq-from{display:flex;gap:10px;align-items:center}
.wq-from .w{font-weight:700;font-size:13.5px}
.wq-from .y{font-size:12.5px;color:var(--mut)}
.wq-link{border:0;background:none;padding:0;color:var(--v);font-weight:700;text-decoration:underline;text-decoration-color:var(--vm);text-underline-offset:3px}
.wq-facts{display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:1px;background:var(--line);border:1px solid var(--line);border-radius:12px;overflow:hidden;margin:0}
.wq-facts div{background:#fff;padding:10px 12px}
.wq-facts dt{font-size:10.5px;text-transform:uppercase;letter-spacing:.06em;color:var(--mut);font-weight:700}
.wq-facts dd{margin:2px 0 0;font-weight:700;font-size:13.5px;word-break:break-word}
.wq-ev{font-size:13px;color:var(--ink2);line-height:1.6;margin:0}
.wq-what{border-radius:12px;background:var(--al);border:1px solid #f3e3bd;padding:12px 14px;font-size:13.5px;display:flex;flex-direction:column;gap:8px}
.wq-what b{display:block;font-size:10.5px;text-transform:uppercase;letter-spacing:.06em;color:var(--ad);margin-bottom:2px}
.wq-pf{border-top:1px solid var(--line);padding:14px 24px;display:flex;flex-wrap:wrap;gap:8px;align-items:center;background:var(--soft)}
.wq-pf .sp{flex:1}
.wq-btn{display:inline-flex;gap:8px;align-items:center;border:1px solid var(--line);background:#fff;border-radius:999px;padding:8px 14px;font-weight:700;font-size:13px;white-space:nowrap;text-decoration:none;color:var(--ink)}
.wq-btn:hover{border-color:var(--vm)}
.wq-btn.pri{background:var(--v);border-color:var(--v);color:#fff;box-shadow:0 2px 8px rgba(229,105,182,.28)}
.wq-btn.pri:hover{background:var(--vd)}
.wq-btn.dan{color:var(--bad)}
.wq-btn.gh{border-color:transparent;background:transparent;color:var(--mut)}
.wq-btn.gh:hover{background:#F8F9FB;color:var(--ink)}
.wq-btn[disabled]{opacity:.55;cursor:wait}
.wq kbd{font-family:ui-monospace,Menlo,monospace;font-size:10.5px;border:1px solid currentColor;border-radius:4px;padding:0 4px;opacity:.6}
.wq-note{display:flex;gap:8px;width:100%}
.wq-note input{flex:1;border:1px solid var(--line);border-radius:9px;padding:8px 10px;font-size:13px}
.wq-foot{margin-top:12px;font-size:12px;color:var(--mut);text-align:center}
.wq-toast{position:fixed;left:50%;bottom:24px;transform:translateX(-50%);background:var(--ink);color:#fff;padding:10px 16px;border-radius:12px;font-weight:600;font-size:13px;z-index:60;max-width:calc(100% - 32px);box-shadow:0 8px 28px rgba(15,23,42,.25)}
.wq-toast.err{background:var(--bad)}
@media (prefers-reduced-motion:no-preference){.wq-row.leave{transition:opacity .2s,transform .2s;opacity:0;transform:translateX(14px)}}
</style>

<script>
window.wqInbox = function (items, agents, focus, cfg) {
    return {
        items, agents, cfg, mineOnly: false, addOpen: false, nt: { title: '', due: '', priority: 'medium', description: '' },
        lane: 'ok', cur: null, q: '', agent: '', busy: false, noteOpen: false, note: '', toast: null, toastErr: false,
        lanes: [
            { k: 'ok', n: 'Needs your OK', hint: 'Agents and the system are waiting on a yes or no.' },
            { k: 'todo', n: 'To do', hint: 'Physical or manual work a person has to do.' },
            { k: 'wait', n: 'Waiting on others', hint: 'Sent out and no reply yet.' },
            { k: 'prob', n: 'Problems', hint: 'Something broke a rule and needs a person.' },
        ],
        init() {
            const f = focus && this.items.find(i => i.key === focus);
            if (f) { this.lane = f.lane; this.cur = f.key; }
            else { const first = this.lanes.find(l => this.count(l.k) > 0); if (first) this.lane = first.k; const L = new URLSearchParams(location.search).get('lane'); if (L && this.lanes.find(l => l.k === L)) this.lane = L; }
            this.pick();
        },
        async addTask() {
                if (!this.nt.title.trim()) { this.say('Add a title first.', true); return; }
                this.busy = true;
                try {
                    await this.post(this.cfg.taskUrl, { title: this.nt.title.trim(), description: this.nt.description || null, priority: this.nt.priority, due_date: this.nt.due || null, assignee_type: 'user', assignee_user_id: this.cfg.me });
                    this.say('Task added.'); setTimeout(() => { const u = new URL(location.href); u.searchParams.set('lane', 'todo'); location.href = u.toString(); }, 500);
                } catch (e) { this.say(e.message, true); this.busy = false; }
            },
            count(k) { return this.items.filter(i => i.lane === k).length; },
        get visible() {
            const q = this.q.trim().toLowerCase();
            return this.items.filter(i => i.lane === this.lane && (!this.mineOnly || this.lane !== 'todo' || i.mine)
                && (!this.agent || (i.agent && i.agent.slug === this.agent))
                && (!q || (i.title + ' ' + i.sub + ' ' + (i.agent ? i.agent.name : '')).toLowerCase().includes(q)));
        },
        get item() { return this.items.find(i => i.key === this.cur) || null; },
        get hint() { return (this.lanes.find(l => l.k === this.lane) || {}).hint; },
        pick() { const v = this.visible; if (!v.find(i => i.key === this.cur)) this.cur = v[0] ? v[0].key : null; this.noteOpen = false; this.note = ''; },
        setLane(k) { this.lane = k; this.cur = null; this.pick(); },
        select(k) { this.cur = k; this.noteOpen = false; this.note = ''; },
        move(d) { const v = this.visible, p = v.findIndex(i => i.key === this.cur), n = v[p + d]; if (n) { this.select(n.key); this.$nextTick(() => { const el = document.querySelector('[data-wq-key="' + CSS.escape(n.key) + '"]'); if (el) el.scrollIntoView({ block: 'nearest' }); }); } },
        sevPill(i) { return i.sev === 'crit' ? ['p-r', 'Urgent'] : (i.sev === 'high' ? ['p-a', 'High'] : ['p-v', 'Normal']); },
        say(msg, err) { this.toast = msg; this.toastErr = !!err; clearTimeout(this._t); this._t = setTimeout(() => this.toast = null, 4200); },
        async post(url, fields) {
            const fd = new FormData();
            Object.entries(fields).forEach(([k, v]) => { if (v !== null && v !== undefined) fd.append(k, v); });
            const r = await fetch(url, { method: 'POST', body: fd, headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': this.cfg.csrf, 'X-Requested-With': 'XMLHttpRequest' } });
            let j = {}; try { j = await r.json(); } catch (e) {}
            if (!r.ok || j.ok === false) throw new Error(j.message || 'That did not go through. Refresh and try again.');
            return j;
        },
        remove(key, msg) {
            const v = this.visible, p = v.findIndex(i => i.key === key), next = v[p + 1] || v[p - 1];
            const el = document.querySelector('[data-wq-key="' + CSS.escape(key) + '"]');
            const done = () => { this.items = this.items.filter(i => i.key !== key); this.cur = next ? next.key : null; this.pick(); this.say(msg); };
            if (el && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) { el.classList.add('leave'); setTimeout(done, 190); } else done();
        },
        async run(kind) {
            const i = this.item; if (!i || this.busy) return;
            let spec = null, fields = {};
            if (kind === 'ok') {
                spec = i.primary;
                if (spec.do === 'link') { window.location.href = spec.url; return; }
                fields = { queue_action: spec.do, approve_type: spec.approve_type, approve_id: spec.approve_id };
            } else if (kind === 'no') {
                spec = i.reject; if (!spec) return;
                if (spec.note && !this.noteOpen) { this.noteOpen = true; this.$nextTick(() => this.$refs.note && this.$refs.note.focus()); return; }
                fields = { queue_action: 'reject', approve_type: spec.approve_type, approve_id: spec.approve_id, note: this.note };
            } else if (kind === 'dismiss') {
                spec = i.dismiss; if (!spec) return; fields = { queue_action: 'dismiss' };
            } else if (kind === 'snooze') {
                spec = { url: this.cfg.snoozeUrl }; fields = { key: i.key };
            }
            this.busy = true;
            try { const j = await this.post(spec.url, fields); this.remove(i.key, j.message || 'Done.'); }
            catch (e) { this.say(e.message, true); }
            finally { this.busy = false; }
        },
        key(e) {
            if (/INPUT|SELECT|TEXTAREA/.test((document.activeElement || {}).tagName || '') || e.metaKey || e.ctrlKey || e.altKey) return;
            if (e.key === 'j' || e.key === 'ArrowDown') { e.preventDefault(); this.move(1); }
            else if (e.key === 'k' || e.key === 'ArrowUp') { e.preventDefault(); this.move(-1); }
            else if (e.key === 'a') this.run('ok');
            else if (e.key === 'r') { e.preventDefault(); this.run('no'); }
            else if (e.key === 's') this.run('snooze');
        },
        agentUrl(slug) { return this.cfg.agentUrl.replace('__SLUG__', slug); },
    };
};
</script>

<div class="wq" x-data="wqInbox(@js($items), @js($agents), @js($focus), @js(['csrf' => csrf_token(), 'snoozeUrl' => route('workflow-queues.snooze'), 'agentUrl' => route('staff.agents.show', '__SLUG__'), 'taskUrl' => route('tasks.store'), 'me' => auth()->id(), 'agentsPage' => route('staff.index', ['tab' => 'agents'])]))" x-on:keydown.window="key($event)">
    <div class="wq-top">
        <div>
            <h1>Workflow Queues</h1>
            <p><span x-text="count('ok')">{{ $counts['ok'] }}</span> need your OK · <span x-text="count('todo')">{{ $counts['todo'] }}</span> to do · <span x-text="count('wait')">{{ $counts['wait'] }}</span> waiting on others · <span x-text="count('prob') + (count('prob') === 1 ? ' problem' : ' problems')">{{ $counts['prob'] }} problems</span>@if(($snoozedCount ?? 0) > 0) · {{ $snoozedCount }} snoozed @endif</p>
        </div>
        <div class="wq-meta">
            <a class="wq-chip" href="{{ route('staff.index', ['tab' => 'agents']) }}" title="Measured from agent activity over the last 7 days">Agent miss rate (7 days): <b>{{ $missRate }}</b> · limit {{ rtrim(rtrim(number_format($missRateThreshold, 1), '0'), '.') }}%</a>
            <a class="wq-chip" href="{{ route('workflow-queues', ['view' => 'classic']) }}">Classic view</a>
        </div>
    </div>

    <div class="wq-box">
        <nav class="wq-lanes" aria-label="Queues">
            <template x-for="l in lanes" :key="l.k">
                <button type="button" class="wq-lane" :class="lane === l.k && 'on'" x-on:click="setLane(l.k)">
                    <span x-text="l.n"></span><span class="n" x-text="count(l.k)"></span>
                </button>
            </template>
            <div class="wq-sep"></div>
            <div class="wq-hint" x-text="hint"></div>
        </nav>

        <div class="wq-list">
            <div class="wq-lh">
                <label class="wq-search">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#64748b" stroke-width="2.2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                    <input type="search" x-model="q" x-on:input="pick()" placeholder="Search name or agent" aria-label="Search the queue">
                </label>
                <select class="wq-select" x-model="agent" x-on:change="pick()" aria-label="Filter by agent">
                    <option value="">All sources</option>
                    <template x-for="a in agents" :key="a.slug"><option :value="a.slug" x-text="a.name"></option></template>
                </select>
            </div>
            <div class="wq-todo-bar" x-show="lane === 'todo'" x-cloak>
                    <button type="button" class="wq-chip" :class="!mineOnly && 'on'" x-on:click="mineOnly = false; pick()">Everyone</button>
                    <button type="button" class="wq-chip" :class="mineOnly && 'on'" x-on:click="mineOnly = true; pick()">Mine</button>
                    <a class="wq-chip" :href="cfg.agentsPage" title="Tasks assigned to AI agents live on each agent's card">AI agent tasks →</a>
                    <button type="button" class="wq-chip" style="margin-left:auto" x-on:click="addOpen = !addOpen" x-text="addOpen ? 'Close' : '+ Add task'"></button>
                </div>
                <form class="wq-add" x-show="lane === 'todo' && addOpen" x-cloak x-on:submit.prevent="addTask()">
                    <label class="w">What needs doing<input x-model="nt.title" maxlength="255" placeholder="e.g. Call the ASW about Robert Ellison's Time & Task"></label>
                    <label>Due<input type="date" x-model="nt.due"></label>
                    <label>Priority<select x-model="nt.priority"><option value="low">Low</option><option value="medium">Normal</option><option value="high">High</option></select></label>
                    <label class="w">Notes (optional)<input x-model="nt.description" maxlength="2000"></label>
                    <div class="w" style="display:flex;justify-content:flex-end"><button type="submit" class="wq-chip on" :disabled="busy">Add task — assigned to me</button></div>
                </form>
                <div class="wq-rows">
                <template x-for="i in visible" :key="i.key">
                    <button type="button" class="wq-row" :class="cur === i.key && 'on'" :data-wq-key="i.key" x-on:click="select(i.key)">
                        <span class="wq-av" :class="i.agent ? 'ag' : 'sys'" x-text="i.agent ? i.agent.initials : 'V'"></span>
                        <span style="min-width:0"><div class="wq-t" x-text="i.title"></div><div class="wq-s" x-text="i.sub"></div></span>
                        <span class="wq-r"><span class="wq-dot" :class="i.sev"></span><span class="wq-due" :class="i.hot && 'hot'" x-text="i.due"></span></span>
                    </button>
                </template>
                <div class="wq-empty" x-show="visible.length === 0" x-cloak>
                    <div><div class="i"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#E569B6" stroke-width="2.4" aria-hidden="true"><path d="m5 12 5 5 9-10"/></svg></div><b style="color:#0f172a">All clear</b><div>Nothing waiting here.</div></div>
                </div>
            </div>
        </div>

        <div class="wq-pane">
            <template x-if="item">
                <div style="display:flex;flex-direction:column;flex:1;min-height:0">
                    <div class="wq-pb">
                        <div class="wq-pills">
                            <span class="wq-pill" :class="sevPill(item)[0]"><span class="d"></span><span x-text="sevPill(item)[1]"></span></span>
                            <span class="wq-pill p-g" x-text="item.kind"></span>
                            <span class="wq-pill p-g" x-show="item.due && item.due !== '—'" x-text="item.due"></span>
                        </div>
                        <h2 x-text="item.title"></h2>
                        <div class="wq-from">
                            <span class="wq-av" :class="item.agent ? 'ag' : 'sys'" x-text="item.agent ? item.agent.initials : 'V'"></span>
                            <div>
                                <div class="w" x-show="item.agent">Raised by <a class="wq-link" :href="agentUrl(item.agent ? item.agent.slug : '')" x-text="item.agent ? item.agent.name + ' agent' : ''"></a></div>
                                <div class="w" x-show="!item.agent">Raised by a Serenity Cares rule</div>
                                <div class="y" x-text="item.sub"></div>
                            </div>
                        </div>
                        <dl class="wq-facts" x-show="item.facts.length">
                            <template x-for="f in item.facts" :key="f.label"><div><dt x-text="f.label"></dt><dd x-text="f.value"></dd></div></template>
                        </dl>
                        <p class="wq-ev" x-show="item.evidence" x-text="item.evidence"></p>
                        <div class="wq-what">
                            <div><b x-text="'If you choose “' + item.primary.label + '”'"></b><span x-text="item.if_ok"></span></div>
                            <div x-show="item.if_no"><b x-text="item.reject ? 'If you choose “' + item.reject.label + '”' : 'If you dismiss'"></b><span x-text="item.if_no"></span></div>
                        </div>
                    </div>
                    <div class="wq-pf">
                        <button type="button" class="wq-btn pri" :disabled="busy" x-on:click="run('ok')"><span x-text="item.primary.label"></span> <kbd>A</kbd></button>
                        <button type="button" class="wq-btn dan" x-show="item.reject" :disabled="busy" x-on:click="run('no')"><span x-text="item.reject ? item.reject.label : ''"></span> <kbd>R</kbd></button>
                        <a class="wq-btn" x-show="item.open" :href="item.open ? item.open.url : '#'" x-text="item.open ? item.open.label : ''"></a>
                        <span class="sp"></span>
                        <button type="button" class="wq-btn gh" x-show="item.dismiss" :disabled="busy" x-on:click="run('dismiss')">Dismiss</button>
                        <button type="button" class="wq-btn gh" :disabled="busy" x-on:click="run('snooze')">Snooze till tomorrow</button>
                        <div class="wq-note" x-show="noteOpen" x-cloak>
                            <input type="text" x-ref="note" x-model="note" placeholder="Why? The agent reads this." x-on:keydown.enter.prevent="run('no')" aria-label="Note for the agent">
                            <button type="button" class="wq-btn dan" :disabled="busy" x-on:click="run('no')">Send back</button>
                        </div>
                    </div>
                </div>
            </template>
            <div class="wq-empty" x-show="!item" style="flex:1"><div>Select an item to see the details.</div></div>
        </div>
    </div>
    <p class="wq-foot">Keyboard: <kbd>J</kbd> <kbd>K</kbd> move · <kbd>A</kbd> approve or done · <kbd>R</kbd> reject · <kbd>S</kbd> snooze</p>

    <div class="wq-toast" :class="toastErr && 'err'" x-show="toast" x-cloak x-text="toast" role="status" aria-live="polite"></div>
</div>
@endsection