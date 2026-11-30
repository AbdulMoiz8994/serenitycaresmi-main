@extends('layouts.app')

@section('content')
    <x-common.page-breadcrumb pageTitle="Schedule list">
        <div class="flex items-center gap-2 flex-wrap">
            <x-ui.btn variant="outline" size="sm" :href="route('schedule.index')">Calendar views</x-ui.btn>
            @if ($canManage)
                <x-ui.btn variant="primary" size="sm" :href="route('schedule.create')">New Event</x-ui.btn>
            @endif
        </div>
    </x-common.page-breadcrumb>

    @if (session('success'))
        <div class="mb-4 rounded-xl border border-[#d1fadf] bg-[#ecfdf3] px-4 py-3 text-sm font-semibold text-[#067647]">
            {{ session('success') }}
        </div>
    @endif

    <div class="overflow-hidden rounded-2xl border border-gray-100 bg-white shadow-[0_1px_3px_rgba(15,23,42,0.04)]">
        <div class="flex flex-col gap-4 border-b border-gray-100 p-5 lg:flex-row lg:items-end lg:justify-between">
            <form method="GET" action="{{ route('schedule.index') }}" class="flex w-full flex-col gap-3 lg:flex-row lg:flex-wrap lg:items-end">
                <input type="hidden" name="view" value="list">
                <div class="min-w-[220px] flex-1">
                    <label class="mb-1 block text-[10px] font-black uppercase tracking-widest text-slate-400">Search</label>
                    <input type="text" name="search" value="{{ $filters['search'] }}" maxlength="100" placeholder="Title, client, caregiver..."
                           class="w-full rounded-full border border-[#e2e8f0] bg-[#F8F9FB] px-4 py-2.5 text-sm font-medium outline-none focus:border-[#E569B6] focus:ring-4 focus:ring-[#E569B6]/10">
                </div>
                <button type="submit" class="inline-flex items-center justify-center rounded-full bg-[#E569B6] px-5 py-2.5 text-sm font-semibold text-white hover:bg-[#C94A9A] shadow-[0_2px_8px_rgba(229,105,182,0.28)]">Apply</button>
            </form>
        </div>

        <div class="max-w-full overflow-x-auto">
            <table class="min-w-full text-left">
                <thead>
                    <tr class="border-b border-gray-100 bg-[#F8F9FB]">
                        <th class="px-6 py-3.5 text-[10px] font-black uppercase tracking-widest text-slate-400">Date / Time</th>
                        <th class="px-6 py-3.5 text-[10px] font-black uppercase tracking-widest text-slate-400">Title</th>
                        <th class="px-6 py-3.5 text-[10px] font-black uppercase tracking-widest text-slate-400">Type</th>
                        <th class="px-6 py-3.5 text-[10px] font-black uppercase tracking-widest text-slate-400">Status</th>
                        <th class="px-6 py-3.5 text-right text-[10px] font-black uppercase tracking-widest text-slate-400">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($schedules as $schedule)
                        <tr class="hover:bg-[#FDF5FA] transition-colors">
                            <td class="px-6 py-4">
                                <p class="text-sm font-bold text-[#0F172A]">{{ ($schedule->start_at ?? $schedule->date)?->format('M j, Y') }}</p>
                                <p class="text-[10px] uppercase tracking-widest text-slate-400">{{ $schedule->start_time }} - {{ $schedule->end_time }}</p>
                            </td>
                            <td class="px-6 py-4 text-sm font-semibold text-[#0F172A]">{{ $schedule->title }}</td>
                            <td class="px-6 py-4 text-sm text-slate-600">{{ $schedule->event_type_label }}</td>
                            <td class="px-6 py-4">
                                <span class="inline-flex px-2.5 py-1 text-[10px] font-black uppercase tracking-widest rounded-full bg-orange-50 text-orange-700 border border-orange-100">{{ $schedule->status }}</span>
                            </td>
                            <td class="px-6 py-4 text-right">
                                <a href="{{ route('schedule.show', $schedule->id) }}" class="text-sm font-semibold text-[#E569B6] hover:text-[#C94A9A]">View</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-6 py-16 text-center text-slate-400 text-sm">No schedule events found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($schedules->hasPages())
            <div class="px-5 py-4 border-t border-gray-100">{{ $schedules->links() }}</div>
        @endif
    </div>
@endsection
