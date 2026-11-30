@extends('layouts.app')

@section('content')
@php
    $newCount = $intakes->filter(fn ($i) => in_array($i->displayStatus(), ['New', 'New Lead'], true))->count();
    $contactedCount = $intakes->filter(fn ($i) => $i->displayStatus() === 'Contacted')->count();
    $convertedCount = $intakes->filter(fn ($i) => $i->displayStatus() === 'Converted')->count();
    $totalCount = $intakes->count();
@endphp

<div class="max-w-full mx-auto pb-12">
    {{-- Header — matches Clients / Figma chrome --}}
    <div class="flex flex-wrap items-start justify-between gap-4 mb-5">
        <div>
            <h1 class="text-2xl font-extrabold text-[#0F172A] tracking-tight leading-tight">Potential Intake</h1>
            <p class="text-sm text-[#64748b] mt-1">Capture and track potential client intakes before enrollment.</p>
        </div>
        <div class="flex items-center gap-2 flex-wrap">
            <x-ui.btn variant="primary" :href="route('intakes.wizard')" icon='<svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7V5a2 2 0 0 1 2-2h2"/><path d="M16 3h2a2 2 0 0 1 2 2v2"/><path d="M20 17v2a2 2 0 0 1-2 2h-2"/><path d="M8 21H6a2 2 0 0 1-2-2v-2"/><rect x="8" y="8" width="8" height="8" rx="1"/></svg>'>
                New intake
            </x-ui.btn>
        </div>
    </div>

    {{-- KPI strip --}}
    <div class="grid grid-cols-2 md:grid-cols-4 gap-3 mb-5">
        <x-ui.stat-card label="New Intakes" :value="number_format($newCount)" sub="Awaiting first contact" accent="pink" />
        <x-ui.stat-card label="Contacted" :value="number_format($contactedCount)" sub="In progress" accent="teal" />
        <x-ui.stat-card label="Converted" :value="number_format($convertedCount)" sub="Enrolled as clients" accent="soft" />
        <x-ui.stat-card label="Total" :value="number_format($totalCount)" sub="All potential intakes" accent="navy" />
    </div>

    {{-- Table panel --}}
    <x-ui.panel title="Incoming intakes" subtitle="Potential clients captured from referrals and walk-ins" body-class="p-0">
        <div class="max-w-full overflow-x-auto">
            <table class="min-w-full text-left">
                <thead>
                    <tr class="border-b border-gray-100 bg-[#F8F9FB]">
                        <th class="px-6 py-3.5 text-[10px] font-black uppercase tracking-widest text-slate-400">Client Name</th>
                        <th class="px-6 py-3.5 text-[10px] font-black uppercase tracking-widest text-slate-400">Source</th>
                        <th class="px-6 py-3.5 text-[10px] font-black uppercase tracking-widest text-slate-400">Created Date</th>
                        <th class="px-6 py-3.5 text-[10px] font-black uppercase tracking-widest text-slate-400">Status</th>
                        <th class="px-6 py-3.5 text-[10px] font-black uppercase tracking-widest text-slate-400 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($intakes as $intake)
                        @php
                            $displayStatus = $intake->displayStatus();
                            $statusColor = match($displayStatus) {
                                'Converted' => 'bg-[#ecfdf3] text-[#067647] border border-[#d1fadf]',
                                'Contacted' => 'bg-[#e0f7fa] text-[#0F766E] border border-[#6ECED9]/40',
                                'New', 'New Lead' => 'bg-[#FCE8F5] text-[#C94A9A] border border-[#F5C6E4]',
                                default => 'bg-[#F8F9FB] text-slate-600 border border-gray-100',
                            };
                        @endphp
                        <tr class="hover:bg-[#FDF5FA] transition-colors">
                            <td class="px-6 py-4">
                                <div class="flex items-center gap-3">
                                    <div class="w-8 h-8 flex items-center justify-center bg-[#FCE8F5] text-[#E569B6] rounded-[8px] text-xs font-bold">
                                        {{ substr($intake->first_name, 0, 1) }}
                                    </div>
                                    <div>
                                        <p class="font-semibold text-[#0F172A]">{{ $intake->first_name }} {{ $intake->last_name }}</p>
                                        <p class="text-xs text-slate-400">{{ $intake->phone ?? 'No Phone' }}</p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-6 py-4">
                                <span class="inline-flex px-2.5 py-1 text-[11px] font-semibold bg-[#F8F9FB] text-slate-600 rounded-full border border-gray-100">{{ $intake->source ?? 'Unknown' }}</span>
                            </td>
                            <td class="px-6 py-4">
                                <p class="text-sm font-medium text-slate-600">{{ $intake->created_at->format('M d, Y') }}</p>
                            </td>
                            <td class="px-6 py-4">
                                <span class="inline-flex px-3 py-1 text-[10px] font-black rounded-full uppercase tracking-widest {{ $statusColor }}">
                                    {{ $displayStatus }}
                                </span>
                            </td>
                            <td class="px-6 py-4 text-right">
                                <a href="{{ route('intakes.show', $intake->id) }}" class="text-sm font-semibold text-[#E569B6] hover:text-[#C94A9A]">View Profile</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-6 py-20 text-center text-slate-400">
                                <div class="flex flex-col items-center gap-2">
                                    <div class="w-12 h-12 rounded-2xl bg-[#FCE8F5] text-[#E569B6] flex items-center justify-center">
                                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"></path></svg>
                                    </div>
                                    <p class="text-sm font-medium">No intakes found. New leads will appear here.</p>
                                    <x-ui.btn variant="primary" size="sm" :href="route('intakes.wizard')" class="mt-2">Start new intake</x-ui.btn>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.panel>
</div>
@endsection
