@extends('layouts.app')

@section('content')
@php
    $tabs = ['all' => 'All', 'issue' => 'Coverage issue', 'error' => "Couldn't verify", 'not_checked' => 'Not checked yet', 'active' => 'Verified', 'no_payer' => 'No payer on file', 'dhs' => 'DHS · paid via Sigma'];
    $tone = [
        'dhs' => 'bg-[#eff6ff] text-[#1d4ed8] border-[#dbeafe]',
        'active' => 'bg-[#ecfdf3] text-[#067647] border-[#d1fadf]',
        'issue' => 'bg-[#fef3f2] text-[#b42318] border-[#fecdca]',
        'error' => 'bg-[#fff8eb] text-[#b54708] border-[#fdecc8]',
        'not_checked' => 'bg-[#f1f5f9] text-[#475569] border-[#e2e8f0]',
        'no_payer' => 'bg-[#f1f5f9] text-[#64748b] border-[#e2e8f0]',
    ];
    $label = ['active' => 'Verified', 'issue' => 'Coverage issue', 'error' => "Couldn't verify", 'not_checked' => 'Not checked', 'no_payer' => 'No payer on file', 'dhs' => 'DHS · no check needed'];
@endphp
<div class="vx-page va">
    <div class="vx-lhead">
        <div>
            <h1 class="vx-h1">Eligibility</h1>
            <p class="va-sub">{{ $counts['all'] }} active clients · checked through {{ $provider }} · {{ $checkable }} have a plan we can check</p>
        </div>
        @if($connected && auth()->user()?->hasPermission('edit_clients'))
        <div class="vx-acts">
            <form method="POST" action="{{ route('eligibility.check-all') }}" onsubmit="return confirm('Check eligibility for clients that have not been checked yet?')">
                @csrf <input type="hidden" name="only" value="not_checked">
                <button class="va-btn" type="submit">Check those not checked yet</button>
            </form>
            <form method="POST" action="{{ route('eligibility.check-all') }}" onsubmit="return confirm('Check eligibility for ALL {{ $checkable }} clients that have a plan on file? This runs in the background and can take a few minutes.')">
                @csrf
                <button class="va-btn va-btn-pri" type="submit">Check all {{ $checkable }} clients</button>
            </form>
        </div>
        @endif
    </div>

    @unless($connected)
        <div class="mb-4 rounded-xl border border-[#fdecc8] bg-[#fff8eb] px-4 py-3 text-[13px] text-[#b54708]">
            Eligibility checking is not connected yet. Save the Claim.MD <b>AccountKey</b> in Settings → Credential Vault → Claim.MD, then the Check buttons work.
        </div>
    @endunless

    <div class="flex flex-wrap items-center gap-2 mb-4">
        @foreach($tabs as $key => $text)
            <a href="{{ route('eligibility.index', array_filter(['tab' => $key === 'all' ? null : $key, 'program' => $program, 'q' => $q])) }}"
               class="px-3 py-1.5 rounded-full text-[12.5px] font-semibold border {{ $tab === $key ? 'bg-[#E569B6] text-white border-[#E569B6]' : 'bg-white text-[#475569] border-[#e2e8f0]' }}">
                {{ $text }} <span class="opacity-70">{{ $counts[$key] ?? 0 }}</span>
            </a>
        @endforeach
    </div>

    <form method="GET" action="{{ route('eligibility.index') }}" class="flex flex-wrap items-center gap-2 mb-4">
        <input type="hidden" name="tab" value="{{ $tab === 'all' ? '' : $tab }}">
        <input type="search" name="q" value="{{ $q }}" placeholder="Search client or plan" class="px-3 py-2 rounded-xl border border-[#e2e8f0] text-[13px] w-64">
        <select name="program" class="px-3 py-2 rounded-xl border border-[#e2e8f0] text-[13px]" onchange="this.form.submit()">
            <option value="">All programs</option>
            @foreach(['MICH' => 'MICH', 'ICO' => 'ICO', 'DHS' => 'DHS'] as $v => $t)
                <option value="{{ $v }}" @selected($program === $v)>{{ $t }}</option>
            @endforeach
        </select>
        <button class="va-btn" type="submit">Search</button>
    </form>

    <div class="overflow-x-auto rounded-2xl border border-[#e2e8f0] bg-white">
        <table class="w-full text-[13px]">
            <thead>
                <tr class="text-left text-[11px] uppercase tracking-wider text-[#94a3b8] border-b border-[#e2e8f0]">
                    <th class="px-4 py-3">Client</th><th class="px-4 py-3">Program</th><th class="px-4 py-3">Plan (payer)</th>
                    <th class="px-4 py-3">Status</th><th class="px-4 py-3">Last checked</th><th class="px-4 py-3 text-right"></th>
                </tr>
            </thead>
            <tbody>
            @forelse($rows as $r)
                <tr class="border-b border-[#f1f5f9]">
                    <td class="px-4 py-3 font-semibold"><a class="text-[#E569B6]" href="{{ url('/clients/'.$r['id']) }}">{{ $r['name'] }}</a></td>
                    <td class="px-4 py-3">{{ $r['program'] }}</td>
                    <td class="px-4 py-3">{{ $r['payer'] }}@if(! $r['has_member_id'] && $r['payer_id'] !== '') <span class="text-[11px] text-[#b54708]">· no member ID</span>@endif</td>
                    <td class="px-4 py-3"><span class="inline-block px-2.5 py-1 rounded-full text-[11px] font-bold border {{ $tone[$r['state']] }}">{{ $label[$r['state']] }}</span></td>
                    <td class="px-4 py-3 text-[#64748b]">{{ $r['checked_at'] ? $r['checked_at']->format('M j, Y g:i A') : '—' }}@if($r['source']) <span class="text-[11px]">· {{ $r['source'] === 'claimmd' ? 'Claim.MD' : ucfirst($r['source']) }}</span>@endif</td>
                    <td class="px-4 py-3 text-right">
                        @if($connected && $r['payer_id'] !== '' && auth()->user()?->hasPermission('edit_clients'))
                            <form method="POST" action="{{ route('eligibility.check', $r['id']) }}">@csrf <button class="va-btn" type="submit">Check now</button></form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="px-4 py-10 text-center text-[#64748b]"><b>Nothing here.</b> Try another tab or clear the search.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if($total_shown > $rows->count())
        <p class="mt-3 text-[12px] text-[#64748b]">Showing the first {{ $rows->count() }} of {{ $total_shown }}. Narrow it with the search or a tab.</p>
    @endif
</div>
@endsection
