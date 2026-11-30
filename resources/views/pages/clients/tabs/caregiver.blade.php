{{-- Caregiver Assignment --}}
<div x-show="activeTab === 'caregiver'" x-cloak class="space-y-4">
    @php
        // Shared option lists — used by BOTH the assigned view and the
        // "no caregiver yet" assign form, so they must exist in either branch.
        $relationshipOptions = ['Spouse','Parent','Child','Sibling','Grandparent','Grandchild','Other relative','Friend','Neighbor','Professional','Other'];
        $exemptionOptions = ['Not exempt','Applied — pending','Approved','Denied','N/A'];
// First caregiver on a case: default "Assigned since" to the authorization's
// start (so the months it covers count as served); otherwise today.
$cgFirstAuthStart = optional($client->careDetails->whereNotNull('start_date')->sortBy('start_date')->first())->start_date;
$defaultAssignedSince = ($client->caregiverAssignments->isEmpty() && $cgFirstAuthStart && $cgFirstAuthStart->lte(now()))
? $cgFirstAuthStart->toDateString()
: now()->toDateString();
@endphp
    @if($caregiver)
        @php
            $updateUrl = route('clients.update', $client->id);
            $assignment = $client->active_assignment;
            $cgName = trim($caregiver->first_name.' '.$caregiver->last_name);
            // Assigned-since is a property of THIS assignment (source of truth),
            // not the caregiver's hire date.
            $assignedSinceDate = $assignment?->assigned_since ?? $caregiver->hire_date;
            $assignedSince = $assignedSinceDate ? \Carbon\Carbon::parse($assignedSinceDate)->format('M j, Y') : '—';
            // Specific family relationships (DHS family-caregiver rules); "Other"
            // opens a free-text box in the forms below.
            $relationshipOptions = ['Spouse','Parent','Child','Sibling','Grandparent','Grandchild','Other relative','Friend','Neighbor','Professional','Other'];
            $exemptionOptions = ['Not exempt','Applied — pending','Approved','Denied','N/A'];
            $currentRelationship = $assignment?->relationship;
            $isPresetRelationship = in_array($currentRelationship, $relationshipOptions, true);
            $authRefLatest = $authDetail ? ($authDetail->authorization_number ?: $authDetail->authRefForProgram($program)) : null;
            $champsDate = $caregiver->champs_association_date ? \Carbon\Carbon::parse($caregiver->champs_association_date)->format('M j, Y') : '—';
            $bgClear = (bool) ($caregiver->has_background_check ?? false);
            $availableCaregivers = \App\Models\Employee::where('position', 'Caregiver')
                ->where('status', 'Active')
                ->orderBy('first_name')
                ->get(['id', 'first_name', 'last_name', 'caregiver_type', 'live_in']);
        @endphp

        {{-- Reassign Modal --}}
        <div x-data="{ reassignOpen: false, endOpen: false }" @keydown.escape.window="reassignOpen = false; endOpen = false">
            <template x-teleport="body">
            <div x-show="reassignOpen" x-cloak
                 class="fixed inset-0 z-[999999] flex items-center justify-center bg-black/50 p-4">
                <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md p-6" @click.stop>
                    <div class="flex items-center justify-between mb-5">
                        <h3 class="text-base font-bold text-[#0f172a]">Reassign / Replace Caregiver</h3>
                        <button @click="reassignOpen = false" class="text-[#94a3b8] hover:text-[#475569] text-xl leading-none">&times;</button>
                    </div>
                    <form method="POST" action="{{ route('clients.assign-caregiver', $client->id) }}" class="space-y-4">
                        @csrf
                        <div>
                            <label class="block text-xs font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">New Caregiver <span class="text-[#ef4444]">*</span></label>
                            <div class="relative">
                                <select name="employee_id" required
                                    class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white appearance-none pr-9 outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10">
                                    <option value="">Select caregiver…</option>
                                    @foreach($availableCaregivers as $cg)
                                        @if($cg->id !== $caregiver->id)
                                            <option value="{{ $cg->id }}">{{ $cg->first_name }} {{ $cg->last_name }}{{ $cg->caregiver_type ? ' ('.$cg->caregiver_type.')' : '' }}{{ $cg->live_in ? ' · Live-in' : '' }}</option>
                                        @endif
                                    @endforeach
                                    @if($availableCaregivers->where('id', '!=', $caregiver->id)->isEmpty())
                                        <option disabled>No other active caregivers available</option>
                                    @endif
                                </select>
                                <svg class="w-4 h-4 text-[#94a3b8] absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
                            </div>
                        </div>
                        <div class="grid grid-cols-2 gap-3" x-data="{ rel: '', relValue: '' }">
                            <div>
                                <label class="block text-xs font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">Relationship</label>
                                <div class="relative">
                                    <select x-model="rel" @change="if (rel !== 'Other') relValue = rel" class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white appearance-none pr-9 outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10">
                                        <option value="">Select…</option>
                                        @foreach($relationshipOptions as $r)
                                            <option value="{{ $r }}">{{ $r }}</option>
                                        @endforeach
                                    </select>
                                    <svg class="w-4 h-4 text-[#94a3b8] absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
                                </div>
                                {{-- Always submits `relValue`; only visible (for typing) when "Other". --}}
                                <input type="text" name="relationship" x-model="relValue" x-show="rel === 'Other'" x-cloak
                                    placeholder="Type the relationship…"
                                    class="mt-2 w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white outline-none focus:border-[#E569B6]">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">Assigned since</label>
                                <input type="date" name="assigned_since" value="{{ $defaultAssignedSince }}" max="{{ now()->toDateString() }}"
                                    class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white outline-none focus:border-[#E569B6]">
                            </div>
                            <div class="col-span-2">
                                <label class="block text-xs font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">Live-in exemption</label>
                                <div class="relative">
                                    <select name="live_in_exemption" class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white appearance-none pr-9 outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10">
                                        @foreach($exemptionOptions as $e)
                                            <option value="{{ $e }}">{{ $e }}</option>
                                        @endforeach
                                    </select>
                                    <svg class="w-4 h-4 text-[#94a3b8] absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
                                </div>
                            </div>
                        </div>
                        <div class="flex items-center justify-end gap-3 pt-2">
                            <button type="button" @click="reassignOpen = false"
                                class="px-4 py-2 text-sm font-semibold text-[#475569] border border-[#e2e8f0] rounded-[9px] hover:bg-gray-50 transition">Cancel</button>
                            <button type="submit"
                                class="px-5 py-2 text-sm font-semibold text-white bg-[#E569B6] border border-[#E569B6] rounded-[9px] hover:bg-[#C94A9A] transition shadow-sm">Reassign →</button>
                        </div>
                    </form>
                </div>
            </div>
            </template>

            {{-- End Assignment modal — ends WITHOUT replacing; captures a reason and
                 syncs the end onto the caregiver's profile too. --}}
            <template x-teleport="body">
            <div x-show="endOpen" x-cloak class="fixed inset-0 z-[999999] flex items-center justify-center bg-black/50 p-4">
                <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md p-6" @click.stop>
                    <div class="flex items-center justify-between mb-5">
                        <h3 class="text-base font-bold text-[#0f172a]">End Caregiver Assignment</h3>
                        <button @click="endOpen = false" class="text-[#94a3b8] hover:text-[#475569] text-xl leading-none">&times;</button>
                    </div>
                    <p class="text-sm text-[#475569] mb-4">This ends <span class="font-semibold text-[#0f172a]">{{ $cgName }}</span>’s assignment to this client. It stays in history, and the caregiver’s profile updates automatically. To swap caregivers instead, use Reassign / Replace.</p>
                    <form method="POST" action="{{ route('clients.assignment.end', $client->id) }}" class="space-y-4">
                        @csrf
                        <div>
                            <label class="block text-xs font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">Ended date</label>
                            <input type="date" name="ended_at" value="{{ now()->format('Y-m-d') }}" max="{{ now()->format('Y-m-d') }}" class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">Reason <span class="font-normal normal-case text-[#94a3b8]">(recorded on both profiles)</span></label>
                            <textarea name="reason" rows="3" maxlength="255" placeholder="e.g. client changed provider, caregiver moved…" class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10"></textarea>
                        </div>
                        <div class="flex items-center justify-end gap-3 pt-2">
                            <button type="button" @click="endOpen = false" class="px-4 py-2 text-sm font-semibold text-[#475569] border border-[#e2e8f0] rounded-[9px] hover:bg-gray-50 transition">Cancel</button>
                            <button type="submit" style="background-color:#b42318;color:#fff;border-color:#b42318" class="px-5 py-2 text-sm font-semibold border rounded-[9px] transition shadow-sm hover:opacity-90">End Assignment</button>
                        </div>
                    </form>
                </div>
            </div>
            </template>

        <div style="display:none">{{-- Caregiver header --}}
        <div class="rounded-2xl border border-[#e6eef9] bg-[#f3f8ff] p-5">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="flex items-start gap-4">
                    <div class="w-[58px] h-[58px] rounded-full overflow-hidden shrink-0 border-2 border-white shadow-sm bg-[#E569B6] flex items-center justify-center">
                        @if($caregiver?->photoUrl())
                            <img src="{{ $caregiver->photoUrl() }}" class="w-full h-full object-cover" alt="">
                        @else
                            <span class="text-white text-sm font-bold tracking-wide">{{ strtoupper(mb_substr($caregiver->first_name ?? '', 0, 1).mb_substr($caregiver->last_name ?? '', 0, 1)) ?: '?' }}</span>
                        @endif
                    </div>
                    <div>
                        <div class="flex items-center gap-2 flex-wrap">
                            <h3 class="text-lg font-bold text-[#0f172a]">{{ $cgName }}</h3>
                            <x-ui.pill variant="green">{{ $caregiver->status ?? 'Active' }}</x-ui.pill>
                            @if($assignment && strcasecmp((string) $assignment->live_in_exemption, 'Approved') === 0)
                                <x-ui.pill variant="blue">Live-in exempt</x-ui.pill>
                            @elseif($assignment?->live_in || $caregiver?->live_in)
                                {{-- Reflect the caregiver's live-in arrangement (same flag payroll uses
                                     for EVV exemption) so this tab and Payroll never disagree. --}}
                                <x-ui.pill variant="gray">Live-in · EVV-exempt</x-ui.pill>
                            @endif
                        </div>
                        <div class="flex flex-wrap items-center gap-x-5 gap-y-1 mt-1.5 text-sm text-[#475569]">
                            <span><span class="font-semibold text-[#0f172a]">Relationship</span> {{ $currentRelationship ?: '—' }}</span>
                            <span><span class="font-semibold text-[#0f172a]">Pay type</span> {{ $caregiver->pay_type ?: 'W-2' }}</span>
                            <span><span class="font-semibold text-[#0f172a]">Assigned since</span> {{ $assignedSince ?? '—' }}</span>
                        </div>
                        <div class="mt-1.5 text-sm text-[#475569]">
                            <span class="font-semibold text-[#0f172a]">Background checks</span>
                            <x-ui.pill :variant="$bgClear ? 'green' : 'amber'">{{ $bgClear ? 'All clear' : 'Pending' }}</x-ui.pill>
                        </div>
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    <x-ui.btn variant="outline" size="sm" x-on:click="reassignOpen = true">Reassign / Replace</x-ui.btn>
                    <button type="button" x-on:click="endOpen = true" class="inline-flex items-center px-3 py-1.5 rounded-[9px] border border-[#fbd5d5] text-[#b42318] text-sm font-semibold hover:bg-red-50 transition">End Assignment</button>
                    <x-ui.btn variant="primary" size="sm" :href="route('caregivers.show', $caregiver->id)">Open caregiver profile →</x-ui.btn>
                </div>
            </div>
        </div></div>

        {{-- Serenity Cares v3 · Caregiver hero — one card: who, pay, hours, authorization, dates, and the assignment actions. --}}
@php
    $vxInit = collect(preg_split('/\s+/', trim($cgName)))->filter()->map(fn ($p) => mb_substr($p, 0, 1))->take(2)->implode('');
    $vxExempt = $assignment && strcasecmp((string) $assignment->live_in_exemption, 'Approved') === 0;
    $vxHistCount = $client->caregiverAssignments()->count();
    $vxStatus = $assignment?->status ?? ($caregiver->status ?? 'Active');
@endphp
<div class="vx-cghero" x-data="{ editAsg: {{ old('section') === 'cg-assignment' && $errors->any() ? 'true' : 'false' }} }">
    <div class="vx-cgh-top">
        <span class="vx-cgh-av">{{ $vxInit ?: 'CG' }}</span>
        <div class="vx-cgh-who">
            <h2>{{ $cgName }}</h2>
            <div class="vx-cgh-tags">
                <span class="vx-pill {{ strcasecmp($vxStatus, 'Active') === 0 ? 'vx-t-green' : 'vx-t-amber' }} vx-dot">{{ $vxStatus }}</span>
                @if($currentRelationship)<span class="vx-pill vx-t-info">{{ $currentRelationship }}</span>@endif
                @if($vxExempt)<span class="vx-pill vx-t-gray">Live-in exempt</span>@elseif($assignment?->live_in || $caregiver?->live_in)<span class="vx-pill vx-t-gray">Live-in · EVV-exempt</span>@endif
                <span class="vx-pill vx-t-gray">{{ $caregiver->pay_type ?: 'W-2' }}</span>
            </div>
        </div>
        <div class="vx-cgh-acts">
            @if($assignment)
            <button type="button" class="vx-btn vx-sm" @click="editAsg = !editAsg"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 20h4L19 9l-4-4L4 16z"/></svg>Edit assignment</button>
            @endif
            <button type="button" class="vx-btn vx-sm" @click="reassignOpen = true">Reassign / Replace</button>
            <button type="button" class="vx-btn vx-sm vx-danger" @click="endOpen = true">End assignment</button>
            <a href="{{ route('caregivers.show', $caregiver->id) }}" class="vx-btn vx-sm vx-pri">Open profile →</a>
        </div>
    </div>

    @if($assignment)
    <form method="POST" action="{{ route('clients.assignment.update', ['id' => $client->id, 'assignment' => $assignment->id]) }}" class="vx-cgh-edit" x-show="editAsg" x-cloak
          x-data="{ rel: @js($isPresetRelationship ? $currentRelationship : ($currentRelationship ? 'Other' : '')), relValue: @js($currentRelationship ?? '') }">
        @csrf
        @method('PUT')
        <input type="hidden" name="section" value="cg-assignment">
        <input type="hidden" name="tab" value="caregiver">
        <label>Relationship
            <select x-model="rel" @change="if (rel !== 'Other') relValue = rel">
                <option value="">Select…</option>
                @foreach($relationshipOptions as $r)<option value="{{ $r }}">{{ $r }}</option>@endforeach
            </select>
            <input type="hidden" name="relationship" :value="relValue" x-bind:disabled="rel === 'Other'">
            <input type="text" name="relationship" x-model="relValue" x-show="rel === 'Other'" x-bind:disabled="rel !== 'Other'" placeholder="e.g. Mother">
        </label>
        <label>Case start date
            <input type="date" name="assigned_since" max="{{ now()->toDateString() }}" value="{{ $assignedSinceDate ? \Carbon\Carbon::parse($assignedSinceDate)->format('Y-m-d') : '' }}">
        </label>
        <label>Status
            <select name="status">
                @foreach(['Active', 'On Hold', 'Ended'] as $s)<option value="{{ $s }}" @selected(($assignment->status ?? 'Active') === $s)>{{ $s }}</option>@endforeach
            </select>
        </label>
        <span class="vx-cgh-sp"></span>
        <button type="button" class="vx-btn vx-sm" @click="editAsg = false">Cancel</button>
        <button type="submit" class="vx-btn vx-sm vx-pri">Save</button>
    </form>
    @endif

    <div class="vx-cgh-minis">
        <div><span>Hourly rate</span><b>{{ $caregiver->hourly_wage !== null ? '$'.number_format((float) $caregiver->hourly_wage, 2) : '—' }}</b></div>
        <div><span>Scheduled</span><b>{{ $authDetail ? '≈'.$authDetail->hours_per_week.' hrs/wk' : '—' }}</b></div>
        <div><span>Authorization</span><b>
            @if($authDetail)
                <a href="{{ route('clients.show', ['id' => $client->id, 'tab' => 'authorization', 'care_detail' => $authDetail->id]) }}">{{ $authRefLatest }}</a>
            @else — @endif
        </b></div>
        <div><span>Caring since</span><b>{{ $assignedSince }}</b></div>
        <div><span>CHAMPS assoc.</span><b>{{ $champsDate }}</b></div>
    </div>
    @if($vxHistCount <= 1)
        <div class="vx-cgh-foot"><span>No previous caregivers for this client</span></div>
    @endif
</div>

{{-- Assignment · Pay (left column)  |  Live-in · Background (right column) --}}
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 items-start">
          <div class="space-y-4">
            @php $checkRows = app(\App\Services\CaregiverCheckSummary::class)->rows($caregiver); @endphp
            <div x-data="{ recOpen: false, recType: '', recName: '', recStatus: 'Clear' }">
            @php
    $vxOver = collect($checkRows)->filter(fn ($r) => !empty($r['overdue']))->count();
    $vxMiss = collect($checkRows)->filter(fn ($r) => empty($r['onFile']))->count();
    $vxFlag = collect($checkRows)->filter(fn ($r) => ($r['tone'] ?? '') === 'red')->count();
    $vxClear = collect($checkRows)->filter(fn ($r) => ($r['tone'] ?? '') === 'green')->count();
    $vxProg = count($checkRows) - $vxOver - $vxMiss - $vxFlag - $vxClear;
@endphp
<div class="vx-bgcard">
    <div class="vx-bg-h">
        <span class="vxp-ic vxp-ic-a"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="6.5"/><path d="M20 20l-4-4"/></svg></span>
        <h3>Background Checks</h3>
        <span class="vx-ring {{ $vxClear === count($checkRows) && count($checkRows) ? 'is-done' : '' }}" style="--p:{{ count($checkRows) ? round($vxClear / count($checkRows) * 100) : 0 }}"><b>{{ $vxClear }}/{{ count($checkRows) }}</b></span>
    </div>
    <div class="vx-bg-sum">
        @if($vxFlag)<span class="vx-pill vx-t-red">{{ $vxFlag }} flagged</span>@endif
        @if($vxOver)<span class="vx-pill vx-t-red">{{ $vxOver }} overdue</span>@endif
        @if($vxMiss)<span class="vx-pill vx-t-red">{{ $vxMiss }} not on file</span>@endif
        @if($vxProg > 0)<span class="vx-pill vx-t-amber">{{ $vxProg }} in progress</span>@endif
        @if($vxClear)<span class="vx-pill vx-t-green">{{ $vxClear }} clear</span>@endif
    </div>
    <div class="vx-bg-list">
        @foreach($checkRows as $row)
            @php
                $isOver = !empty($row['overdue']);
                $label = $isOver ? 'Overdue' : $row['status'];
                $tone = ($isOver || $row['tone'] === 'red' || empty($row['onFile'])) ? 'red' : ($row['tone'] === 'green' ? 'green' : 'amber');
                $sub = $row['cadence'];
                if ($isOver && !empty($row['nextDue'])) { $sub .= ' · was due '.$row['nextDue']; }
                elseif (!empty($row['dueSoon']) && !empty($row['nextDue'])) { $sub .= ' · due '.$row['nextDue']; }
                if (!empty($row['date'])) { $sub .= ' · last run '.$row['date']; }
            @endphp
            <div class="vx-bg-row">
                <span class="vx-bg-si vx-bg-{{ $tone }}">
                    @if($tone === 'green')<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                    @elseif($tone === 'red')<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round"><path d="M12 7v6M12 17h.01"/></svg>@endif
                </span>
                <span class="vx-bg-l"><b>{{ $row['name'] }}</b><small>{{ $sub }}</small></span>
                <span class="vx-bg-v">
                    @if(!empty($row['report']))<a href="{{ route('documents.download', $row['report']) }}" target="_blank" class="vx-rq-lk">Report</a>@endif
                    <span class="vx-pill vx-t-{{ $tone }}">{{ $label }}</span>
                    <button type="button" class="vx-rq-lk" x-on:click="recType = '{{ $row['type'] }}'; recName = '{{ addslashes($row['name']) }}'; recStatus = '{{ $row['clear'] ? 'Clear' : 'Enrolling' }}'; recOpen = true">Record</button>
                </span>
            </div>
        @endforeach
    </div>
    <div class="vx-bg-foot"><a href="{{ route('background-checks') }}" class="vx-rq-lk">Open Background Checks →</a></div>
</div>


            {{-- Record background-check result modal (manual now, agent-fillable later) --}}
            <template x-teleport="body">
                <div x-show="recOpen" x-cloak class="fixed inset-0 z-[999999] flex items-center justify-center p-4" @keydown.escape.window="recOpen = false">
                    <div class="fixed inset-0 bg-black/40 backdrop-blur-sm" @click="recOpen = false"></div>
                    <div class="relative w-full max-w-md bg-white rounded-[20px] shadow-2xl overflow-hidden" @click.stop>
                        <form method="POST" action="{{ route('clients.background-check.record', $client->id) }}" enctype="multipart/form-data">
                            @csrf
                            <input type="hidden" name="type" :value="recType">
                            <div class="px-7 py-5 border-b border-[#eef2f9] flex justify-between items-center">
                                <h3 class="text-base font-bold text-[#0f172a]">Record result — <span x-text="recName"></span></h3>
                                <button type="button" @click="recOpen = false" class="text-[#94a3b8] hover:text-[#475569] text-xl leading-none">&times;</button>
                            </div>
                            <div class="p-7 space-y-4">
                                <div>
                                    <label class="block text-xs font-semibold text-[#94a3b8] uppercase tracking-wide mb-1.5">Result</label>
                                    <select name="status" x-model="recStatus" class="w-full px-3.5 py-2.5 rounded-[9px] border border-card-border bg-white text-sm outline-none focus:border-[#E569B6]">
                                        @foreach(['Clear','Enrolling','Submitted','Flagged','Exempted','On file'] as $s)<option>{{ $s }}</option>@endforeach
                                    </select>
                                </div>
                                <div class="grid grid-cols-2 gap-4">
                                    <div>
                                        <label class="block text-xs font-semibold text-[#94a3b8] uppercase tracking-wide mb-1.5">Date run</label>
                                        <input type="date" name="last_run" value="{{ now()->toDateString() }}" class="w-full px-3.5 py-2.5 rounded-[9px] border border-card-border bg-white text-sm outline-none focus:border-[#E569B6]">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-semibold text-[#94a3b8] uppercase tracking-wide mb-1.5">Next due <span class="normal-case text-[#cbd5e1]">(optional — defaults to the check's cadence)</span></label>
                                        <input type="date" name="next_due" class="w-full px-3.5 py-2.5 rounded-[9px] border border-card-border bg-white text-sm outline-none focus:border-[#E569B6]">
                                    </div>
                                </div>
                                {{-- CHAMPS passes on a Provider ID (Ali, Sep 2026) --}}
                                <div x-show="recType === 'CHAMPS'" x-cloak class="grid grid-cols-2 gap-4">
                                    <div>
                                        <label class="block text-xs font-semibold text-[#94a3b8] uppercase tracking-wide mb-1.5">CHAMPS Provider ID</label>
                                        <input type="text" name="provider_id" :disabled="recType !== 'CHAMPS'" maxlength="20" value="{{ old('provider_id', $caregiver?->champs_provider_id) }}" placeholder="e.g. 3019988" class="w-full px-3.5 py-2.5 rounded-[9px] border border-card-border bg-white text-sm outline-none focus:border-[#E569B6]">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-semibold text-[#94a3b8] uppercase tracking-wide mb-1.5">Association date</label>
                                        <input type="date" name="association_date" :disabled="recType !== 'CHAMPS'" max="{{ now()->toDateString() }}" value="{{ old('association_date', optional($caregiver?->champs_association_date)->format('Y-m-d')) }}" class="w-full px-3.5 py-2.5 rounded-[9px] border border-card-border bg-white text-sm outline-none focus:border-[#E569B6]">
                                    </div>
                                    <p class="col-span-2 text-xs text-[#94a3b8]">Needed to mark CHAMPS Clear. The Provider ID is the pass.</p>
                                    @error('provider_id')<p class="col-span-2 text-xs font-semibold text-red-600">{{ $message }}</p>@enderror
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-[#94a3b8] uppercase tracking-wide mb-1.5">Upload report <span class="normal-case text-[#cbd5e1]">(ICHAT / SAM.gov / OIG result — optional)</span></label>
                                    <input type="file" name="report" accept=".pdf,.jpg,.jpeg,.png"
                                        class="block w-full text-xs text-[#475569] file:mr-3 file:py-1.5 file:px-3 file:rounded-md file:border-0 file:text-xs file:font-semibold file:bg-[#eff4ff] file:text-[#E569B6] hover:file:bg-[#dbe6ff] cursor-pointer">
                                </div>
                            </div>
                            <div class="px-7 py-4 border-t border-[#eef2f9] flex justify-end gap-2.5">
                                <x-ui.btn variant="outline" type="button" x-on:click="recOpen = false">Cancel</x-ui.btn>
                                <button type="submit" class="inline-flex items-center justify-center font-semibold rounded-[9px] text-sm px-4 py-2 bg-[#E569B6] text-white hover:bg-[#C94A9A] transition">Save result</button>
                            </div>
                        </form>
                    </div>
                </div>
            </template>
            </div>
          
<div style="display:none"><x-clients.edit-panel title="Assignment Details" section="cg-assignment" tab="caregiver"
                :action="$assignment ? route('clients.assignment.update', ['id' => $client->id, 'assignment' => $assignment->id]) : null">
                <div class="grid grid-cols-2 gap-x-4 gap-y-4 pt-1">
                    <x-clients.efield label="Caregiver" editOnly :value="$cgName" hint="Locked — change the caregiver through Reassign / Replace." />

                    {{-- Relationship — specific terms; "Other" opens a free-text box. --}}
                    <div x-data="{ rel: @js($isPresetRelationship ? $currentRelationship : ($currentRelationship ? 'Other' : '')), relValue: @js($currentRelationship ?? '') }">
                        <div class="mb-1.5"><span class="text-xs font-semibold text-[#94a3b8] uppercase tracking-wide">Relationship</span></div>
                        <div x-show="!editing" class="px-3.5 py-2.5 rounded-[9px] border border-card-border bg-white text-sm font-medium" :class="relValue ? 'text-[#0f172a]' : 'text-[#94a3b8]'"><span x-text="relValue || '—'"></span></div>
                        <div x-show="editing" x-cloak>
                            <div class="relative">
                                <select x-model="rel" @change="if (rel !== 'Other') relValue = rel"
                                    class="w-full px-3.5 py-2.5 rounded-[9px] border border-card-border bg-white text-sm font-medium text-[#0f172a] appearance-none pr-9 outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10 cursor-pointer">
                                    <option value="">Select…</option>
                                    @foreach($relationshipOptions as $r)<option value="{{ $r }}">{{ $r }}</option>@endforeach
                                </select>
                                <svg class="w-4 h-4 text-[#94a3b8] absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
                            </div>
                            <input type="text" name="relationship" x-model="relValue" x-show="rel === 'Other'" x-cloak
                                placeholder="Type the relationship…"
                                class="mt-2 w-full px-3.5 py-2.5 rounded-[9px] border border-card-border bg-white text-sm font-medium text-[#0f172a] outline-none focus:border-[#E569B6]">
                        </div>
                    </div>

                    <x-clients.efield label="Assigned since" editOnly name="assigned_since" type="date" max="{{ now()->toDateString() }}"
                        :value="$assignedSinceDate ? \Carbon\Carbon::parse($assignedSinceDate)->format('Y-m-d') : ''"
                        :display="$assignedSince" />
                    <x-clients.efield label="Status" editOnly name="status" type="select"
                        :options="['Active', 'On Hold', 'Ended']"
                        :selected="$assignment?->status ?? 'Active'" />

                    {{-- Authorization linked — latest approved PA / Time & Task sheet, clickable. --}}
                    <div class="col-span-2">
                        <div class="mb-1.5"><span class="text-xs font-semibold text-[#94a3b8] uppercase tracking-wide">Authorization linked</span></div>
                        <div class="px-3.5 py-2.5 rounded-[9px] border border-card-border bg-white text-sm font-medium">
                            @if($authDetail)
                                <a href="{{ route('clients.show', ['id' => $client->id, 'tab' => 'authorization', 'care_detail' => $authDetail->id]) }}"
                                    class="text-[#E569B6] font-semibold hover:underline inline-flex items-center gap-1">
                                    {{ $authRefLatest }}@if($authDetail->billing_code) · {{ $authDetail->billing_code }}@endif
                                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M7 17L17 7M17 7H8M17 7v9"/></svg>
                                </a>
                                <span class="text-[#94a3b8]">· {{ $program === 'DHS' ? 'Time & Task sheet' : 'Prior Authorization' }}@if($authDetail->start_date) effective {{ \Carbon\Carbon::parse($authDetail->start_date)->format('M j, Y') }}@endif</span>
                            @else
                                <span class="text-[#94a3b8]">— no authorization on file yet</span>
                            @endif
                        </div>
                    </div>

                    <x-clients.efield label="Scheduled time" :value="$authDetail ? '≈'.$authDetail->hours_per_week.' hrs / week (matches authorization)' : null" placeholder="—" col="2" />
                </div>
            </x-clients.edit-panel>

            {{-- Pay Eligibility — sits directly under Assignment Details. --}}
            <x-clients.edit-panel title="Pay Eligibility" section="cg-pay" tab="caregiver"
                :action="$assignment ? route('clients.assignment.update', ['id' => $client->id, 'assignment' => $assignment->id]) : $updateUrl">
                <div class="grid grid-cols-2 gap-x-4 gap-y-4 pt-1">
                    {{-- Sourced from the caregiver's profile — they stay consistent across every client, so they're read-only here. --}}
                    <x-clients.efield label="Employment" :value="$caregiver->pay_schedule ?: null" placeholder="—" hint="" />
                    <x-clients.efield label="Pay type" editOnly :value="$caregiver->pay_type ?: null" placeholder="—" hint="" />
                    <x-clients.efield label="Hourly pay rate"
                        :value="$caregiver->hourly_wage !== null ? '$'.number_format((float) $caregiver->hourly_wage, 2).' / hour' : null"
                        placeholder="—" hint="" />
                    {{-- The one field that changes per case: when this caregiver started on THIS client. --}}
                    <x-clients.efield label="Case start date" name="assigned_since" type="date" max="{{ now()->toDateString() }}"
                        :value="$assignedSinceDate ? \Carbon\Carbon::parse($assignedSinceDate)->format('Y-m-d') : ''"
                        :display="$assignedSince" />
                    <x-clients.efield label="CHAMPS association date" :value="$champsDate !== '—' ? $champsDate : null"
                        placeholder="—" hint="" col="2" />
                </div>
            </x-clients.edit-panel></div>
          </div>{{-- /left column --}}

          <div class="space-y-4">
            @php
                $exemptionValue = $assignment?->live_in_exemption ?: 'Not exempt';
                $isExemptApproved = strcasecmp($exemptionValue, 'Approved') === 0;
                // Auto-address the letter to the worker on file — ASW (DHS) / Case Coordinator (MICH).
                $exemptionWorker   = $program === 'DHS' ? $client->aswContact() : $client->caseCoordinator();
                $recipientRole     = $program === 'DHS' ? 'Adult Services Worker' : 'Case Coordinator';
                $exemptionRecipient = $assignment?->exemption_sent_to ?: optional($exemptionWorker)->email;
                $sentAt     = $assignment?->live_in_exemption_submitted_at;
                $approvedAt = $assignment?->live_in_exemption_approved_at;
                $letterDocId   = $assignment?->exemption_letter_doc_id;
                $approvalDocId = $assignment?->exemption_approval_doc_id;

                // Expiry (derived — never mutates the stored status/EVV).
                $exemptionExpired  = (bool) $assignment?->isExemptionExpired();
                $renewalOnFile     = (bool) $assignment?->hasRenewalOnFile();
                $exemptionRenewAt  = $assignment?->exemption_renew_at;

                // Supporting documents = Live-In Exemption docs on the client that
                // aren't one of the two primary slots. Uses the already-loaded
                // documents relation, so no extra query.
                $primaryDocIds = array_filter([$letterDocId, $approvalDocId]);
                $exemptionSupportingDocs = ($assignment && $client->relationLoaded('documents'))
                    ? $client->documents
                        ->filter(fn ($d) => strcasecmp((string) $d->category, 'Live-In Exemption') === 0)
                        ->reject(fn ($d) => in_array($d->id, $primaryDocIds, true))
                        ->sortByDesc('created_at')
                        ->values()
                    : collect();
            @endphp
            <x-clients.edit-panel title="Live-In Exemption" kv section="cg-livein" tab="caregiver"
                enctype="multipart/form-data"
                :action="$assignment ? route('clients.assignment.update', ['id' => $client->id, 'assignment' => $assignment->id]) : null">
                
                @if($exemptionExpired)
                    {{-- Renewal flag — surfaced when the 6-month renew date has passed.
                         Status/EVV are left untouched; this just tells staff to re-verify. --}}
                    <div class="mb-3 rounded-xl border border-[#fdecc8] bg-[#fffaeb] px-4 py-3">
                        <div class="flex items-start gap-2.5">
                            <svg class="w-5 h-5 shrink-0 text-[#b54708] mt-0.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                            <div class="min-w-0">
                                <div class="text-sm font-bold text-[#b54708]">Expired — re-verify @if($exemptionRenewAt)<span class="font-semibold">(renewal was due {{ $exemptionRenewAt->format('F j, Y') }})</span>@endif</div>
                                <p class="text-xs text-[#92400e] mt-0.5 leading-relaxed">
                                    @if($renewalOnFile)
                                        A renewed signed form is on file — you can send the renewal request below.
                                    @else
                                        Download a fresh blank form, get it signed, and upload the scanned copy before sending a renewal request. The send stays blocked until the renewed form is on file.
                                    @endif
                                </p>
                            </div>
                        </div>
                    </div>
                @endif
                @php
    $vxSent = $sentAt; $vxAppr = $approvedAt; $vxRenew = $assignment?->exemption_renew_at;
    $vxDaysLeft = $vxRenew ? (int) now()->startOfDay()->diffInDays(\Carbon\Carbon::parse($vxRenew)->startOfDay(), false) : null;
    $vxPct = ($vxAppr && $vxRenew) ? max(0, min(100, round(\Carbon\Carbon::parse($vxAppr)->diffInDays(now()) / max(1, \Carbon\Carbon::parse($vxAppr)->diffInDays(\Carbon\Carbon::parse($vxRenew))) * 100))) : 0;
    $exNoFiles = ! $letterDocId && ! $approvalDocId && $exemptionSupportingDocs->isEmpty();
@endphp
<div class="vx-ex-track" x-show="!editing">
    <div class="vx-ex-steps">
        <div class="{{ $vxSent ? 'is-done' : '' }}"><i></i><b>Sent</b><span>{{ $vxSent?->format('M j, Y') ?? '—' }}</span></div>
        <div class="{{ $vxAppr ? 'is-done' : '' }}"><i></i><b>Approved</b><span>{{ $vxAppr?->format('M j, Y') ?? '—' }}</span></div>
        <div class="{{ $exemptionExpired ? 'is-late' : '' }}"><i></i><b>Renew by</b><span>{{ $vxRenew ? \Carbon\Carbon::parse($vxRenew)->format('M j, Y') : '—' }}</span></div>
    </div>
    <div class="vx-ex-bar"><i style="width:{{ $vxPct }}%"></i></div>
    <div class="vx-ex-meta"><span>EVV: {{ $isExemptApproved ? 'exempt — no clock-in' : 'required — clock in / out' }}</span><span>@if($vxDaysLeft !== null){{ $vxDaysLeft >= 0 ? $vxDaysLeft.' days left' : abs($vxDaysLeft).' days overdue' }}@endif</span></div>
    <a class="vx-ex-dl" href="{{ route('clients.live-in-form.download', $client->id) }}" target="_blank" rel="noopener">Download pre-filled Live-In Caregiver form</a>
</div>
@if($exNoFiles)
<div class="vx-ex-files" x-show="!editing"><span>Files</span><b>Letter, approval, supporting — none yet <button type="button" class="vx-rq-lk" @click="editing = true">Upload</button></b></div>
@endif

                <div class="grid grid-cols-2 gap-x-4 gap-y-4 pt-1">
                    {{-- Status — single source of truth; drives EVV automatically. --}}
                    <x-clients.efield label="Exemption status" name="live_in_exemption" type="select" col="2"
                        :options="$exemptionOptions" :selected="$exemptionValue" />

                    {{-- Who the letter went to — auto-filled from the worker on file, editable. --}}
                    <x-clients.efield label="Sent to ({{ $recipientRole }})" name="exemption_sent_to" type="email" col="2"
                        :value="$exemptionRecipient"
                        placeholder="{{ optional($exemptionWorker)->email ? '' : 'No '.$recipientRole.' email on file' }}" />

                    <x-clients.efield label="Date sent" editOnly name="live_in_exemption_submitted_at" type="date"
                        :value="$sentAt?->format('Y-m-d')" :display="$sentAt?->format('F j, Y')" placeholder="—" />
                    <x-clients.efield label="Date approved" editOnly name="live_in_exemption_approved_at" type="date"
                        :value="$approvedAt?->format('Y-m-d')" :display="$approvedAt?->format('F j, Y')" placeholder="—" />

                    <x-clients.efield label="Renew by" editOnly name="exemption_renew_at" type="date"
                        :value="$assignment?->exemption_renew_at?->format('Y-m-d')"
                        :display="$assignment?->exemption_renew_at?->format('F j, Y')" placeholder="auto: approval + 6 months" />

                    {{-- EVV is derived, not entered — shows what Compliance will use. --}}
                    <div x-show="editing">
                        <div class="mb-1.5"><span class="text-xs font-semibold text-[#94a3b8] uppercase tracking-wide">EVV (HHAeXchange)</span></div>
                        <div class="px-3.5 py-2.5 rounded-[9px] border border-card-border bg-[#fafcff] text-sm font-semibold {{ $isExemptApproved ? 'text-[#067647]' : 'text-[#475569]' }}">
                            {{ $isExemptApproved ? 'Exempt — no clock-in required' : 'Required — clock in / out' }}
                        </div>
                    </div>

                    {{-- Two filed documents: the letter you sent + the approval that came back. --}}
                    <div class="col-span-2 grid grid-cols-2 gap-4 pt-1" @if($exNoFiles) x-show="editing" @endif>
                        <div>
                            <div class="mb-1.5"><span class="text-xs font-semibold text-[#94a3b8] uppercase tracking-wide">Exemption letter (sent)</span></div>
                            @if($letterDocId)
                                <a href="{{ route('documents.download', $letterDocId) }}" target="_blank" class="inline-flex items-center gap-1 text-sm font-semibold text-[#E569B6] hover:text-[#C94A9A]">
                                    View letter
                                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M7 17L17 7M17 7H8M17 7v9"/></svg>
                                </a>
                            @else
                                <span x-show="!editing" class="text-sm text-[#94a3b8]">— not uploaded</span>
                            @endif
                            <div x-show="editing" x-cloak class="mt-1.5">
                                <input type="file" name="exemption_letter" accept=".pdf,.jpg,.jpeg,.png"
                                    class="block w-full text-xs text-[#475569] file:mr-3 file:py-1.5 file:px-3 file:rounded-md file:border-0 file:text-xs file:font-semibold file:bg-[#eff4ff] file:text-[#E569B6] hover:file:bg-[#dbe6ff] cursor-pointer">
                            </div>
                        </div>
                        <div>
                            <div class="mb-1.5"><span class="text-xs font-semibold text-[#94a3b8] uppercase tracking-wide">Approval reply</span></div>
                            @if($approvalDocId)
                                <a href="{{ route('documents.download', $approvalDocId) }}" target="_blank" class="inline-flex items-center gap-1 text-sm font-semibold text-[#E569B6] hover:text-[#C94A9A]">
                                    View approval
                                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M7 17L17 7M17 7H8M17 7v9"/></svg>
                                </a>
                            @else
                                <span x-show="!editing" class="text-sm text-[#94a3b8]">— not received yet</span>
                            @endif
                            <div x-show="editing" x-cloak class="mt-1.5">
                                <input type="file" name="exemption_approval" accept=".pdf,.jpg,.jpeg,.png"
                                    class="block w-full text-xs text-[#475569] file:mr-3 file:py-1.5 file:px-3 file:rounded-md file:border-0 file:text-xs file:font-semibold file:bg-[#eff4ff] file:text-[#E569B6] hover:file:bg-[#dbe6ff] cursor-pointer">
                            </div>
                        </div>
                    </div>

                    {{-- Supporting documents — any number of extra files that travel
                         with the exemption (renewal paperwork, physician note, etc.). --}}
                    <div class="col-span-2 pt-1" @if($exNoFiles) x-show="editing" @endif>
                        <div class="mb-1.5"><span class="text-xs font-semibold text-[#94a3b8] uppercase tracking-wide">Supporting documents</span></div>
                        @if($exemptionSupportingDocs->isNotEmpty())
                            <ul class="space-y-1.5 mb-2">
                                @foreach($exemptionSupportingDocs as $doc)
                                    <li class="flex items-center justify-between gap-3 rounded-[9px] border border-[#eef2f9] bg-[#fafcff] px-3 py-2">
                                        <a href="{{ route('documents.download', $doc->id) }}" target="_blank" class="inline-flex items-center gap-1.5 text-sm font-semibold text-[#E569B6] hover:text-[#C94A9A] min-w-0">
                                            <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                                            <span class="truncate">{{ $doc->original_filename ?: $doc->name }}</span>
                                        </a>
                                        <span class="flex items-center gap-2 shrink-0">
                                            <span class="text-[11px] text-[#94a3b8]">{{ $doc->created_at?->format('M j, Y') }}</span>
                                            <button type="submit" form="rm-exdoc-{{ $doc->id }}"
                                                onclick="return confirm('Remove this supporting document?')"
                                                class="text-[#b54708] hover:text-[#92400e]" title="Remove">
                                                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                                            </button>
                                        </span>
                                    </li>
                                @endforeach
                            </ul>
                        @else
                            <p x-show="!editing" class="text-sm text-[#94a3b8] mb-2">— none uploaded</p>
                        @endif
                        <div x-show="editing" x-cloak>
                            <input type="file" name="exemption_attachments[]" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx" multiple
                                class="block w-full text-xs text-[#475569] file:mr-3 file:py-1.5 file:px-3 file:rounded-md file:border-0 file:text-xs file:font-semibold file:bg-[#eff4ff] file:text-[#E569B6] hover:file:bg-[#dbe6ff] cursor-pointer">
                            <p class="text-[11px] text-[#94a3b8] mt-1">Add one or more files (PDF, image, or Word). They're saved with the exemption and included when you send it to the worker.</p>
                        </div>
                    </div>
                </div>
            </x-clients.edit-panel>

            {{-- Delete forms for supporting docs (outside the edit-panel form to avoid nesting). --}}
            @foreach($exemptionSupportingDocs as $doc)
                <form id="rm-exdoc-{{ $doc->id }}" method="POST" action="{{ route('clients.live-in-exemption.attachment.remove', ['id' => $client->id, 'document' => $doc->id]) }}" class="hidden">
                    @csrf
                    @method('DELETE')
                </form>
            @endforeach

            {{-- Send the completed exemption to the worker on file + send log --}}
            @php
                $exemptionSends = \App\Models\ClientRequest::where('client_id', $client->id)
                    ->where('template', 'LiveInExemption')
                    ->latest()
                    ->take(10)
                    ->get();
            @endphp
            @php
                $exemptionEmail = \App\Support\LiveInExemptionEmailTemplate::renderFor($client, $program, $recipientRole, $exemptionWorker, auth()->user()?->name);
                $hasExemptionForm = (bool) ($assignment?->exemption_letter_doc_id);
            @endphp
            <div class="vx-ex-send">
<div class="vx-ex-send-h">Send to worker</div>
                <div class="pt-1" x-data="{ prevOpen: false }">
                    @if($exemptionExpired && ! $renewalOnFile)
                        <p class="text-sm font-semibold text-[#b54708] bg-[#fffaeb] border border-[#fedf89] rounded-[9px] px-3.5 py-2.5">Exemption expired{{ $exemptionRenewAt ? ' '.$exemptionRenewAt->format('F j, Y') : '' }} — upload the renewed, signed form (above) before sending a new request.</p>
                    @elseif($exemptionRecipient)
                        <button type="button" @click="prevOpen = true"
                            class="inline-flex items-center gap-1.5 bg-[#E569B6] text-white text-sm font-semibold rounded-[9px] px-4 py-2 hover:bg-[#C94A9A] transition-colors">
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
                            Preview &amp; send to {{ $recipientRole }}
                        </button>
                    @else
                        <p class="text-sm font-semibold text-[#b54708] bg-[#fffaeb] border border-[#fedf89] rounded-[9px] px-3.5 py-2.5">No {{ $recipientRole }} email on file — add one on the chart before sending.</p>
                    @endif

                    {{-- Preview & send modal — auto-filled from the admin template, editable before staging. --}}
                    <template x-teleport="body">
                        <div x-show="prevOpen" x-cloak class="fixed inset-0 z-[999999] flex items-center justify-center p-4" @keydown.escape.window="prevOpen = false">
                            <div class="fixed inset-0 bg-black/40 backdrop-blur-sm" @click="prevOpen = false"></div>
                            <div class="relative w-full max-w-lg bg-white rounded-[20px] shadow-2xl overflow-hidden" @click.stop>
                                <form method="POST" action="{{ route('clients.live-in-exemption.send', $client->id) }}">
                                    @csrf
                                    <div class="px-7 py-5 border-b border-[#eef2f9] flex justify-between items-center">
                                        <h3 class="text-base font-bold text-[#0f172a]">Send Live-In Exemption</h3>
                                        <button type="button" @click="prevOpen = false" class="text-[#94a3b8] hover:text-[#475569] text-xl leading-none">&times;</button>
                                    </div>
                                    <div class="p-7 space-y-4 max-h-[70vh] overflow-y-auto">
                                        <div>
                                            <label class="block text-xs font-semibold text-[#94a3b8] uppercase tracking-wide mb-1.5">To</label>
                                            <div class="px-3.5 py-2.5 rounded-[9px] border border-[#eef2f9] bg-[#fafcff] text-sm font-semibold text-[#0f172a]">{{ $exemptionRecipient }} <span class="font-normal text-[#94a3b8]">· {{ $recipientRole }}{{ optional($exemptionWorker)->name ? ' ('.$exemptionWorker->name.')' : '' }}</span></div>
                                        </div>
                                        <div>
                                            <label class="block text-xs font-semibold text-[#94a3b8] uppercase tracking-wide mb-1.5">Subject</label>
                                            <input type="text" name="subject" value="{{ $exemptionEmail['subject'] }}" maxlength="250" class="w-full px-3.5 py-2.5 rounded-[9px] border border-card-border bg-white text-sm outline-none focus:border-[#E569B6]">
                                        </div>
                                        <div>
                                            <label class="block text-xs font-semibold text-[#94a3b8] uppercase tracking-wide mb-1.5">Message</label>
                                            <textarea name="body" rows="9" maxlength="5000" class="w-full px-3.5 py-2.5 rounded-[9px] border border-card-border bg-white text-sm leading-relaxed outline-none focus:border-[#E569B6]">{{ $exemptionEmail['body'] }}</textarea>
                                        </div>
                                        <div class="flex items-center gap-2 text-xs {{ $hasExemptionForm ? 'text-[#067647]' : 'text-[#b54708]' }}">
                                            <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21.44 11.05l-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48"/></svg>
                                            {{ $hasExemptionForm ? 'Completed exemption form will be attached.' : 'No completed form uploaded yet — attach it on the chart, then send.' }}
                                        </div>
                                        <p class="text-[11px] text-[#94a3b8]">Staged as a draft — nothing transmits until email delivery is configured. The template lives in Settings → Live-in exemption email.</p>
                                    </div>
                                    <div class="px-7 py-4 border-t border-[#eef2f9] flex justify-end gap-2.5">
                                        <x-ui.btn variant="outline" type="button" x-on:click="prevOpen = false">Cancel</x-ui.btn>
                                        <button type="submit" class="inline-flex items-center gap-1.5 bg-[#E569B6] text-white text-sm font-semibold rounded-[9px] px-4 py-2 hover:bg-[#C94A9A] transition">
                                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
                                            Stage draft
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </template>

                    <div class="mt-4 pt-4 border-t border-[#eef2f9]">
                        <div class="text-xs font-bold text-[#94a3b8] uppercase tracking-wide mb-2">Send log</div>
                        @forelse($exemptionSends as $send)
                            @php $isSystemEvent = $send->method === 'System' || $send->status === 'expired'; @endphp
                            <div class="flex items-start justify-between gap-3 py-1.5 {{ ! $loop->last ? 'border-b border-[#f1f5f9]' : '' }}">
                                <div class="min-w-0">
                                    <div class="text-sm font-semibold text-[#0f172a] break-words">{{ $isSystemEvent ? ($send->subject ?: 'Exemption renewal reminder') : ($send->recipient_email ?: '—') }}</div>
                                    <div class="text-[11px] text-[#94a3b8]">{{ $send->created_at?->format('M j, Y g:i A') }}@if($isSystemEvent) · Exemption monitor @elseif($send->sender) · {{ $send->sender->name }}@endif</div>
                                </div>
                                @if($isSystemEvent)
                                    <x-ui.pill variant="amber">Expired</x-ui.pill>
                                @else
                                    <x-ui.pill :variant="$send->status === 'sent' ? 'green' : ($send->status === 'failed' ? 'red' : 'gray')">{{ ucfirst($send->status) }}</x-ui.pill>
                                @endif
                            </div>
                        @empty
                            <p class="text-sm text-[#94a3b8] italic">No exemption sends yet — it appears here with the date once you send.</p>
                        @endforelse
                    </div>
                </div>
            </div>

            </div>{{-- /right column --}}
        </div>

        {{-- Caregiver/assignment history now lives below the assign form, so it stays
             visible even when the client currently has no caregiver. --}}
        </div>{{-- closes reassign x-data wrapper --}}
    @else
    @php
        $availableCaregivers = \App\Models\Employee::where('position', 'Caregiver')
            ->where('status', 'Active')
            ->orderBy('first_name')
            ->get(['id', 'first_name', 'last_name', 'caregiver_type', 'live_in']);
    @endphp
        <x-ui.panel bodyClass="px-6 py-8" x-data="{ assignOpen: {{ old('employee_id') ? 'true' : 'false' }} }">
            <div class="text-center mb-6">
                <div class="w-12 h-12 rounded-full bg-[#eff4ff] flex items-center justify-center mx-auto mb-3">
                    <svg class="w-6 h-6 text-[#E569B6]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><line x1="19" y1="8" x2="19" y2="14"/><line x1="22" y1="11" x2="16" y2="11"/></svg>
                </div>
                <div class="text-sm font-bold text-[#0f172a]">No caregiver assigned yet</div>
                <div class="text-sm text-[#94a3b8] mt-1">Select a caregiver below to link authorization, pay eligibility, and background checks.</div>
                <div class="mt-4">
                    <x-ui.btn variant="primary" size="sm" x-on:click="assignOpen = true">Assign a caregiver</x-ui.btn>
                </div>
            </div>

            <form method="POST" action="{{ route('clients.assign-caregiver', $client->id) }}" class="max-w-md mx-auto space-y-4" x-show="assignOpen" x-cloak>
                @csrf
                <div>
                    <label class="block text-xs font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">Caregiver <span class="text-[#ef4444]">*</span></label>
                    <div class="relative">
                        <select name="employee_id" required
                            class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white appearance-none pr-9 outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10">
                            <option value="">Select a caregiver…</option>
                            @foreach($availableCaregivers as $cg)
                                <option value="{{ $cg->id }}">{{ $cg->first_name }} {{ $cg->last_name }}{{ $cg->caregiver_type ? ' ('.$cg->caregiver_type.')' : '' }}{{ $cg->live_in ? ' · Live-in' : '' }}</option>
                            @endforeach
                            @if($availableCaregivers->isEmpty())
                                <option disabled>No active caregivers — add via Caregiver Registry first</option>
                            @endif
                        </select>
                        <svg class="w-4 h-4 text-[#94a3b8] absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3" x-data="{ rel: '', relValue: '' }">
                    <div>
                        <label class="block text-xs font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">Relationship</label>
                        <div class="relative">
                            <select x-model="rel" @change="if (rel !== 'Other') relValue = rel"
                                class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white appearance-none pr-9 outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10">
                                <option value="">Select…</option>
                                @foreach($relationshipOptions as $r)
                                    <option value="{{ $r }}">{{ $r }}</option>
                                @endforeach
                            </select>
                            <svg class="w-4 h-4 text-[#94a3b8] absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
                        </div>
                        <input type="text" name="relationship" x-model="relValue" x-show="rel === 'Other'" x-cloak
                            placeholder="Type the relationship…"
                            class="mt-2 w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white outline-none focus:border-[#E569B6]">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">Assigned since</label>
                        <input type="date" name="assigned_since" value="{{ $defaultAssignedSince }}" max="{{ now()->toDateString() }}"
                            class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white outline-none focus:border-[#E569B6]">
                    </div>
                    <div class="col-span-2">
                        <label class="block text-xs font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">Live-in exemption</label>
                        <div class="relative">
                            <select name="live_in_exemption"
                                class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white appearance-none pr-9 outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10">
                                @foreach($exemptionOptions as $e)
                                    <option value="{{ $e }}">{{ $e }}</option>
                                @endforeach
                            </select>
                            <svg class="w-4 h-4 text-[#94a3b8] absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
                        </div>
                    </div>
                </div>

                <div class="flex items-center justify-between pt-2">
                    <a href="{{ route('caregivers.create', ['client_id' => $client->id]) }}" class="text-sm font-semibold text-[#E569B6] hover:text-[#C94A9A]">
                        + Onboard new caregiver for this client
                    </a>
                    <button type="submit"
                        class="px-6 py-2.5 bg-[#E569B6] text-white rounded-[9px] text-sm font-bold hover:bg-[#C94A9A] transition shadow-[0_2px_8px_rgba(229,105,182,0.2)]">
                        Assign Caregiver →
                    </button>
                </div>
            </form>
        </x-ui.panel>
    @endif

    {{-- Caregiver History — the real record of every caregiver this client has had
         (current + ended). Always visible, even when currently unassigned. Each
         reassignment ends the prior row and opens a new one; each caregiver links
         back to their own profile. --}}
    @php
        $cgHistory = $client->caregiverAssignments()
            ->with('employee')
            ->get()
            ->sortByDesc(fn ($a) => optional($a->assigned_since)->timestamp ?? optional($a->created_at)->timestamp ?? 0)
            ->values();
    @endphp
    @if(! $caregiver || $cgHistory->count() > 1)
<x-ui.panel title="Caregiver History" bodyClass="px-0 pb-0">
        <div class="w-full overflow-x-auto no-scrollbar">
            <table class="w-full min-w-[620px] border-collapse">
                <thead>
                    <tr class="border-y border-[#eef2f9] bg-[#fafcff]">
                        @foreach(['Caregiver','Relationship','Period','Status'] as $col)
                            <th class="px-5 py-2.5 text-left text-xs font-bold text-[#94a3b8] uppercase tracking-wider">{{ $col }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#f1f5f9]">
                    @forelse($cgHistory as $a)
                        @php
                            $aName = $a->employee ? trim($a->employee->first_name.' '.$a->employee->last_name) : '—';
                            $aStart = $a->assigned_since ? \Carbon\Carbon::parse($a->assigned_since)->format('M j, Y') : '—';
                            $aEnd = $a->ended_at ? \Carbon\Carbon::parse($a->ended_at)->format('M j, Y') : null;
                            $aCurrent = $a->ended_at === null;
                        @endphp
                        <tr>
                            <td class="px-5 py-3 text-sm font-bold align-top">
                                @if($a->employee)
                                    <a href="{{ route('caregivers.show', $a->employee->id) }}"
                                       class="text-[#E569B6] hover:text-[#C94A9A] hover:underline inline-flex items-center gap-1">
                                        {{ $aName }}
                                        <svg class="w-3 h-3 opacity-70" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M7 17L17 7M17 7H8M17 7v9"/></svg>
                                    </a>
                                @else
                                    <span class="text-[#0f172a]">{{ $aName }}</span>
                                @endif
                            </td>
                            <td class="px-5 py-3 text-sm text-[#475569] align-top">{{ $a->relationship ?: '—' }}</td>
                            <td class="px-5 py-3 text-sm text-[#475569] align-top whitespace-nowrap">{{ $aStart }} – {{ $aEnd ?? 'present' }}</td>
                            <td class="px-5 py-3 align-top">
                                <x-ui.pill :variant="$aCurrent ? 'green' : 'gray'">{{ $aCurrent ? 'Current' : 'Ended' }}</x-ui.pill>
                                @if(! $aCurrent && $a->ended_reason)<div class="text-[11px] text-[#94a3b8] mt-1">{{ $a->ended_reason }}</div>@endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-5 py-8 text-center text-sm text-[#94a3b8] italic">No caregiver history yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.panel>
@endif
</div>