{{--
    Serenity Cares — Forms & signatures (Documents tab, client + caregiver). Sep 2026.
    Lists the agency packet in its fixed order, pre-filled from this chart:
      Print (pre-filled, ready to sign) · Fill online (editable PDF) · Blank · Upload signed.
    "Print packet" merges the ticked forms into one PDF; "Upload signed packet" splits a
    scanned packet back into one document per form and files each one in its folder.
    Include with: @include('partials.forms-packet', ['fpType' => 'client'|'caregiver', 'fpSubject' => $model])
--}}
@php
    $fpIsClient = $fpType === 'client';
    $fpForms = $fpIsClient
        ? \App\Support\FormsLibrary::forClient($fpSubject)
        : \App\Support\FormsLibrary::forCaregiver($fpSubject);
    $fpName = trim($fpSubject->first_name.' '.$fpSubject->last_name);
    $fpPrimaryEmail = trim((string) ($fpSubject->email ?? '')) ?: null;
    $fpCfg = [
        'type' => $fpType,
        'name' => $fpName,
        'forms' => $fpForms,
        'primaryEmail' => $fpPrimaryEmail,
        'dataUrl' => route('forms-library.data', ['type' => $fpType, 'id' => $fpSubject->id]),
        'esignUrl' => route('forms-library.esign', ['type' => $fpType, 'id' => $fpSubject->id]),
        'blankUrl' => route('forms-library.blank', ['code' => '__CODE__']),
        'storeUrl' => route('documents.store'),
        'csrf' => csrf_token(),
        'docType' => $fpIsClient ? 'Client' : 'Employee',
        'docId' => $fpSubject->id,
        'after' => $fpIsClient
            ? route('clients.show', ['id' => $fpSubject->id, 'tab' => 'documents'])
            : route('caregivers.show', ['id' => $fpSubject->id, 'tab' => 'documents']),
    ];
    $fpOnFile = collect($fpForms)->where('on_file', true)->count();
@endphp

@if(count($fpForms))
<div class="vfp-card" x-data="formsPacket(@js($fpCfg))">
    <div class="vfp-h">
        <span class="vfp-ic" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><path d="M8 17c1.5-2 2.5-2 3.5 0s2 2 4.5-1"/></svg></span>
        <div class="vfp-ht">
            <h3>Forms &amp; signatures</h3>
            <p>{{ $fpIsClient ? 'Client' : 'Caregiver' }} packet · pre-filled from this chart · {{ $fpOnFile }} of {{ count($fpForms) }} signed on file</p>
        </div>
        <div class="vfp-acts">
            <button type="button" class="vfp-btn" @click="openUpload()">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 16V4M7 9l5-5 5 5M5 20h14"/></svg>Upload signed packet</button>
            <button type="button" class="vfp-btn" @click="openEsign()" :disabled="busy === 'esign'" title="Send ticked e-signable forms by email">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 2 11 13"/><path d="M22 2 15 22l-4-9-9-4z"/></svg>
                <span x-text="busy === 'esign' ? 'Sending…' : 'Send for e-signature'"></span></button>
            <button type="button" class="vfp-btn vfp-pri" @click="printPacket()" :disabled="busy === 'packet'">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9V2h12v7"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
                <span x-text="busy === 'packet' ? 'Preparing…' : 'Print packet (' + chosen().length + ')'"></span></button>
        </div>
    </div>

    <p class="vfp-err" x-show="err" x-cloak x-text="err"></p>
    <p class="vfp-ok" x-show="okMsg" x-cloak x-text="okMsg"></p>

    @include('partials.forms-esign-send-modal')

    <div class="vfp-list">
        @foreach($fpForms as $i => $f)
        <div class="vfp-row {{ $f['on_file'] ? 'is-ok' : '' }}">
            <label class="vfp-pick" title="Include in the printed packet">
                <input type="checkbox" x-model="sel[@js($f['code'])]" @disabled(! $f['available'])>
                <span>{{ $i + 1 }}</span>
            </label>
            <div class="vfp-l">
                <b>{{ $f['title'] }}</b>
                <small>
                    Signed by {{ strtolower($f['signers']) }} · {{ $f['pages'] }} {{ $f['pages'] == 1 ? 'page' : 'pages' }}
                    @if($f['note']) · {{ $f['note'] }}@endif
                    @if($f['optional']) · <em>not needed unless live-in</em>@endif
                </small>
            </div>
            <div class="vfp-st">
                @if($f['on_file'])
                    <a href="{{ $f['doc_url'] }}" target="_blank" class="vx-pill vx-t-green" title="Open the signed copy">Signed · {{ $f['doc_date'] }}</a>
                @elseif(! $f['available'])
                    <span class="vx-pill vx-t-amber">Form file missing</span>
                @else
                    <span class="vx-pill vx-t-amber">Not on file</span>
                @endif
            </div>
            <div class="vfp-a">
                @if($f['available'])
                    <button type="button" class="vfp-lk" @click="printOne(@js($f['code']))" :disabled="busy !== ''">Print</button>
                    <button type="button" class="vfp-lk" @click="fillOnline(@js($f['code']))" :disabled="busy !== ''" title="Download a pre-filled PDF that can still be edited">Fill online</button>
                    <button type="button" class="vfp-lk vfp-mut" @click="blankOne(@js($f['code']))" title="Open the blank form">Blank</button>
                @endif
                <button type="button" class="vfp-btn vfp-xs" @click="$dispatch('open-scan', { name: @js($f['title'].' (signed) — '.$fpName), folder: @js($f['folder']) })">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 16V4M7 9l5-5 5 5M5 20h14"/></svg>Upload signed</button>
            </div>
        </div>
        @endforeach
    </div>
    <p class="vfp-foot">Anything the chart doesn't have yet is left blank to fill in by hand. Signed copies file into their folders and tick off automatically. <a href="{{ route('forms-library.index') }}" class="font-semibold text-[#E569B6] hover:underline">All blank forms →</a></p>

    {{-- Upload a signed packet → split into one document per form --}}
    <template x-teleport="body">
        <div x-show="upOpen" x-cloak class="fixed inset-0 z-[999999] flex items-center justify-center p-4">
            <div class="fixed inset-0 bg-black/40 backdrop-blur-sm" @click="upOpen = false"></div>
            <div class="relative w-full max-w-xl bg-white rounded-[20px] shadow-2xl overflow-hidden" @click.stop>
                <div class="px-7 py-5 border-b border-[#eef2f9] flex justify-between items-center">
                    <div>
                        <h3 class="text-lg font-bold text-[#0f172a]">Upload signed packet</h3>
                        <p class="text-sm text-[#64748b] mt-0.5">One scanned PDF in → one document per form, filed in its folder.</p>
                    </div>
                    <button type="button" @click="upOpen = false" class="w-8 h-8 rounded-full border border-[#eef2f9] flex items-center justify-center text-[#94a3b8] hover:bg-[#f8fafc]">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                    </button>
                </div>
                <div class="p-7 space-y-4 max-h-[70vh] overflow-y-auto">
                    <input type="file" accept="application/pdf,.pdf" x-ref="upFile" class="hidden" @change="pickUp($event)">
                    <div class="flex items-center justify-between gap-3 rounded-xl border border-[#e2e8f0] bg-[#f8fafc] px-4 py-3">
                        <div class="min-w-0">
                            <div class="text-sm font-bold text-[#0f172a] truncate" x-text="upFile ? upFile.name : 'No file selected'"></div>
                            <div class="text-xs text-[#94a3b8]" x-text="upFile ? (upPages + ' pages') : 'Scan the signed packet as one PDF'"></div>
                        </div>
                        <button type="button" class="vfp-btn" @click="$refs.upFile.click()" x-text="upFile ? 'Replace' : 'Choose PDF'"></button>
                    </div>
                    <p class="text-xs text-[#b45309] font-semibold" x-show="upFile && upPages && upPages !== upExpected()" x-cloak
                       x-text="'This scan has ' + upPages + ' pages; the forms below add up to ' + upExpected() + '. Adjust the page ranges before saving.'"></p>
                    <div class="vfp-ranges">
                        <template x-for="r in upRanges" :key="r.code">
                            <div class="vfp-rg" :class="!r.on && 'is-off'">
                                <label><input type="checkbox" x-model="r.on"> <span x-text="r.title"></span></label>
                                <span class="vfp-pg">pages <input type="number" min="1" x-model.number="r.from"> – <input type="number" min="1" x-model.number="r.to"></span>
                            </div>
                        </template>
                    </div>
                    <p class="text-sm font-semibold text-[#E569B6]" x-show="upMsg" x-cloak x-text="upMsg"></p>
                </div>
                <div class="px-7 py-4 border-t border-[#eef2f9] flex items-center justify-between">
                    <button type="button" class="vfp-btn" @click="upOpen = false">Cancel</button>
                    <button type="button" class="vfp-btn vfp-pri" @click="saveUpload()" :disabled="!upFile || upBusy">
                        <span x-text="upBusy ? 'Filing…' : 'Split & file'"></span></button>
                </div>
            </div>
        </div>
    </template>
</div>

@once
<style>
    .vfp-card{background:#fff;border:1px solid #e2e8f0;border-radius:16px;overflow:hidden}
    .vfp-h{display:flex;align-items:center;gap:12px;padding:16px 20px;border-bottom:1px solid #eef2f6;flex-wrap:wrap}
    .vfp-ic{width:36px;height:36px;border-radius:10px;background:#DFEEE9;color:#E569B6;display:flex;align-items:center;justify-content:center;flex:none}
    .vfp-ic svg{width:18px;height:18px}
    .vfp-ht{flex:1;min-width:220px}
    .vfp-ht h3{font-size:16px;font-weight:700;color:#0f172a;line-height:1.2}
    .vfp-ht p{font-size:13px;color:#64748b;margin-top:2px}
    .vfp-acts{display:flex;gap:8px;flex-wrap:wrap}
    .vfp-btn{display:inline-flex;align-items:center;gap:6px;font-size:13px;font-weight:600;color:#334155;background:#fff;border:1px solid #d5dee8;border-radius:9px;padding:7px 12px;transition:background .15s,border-color .15s}
    .vfp-btn:hover:not(:disabled){border-color:#E569B6;color:#E569B6}
    .vfp-btn:disabled{opacity:.5;cursor:not-allowed}
    .vfp-btn svg{width:14px;height:14px}
    .vfp-pri{background:#E569B6;border-color:#E569B6;color:#fff}
    .vfp-pri:hover:not(:disabled){background:#C94A9A;color:#fff}
    .vfp-xs{padding:5px 10px;font-size:12px}
    .vfp-err{margin:10px 20px 0;font-size:13px;font-weight:600;color:#b42318}
    .vfp-ok{margin:10px 20px 0;font-size:13px;font-weight:600;color:#C94A9A}
    .vfp-list{padding:4px 0}
    .vfp-row{display:grid;grid-template-columns:auto minmax(0,1fr) auto auto;align-items:center;gap:14px;padding:11px 20px;border-bottom:1px solid #f1f5f9}
    .vfp-row:last-child{border-bottom:0}
    .vfp-pick{display:flex;align-items:center;gap:8px;cursor:pointer}
    .vfp-pick input{width:15px;height:15px;accent-color:#E569B6}
    .vfp-pick span{width:22px;height:22px;border-radius:50%;background:#f1f5f9;color:#64748b;font-size:11px;font-weight:700;display:flex;align-items:center;justify-content:center}
    .vfp-row.is-ok .vfp-pick span{background:#DFEEE9;color:#E569B6}
    .vfp-l b{display:block;font-size:14px;color:#0f172a;font-weight:600}
    .vfp-l small{display:block;font-size:12px;color:#94a3b8;margin-top:1px}
    .vfp-l em{font-style:normal;color:#b45309}
    .vfp-a{display:flex;align-items:center;gap:12px;justify-content:flex-end}
    .vfp-lk{font-size:13px;font-weight:600;color:#E569B6}
    .vfp-lk:hover:not(:disabled){color:#C94A9A;text-decoration:underline}
    .vfp-lk:disabled{opacity:.45}
    .vfp-mut{color:#64748b}
    .vfp-foot{padding:10px 20px 14px;font-size:12px;color:#94a3b8;border-top:1px solid #f1f5f9}
    .vfp-ranges{border:1px solid #e2e8f0;border-radius:12px;overflow:hidden}
    .vfp-rg{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:9px 12px;border-bottom:1px solid #f1f5f9;font-size:13px;color:#0f172a}
    .vfp-rg:last-child{border-bottom:0}
    .vfp-rg.is-off{opacity:.5}
    .vfp-rg label{display:flex;align-items:center;gap:8px;font-weight:600}
    .vfp-rg input[type=checkbox]{accent-color:#E569B6}
    .vfp-pg{color:#64748b;font-size:12px;white-space:nowrap}
    .vfp-pg input{width:52px;margin:0 2px;padding:3px 6px;border:1px solid #d5dee8;border-radius:7px;font-size:13px}
    @media (max-width:900px){.vfp-row{grid-template-columns:auto minmax(0,1fr);}.vfp-st,.vfp-a{grid-column:2;justify-content:flex-start}}
</style>
@push('scripts')
<script src="{{ asset('vendor/pdf-lib/pdf-lib.min.js') }}?v=1.17.1"></script>
<script src="{{ asset('js/serenitycaresmi-forms.js') }}?v=4"></script>
<script>
function formsPacket(cfg) {
    // Blank PDFs are fetched once per page and reused (kept outside Alpine so they are not proxied).
    const blankCache = new Map();
    return {
        forms: cfg.forms, sel: {}, busy: '', err: '', okMsg: '', data: null, sig: null,
        upOpen: false, upFile: null, upBytes: null, upPages: 0, upRanges: [], upBusy: false, upMsg: '',
        esignOpen: false, esignChoice: 'primary', esignPrimaryEntered: '', esignSecondary: '',
        esignAlsoPrimary: true, esignProvider: 'auto', esignError: '', showEsignProvider: true,
        primaryEmail: cfg.primaryEmail || null,
        init() { this.forms.forEach(f => { this.sel[f.code] = f.available && !f.optional; }); },
        chosen() { return this.forms.filter(f => this.sel[f.code] && f.available); },
        esignableChosen() { return this.chosen().filter(f => f.esign); },
        openEsign() {
            this.err = ''; this.okMsg = ''; this.esignError = '';
            const list = this.esignableChosen();
            if (!list.length) {
                this.err = 'Tick at least one form that supports e-signature (and is available).';
                return;
            }
            this.esignChoice = 'primary';
            this.esignOpen = true;
        },
        async confirmEsignSend() {
            this.esignError = '';
            const emailOk = (v) => !!v && /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v);
            if (this.esignChoice === 'primary') {
                const p = this.primaryEmail || (this.esignPrimaryEntered || '').trim();
                if (!emailOk(p)) { this.esignError = 'Enter a valid primary email address.'; return; }
            }
            if (this.esignChoice === 'secondary') {
                const v = (this.esignSecondary || '').trim();
                if (!emailOk(v)) { this.esignError = 'Enter a valid secondary email address.'; return; }
            }
            const codes = this.esignableChosen().map(f => f.code);
            if (!codes.length) { this.esignError = 'Tick at least one e-signable form.'; return; }
            this.esignOpen = false;
            this.busy = 'esign'; this.err = ''; this.okMsg = '';
            try {
                const res = await fetch(cfg.esignUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': cfg.csrf,
                    },
                    body: JSON.stringify({
                        codes,
                        provider: this.esignProvider,
                        esign_email_choice: this.esignChoice,
                        esign_primary_email: !this.primaryEmail ? (this.esignPrimaryEntered || '').trim() : '',
                        esign_secondary_email: this.esignChoice === 'secondary' ? (this.esignSecondary || '').trim() : '',
                        esign_also_primary: this.esignAlsoPrimary ? 1 : 0,
                    }),
                });
                const j = await res.json().catch(() => ({}));
                if (!res.ok || !j.ok) {
                    const msg = j.message
                        || (j.errors && Object.values(j.errors).flat().join(' '))
                        || 'Could not send for e-signature.';
                    throw new Error(msg);
                }
                this.okMsg = j.message + (j.errors && j.errors.length ? ' (' + j.errors.join(' ') + ')' : '');
                if (j.primary_saved) this.primaryEmail = j.primary_saved;
            } catch (e) {
                this.err = e.message || 'Could not send for e-signature.';
            } finally {
                this.busy = '';
            }
        },
        async load() {
            if (this.data) return;
            const r = await fetch(cfg.dataUrl, { headers: { 'Accept': 'application/json' } });
            if (!r.ok) throw new Error('Could not load this chart’s details. Refresh and try again.');
            const j = await r.json();
            this.data = j.data || {}; this.sig = j.agency_signature || null;
        },
        async blank(code) {
            if (blankCache.has(code)) return blankCache.get(code).slice();
            const r = await fetch(cfg.blankUrl.replace('__CODE__', encodeURIComponent(code)));
            if (!r.ok) throw new Error('The ' + code + ' form file is missing from the forms library.');
            const u = new Uint8Array(await r.arrayBuffer());
            blankCache.set(code, u);
            return u.slice();
        },
        images(f) {
            if (!f.agency_sign || !this.sig) return {};
            const bin = atob(this.sig.b64); const u = new Uint8Array(bin.length);
            for (let i = 0; i < bin.length; i++) u[i] = bin.charCodeAt(i);
            return { agency_rep_signature: { bytes: u, type: this.sig.mime } };
        },
        async filled(f, flatten) {
            if (!window.VeloraForms || !window.PDFLib) throw new Error('The form tools did not load. Refresh the page and try again.');
            await this.load();
            const res = await VeloraForms.fillPdf(await this.blank(f.code), this.data, { flatten: flatten, images: this.images(f) });
            return res.bytes;
        },
        show(win, bytes) {
            const url = URL.createObjectURL(new Blob([bytes], { type: 'application/pdf' }));
            if (win && !win.closed) win.location.href = url; else window.open(url, '_blank');
        },
        download(bytes, name) {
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
        byCode(c) { return this.forms.find(f => f.code === c); },
        printOne(code) {
            const f = this.byCode(code);
            const w = window.open('', '_blank');
            this.run('print', w, async () => { this.show(w, await this.filled(f, true)); });
        },
        fillOnline(code) {
            const f = this.byCode(code);
            this.run('fill', null, async () => { this.download(await this.filled(f, false), f.short + ' - ' + cfg.name + '.pdf'); });
        },
        blankOne(code) { window.open(cfg.blankUrl.replace('__CODE__', encodeURIComponent(code)), '_blank'); },
        printPacket() {
            const list = this.chosen();
            if (!list.length) { this.err = 'Tick at least one form to print.'; return; }
            const w = window.open('', '_blank');
            this.run('packet', w, async () => {
                const parts = [];
                // Download everything at once, then fill each form in order.
                await Promise.all([this.load(), ...list.map(f => this.blank(f.code))]);
                for (const f of list) parts.push(await this.filled(f, true));
                this.show(w, await VeloraForms.mergePdfs(parts));
            });
        },
        openUpload() {
            this.upOpen = true; this.upFile = null; this.upBytes = null; this.upPages = 0; this.upMsg = '';
            let p = 1;
            this.upRanges = this.chosen().map(f => { const r = { code: f.code, title: f.title, folder: f.folder, from: p, to: p + f.pages - 1, on: true }; p += f.pages; return r; });
        },
        upExpected() { return this.upRanges.filter(r => r.on).reduce((n, r) => Math.max(n, r.to || 0), 0); },
        async pickUp(e) {
            const file = e.target.files && e.target.files[0];
            if (!file) return;
            this.upMsg = '';
            try {
                this.upBytes = new Uint8Array(await file.arrayBuffer());
                this.upPages = await VeloraForms.pageCount(this.upBytes);
                this.upFile = file;
            } catch (err) { this.upFile = null; this.upMsg = 'That file could not be read as a PDF.'; }
        },
        async saveUpload() {
            const ranges = this.upRanges.filter(r => r.on);
            if (!this.upBytes || !ranges.length) return;
            const bad = ranges.find(r => !(r.from >= 1 && r.to >= r.from && r.to <= this.upPages));
            if (bad) { this.upMsg = 'Check the pages for ' + bad.title + ' (this scan has ' + this.upPages + ' pages).'; return; }
            this.upBusy = true; this.upMsg = 'Splitting the packet…';
            try {
                const parts = await VeloraForms.splitPdf(this.upBytes, ranges);
                let n = 0;
                for (let i = 0; i < ranges.length; i++) {
                    if (!parts[i]) continue;
                    const r = ranges[i];
                    const fd = new FormData();
                    fd.append('_token', cfg.csrf);
                    fd.append('documentable_type', cfg.docType);
                    fd.append('documentable_id', cfg.docId);
                    fd.append('name', r.title + ' (signed) — ' + cfg.name);
                    fd.append('category', r.folder);
                    fd.append('file', new File([parts[i]], r.code + ' signed.pdf', { type: 'application/pdf' }));
                    this.upMsg = 'Filing ' + r.title + '…';
                    const res = await fetch(cfg.storeUrl, { method: 'POST', body: fd, headers: { 'X-CSRF-TOKEN': cfg.csrf } });
                    if (!res.ok) throw new Error('Could not save ' + r.title + ' (error ' + res.status + ').');
                    n++;
                }
                this.upMsg = n + ' ' + (n === 1 ? 'document' : 'documents') + ' filed. Refreshing…';
                window.location.href = cfg.after;
            } catch (e) {
                this.upMsg = e.message || 'Something went wrong while filing.';
            } finally { this.upBusy = false; }
        },
    };
}
</script>
@endpush
@endonce
@endif
