@php
    $integrations = $presenter['integrations'] ?? [];
    $methodBadges = [
        'api' => ['label' => 'API', 'class' => 'bg-[#FCE8F5] text-[#C94A9A] border border-[#F5C6E4]'],
        'edi' => ['label' => 'EDI', 'class' => 'bg-emerald-50 text-emerald-700 border border-emerald-100'],
        'rpa' => ['label' => 'RPA', 'class' => 'bg-amber-50 text-amber-700 border border-amber-100'],
        'api_download' => ['label' => 'API / download', 'class' => 'bg-[#FCE8F5] text-[#C94A9A] border border-[#F5C6E4]'],
    ];
    $defaultBadge = 'bg-slate-100 text-slate-600 border border-slate-200';
@endphp

<div class="min-w-0 space-y-4">
    <div>
        <h3 class="text-lg font-black text-[#0F172A] tracking-tight">Connected systems</h3>
        <p class="text-sm text-[#64748b] mt-1 font-semibold">API where available · RPA where the system has no API · all under BAA</p>
    </div>

    {{-- Desktop / tablet table --}}
    <div class="hidden md:block min-w-0 overflow-x-auto rounded-xl border border-[#e5e7eb]">
        <table class="w-full table-fixed border-collapse">
            <colgroup>
                <col class="w-[18%]">
                <col class="w-[20%]">
                <col class="w-[12%]">
                <col class="w-[32%]">
                <col class="w-[18%]">
            </colgroup>
            <thead>
                <tr class="text-left text-[10px] font-black uppercase tracking-[0.1em] text-[#94a3b8] border-b border-[#e5e7eb] bg-[#F8F9FB]">
                    <th class="py-2.5 px-3">System</th>
                    <th class="py-2.5 px-3">Purpose</th>
                    <th class="py-2.5 px-3">Method</th>
                    <th class="py-2.5 px-3">Status / last sync</th>
                    <th class="py-2.5 px-3">Actions</th>
                </tr>
            </thead>
            <tbody>
                @foreach($integrations as $integration)
                    @php
                        $badge = $methodBadges[$integration['method']] ?? $methodBadges['api'];
                        $slug = $integration['slug'] ?? '';
                    @endphp
                    <tr class="border-b border-[#F8F9FB] last:border-0 text-sm align-top">
                        <td class="py-3 px-3 font-black text-[#0F172A] break-words">{{ $integration['name'] }}</td>
                        <td class="py-3 px-3 font-semibold text-[#64748b] break-words">{{ $integration['purpose'] }}</td>
                        <td class="py-3 px-3">
                            <span class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wide {{ $badge['class'] }}">{{ $badge['label'] }}</span>
                        </td>
                        <td class="py-3 px-3 min-w-0">
                            <x-global-settings.integration-test-status
                                :slug="$slug"
                                :fallback-status="$integration['status']"
                                :fallback-badge="$integration['health_badge'] ?? $defaultBadge"
                            />
                        </td>
                        <td class="py-3 px-3">
                            <div class="flex flex-wrap items-center gap-2">
                                @if($integration['testable'] ?? false)
                                    <button
                                        type="button"
                                        @click="testIntegration('{{ $slug }}')"
                                        :disabled="testingSlug === '{{ $slug }}'"
                                        title="Test connection"
                                        class="inline-flex items-center justify-center gap-1.5 h-8 px-2.5 rounded-lg bg-[#FDF5FA] text-[#E569B6] text-[10px] font-black uppercase tracking-wide hover:bg-[#E569B6] hover:text-white transition-all border border-[#F5C6E4] disabled:opacity-60 shrink-0">
                                        <svg class="w-3.5 h-3.5 shrink-0" :class="testingSlug === '{{ $slug }}' ? 'animate-spin' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path>
                                        </svg>
                                        <span class="hidden xl:inline" x-text="testingSlug === '{{ $slug }}' ? 'Testing…' : 'Test'"></span>
                                    </button>
                                @endif
                                @if(($integration['manage_tab'] ?? '') === 'credential-vault')
                                    <button type="button" @click="switchTab('credential-vault')" class="text-[#E569B6] font-black text-xs hover:underline whitespace-nowrap">
                                        {{ $integration['method'] === 'rpa' ? 'Vault ›' : 'Manage ›' }}
                                    </button>
                                @elseif(($integration['manage_tab'] ?? '') === 'billing-claims')
                                    <button type="button" @click="switchTab('billing-claims')" class="text-[#E569B6] font-black text-xs hover:underline whitespace-nowrap">
                                        Billing ›
                                    </button>
                                @elseif(!empty($integration['manage_route']))
                                    <a href="{{ route($integration['manage_route']) }}" class="text-[#E569B6] font-black text-xs hover:underline whitespace-nowrap">
                                        Manage ›
                                    </a>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    {{-- Mobile stacked cards --}}
    <div class="md:hidden space-y-3">
        @foreach($integrations as $integration)
            @php
                $badge = $methodBadges[$integration['method']] ?? $methodBadges['api'];
                $slug = $integration['slug'] ?? '';
            @endphp
            <div class="rounded-xl border border-[#e5e7eb] p-4 space-y-3">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="font-black text-[#0F172A] text-sm">{{ $integration['name'] }}</p>
                        <p class="text-xs font-semibold text-[#64748b] mt-0.5">{{ $integration['purpose'] }}</p>
                    </div>
                    <span class="inline-flex shrink-0 px-2 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wide {{ $badge['class'] }}">{{ $badge['label'] }}</span>
                </div>
                <x-global-settings.integration-test-status
                    :slug="$slug"
                    :fallback-status="$integration['status']"
                    :fallback-badge="$integration['health_badge'] ?? $defaultBadge"
                />
                <div class="flex flex-wrap items-center gap-2 pt-1 border-t border-[#F8F9FB]">
                    @if($integration['testable'] ?? false)
                        <button
                            type="button"
                            @click="testIntegration('{{ $slug }}')"
                            :disabled="testingSlug === '{{ $slug }}'"
                            class="inline-flex items-center gap-1.5 h-8 px-3 rounded-lg bg-[#FDF5FA] text-[#E569B6] text-[10px] font-black uppercase tracking-wide border border-[#F5C6E4] disabled:opacity-60">
                            <span x-text="testingSlug === '{{ $slug }}' ? 'Testing…' : 'Test connection'"></span>
                        </button>
                    @endif
                    @if(($integration['manage_tab'] ?? '') === 'credential-vault')
                        <button type="button" @click="switchTab('credential-vault')" class="text-[#E569B6] font-black text-xs hover:underline">
                            {{ $integration['method'] === 'rpa' ? 'Vault ›' : 'Manage ›' }}
                        </button>
                    @elseif(($integration['manage_tab'] ?? '') === 'billing-claims')
                        <button type="button" @click="switchTab('billing-claims')" class="text-[#E569B6] font-black text-xs hover:underline">Billing ›</button>
                    @elseif(!empty($integration['manage_route']))
                        <a href="{{ route($integration['manage_route']) }}" class="text-[#E569B6] font-black text-xs hover:underline">Manage ›</a>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
</div>
