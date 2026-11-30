@php
    $c = $caregiver;
    $active = $c->assignments->where('status', 'Active');
    $primary = $assignment;

    // Authorized hours are pulled from each client's active authorization
    // (currentAuthorization) — the same source the header banner uses — never typed.
    $weeklyAuth  = round($active->sum(fn($a) => (float) optional(optional($a->client)->currentAuthorization())->hours_per_week_value), 1);
    $monthlyAuth = round($active->sum(fn($a) => (float) optional(optional($a->client)->currentAuthorization())->hours_per_month), 1);

    // Live-in is per assignment (case by case per client), not a caregiver-level flag.
    $liveInCount = $active->filter(fn($a) => (bool) $a->live_in)->count();

    // Clients + their authorized hours, for the "Assign Another Client" live preview.
    $clientsForSelect = \App\Models\Client::with('careDetails')->orderBy('first_name')->get();
    $authMap = $clientsForSelect->mapWithKeys(function($cl){
        $a = $cl->currentAuthorization();
        return [$cl->id => ['w' => $a?->hours_per_week_value, 'm' => $a?->hours_per_month]];
    });
@endphp

<div x-data="{ assignOpen: false, openRow: null, histOpen: false }" @open-assign-client.window="assignOpen = true; $nextTick(() => $refs.assignCard && $refs.assignCard.scrollIntoView({ block: 'center', behavior: 'smooth' }))">

<div class="vcg-actbar">
<p>{{ $active->count() ? 'Open a row for hours, EVV and this month’s compliance.' : 'No active assignment yet.' }}</p>
<button type="button" class="vcg-btn pri" @click="assignOpen = !assignOpen">+ Assign another client</button>
</div>

{{-- Assign another client (working form) — opens from the button above or the rail's Assign --}}
<div x-show="assignOpen" x-cloak x-ref="assignCard" class="bg-white rounded-2xl border vcg-assign" x-data="{ clientId: '', authMap: @js($authMap) }">
<div class="vcg-ch"><span class="vxp-ic " aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="8" r="3.2"/><path d="M3.5 20c.5-3.4 3-5 5.5-5s5 1.6 5.5 5M19 8v6M16 11h6"/></svg></span><h3 class="text-base font-bold text-[#0f172a]" style="flex:1">Assign Another Client</h3><button type="button" class="vcg-btn ghost" @click="assignOpen = false">Cancel</button></div>
<form method="POST" action="{{ route('caregivers.assignments.store', $c->id) }}" class="grid grid-cols-1 md:grid-cols-5 gap-3 items-end">
        @csrf
        <div class="space-y-1.5">
            <label class="text-[10px] font-black text-[#94a3b8] uppercase">Client</label>
            <select name="client_id" x-model="clientId" required class="w-full px-3 py-2.5 bg-white border border-[#e2e8f0] rounded-xl text-[12px] font-semibold outline-none focus:ring-2 focus:ring-blue-500/10">
                <option value="">Search clients…</option>
                @foreach($clientsForSelect as $cl)<option value="{{ $cl->id }}">{{ $cl->first_name }} {{ $cl->last_name }}</option>@endforeach
            </select>
        </div>
        <div class="space-y-1.5">
            <label class="text-[10px] font-black text-[#94a3b8] uppercase">Relationship</label>
            <select name="relationship" class="w-full px-3 py-2.5 bg-white border border-[#e2e8f0] rounded-xl text-[12px] font-semibold outline-none focus:ring-2 focus:ring-blue-500/10">
                <option value="">Select…</option>
                @foreach(['Spouse','Parent','Child','Sibling','Grandparent','Grandchild','Other relative','Friend','Neighbor','Professional','Other'] as $r)<option>{{ $r }}</option>@endforeach
            </select>
        </div>
        <div class="space-y-1.5">
            <label class="text-[10px] font-black text-[#94a3b8] uppercase">Live-in exemption</label>
            <select name="live_in_exemption" class="w-full px-3 py-2.5 bg-white border border-[#e2e8f0] rounded-xl text-[12px] font-semibold outline-none focus:ring-2 focus:ring-blue-500/10">
                @foreach(['Not exempt','Applied — pending','Approved','Denied'] as $ex)<option>{{ $ex }}</option>@endforeach
            </select>
        </div>
        <div class="space-y-1.5">
            <label class="text-[10px] font-black text-[#94a3b8] uppercase">Assigned since</label>
            <input type="date" name="assigned_since" value="{{ now()->format('Y-m-d') }}" max="{{ now()->format('Y-m-d') }}" class="w-full px-3 py-2.5 bg-white border border-[#e2e8f0] rounded-xl text-[12px] font-semibold outline-none focus:ring-2 focus:ring-blue-500/10">
        </div>
        <button type="submit" class="px-5 py-2.5 bg-[#E569B6] text-white rounded-xl text-[12px] font-bold shadow-lg shadow-blue-100 hover:bg-[#C94A9A]">+ Assign</button>
    </form>

    {{-- Authorized hours come straight from the selected client's profile — never typed here. --}}
    <div x-cloak x-show="clientId && authMap[clientId] && authMap[clientId].w" class="mt-4 flex items-center gap-2 text-[12px]">
        <svg class="w-4 h-4 text-[#E569B6]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
        <span class="text-[#475569] font-semibold">Authorized from client profile:
            <span class="font-bold text-[#1e293b]" x-text="authMap[clientId].w + ' hrs/wk'"></span>
            <span class="text-[#94a3b8]" x-text="authMap[clientId].m ? '· ≈' + authMap[clientId].m + ' hrs/mo' : ''"></span>
        </span>
    </div>
    <div x-cloak x-show="clientId && authMap[clientId] && !authMap[clientId].w" class="mt-4 flex items-center gap-2 text-[12px] text-orange-600 font-semibold">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>
        This client has no active authorization yet — set one on their profile.
    </div>
<p class="mt-3 text-[12px] text-[#849790]">Hours come from the client’s authorization. Live-in is EVV-exempt only once the exemption is <b>Approved</b>. Assigning a client here ends their previous caregiver.</p>
</div>

{{-- Numbers --}}
@php $vxMonthly = $monthlyAuth ? '≈'.$monthlyAuth.' hrs' : '—'; @endphp
<div class="bg-white rounded-2xl border vcg-minis">
<div><span>Clients served</span><b>{{ $active->count() }}</b></div>
<div><span>Authorized</span><b>{{ $weeklyAuth ? $weeklyAuth.' hrs/wk' : '—' }}</b></div>
<div><span>Per month</span><b>{{ $vxMonthly }}</b></div>
<div><span>Live-in</span><b>{{ $active->count() ? $liveInCount.' of '.$active->count() : '—' }}</b></div>
</div>

{{-- Current assignments — one row per client, open for details --}}
<div class="bg-white rounded-2xl border vcg-asg">
<div class="vcg-ch"><span class="vxp-ic " aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="8" r="3.2"/><path d="M3.5 20c.5-3.4 3-5 5.5-5s5 1.6 5.5 5"/><path d="M17 6.5a3 3 0 010 5.6"/></svg></span><h3 class="text-base font-bold text-[#0f172a]" style="flex:1">{{ $active->count() > 1 ? 'Current Assignments' : 'Current Assignment' }}</h3></div>
@forelse($active->filter(fn($a) => $a->client) as $a)
@php $aAuth = optional($a->client)->currentAuthorization(); @endphp
@php
            // Live current-month compliance for this client (same engine the Compliance
            // and Pay tabs use) so this reflects reality instead of a stored label.
            $aCompliance = null;
            if ($a->client) {
                try {
                    $aCompliance = app(\App\Services\ClientComplianceService::class)
                        ->forClient($a->client, $a->client->currentAuthorization(), now()->startOfMonth());
                } catch (\Throwable $e) { $aCompliance = null; }
            }
            $aStatus = $aCompliance['status'] ?? ($a->compliance_status ?: '—');
            $aToneCls = [
                'green' => 'bg-[#ecfdf3] border-[#d1fadf] text-[#067647]',
                'amber' => 'bg-orange-50 border-orange-200 text-orange-600',
                'red'   => 'bg-[#fef3f2] border-[#fecdca] text-[#b42318]',
                'gray'  => 'bg-[#f1f5f9] border-[#e2e8f0] text-[#475569]',
                'blue'  => 'bg-[#eff4ff] border-[#dbe6ff] text-[#E569B6]',
            ][$aCompliance['statusTone'] ?? 'amber'] ?? 'bg-orange-50 border-orange-200 text-orange-600';
        @endphp
@php
$vxTone = ['green' => 'green', 'red' => 'red', 'gray' => 'gray', 'blue' => 'green'][$aCompliance['statusTone'] ?? 'amber'] ?? 'amber';
$vxEvv = $a->evv_status ?: ($a->live_in ? 'Exempt (live-in)' : 'Clock-in / out (HHAeXchange)');
@endphp
<div class="vcg-arow" x-data="{ confirmEnd: false }" :class="openRow === {{ $a->id }} && 'is-open'">
<button type="button" class="vcg-arow-top" @click="openRow = openRow === {{ $a->id }} ? null : {{ $a->id }}">
<svg class="vcg-chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 6l6 6-6 6"/></svg>
<b>{{ $a->client->first_name }} {{ $a->client->last_name }}</b>
<span class="vcg-per">@if($a->relationship){{ $a->relationship }}@else<span style="color:#B4761A">Relationship not set</span>@endif{{ $a->assigned_since ? ' · since '.$a->assigned_since->format('M j, Y') : '' }}</span>
@if($a->live_in)<span class="vx-pill vx-t-gray">Live-in</span>@else<span class="vx-pill vx-t-green">EVV clock-in</span>@endif
<span class="vx-pill vx-t-{{ $vxTone }}">{{ $aStatus }}</span>
<span class="vcg-amt">{{ $aAuth?->hours_per_week_value ? $aAuth->hours_per_week_value.' hrs/wk' : '— hrs/wk' }}</span>
</button>
<div class="vcg-arow-body" x-show="openRow === {{ $a->id }}" x-cloak>
<div class="vcg-kv"><span>Relationship</span><b>{{ $a->relationship ?: '—' }}</b></div>
<div class="vcg-kv"><span>Authorized</span><b>{{ $aAuth?->hours_per_week_value ? $aAuth->hours_per_week_value.' hrs/wk (T1019)' : 'No authorization on file' }}{{ $aAuth?->hours_per_month ? ' · ≈'.$aAuth->hours_per_month.' hrs/mo' : '' }}</b></div>
<div class="vcg-kv"><span>Authorization</span><b>{{ $a->authorization_no ?: '—' }}</b></div>
<div class="vcg-kv"><span>Assigned since</span><b>{{ $a->assigned_since?->format('M j, Y') ?? '—' }}</b></div>
<div class="vcg-kv"><span>EVV</span><b>{{ $vxEvv }}</b></div>
<div class="vcg-kv"><span>This month</span><b><span class="vx-pill vx-t-{{ $vxTone }}">{{ $aStatus }}</span></b></div>
<div class="vcg-bgd-f"><span style="flex:1"></span>
<a href="{{ route('clients.show', $a->client->id) }}" class="vx-rq-lk">Open client chart →</a>
<button type="button" @click="confirmEnd = true" class="vx-rq-lk" style="color:#BC443B">End assignment</button>
</div>
</div>
{{-- End-assignment modal — captures a reason and syncs the end onto the client's profile. --}}
    <template x-teleport="body">
        <div x-show="confirmEnd" x-cloak @keydown.escape.window="confirmEnd=false" class="fixed inset-0 z-[999999] flex items-center justify-center bg-black/50 p-4" style="display:none;">
            <div class="bg-white rounded-[20px] shadow-2xl w-full max-w-md p-6" @click.stop>
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-[15px] font-bold text-[#1e293b]">End assignment — {{ $a->client->first_name }} {{ $a->client->last_name }}</h3>
                    <button type="button" @click="confirmEnd=false" class="text-[#94a3b8] hover:text-[#475569] text-[18px] leading-none">&times;</button>
                </div>
                <form method="POST" action="{{ route('caregivers.assignments.end', [$c->id, $a->id]) }}" class="space-y-3.5">
                    @csrf
                    <div>
                        <label class="block text-[11px] font-bold text-[#475569] mb-1.5">Ended date</label>
                        <input type="date" name="ended_at" value="{{ now()->format('Y-m-d') }}" max="{{ now()->format('Y-m-d') }}" class="w-full px-3 py-2 bg-white border border-[#e2e8f0] rounded-lg text-[12px] text-[#1e293b]">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-[#475569] mb-1.5">Reason <span class="font-normal text-[#94a3b8]">(recorded on both profiles)</span></label>
                        <textarea name="reason" rows="3" maxlength="255" placeholder="e.g. caregiver moved, client changed provider…" class="w-full px-3 py-2 bg-white border border-[#e2e8f0] rounded-lg text-[12px] text-[#1e293b]"></textarea>
                    </div>
                    <div class="flex items-center justify-end gap-2 pt-1">
                        <button type="button" @click="confirmEnd=false" class="px-4 py-2 bg-white border border-[#e2e8f0] rounded-lg text-[12px] font-bold text-[#475569]">Cancel</button>
                        <button type="submit" style="background-color:#b42318;color:#fff" class="px-5 py-2 rounded-lg text-[12px] font-bold hover:opacity-90">End assignment</button>
                    </div>
                </form>
            </div>
        </div>
    </template>
</div>
@empty
<p class="vcg-muted" style="padding:14px 0 4px">No active assignment yet — use “Assign another client”.</p>
@endforelse
</div>

{{-- Assignment history (every client served) — folded --}}
<div class="bg-white rounded-2xl border vcg-hist" style="margin-top:16px">
<div class="vcg-ch"><span class="vxp-ic " aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg></span><h3 class="text-base font-bold text-[#0f172a]" style="flex:1">Assignment History</h3><span class="vcg-muted">{{ $c->assignments->count() }} total</span><button type="button" class="vcg-btn ghost" @click="histOpen = !histOpen" x-text="histOpen ? 'Hide' : 'Show'">Show</button></div>
<div x-show="histOpen" x-cloak class="overflow-x-auto" style="margin-top:12px">
<table class="w-full text-[12px]">
        <thead><tr class="text-[10px] font-black text-[#94a3b8] uppercase border-b border-[#f1f5f9]">
            <th class="py-2 text-left">Client</th><th class="py-2 text-left">Relationship</th><th class="py-2 text-left">Period</th><th class="py-2 text-left">Hours/mo</th><th class="py-2 text-left">Status</th><th class="py-2 text-right"></th>
        </tr></thead>
        <tbody class="divide-y divide-[#f1f5f9]">
            @forelse($c->assignments as $a)
            @php $aAuth = $a->status === 'Active' ? optional($a->client)->currentAuthorization() : null; @endphp
            <tr x-data="{ confirmEnd: false }">
                <td class="py-2.5 font-bold">
                    @if($a->client)
                        <a href="{{ route('clients.show', $a->client->id) }}" class="text-[#E569B6] hover:underline">{{ $a->client->first_name }} {{ $a->client->last_name }}</a>
                    @else
                        <span class="text-[#94a3b8]">—</span>
                    @endif
                </td>
                <td class="py-2.5 text-[#475569]">{{ $a->relationship ?? '—' }}</td>
                <td class="py-2.5 text-[#475569]">{{ $a->assigned_since?->format('M j, Y') ?? '—' }} – {{ $a->ended_at?->format('M j, Y') ?? 'present' }}</td>
                <td class="py-2.5 text-[#475569]">{{ $aAuth?->hours_per_month ? '≈'.$aAuth->hours_per_month : '—' }}</td>
                <td class="py-2.5">
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $a->status === 'Active' ? 'bg-green-50 text-green-600' : 'bg-gray-100 text-gray-500' }}">{{ $a->status === 'Active' ? 'Current' : $a->status }}</span>
                    @if($a->status !== 'Active' && $a->ended_reason)<span class="block text-[10px] text-[#94a3b8] mt-0.5">{{ $a->ended_reason }}</span>@endif
                </td>
                <td class="py-2.5 text-right">
                    @if($a->status === 'Active')
                        <template x-if="!confirmEnd">
                            <button type="button" @click="confirmEnd = true" class="text-[11px] font-bold text-[#b42318] hover:underline">End</button>
                        </template>
                        <template x-if="confirmEnd">
                            <form method="POST" action="{{ route('caregivers.assignments.end', [$c->id, $a->id]) }}" class="inline-flex items-center gap-1.5">
                                @csrf
                                <button type="submit" style="background-color:#b42318;color:#fff" class="px-2.5 py-1 rounded-lg text-[10px] font-bold hover:opacity-90">Confirm</button>
                                <button type="button" @click="confirmEnd = false" class="text-[10px] font-bold text-[#94a3b8]">Cancel</button>
                            </form>
                        </template>
                    @endif
                </td>
            </tr>
            @empty
            <tr><td colspan="6" class="py-6 text-center text-[#94a3b8] italic">No assignments yet.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
</div>
</div>