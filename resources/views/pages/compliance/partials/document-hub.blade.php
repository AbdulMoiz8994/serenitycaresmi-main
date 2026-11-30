{{-- Document Hub — always on the monthly compliance canvas --}}
<div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
    <x-ui.panel>
        <h4 class="text-[13px] font-bold text-[#0F172A] mb-0.5">Document Hub</h4>
        <p class="text-[11px] text-slate-400 mb-3">Uploading center</p>
        <div class="relative mb-4">
            <svg class="w-4 h-4 text-[#94a3b8] absolute left-3.5 top-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
            <input type="search" x-model="hubSearch" placeholder="Search every document"
                class="w-full pl-10 pr-4 py-2.5 bg-[#f8fafc] border border-[#e2e8f0] rounded-xl text-[12.5px] font-semibold text-[#1e293b] placeholder:text-[#94a3b8] outline-none focus:ring-2 focus:ring-[#E569B6]/10 focus:border-[#E569B6]/40">
        </div>
        <p class="text-[11px] font-black uppercase tracking-wider text-[#94a3b8] mb-2" x-text="hubSearch.trim() ? 'Search results' : 'Recent activity'"></p>
        <div class="space-y-2 mb-4 min-h-[120px]">
            <template x-if="hubSearch.trim()">
                <div>
                    <template x-for="doc in hubMatches" :key="'hub'+doc.id">
                        <div class="flex items-center gap-3 py-2 px-2.5 rounded-xl hover:bg-[#f8fafc] transition-colors">
                            <span class="w-8 h-8 rounded-lg bg-[#FCE8F5] text-[#E569B6] flex items-center justify-center shrink-0">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                            </span>
                            <div class="min-w-0 flex-1">
                                <p class="text-[12px] font-bold text-[#0F172A] truncate" x-text="doc.name"></p>
                                <p class="text-[11px] text-[#94a3b8] truncate" x-text="doc.who || '—'"></p>
                            </div>
                            <a :href="doc.download" class="text-[11px] font-bold text-[#E569B6] shrink-0">Download</a>
                        </div>
                    </template>
                    <p x-show="hubMatches.length === 0" class="text-[12px] text-[#94a3b8] italic py-3">No documents match that search.</p>
                </div>
            </template>
            <div x-show="!hubSearch.trim()">
                @forelse($hubActivity as $row)
                    <div class="flex items-center gap-3 py-2 px-2.5 rounded-xl hover:bg-[#f8fafc] transition-colors">
                        <span class="w-8 h-8 rounded-lg bg-[#FCE8F5] text-[#E569B6] flex items-center justify-center shrink-0">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="text-[12px] font-bold text-[#0F172A] truncate">{{ $row['label'] }}</p>
                            <p class="text-[11px] text-[#94a3b8] truncate">{{ $row['who'] ?: '—' }}</p>
                        </div>
                        <span class="px-2 py-0.5 rounded-full text-[9px] font-black uppercase tracking-wide shrink-0 {{ $row['tone'] === 'red' ? 'bg-red-50 text-red-700' : 'bg-[#FCE8F5] text-[#E569B6]' }}">{{ $row['tag'] }}</span>
                    </div>
                @empty
                    <p class="text-[12px] text-[#94a3b8] italic py-3">No recent document activity.</p>
                @endforelse
            </div>
        </div>
        <button type="button" @click="showUploadModal = true"
            class="w-full mt-auto py-3 bg-[#E569B6] text-white rounded-full text-[12px] font-bold shadow-md shadow-[#E569B6]/20 hover:bg-[#C94A9A] transition-colors flex items-center justify-center gap-2">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
            Upload Document
        </button>
    </x-ui.panel>

    <x-ui.panel>
        <h4 class="text-[13px] font-bold text-[#0F172A] mb-3 flex items-center gap-2">
            <span class="w-7 h-7 rounded-lg bg-[#FFF8EB] text-[#B54708] flex items-center justify-center">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>
            </span>
            Needs attention
        </h4>
        @php
            $na = [
                ['Documents expired', $needsAttention['expired'], 'red', 'compliance-critical'],
                ['Pending review', $needsAttention['pending_review'], 'amber', 'compliance-verify'],
                ['Expiring ≤30d', $needsAttention['expiring'], 'amber', 'compliance-critical'],
                ['ICHAT expiring ≤30d', $needsAttention['ichat_expiring'], 'amber', 'background'],
                ['Signed compliance forms', $needsAttention['signed_forms'], 'green', 'compliance-signed'],
            ];
        @endphp
        <div class="divide-y divide-[#f1f5f9]">
            @foreach($na as [$label, $count, $tone, $target])
                <button type="button"
                    @click="{{ $target === 'background' ? "setTab('background')" : "scrollTo('".$target."')" }}"
                    class="flex items-center gap-3 py-2.5 text-[12.5px] text-[#475569] w-full text-left hover:text-[#0F172A]">
                    <span>{{ $label }}</span>
                    <span class="ml-auto px-2.5 py-0.5 rounded-full text-[11px] font-bold {{ $tone === 'red' ? 'bg-red-50 text-red-700' : ($tone === 'green' ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700') }}">{{ $count }}</span>
                </button>
            @endforeach
        </div>
        <div class="mt-4 pt-4 border-t border-[#f1f5f9] flex items-center justify-between gap-3">
            <div>
                <p class="text-[12px] font-bold text-[#0F172A]">Stay in the loop</p>
                <p class="text-[11px] text-[#64748b] mt-0.5">Email alerts when items go late or expire — coming soon.</p>
            </div>
            <button type="button" disabled aria-disabled="true" title="Notification preference coming soon"
                class="relative inline-flex h-6 w-11 shrink-0 cursor-not-allowed items-center rounded-full bg-[#cbd5e1] opacity-60 focus:outline-none"
                role="switch" aria-checked="false">
                <span class="pointer-events-none inline-block h-5 w-5 transform rounded-full bg-white shadow translate-x-0.5"></span>
            </button>
        </div>
    </x-ui.panel>
</div>

<div class="grid grid-cols-1 xl:grid-cols-3 gap-5">
    <x-ui.panel id="compliance-critical">
        <h4 class="text-[13px] font-bold text-[#0F172A] mb-3">Critical issues</h4>
        <div class="space-y-2 max-h-64 overflow-y-auto">
            @forelse($expired->merge($expiringSoon) as $doc)
                <div class="flex items-center justify-between gap-2 py-1.5"
                     x-show="matchesHub({{ json_encode(strtolower(($doc->name ?? '').' '.($doc->documentable?->first_name ?? '').' '.($doc->documentable?->last_name ?? ''))) }})">
                    <div class="min-w-0">
                        <p class="text-[12px] font-bold text-[#0F172A] truncate">{{ $doc->name }}</p>
                        <p class="text-[11px] text-[#94a3b8] truncate">{{ $doc->documentable?->first_name }} {{ $doc->documentable?->last_name }}</p>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <span class="px-2 py-0.5 text-[10px] font-bold rounded-full {{ $doc->isExpired() ? 'bg-red-50 text-red-700' : 'bg-amber-50 text-amber-700' }}">{{ $doc->isExpired() ? 'Overdue' : 'Due' }}</span>
                        <a href="{{ route('documents.download', $doc->id) }}" class="text-[#E569B6] text-[11px] font-bold">Download</a>
                    </div>
                </div>
            @empty
                <p class="text-[12px] text-[#94a3b8] italic py-4">No expired or expiring documents.</p>
            @endforelse
        </div>
    </x-ui.panel>

    <x-ui.panel id="compliance-signed">
        <h4 class="text-[13px] font-bold text-[#0F172A] mb-3">Signed Compliance Forms</h4>
        <div class="space-y-2 max-h-64 overflow-y-auto">
            @forelse($signedComplianceForms as $submission)
                <div class="flex items-center justify-between gap-2 py-1.5"
                     x-show="matchesHub({{ json_encode(strtolower(($submission->template?->name ?? '').' '.$submission->subjectName())) }})">
                    <div class="min-w-0">
                        <p class="text-[12px] font-bold text-[#0F172A] truncate">{{ $submission->template?->name }}</p>
                        <p class="text-[11px] text-[#94a3b8] truncate">{{ $submission->subjectName() }} · {{ $submission->signed_at?->format('M j, Y') ?? '—' }}</p>
                    </div>
                    @if($submission->document_id)
                        <a href="{{ route('forms.download', $submission->id) }}" class="text-[#E569B6] text-[11px] font-bold shrink-0">Download</a>
                    @endif
                </div>
            @empty
                <p class="text-[12px] text-[#94a3b8] italic py-4">No signed compliance forms yet.</p>
            @endforelse
        </div>
    </x-ui.panel>

    <x-ui.panel id="compliance-verify">
        <h4 class="text-[13px] font-bold text-[#0F172A] mb-3">Verification Queue</h4>
        <div class="space-y-2 max-h-64 overflow-y-auto">
            @forelse($pendingVerification as $doc)
                <div class="flex items-center justify-between gap-2 py-1.5"
                     x-show="matchesHub({{ json_encode(strtolower(($doc->name ?? '').' '.($doc->documentable?->first_name ?? '').' '.($doc->documentable?->last_name ?? ''))) }})">
                    <div class="min-w-0">
                        <p class="text-[12px] font-bold text-[#0F172A] truncate">{{ $doc->name }}</p>
                        <p class="text-[11px] text-[#94a3b8] truncate">{{ $doc->documentable?->first_name }} {{ $doc->documentable?->last_name }}</p>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <a href="{{ route('documents.download', $doc->id) }}" class="text-[#E569B6] text-[11px] font-bold">Download</a>
                        <form action="{{ route('documents.verify', $doc->id) }}" method="POST">@csrf
                            <button type="submit" class="text-emerald-600 text-[11px] font-bold">Verify</button>
                        </form>
                    </div>
                </div>
            @empty
                <p class="text-[12px] text-[#94a3b8] italic py-4">No documents pending verification.</p>
            @endforelse
        </div>
    </x-ui.panel>
</div>
