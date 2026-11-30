<div x-show="activeTab === 'compliance'" x-cloak>
    @can('create', \App\Models\Schedule::class)
        @php($clientScheduleCreateUrl = route('schedule.create', ['client_id' => $client->id]))
    @else
        @php($clientScheduleCreateUrl = null)
    @endcan

    @php($__cgCurrent = $client->primary_caregiver)
    @php($__cgLast = $__cgCurrent ? null : $client->caregiverAssignments->sortByDesc('assigned_since')->first())
    @php($__cgFormer = ($__cgLast && ($__cgLast->status === 'Ended' || ($__cgLast->ended_at && $__cgLast->ended_at->isPast()))) ? $__cgLast->employee : null)
    @php($__cgSince = ($__cgFormer && $__cgLast->assigned_since) ? $__cgLast->assigned_since->format('M j, Y') : '')
    @php($__cgEnd = ($__cgFormer && $__cgLast->ended_at) ? $__cgLast->ended_at->format('M j, Y') : '')
    @if($__cgFormer)
        <div class="mb-4 flex items-start gap-3 rounded-xl border border-[#fde68a] bg-[#fffbeb] px-4 py-3">
            <svg class="w-5 h-5 flex-none mt-0.5 text-[#d97706]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v4m0 4h.01M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/>
            </svg>
            <div class="text-[13px] leading-relaxed text-[#92400e]">
                <span class="font-bold">Caregiver assignment ended.</span>
                {{ trim($__cgFormer->first_name.' '.$__cgFormer->last_name) }} covered {{ $client->first_name }}{{ $__cgSince ? ' from '.$__cgSince : '' }}{{ $__cgEnd ? ' through '.$__cgEnd : '' }}.
                The completed visits below are from that assignment — <a href="?tab=caregiver" class="font-semibold underline text-[#b45309] hover:text-[#92400e]">assign a new caregiver</a> to resume care.
            </div>
        </div>
    @endif

<x-schedule.ledger
        :schedules="$client->schedules"
        context="client"
        :client="$client"
        :createUrl="$clientScheduleCreateUrl"
        :personName="$client->first_name" />
</div>
