{{--
    Serenity Cares — Forms library on the Forms tab (Sep 2026).
    Every state + agency form, stored one by one (storage/app/forms-library/{code}.pdf).
    Pick "Blank", a client or a caregiver, then print / download any single form or a whole packet.
    Pre-filled copies use the same chart data and filler as the Documents-tab "Forms & signatures" card.
--}}
@php
    $flForms = array_map(fn ($f) => $f + ['available' => \App\Support\FormsLibrary::path($f['code']) !== null], \App\Support\FormsLibrary::all());
    $flPh = 999999999; // route placeholder, swapped for the real id in the browser
    $flCfg = [
        'forms' => $flForms,
        'people' => [
            'client' => \App\Models\Client::with('coverageType')->orderBy('first_name')->orderBy('last_name')->get()
                ->map(fn ($c) => ['id' => $c->id, 'name' => trim($c->first_name.' '.$c->last_name), 'tag' => $c->program_label !== '—' ? $c->program_label : ''])->values(),
            'caregiver' => \App\Models\Employee::orderBy('first_name')->orderBy('last_name')->get(['id', 'first_name', 'last_name', 'status'])
                ->map(fn ($e) => ['id' => $e->id, 'name' => trim($e->first_name.' '.$e->last_name), 'tag' => ($e->status && $e->status !== 'Active') ? $e->status : ''])->values(),
        ],
        'ph' => (string) $flPh,
        'dataUrl' => ['client' => route('forms-library.data', ['type' => 'client', 'id' => $flPh]), 'caregiver' => route('forms-library.data', ['type' => 'caregiver', 'id' => $flPh])],
        'chartUrl' => ['client' => route('clients.show', ['id' => $flPh, 'tab' => 'documents']), 'caregiver' => route('caregivers.show', ['id' => $flPh, 'tab' => 'documents'])],
        'blankUrl' => route('forms-library.blank', ['code' => '__CODE__']),
    ];
    $flGroups = [
        ['key' => 'client', 'title' => 'Client packet', 'forms' => array_values(array_filter($flForms, fn ($f) => $f['subject'] === 'client'))],
        ['key' => 'caregiver', 'title' => 'Caregiver packet', 'forms' => array_values(array_filter($flForms, fn ($f) => $f['subject'] === 'caregiver'))],
    ];
@endphp

<section class="vfl" x-data="formsLibrary(@js($flCfg))" @keydown.escape.window="open = false">
    <div class="vfl-top">
        <div>
            <h2 class="vfl-h2">Forms library</h2>
            <p class="vfl-sub">Every state and agency form, stored one by one. Print it blank, or pre-filled for a client or caregiver.</p>
        </div>
    </div>

    {{-- Who is this for? --}}
    <div class="vfl-bar">
        <div class="vfl-seg" role="tablist" aria-label="Print forms for">
            <button type="button" role="tab" :aria-selected="mode === 'blank'" :class="mode === 'blank' && 'on'" @click="setMode('blank')">Blank</button>
            <button type="button" role="tab" :aria-selected="mode === 'client'" :class="mode === 'client' && 'on'" @click="setMode('client')">For a client</button>
            <button type="button" role="tab" :aria-selected="mode === 'caregiver'" :class="mode === 'caregiver' && 'on'" @click="setMode('caregiver')">For a caregiver</button>
        </div>

        <div class="vfl-pick" x-show="mode !== 'blank' && !person" x-cloak @click.outside="open = false">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
            <input type="search" x-ref="q" x-model="q" @focus="open = true" @input="open = true; hi = 0"
                   @keydown.down.prevent="hi = Math.min(hi + 1, matches().length - 1)" @keydown.up.prevent="hi = Math.max(hi - 1, 0)"
                   @keydown.enter.prevent="matches()[hi] && pick(matches()[hi])"
                   :placeholder="mode === 'client' ? 'Search clients by name…' : 'Search caregivers by name…'" autocomplete="off">
            <div class="vfl-list" x-show="open" x-cloak>
                <template x-for="(p, i) in matches()" :key="p.id">
                    <button type="button" class="vfl-opt" :class="i === hi && 'hi'" @mouseenter="hi = i" @click="pick(p)">
                        <span x-text="p.name"></span><em x-show="p.tag" x-text="p.tag"></em>
                    </button>
                </template>
                <div class="vfl-none" x-show="!matches().length">No one matches that name.</div>
            </div>
        </div>

        <div class="vfl-who" x-show="person" x-cloak>
            <span class="vfl-av" x-text="initials()"></span>
            <div class="vfl-wt">
                <b x-text="person && person.name"></b>
                <small><span x-text="mode === 'client' ? 'Client' : 'Caregiver'"></span><span x-show="person && person.tag" x-text="' · ' + (person && person.tag)"></span><span x-show="loading"> · loading chart…</span></small>
            </div>
            <a class="vfl-lk" :href="chartLink()" target="_blank" rel="noopener">Open chart</a>
            <button type="button" class="vfl-x" @click="clearPerson()" title="Pick someone else" aria-label="Pick someone else">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M18 6 6 18M6 6l12 12"/></svg>
            </button>
        </div>
    </div>

    <p class="vfl-err" x-show="err" x-cloak x-text="err"></p>

    <div class="vfl-grid">
        @foreach($flGroups as $g)
        <div class="vfl-card" :class="{ 'is-dim': mode !== 'blank' && mode !== @js($g['key']) }">
            <div class="vfl-ch">
                <span class="vfl-ic" aria-hidden="true">
                    @if($g['key'] === 'client')
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>
                    @else
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="6" y="2" width="12" height="20" rx="2"/><circle cx="12" cy="10" r="2.5"/><path d="M8.5 17.5a3.5 3.5 0 0 1 7 0"/></svg>
                    @endif
                </span>
                <div class="vfl-cht">
                    <h3>{{ $g['title'] }} <span>· {{ count($g['forms']) }} forms</span></h3>
                    <p x-text="cardNote(@js($g['key']))"></p>
                </div>
                <button type="button" class="vfl-btn vfl-pri" @click="printPacket(@js($g['key']))" :disabled="busy !== '' || (filledFor(@js($g['key'])) && !pdata)">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9V2h12v7"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
                    <span x-text="busy === 'packet-' + @js($g['key']) ? 'Preparing…' : 'Print packet'"></span>
                </button>
            </div>
            <div>
                @foreach($g['forms'] as $i => $f)
                <div class="vfl-row" :class="{ 'is-na': notInPacket(@js($f['code']), @js($g['key'])) }">
                    <span class="vfl-n">{{ $i + 1 }}</span>
                    <div class="vfl-l">
                        <b>{{ $f['title'] }}</b>
                        <small>{{ $f['pages'] }} {{ $f['pages'] == 1 ? 'page' : 'pages' }} · signed by {{ strtolower($f['signers']) }}@if(! empty($f['live_in_only'])) · live-in caregivers only @endif</small>
                    </div>
                    <div class="vfl-tags">
                        <span class="vfl-tag vfl-ok" x-show="onFile(@js($f['code']), @js($g['key']))" x-cloak>Signed on file</span>
                        <span class="vfl-tag" x-show="notInPacket(@js($f['code']), @js($g['key']))" x-cloak>Not in their packet</span>
                    </div>
                    @if($f['available'])
                    <div class="vfl-acts">
                        <button type="button" class="vfl-btn vfl-xs" @click="printOne(@js($f['code']))" :disabled="busy !== '' || (filledFor(@js($g['key'])) && !pdata)">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9V2h12v7"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>Print</button>
                        <button type="button" class="vfl-btn vfl-xs" @click="downloadOne(@js($f['code']))" :disabled="busy !== '' || (filledFor(@js($g['key'])) && !pdata)"
                                :title="filledFor(@js($g['key'])) ? 'Pre-filled PDF you can still type into' : 'Blank fillable PDF'">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 4v12M7 11l5 5 5-5M5 20h14"/></svg>Download</button>
                    </div>
                    @else
                    <span class="vfl-miss">Not uploaded yet</span>
                    @endif
                </div>
                @endforeach
            </div>
        </div>
        @endforeach
    </div>
    <p class="vfl-foot">Blank forms can be typed into or filled by hand. Pre-filled forms leave anything the chart doesn't have yet blank. To file a signed copy, open the person's chart → Documents.</p>
</section>

@once
<style>
    .vfl{background:#fff;border:1px solid #e2e8f0;border-radius:18px;padding:20px}
    .vfl-top{display:flex;align-items:flex-start;justify-content:space-between;gap:16px;flex-wrap:wrap}
    .vfl-h2{font-size:17px;font-weight:800;color:#0f172a;letter-spacing:-.01em}
    .vfl-sub{font-size:13px;color:#64748b;margin-top:3px}
    .vfl-bar{display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin-top:16px}
    .vfl-seg{display:inline-flex;background:#F8F9FB;border-radius:11px;padding:3px;gap:2px}
    .vfl-seg button{font-size:13px;font-weight:600;color:#475569;padding:7px 14px;border-radius:9px;transition:background .15s,color .15s}
    .vfl-seg button:hover{color:#E569B6}
    .vfl-seg button.on{background:#fff;color:#E569B6;box-shadow:0 1px 2px rgba(15,23,42,.08)}
    .vfl-pick{position:relative;flex:1;min-width:240px;max-width:420px}
    .vfl-pick>svg{position:absolute;left:12px;top:50%;transform:translateY(-50%);width:15px;height:15px;color:#94a3b8;pointer-events:none}
    .vfl-pick input{width:100%;padding:9px 12px 9px 34px;border:1px solid #d5dee8;border-radius:10px;font-size:13px;outline:none;background:#fff}
    .vfl-pick input:focus{border-color:#E569B6;box-shadow:0 0 0 3px rgba(229,105,182,.12)}
    .vfl-list{position:absolute;z-index:30;left:0;right:0;top:calc(100% + 4px);background:#fff;border:1px solid #e2e8f0;border-radius:12px;box-shadow:0 10px 30px rgba(15,23,42,.12);max-height:300px;overflow-y:auto;padding:4px}
    .vfl-opt{display:flex;width:100%;align-items:center;justify-content:space-between;gap:10px;text-align:left;padding:8px 10px;border-radius:8px;font-size:13px;font-weight:600;color:#0f172a}
    .vfl-opt.hi{background:#eef6f3;color:#E569B6}
    .vfl-opt em{font-style:normal;font-size:11px;font-weight:700;color:#8a6516;background:#fdf3de;border-radius:6px;padding:1px 7px;flex:none}
    .vfl-none{padding:10px;font-size:13px;color:#94a3b8}
    .vfl-who{display:flex;align-items:center;gap:10px;background:#eef6f3;border:1px solid #C9EDE1;border-radius:12px;padding:6px 8px 6px 6px}
    .vfl-av{width:30px;height:30px;border-radius:50%;background:#E569B6;color:#fff;font-size:11px;font-weight:800;display:flex;align-items:center;justify-content:center;flex:none}
    .vfl-wt b{display:block;font-size:13px;color:#0f172a;line-height:1.2}
    .vfl-wt small{display:block;font-size:11px;color:#64748b}
    .vfl-lk{font-size:12px;font-weight:600;color:#E569B6;margin-left:6px}
    .vfl-lk:hover{text-decoration:underline}
    .vfl-x{width:26px;height:26px;border-radius:8px;color:#64748b;display:flex;align-items:center;justify-content:center}
    .vfl-x:hover{background:#fff;color:#0f172a}
    .vfl-x svg{width:14px;height:14px}
    .vfl-err{margin-top:12px;font-size:13px;font-weight:600;color:#b42318}
    .vfl-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,460px),1fr));gap:16px;margin-top:16px;align-items:start}
    .vfl-card{border:1px solid #e2e8f0;border-radius:14px;overflow:hidden;transition:opacity .15s}
    .vfl-card.is-dim{opacity:.55}
    .vfl-card.is-dim:hover{opacity:1}
    .vfl-ch{display:flex;align-items:center;gap:12px;padding:14px 16px;border-bottom:1px solid #eef2f6;background:#fafcfb;flex-wrap:wrap}
    .vfl-ic{width:34px;height:34px;border-radius:10px;background:#DFEEE9;color:#E569B6;display:flex;align-items:center;justify-content:center;flex:none}
    .vfl-ic svg{width:17px;height:17px}
    .vfl-cht{flex:1;min-width:180px}
    .vfl-cht h3{font-size:15px;font-weight:700;color:#0f172a;line-height:1.2}
    .vfl-cht h3 span{font-weight:500;color:#94a3b8;font-size:13px}
    .vfl-cht p{font-size:12px;color:#64748b;margin-top:2px}
    .vfl-btn{display:inline-flex;align-items:center;gap:6px;font-size:13px;font-weight:600;color:#334155;background:#fff;border:1px solid #d5dee8;border-radius:9px;padding:7px 12px;white-space:nowrap;transition:background .15s,border-color .15s,color .15s}
    .vfl-btn:hover:not(:disabled){border-color:#E569B6;color:#E569B6}
    .vfl-btn:disabled{opacity:.5;cursor:not-allowed}
    .vfl-btn svg{width:14px;height:14px}
    .vfl-pri{background:#E569B6;border-color:#E569B6;color:#fff}
    .vfl-pri:hover:not(:disabled){background:#C94A9A;border-color:#C94A9A;color:#fff}
    .vfl-xs{padding:5px 10px;font-size:12px}
    .vfl-xs svg{width:13px;height:13px}
    .vfl-row{display:grid;grid-template-columns:auto minmax(0,1fr) auto auto;align-items:center;gap:12px;padding:10px 16px;border-bottom:1px solid #f1f5f9}
    .vfl-row:last-child{border-bottom:0}
    .vfl-row.is-na .vfl-l{opacity:.55}
    .vfl-n{width:22px;height:22px;border-radius:50%;background:#f1f5f9;color:#64748b;font-size:11px;font-weight:700;display:flex;align-items:center;justify-content:center}
    .vfl-l b{display:block;font-size:13.5px;color:#0f172a;font-weight:600}
    .vfl-l small{display:block;font-size:12px;color:#94a3b8;margin-top:1px}
    .vfl-tags{display:flex;gap:6px}
    .vfl-tag{font-size:11px;font-weight:700;color:#8a6516;background:#fdf3de;border-radius:999px;padding:2px 9px;white-space:nowrap}
    .vfl-tag.vfl-ok{color:#E569B6;background:#DFEEE9}
    .vfl-acts{display:flex;gap:6px;justify-content:flex-end}
    .vfl-miss{font-size:12px;color:#94a3b8}
    .vfl-foot{font-size:12px;color:#94a3b8;margin-top:14px}
    @media (max-width:640px){.vfl-row{grid-template-columns:auto minmax(0,1fr)}.vfl-tags,.vfl-acts{grid-column:2;justify-content:flex-start}}
</style>
@push('scripts')
<script src="{{ asset('vendor/pdf-lib/pdf-lib.min.js') }}?v=1.17.1"></script>
<script src="{{ asset('js/serenitycaresmi-forms.js') }}?v=4"></script>
<script>
function formsLibrary(cfg) {
    // Blank PDFs are fetched once and reused (kept outside Alpine so they aren't proxied).
    const blankCache = new Map();
    const dataCache = new Map();
    return {
        mode: 'blank', q: '', open: false, hi: 0, person: null, pdata: null, loading: false, busy: '', err: '',
        setMode(m) {
            if (m === this.mode) return;
            this.mode = m; this.person = null; this.pdata = null; this.q = ''; this.err = ''; this.open = false;
            if (m !== 'blank') this.$nextTick(() => this.$refs.q && this.$refs.q.focus());
        },
        matches() {
            const list = cfg.people[this.mode] || [];
            const q = this.q.trim().toLowerCase();
            return (q ? list.filter(p => p.name.toLowerCase().includes(q)) : list).slice(0, 60);
        },
        initials() {
            if (!this.person) return '';
            return this.person.name.split(/\s+/).filter(Boolean).slice(0, 2).map(s => s[0]).join('').toUpperCase();
        },
        chartLink() { return this.person ? cfg.chartUrl[this.mode].replace(cfg.ph, this.person.id) : '#'; },
        async pick(p) {
            this.person = p; this.open = false; this.q = ''; this.err = ''; this.pdata = null;
            const key = this.mode + ':' + p.id;
            if (dataCache.has(key)) { this.pdata = dataCache.get(key); return; }
            this.loading = true;
            try {
                const r = await fetch(cfg.dataUrl[this.mode].replace(cfg.ph, p.id), { headers: { 'Accept': 'application/json' } });
                if (!r.ok) throw new Error('Could not load ' + p.name + '’s chart. Refresh and try again.');
                const j = await r.json();
                const d = { data: j.data || {}, sig: j.agency_signature || null, forms: j.forms || [] };
                dataCache.set(key, d);
                if (this.person && this.person.id === p.id) this.pdata = d;
            } catch (e) { this.err = e.message || 'Something went wrong.'; }
            finally { this.loading = false; }
        },
        clearPerson() { this.person = null; this.pdata = null; this.err = ''; this.$nextTick(() => this.$refs.q && this.$refs.q.focus()); },
        filledFor(subject) { return this.mode === subject && !!this.person; },
        personForm(code) { return this.pdata ? this.pdata.forms.find(f => f.code === code) : null; },
        notInPacket(code, subject) { return this.filledFor(subject) && !!this.pdata && !this.personForm(code); },
        onFile(code, subject) { const f = this.filledFor(subject) ? this.personForm(code) : null; return !!(f && f.on_file); },
        cardNote(subject) {
            if (this.filledFor(subject)) return this.pdata ? 'Pre-filled for ' + this.person.name : 'Loading ' + this.person.name + '’s chart…';
            if (this.mode === 'blank') return 'Blank forms';
            if (this.mode === subject) return 'Pick a ' + subject + ' above to pre-fill';
            return 'Blank forms · pick "For a ' + subject + '" to pre-fill these';
        },
        form(code) { return cfg.forms.find(f => f.code === code); },
        blankUrl(code) { return cfg.blankUrl.replace('__CODE__', encodeURIComponent(code)); },
        async blank(code) {
            if (!blankCache.has(code)) {
                const r = await fetch(this.blankUrl(code));
                if (!r.ok) throw new Error('The ' + code + ' form file is missing from the forms library.');
                blankCache.set(code, new Uint8Array(await r.arrayBuffer()));
            }
            return blankCache.get(code).slice();
        },
        tools() { if (!window.VeloraForms || !window.PDFLib) throw new Error('The form tools did not load. Refresh the page and try again.'); },
        images(f) {
            const s = this.pdata && this.pdata.sig;
            if (!f.agency_sign || !s) return {};
            const bin = atob(s.b64); const u = new Uint8Array(bin.length);
            for (let i = 0; i < bin.length; i++) u[i] = bin.charCodeAt(i);
            return { agency_rep_signature: { bytes: u, type: s.mime } };
        },
        async build(f, flatten) {
            this.tools();
            const bytes = await this.blank(f.code);
            if (this.filledFor(f.subject)) {
                return (await VeloraForms.fillPdf(bytes, this.pdata.data, { flatten: flatten, images: this.images(f) })).bytes;
            }
            return flatten ? (await VeloraForms.fillPdf(bytes, {}, { flatten: true })).bytes : bytes;
        },
        show(win, bytes) {
            const url = URL.createObjectURL(new Blob([bytes], { type: 'application/pdf' }));
            if (win && !win.closed) win.location.href = url; else window.open(url, '_blank');
        },
        save(bytes, name) {
            const a = document.createElement('a');
            a.href = URL.createObjectURL(new Blob([bytes], { type: 'application/pdf' }));
            a.download = name.replace(/[\\\/:*?"<>|]+/g, '-');
            document.body.appendChild(a); a.click(); a.remove();
        },
        async run(label, win, fn) {
            this.err = ''; this.busy = label;
            try { await fn(); }
            catch (e) { this.err = e.message || 'Something went wrong.'; if (win && !win.closed) win.close(); }
            finally { this.busy = ''; }
        },
        printOne(code) {
            const f = this.form(code);
            if (!this.filledFor(f.subject)) { window.open(this.blankUrl(code), '_blank'); return; }
            const w = window.open('', '_blank');
            this.run('one', w, async () => { this.show(w, await this.build(f, true)); });
        },
        downloadOne(code) {
            const f = this.form(code);
            if (!this.filledFor(f.subject)) { window.location.href = this.blankUrl(code) + '?download=1'; return; }
            this.run('one', null, async () => { this.save(await this.build(f, false), f.short + ' - ' + this.person.name + '.pdf'); });
        },
        printPacket(subject) {
            let list = cfg.forms.filter(f => f.subject === subject && f.available);
            if (this.filledFor(subject)) {
                // The person's own packet: their program's forms, skipping ones that don't apply (e.g. live-in only).
                list = this.pdata.forms.filter(pf => pf.available && !pf.optional).map(pf => this.form(pf.code)).filter(Boolean);
            }
            if (!list.length) { this.err = 'No forms uploaded for this packet yet.'; return; }
            const w = window.open('', '_blank');
            this.run('packet-' + subject, w, async () => {
                this.tools();
                await Promise.all(list.map(f => this.blank(f.code)));
                const parts = [];
                for (const f of list) parts.push(await this.build(f, true));
                this.show(w, await VeloraForms.mergePdfs(parts));
            });
        },
    };
}
</script>
@endpush
@endonce
