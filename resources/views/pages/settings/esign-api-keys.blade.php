@extends('pages.settings.shell')

@section('settings_body')
@php
    $keysJson = $keys->values()->all();
@endphp
<div class="max-w-3xl mx-auto pb-12 space-y-5 font-['Onest',sans-serif]"
     x-data="esignApiKeys(@js($keysJson), @js(route('settings.esign-api-keys.store')), @js(route('settings.esign-api-keys.destroy', ['id' => '__ID__'])), @js(csrf_token()))">

    @include('pages.settings.partials.flash')

    <div>
        <h1 class="text-2xl font-black text-[#1e293b] tracking-tight">Partner e-sign API</h1>
        <p class="text-sm text-[#64748b] mt-1 font-semibold">
            Issue live keys for mobile apps and external partners. Keys are org-scoped (org #{{ $organizationId ?? '—' }})
            and sent as <code class="text-xs bg-slate-100 px-1 rounded">X-Api-Key</code> or Bearer.
            Sandbox Try-it-out stays on <a href="{{ url('/api/esign/v1/docs') }}" class="text-[#E569B6] font-bold hover:underline" target="_blank" rel="noopener">API docs</a>.
        </p>
    </div>

    <div class="rounded-2xl border border-[#e2e8f0] bg-white shadow-sm p-5 space-y-4">
        <div>
            <h2 class="text-base font-black text-[#0f172a]">Generate live key</h2>
            <p class="text-xs text-[#94a3b8] mt-0.5 font-semibold">Shown once — copy it into the partner’s secret store before leaving this page.</p>
        </div>
        <div class="flex flex-col sm:flex-row gap-3 sm:items-end">
            <div class="flex-1">
                <label class="block text-xs font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">Label</label>
                <input type="text" x-model="name" placeholder="e.g. Mobile app · production"
                    class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10">
            </div>
            <button type="button" @click="generate()" :disabled="busy"
                class="px-4 py-2.5 rounded-[9px] bg-[#E569B6] text-white text-sm font-bold hover:bg-[#C94A9A] disabled:opacity-50">
                Generate key
            </button>
        </div>

        <div x-show="plain" x-cloak class="rounded-xl border border-[#bbf7d0] bg-[#f0fdf4] p-4 space-y-3">
            <p class="text-xs font-bold text-[#166534] uppercase tracking-wide">Copy this key now</p>
            <div class="flex gap-2 items-stretch">
                <input type="text" readonly :value="plain"
                    class="flex-1 px-3 py-2 rounded-lg border border-[#86efac] bg-white text-sm font-mono text-[#0f172a]">
                <button type="button" @click="copyPlain()"
                    class="px-3 py-2 rounded-lg border border-[#86efac] bg-white text-sm font-bold text-[#E569B6]">Copy</button>
            </div>
            <p class="text-xs text-[#C94A9A] font-semibold" x-text="status" x-show="status"></p>
        </div>
        <p class="text-xs text-[#b91c1c] font-semibold" x-text="error" x-show="error" x-cloak></p>
    </div>

    <div class="rounded-2xl border border-[#e2e8f0] bg-white shadow-sm overflow-hidden">
        <div class="px-5 py-4 border-b border-[#e2e8f0]">
            <h2 class="text-base font-black text-[#0f172a]">Issued keys</h2>
            <p class="text-xs text-[#94a3b8] mt-0.5 font-semibold">Full secrets are never listed. Revoke a key to cut off a partner immediately.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-[11px] uppercase tracking-wide text-[#94a3b8] border-b border-[#f1f5f9]">
                        <th class="px-5 py-3 font-bold">Name</th>
                        <th class="px-5 py-3 font-bold">Preview</th>
                        <th class="px-5 py-3 font-bold">Created</th>
                        <th class="px-5 py-3 font-bold">Last used</th>
                        <th class="px-5 py-3 font-bold"></th>
                    </tr>
                </thead>
                <tbody>
                    <template x-for="row in keys" :key="row.id">
                        <tr class="border-b border-[#f8fafc]">
                            <td class="px-5 py-3 font-semibold text-[#0f172a]" x-text="row.name"></td>
                            <td class="px-5 py-3 font-mono text-xs text-[#64748b]" x-text="row.preview"></td>
                            <td class="px-5 py-3 text-[#64748b]" x-text="row.created_at || '—'"></td>
                            <td class="px-5 py-3 text-[#64748b]" x-text="row.last_used_at || '—'"></td>
                            <td class="px-5 py-3 text-right">
                                <button type="button" @click="revoke(row)"
                                    class="text-xs font-bold text-[#b91c1c] hover:underline">Revoke</button>
                            </td>
                        </tr>
                    </template>
                    <tr x-show="keys.length === 0">
                        <td colspan="5" class="px-5 py-8 text-center text-sm text-[#94a3b8] font-semibold">No partner e-sign keys yet.</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
function esignApiKeys(initialKeys, storeUrl, destroyUrlTemplate, csrf) {
    return {
        keys: initialKeys || [],
        name: 'Partner e-sign',
        plain: '',
        status: '',
        error: '',
        busy: false,
        async generate() {
            this.busy = true;
            this.error = '';
            this.status = '';
            this.plain = '';
            try {
                const res = await fetch(storeUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({ name: this.name || 'Partner e-sign' }),
                });
                const data = await res.json();
                if (!res.ok || !data.ok) {
                    this.error = data.message || 'Could not generate key.';
                    this.busy = false;
                    return;
                }
                this.plain = data.key;
                this.status = 'Key ready — copy it before you navigate away.';
                this.keys.unshift({
                    id: data.api_key_id,
                    name: data.name,
                    organization_id: data.organization_id,
                    active: true,
                    preview: data.key.slice(0, 10) + '…' + data.key.slice(-4),
                    created_at: 'Just now',
                    last_used_at: null,
                });
            } catch (e) {
                this.error = 'Network error generating key.';
            }
            this.busy = false;
        },
        async copyPlain() {
            try {
                await navigator.clipboard.writeText(this.plain);
                this.status = 'Copied to clipboard.';
            } catch (e) {
                this.status = 'Select the key and copy manually.';
            }
        },
        async revoke(row) {
            if (!confirm('Revoke “' + row.name + '”? Partners using this key will get 401 immediately.')) return;
            this.error = '';
            try {
                const url = destroyUrlTemplate.replace('__ID__', String(row.id));
                const res = await fetch(url, {
                    method: 'DELETE',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });
                const data = await res.json();
                if (!res.ok || !data.ok) {
                    this.error = data.message || 'Could not revoke key.';
                    return;
                }
                this.keys = this.keys.filter(k => k.id !== row.id);
            } catch (e) {
                this.error = 'Network error revoking key.';
            }
        },
    };
}
</script>
@endsection
