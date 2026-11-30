@extends('layouts.app')

@section('content')
@php
    $emp = $record->employee;
    $graceDays = $graceDaysRemaining;
    $monthLabel = explode(' ', (string) $periodLabel)[0] ?? $periodLabel;
    $wage = (float) ($record->rate ?? $emp?->hourly_wage ?? 0);
    $champsExpiry = $champsDate?->copy()->addYear();
    $renewed = $champsDate && $champsExpiry && $champsExpiry->isFuture();
    $programLabel = $record->program_tag ?: 'pay';
@endphp
<div class="space-y-6" x-data="{ showWageModal: false, wage: '{{ number_format((float)($record->rate ?? $emp?->hourly_wage ?? 15), 2, '.', '') }}' }">
    <a href="{{ route('payroll', ['period' => $record->period_key]) }}"
       class="inline-flex items-center gap-1.5 text-[12px] font-semibold text-[#E569B6] hover:underline">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
        Back to Record
    </a>

    <div class="-mx-4 lg:-mx-8 bg-[#0F172A] px-4 lg:px-8 py-6">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
            <div>
                <div class="flex flex-wrap items-center gap-3">
                    <h1 class="text-[26px] font-extrabold text-white tracking-tight">{{ $emp?->name }} — {{ $programLabel }} pay</h1>
                    @if($renewed)
                        <span class="px-2.5 py-1 rounded-full text-[10px] font-bold uppercase bg-[#d1fadf] text-[#067647]">RENEWED</span>
                    @endif
                    @include('pages.payroll.partials.status-badge', ['status' => $record->status, 'daysRemaining' => $graceDays])
                </div>
                <p class="text-[13px] text-white/70 mt-2">
                    Internal ID: PAY-{{ $record->id }}
                    | Status: {{ $record->status }}
                    | Location: Serenity Cares (Main)
                </p>
                @if($headerSubtitle)
                    <p class="text-[12px] text-white/50 mt-1">{{ $headerSubtitle }}</p>
                @endif
            </div>
            <div class="flex flex-wrap gap-2">
                @can('downloadStub', $record)
                    @if($stubAvailable)
                        <a href="{{ route('payroll.stub', $record) }}"
                           class="inline-flex items-center gap-1.5 px-4 py-2 text-[12px] font-semibold text-white border border-[#E569B6] rounded-full hover:bg-[#E569B6]/15">
                            Pay Stub PDF
                        </a>
                        <a href="{{ route('payroll.stub', $record) }}" target="_blank"
                           class="inline-flex items-center gap-1.5 px-4 py-2 text-[12px] font-semibold text-white bg-[#E569B6] rounded-full hover:bg-[#C94A9A]">
                            Open in full screen window
                        </a>
                    @else
                        <span class="inline-flex items-center px-4 py-2 text-[12px] font-semibold text-white/50 border border-white/20 rounded-full">No pay stub stored yet</span>
                    @endif
                @endcan
            </div>
        </div>
    </div>

    @if(session('success'))
        <x-ui.alert variant="success">{{ session('success') }}</x-ui.alert>
    @endif

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
        <div class="xl:col-span-2 space-y-4">
            <x-ui.pdf-stage
                :src="$stubAvailable ? route('payroll.stub', [$record, 'inline' => 1]) : null"
                :download-url="$stubAvailable ? route('payroll.stub', $record) : null"
                :print-url="$stubAvailable ? route('payroll.stub', $record) : null">
                <div class="h-[520px] flex items-center justify-center text-[15px] font-semibold text-[#94a3b8]">PDF view</div>
            </x-ui.pdf-stage>
            <div class="bg-white rounded-2xl border border-[#e6eef9] p-6 shadow-sm">
                <div class="flex flex-wrap items-center gap-2 mb-4">
                    <h2 class="text-[16px] font-bold text-[#0F172A]">Pay calculation — {{ $periodLabel }}</h2>
                    <span class="px-2.5 py-0.5 text-[10px] font-bold uppercase tracking-wide text-[#64748b] bg-[#f8fafc] border border-[#e2e8f0] rounded-full">W-2 · AccountantsWorld</span>
                </div>
                <p class="text-[13px] text-[#475569] mb-4">
                    <span class="font-semibold text-[#0F172A]">{{ $emp?->name }}</span>
                    · Pay period {{ $monthLabel }} 1 — {{ $monthLabel }} 31, {{ \Carbon\Carbon::createFromFormat('Y-m', $record->period_key)->format('Y') }}
                    @if(isset($batchDates['pay_date']))
                        · paid in the {{ $batchDates['pay_date']->format('M j') }} batch
                    @endif
                </p>
                <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-2 mb-5 text-[12px] text-[#64748b]">
                    <div><span class="font-semibold">Employment type:</span> W-2 employee</div>
                    <div><span class="font-semibold">Caregiver type:</span> {{ $caregiverType }}</div>
                    <div><span class="font-semibold">Live-in status:</span> {{ $emp?->live_in ? 'Yes — EVV-exempt (hours from compliance form)' : 'No — EVV required' }}</div>
                    @if($record->client)
                        <div><span class="font-semibold">Client served:</span> {{ $record->client->first_name }} {{ $record->client->last_name }}@if($record->program_tag) · {{ $record->program_tag }}@endif</div>
                    @endif
                    <div class="sm:col-span-2"><span class="font-semibold">Hours source:</span> {{ $hoursSource !== '—' ? $hoursSource : $periodLabel.' compliance form (verified)' }}</div>
                </dl>
                <table class="w-full text-[13px]">
                    <thead>
                        <tr class="text-[10px] font-black text-[#94a3b8] uppercase border-b border-[#f1f5f9]">
                            <th class="py-2 text-left">Earnings</th>
                            <th class="py-2 text-left">Hours</th>
                            <th class="py-2 text-left">Wage</th>
                            <th class="py-2 text-right">Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr class="border-b border-[#f1f5f9]">
                            <td class="py-3 text-[#0F172A] font-medium">Personal care regular</td>
                            <td class="py-3 text-[#475569]">{{ $record->hours !== null ? number_format($record->hours, 1) : '—' }}</td>
                            <td class="py-3 text-[#475569]">${{ number_format((float)($record->rate ?? 0), 2) }}/hr</td>
                            <td class="py-3 text-right font-bold text-[#0F172A]">{{ $record->gross !== null ? '$'.number_format($record->gross, 2) : '—' }}</td>
                        </tr>
                    </tbody>
                </table>
                <div class="mt-4 pt-4 border-t border-[#f1f5f9] flex flex-wrap gap-6 text-[13px]">
                    <div><span class="text-[#64748b]">Verified hours</span> <strong class="text-[#0F172A]">{{ $record->hours !== null ? number_format($record->hours, 1) : '—' }}</strong></div>
                    <div><span class="text-[#64748b]">Gross pay</span> <strong class="text-[#0F172A]">{{ $record->gross !== null ? '$'.number_format($record->gross, 2) : '—' }}</strong></div>
                </div>
                <p class="text-[11px] text-[#94a3b8] mt-4">Hourly wage is independent of billing rates. Taxes and withholdings are calculated in AccountantsWorld.</p>
            </div>
        </div>

        <div class="space-y-4">
            <div class="bg-white rounded-2xl border border-[#e6eef9] p-5 shadow-sm">
                <div class="flex items-center gap-3 mb-4">
                    <span class="w-9 h-9 rounded-full bg-[#FCE8F5] text-[#E569B6] flex items-center justify-center">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                    </span>
                    <h3 class="text-[14px] font-bold text-[#0F172A]">Filing entry</h3>
                </div>
                <dl class="space-y-2.5 text-[13px]">
                    <div class="flex justify-between gap-3"><dt class="text-[#94a3b8]">File name</dt><dd class="font-semibold text-[#0F172A]">PAY-{{ $record->id }}.PDF</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-[#94a3b8]">File type</dt><dd class="font-semibold text-[#0F172A]">PDF</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-[#94a3b8]">File size</dt><dd class="font-semibold text-[#0F172A]">{{ $stubAvailable ? 'On file' : 'Pending stub' }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-[#94a3b8]">Uploaded on</dt><dd class="font-semibold text-[#0F172A] text-right">{{ $record->updated_at?->format('M j, Y - h:i A') ?? '—' }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-[#94a3b8]">Uploaded by</dt><dd class="font-semibold text-[#0F172A]">System Admin</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-[#94a3b8]">Status</dt><dd class="font-semibold text-[#0F172A]">{{ $record->status }}</dd></div>
                </dl>
            </div>

            <div class="rounded-2xl border border-[#b2ebf2] bg-[#e0f7fa]/60 p-5">
                <div class="flex items-center gap-3 mb-4">
                    <span class="w-9 h-9 rounded-full bg-[#e0f7fa] text-[#0e7490] flex items-center justify-center">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>
                    </span>
                    <h3 class="text-[14px] font-bold text-[#0F172A]">Flagging window</h3>
                </div>
                <div class="space-y-3">
                    <label class="block text-[11px] font-semibold text-[#64748b]">Completion date
                        <input type="text" readonly value="{{ $complianceForm?->submitted_at?->format('M j, Y') ?? 'Awaiting form' }}"
                               class="mt-1 w-full px-3 py-2 text-[13px] bg-white border border-[#e2e8f0] rounded-xl text-[#0F172A]">
                    </label>
                    <label class="block text-[11px] font-semibold text-[#64748b]">Renewal date
                        <input type="text" readonly value="{{ $champsExpiry?->format('M j, Y') ?? '—' }}"
                               class="mt-1 w-full px-3 py-2 text-[13px] bg-white border border-[#e2e8f0] rounded-xl {{ $renewed ? 'text-[#067647] font-semibold' : 'text-[#0F172A]' }}">
                    </label>
                    <label class="block text-[11px] font-semibold text-[#64748b]">Expiry date
                        <input type="text" readonly value="{{ $graceEndDate ? \Carbon\Carbon::parse($graceEndDate)->format('M j, Y') : ($champsExpiry?->format('M j, Y') ?? '—') }}"
                               class="mt-1 w-full px-3 py-2 text-[13px] bg-white border border-[#e2e8f0] rounded-xl text-[#0F172A]">
                    </label>
                </div>
                <p class="text-[11px] text-[#0e7490] mt-3">Note: Expiry date depends on renewal date. We don't pay for records that have not been renewed since the last period.</p>
            </div>

            <div class="bg-white rounded-2xl border border-[#e6eef9] p-5 shadow-sm">
                <div class="flex items-center justify-between mb-4">
                    <div class="flex items-center gap-3">
                        <span class="w-9 h-9 rounded-full bg-[#FCE8F5] text-[#E569B6] flex items-center justify-center">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        </span>
                        <h3 class="text-[14px] font-bold text-[#0F172A]">Pay stability</h3>
                    </div>
                    @can('updateWage', $record)
                        <button type="button" @click="showWageModal = true" class="text-[12px] font-semibold text-[#E569B6] hover:underline">Edit</button>
                    @endcan
                </div>
                <div class="space-y-3">
                    <label class="block text-[11px] font-semibold text-[#64748b]">CHAMPS login date
                        <input type="text" readonly value="{{ $champsDate?->format('M j, Y') ?? '—' }}"
                               class="mt-1 w-full px-3 py-2 text-[13px] bg-white border border-[#e2e8f0] rounded-xl">
                    </label>
                    <label class="block text-[11px] font-semibold text-[#64748b]">CHAMPS expiration date
                        <input type="text" readonly value="{{ $champsExpiry?->format('M j, Y') ?? '—' }}"
                               class="mt-1 w-full px-3 py-2 text-[13px] bg-white border border-[#e2e8f0] rounded-xl">
                    </label>
                    <div>
                        <p class="text-[11px] font-semibold text-[#64748b] mb-1">Salary rate</p>
                        <span class="inline-flex items-center px-3 py-1 rounded-full text-[12px] font-bold bg-[#e0f7fa] text-[#0e7490]">${{ number_format($wage, 2) }} / hr</span>
                    </div>
                </div>
                @if($wage > 0 && $wage < 15.50)
                    <p class="text-[11px] text-red-600 mt-3">Pay stability alert: The salary for this employee is currently below the local market rate. Please update the salary according to the latest agency network news.</p>
                @endif
            </div>

            {{-- Grace window --}}
            <div class="bg-[#fffbeb] rounded-2xl border border-[#fde68a] p-5">
                <h3 class="text-[14px] font-bold text-[#92400e] mb-3">Pay grace window</h3>
                @if($complianceForm?->submitted_at)
                    <dl class="space-y-2 text-[12px] text-[#b45309]">
                        <div><span class="font-semibold">Compliance form received</span> {{ $complianceForm->submitted_at->format('M j, Y') }}</div>
                        <div class="inline-flex items-center px-2 py-1 rounded-lg bg-[#ecfdf5] border border-[#a7f3d0] text-[#047857] font-semibold">
                            Grace window (+{{ config('payroll.grace_days') }} days)
                        </div>
                        @if($graceEndDate)
                            <div><span class="font-semibold">Clears:</span> {{ \Carbon\Carbon::parse($graceEndDate)->format('M j, Y') }}</div>
                        @endif
                        @if($graceDays !== null && $record->status === \App\Models\PayRecord::STATUS_IN_GRACE)
                            <div class="font-bold text-orange-700">{{ $graceDays }} day(s) remaining</div>
                        @endif
                    </dl>
                    <p class="text-[11px] text-[#b45309] mt-3">Anti-fraud hold between compliance form receipt and payout.</p>
                @else
                    <p class="text-[12px] text-[#b45309]">Awaiting compliance form submission.</p>
                @endif
            </div>

            <div class="bg-white rounded-2xl border border-[#e6eef9] p-5 shadow-sm">
                <h3 class="text-[14px] font-bold text-[#0F172A] mb-3">Pay eligibility</h3>
                <dl class="space-y-2 text-[12px] text-[#64748b]">
                    <div><span class="font-semibold">DHS/MICH case start:</span> {{ $caseStart?->format('M j, Y') ?? '—' }}</div>
                    <div><span class="font-semibold">CHAMPS Association Date:</span> {{ $champsDate?->format('M j, Y') ?? '—' }}</div>
                    @if($eligibleFrom)
                        <div class="mt-2 px-3 py-2 rounded-lg bg-[#FDF5FA] border border-[#F5C6E4] text-[#C94A9A] font-semibold">
                            Eligible from {{ $eligibleFrom->format('M j, Y') }}
                        </div>
                    @endif
                </dl>
            </div>

            @include('pages.payroll.partials.lifecycle-timeline', ['lifecycle' => $lifecycle])

            @include('pages.payroll.partials.claim-status', ['record' => $record, 'payrollClaim' => $payrollClaim ?? null])

            @if($record->hold_reason)
                <div class="bg-red-50 rounded-2xl border border-red-200 p-5">
                    <h3 class="text-[14px] font-bold text-red-700 mb-2">Hold — review required</h3>
                    <p class="text-[12px] text-red-600">{{ e($record->hold_reason) }}</p>
                    @can('releaseHold', $record)
                        <form action="{{ route('payroll.release-hold', $record) }}" method="POST" class="mt-3">
                            @csrf
                            <button type="submit" class="text-[12px] font-semibold text-[#E569B6] hover:underline">Release hold</button>
                        </form>
                    @endcan
                </div>
            @endif
        </div>
    </div>

    <div>
        <h2 class="text-[15px] font-bold text-[#0F172A] mb-4 flex items-center gap-2">
            <span class="w-8 h-8 rounded-lg bg-[#FCE8F5] text-[#E569B6] inline-flex items-center justify-center">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
            </span>
            Related documents ({{ count($documents) }} yr record)
        </h2>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
            @forelse($documents as $doc)
                <x-ui.related-doc
                    :title="$doc['label']"
                    :meta="$doc['status'] ?? 'On file'"
                    :download-url="($doc['available'] ?? false) ? ($doc['route'] ?? null) : null"
                    :open-url="($doc['available'] ?? false) ? ($doc['route'] ?? null) : null"
                    :tone="($doc['type'] ?? '') === 'stub' ? 'green' : 'blue'"
                />
            @empty
                <p class="text-[13px] text-[#94a3b8]">No documents on file for this pay period.</p>
            @endforelse
        </div>
        <div class="text-center mt-4">
            <a href="{{ route('compliance') }}" class="text-[13px] font-semibold text-[#E569B6] hover:underline">View all records &gt;</a>
        </div>
    </div>

    {{-- Wage edit modal --}}
    @can('updateWage', $record)
    <div x-show="showWageModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40">
        <div @click.away="showWageModal = false" class="bg-white rounded-2xl border border-[#e6eef9] p-6 w-full max-w-md shadow-xl">
            <h3 class="text-[16px] font-bold text-[#0F172A] mb-4">Edit hourly wage</h3>
            <form action="{{ route('payroll.update-wage', $record) }}" method="POST">
                @csrf
                @method('PATCH')
                <label class="block text-[12px] font-semibold text-[#64748b] mb-1">Hourly wage ($/hr)</label>
                <input type="number" name="hourly_wage" step="0.01" min="1" max="999.99" x-model="wage" required
                       class="w-full px-3.5 py-2 text-[13px] border border-[#e2e8f0] rounded-xl mb-4 focus:ring-2 focus:ring-[#E569B6]/20 focus:border-[#E569B6] outline-none">
                <div class="flex justify-end gap-2">
                    <button type="button" @click="showWageModal = false" class="px-4 py-2 text-[12px] font-semibold text-[#64748b] rounded-xl border border-[#e2e8f0]">Cancel</button>
                    <button type="submit" class="px-4 py-2 text-[12px] font-semibold text-white bg-[#E569B6] rounded-xl hover:bg-[#C94A9A]">Save</button>
                </div>
            </form>
        </div>
    </div>
    @endcan
</div>
@endsection
