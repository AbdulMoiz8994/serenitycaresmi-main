{{-- Audit Trail — wired to the real append-only activity log (activity_logs)
     for this client + its authorizations, contacts and schedule events, plus
     status-history transitions. --}}
@php
    $auditRows = $clientAudit ?? collect();

    $actionToneClass = [
        'Record created' => 'text-[#E569B6]',
        'Record deleted' => 'text-[#dc2626]',
        'Field edited'   => 'text-[#0f172a]',
        'Status changed' => 'text-[#E569B6]',
    ];
@endphp

<div x-show="activeTab === 'communications'" x-cloak class="space-y-4" x-data="{ q: '', open: false }">
    <button type="button" class="vx-audit-tg" @click="open = !open"><span>Full audit trail</span><small>{{ $auditRows->count() }} {{ \Illuminate\Support\Str::plural('entry', $auditRows->count()) }} · read-only · searchable</small><em x-text="open ? 'Hide' : 'Show'"></em></button>
    <div x-show="open" x-cloak class="space-y-4">

    {{-- Read-only banner --}}
    <div class="rounded-2xl border border-[#cdddf5] bg-[#e8f0fc] p-5 flex items-center gap-3.5">
        <span class="w-11 h-11 rounded-xl bg-[#dbe7fa] text-[#E569B6] flex items-center justify-center shrink-0">
            <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
        </span>
        <div>
            <h3 class="text-base font-bold text-[#C94A9A]">Read-only activity log</h3>
            <p class="text-sm text-[#3b6cc4] mt-0.5">Every create, edit, and status change on this client — and on its authorizations, contacts, and schedule — is recorded here with who made it, before→after values, and the source. Entries are appended automatically and are not editable.</p>
        </div>
    </div>

    {{-- Search --}}
    <div class="flex items-center gap-2.5 flex-wrap">
        <div class="relative">
            <svg class="w-4 h-4 text-[#94a3b8] absolute left-3 top-1/2 -translate-y-1/2" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg>
            <input type="text" x-model="q" placeholder="Search this client's audit log…" class="w-[280px] pl-9 pr-3 py-2 rounded-[9px] border border-card-border bg-white text-sm outline-none focus:border-[#E569B6]">
        </div>
        <span class="text-xs text-[#94a3b8]" x-show="q !== ''">Filtering by “<span x-text="q"></span>”</span>
    </div>

    {{-- Table --}}
    <x-ui.panel bodyClass="p-0">
        <div class="w-full overflow-x-auto no-scrollbar">
            <table class="w-full min-w-[920px] border-collapse">
                <thead>
                    <tr class="border-b border-card-border bg-white/60">
                        @foreach(['Timestamp','Actor','Action','Entity / Change','Source'] as $col)
                            <th class="px-5 py-3 text-left text-xs font-bold text-[#94a3b8] uppercase tracking-wider whitespace-nowrap">{{ $col }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-card-border">
                    @forelse($auditRows as $r)
                        @php
                            $ts = $r['ts'] ?? null;
                            $dateStr = $ts ? \Carbon\Carbon::parse($ts)->format('Y-m-d') : '—';
                            $timeStr = $ts ? \Carbon\Carbon::parse($ts)->format('H:i:s') : '';
                            $hay = strtolower(trim(($r['actor'] ?? '').' '.($r['action'] ?? '').' '.($r['entity'] ?? '').' '.($r['change'] ?? '').' '.($r['source'] ?? '').' '.$dateStr));
                            $isSystem = ($r['atype'] ?? '') === 'system';
                        @endphp
                        <tr class="hover:bg-white/50 transition-colors align-top"
                            x-show="q === '' || {{ \Illuminate\Support\Js::from($hay) }}.includes(q.toLowerCase())">
                            <td class="px-5 py-3.5 whitespace-nowrap">
                                <div class="text-sm font-semibold text-[#0f172a]">{{ $dateStr }}</div>
                                <div class="text-xs text-[#94a3b8]">{{ $timeStr }}</div>
                            </td>
                            <td class="px-5 py-3.5 whitespace-nowrap">
                                <div class="flex items-center gap-2">
                                    @if($isSystem)
                                        <span class="w-7 h-7 rounded-full bg-[#dbe7fa] text-[#E569B6] flex items-center justify-center shrink-0"><svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="4" y="7" width="16" height="12" rx="2"/><path d="M9 7V4h6v3"/></svg></span>
                                    @else
                                        <span class="w-7 h-7 rounded-full bg-[#c9d8ee] text-[#334155] text-xs font-bold flex items-center justify-center shrink-0">{{ strtoupper(mb_substr($r['actor'] ?? '?',0,1).mb_substr(explode(' ',($r['actor'] ?? '').' ')[1] ?? '',0,1)) }}</span>
                                    @endif
                                    <div>
                                        <div class="text-sm font-semibold text-[#0f172a]">{{ $r['actor'] ?? 'System' }}</div>
                                        <div class="text-xs text-[#94a3b8]">{{ $r['role'] ?? '' }}</div>
                                    </div>
                                </div>
                            </td>
                            <td class="px-5 py-3.5 whitespace-nowrap text-sm font-semibold {{ $actionToneClass[$r['action'] ?? ''] ?? 'text-[#0f172a]' }}">{{ $r['action'] ?? 'Change' }}</td>
                            <td class="px-5 py-3.5">
                                <div class="text-sm text-[#475569]">{{ $r['entity'] ?? '—' }}</div>
                                @if(! empty($r['change']))<div class="mt-1 text-sm text-[#0f172a] font-medium">{{ $r['change'] }}</div>@endif
                            </td>
                            <td class="px-5 py-3.5 whitespace-nowrap text-sm text-[#64748b]">{{ $r['source'] ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-5 py-12 text-center text-sm text-[#94a3b8] italic">No audit entries recorded for this client yet. Edits, status changes, and record activity will appear here automatically.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($auditRows->isNotEmpty())
            <div class="flex items-center justify-between px-5 py-4 border-t border-card-border">
                <span class="text-sm text-[#94a3b8]">Showing {{ $auditRows->count() }} {{ \Illuminate\Support\Str::plural('entry', $auditRows->count()) }} · newest first</span>
            </div>
        @endif
    </x-ui.panel>
</div>
</div>
