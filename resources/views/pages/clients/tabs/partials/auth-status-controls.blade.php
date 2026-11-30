{{-- Authorization status controls (Override / Suspend as-of-date / Reactivate).
     Shown only when editing an existing record. The forms are siblings of the
     edit form (never nested) and are submitted by the buttons via the HTML5
     form="" attribute, so they post to clients.care-details.status.

     A mid-period suspension is a PAYER suspension "as of" a date: services stop
     that day, the client goes On Hold, and the suspended days drop out of payroll
     (calendar-day proration). Reactivating records the resume date so the paused
     days stay excluded. --}}
<template x-if="editingId">
    <div class="px-6 py-3 border-t border-[#eef2f9] bg-[#fbfaf7] flex flex-col gap-2.5 shrink-0">
        <div class="flex flex-wrap items-center gap-2">
            <span class="text-[11px] font-bold text-[#94a3b8] uppercase tracking-wide">This record</span>
            <span class="text-[11px] font-bold px-2 py-0.5 rounded-full"
                  :class="editingSuspended ? 'bg-[#fef3c7] text-[#92400e]' : (editingStatus === 'Active' ? 'bg-[#dcfce7] text-[#166534]' : (editingStatus === 'Suspended' ? 'bg-[#fef3c7] text-[#92400e]' : 'bg-[#f1f5f9] text-[#475569]'))"
                  x-text="editingSuspended ? ('Suspended as of ' + editingSuspendedAt) : editingStatus"></span>
            <div class="flex-1"></div>
            <button type="submit" form="authOverrideForm" x-show="editingStatus !== 'Active' && !editingSuspended"
                    class="text-xs font-bold text-[#E569B6] border border-[#c7d7ee] rounded-lg px-3 py-1.5 hover:bg-white bg-white transition">Make this the active authorization</button>
        </div>

        {{-- Suspend as of a date + reason (when not currently suspended) --}}
        <div x-show="!editingSuspended" class="space-y-2">
            <div class="flex flex-wrap items-end gap-2">
                <div>
                    <label class="block text-[10px] font-bold text-[#94a3b8] uppercase tracking-wide mb-1">Suspend as of</label>
                    <input type="date" x-model="editingSuspendedAt" form="authSuspendForm" name="suspended_at"
                        @click="$event.target.showPicker && $event.target.showPicker()"
                        class="px-2.5 py-1.5 rounded-lg border border-[#e2e8f0] text-xs text-[#0f172a] bg-white outline-none focus:border-[#b45309] cursor-pointer">
                </div>
                <div class="flex-1 min-w-[160px]">
                    <label class="block text-[10px] font-bold text-[#94a3b8] uppercase tracking-wide mb-1">Reason</label>
                    <input type="text" name="reason" form="authSuspendForm" maxlength="255" placeholder="e.g. hospitalized, services on hold by MCO"
                        class="w-full px-2.5 py-1.5 rounded-lg border border-[#e2e8f0] text-xs text-[#0f172a] bg-white outline-none focus:border-[#b45309]">
                </div>
                <div>
                    <label class="block text-[10px] font-bold text-[#94a3b8] uppercase tracking-wide mb-1">Client status</label>
                    <select name="new_status" form="authSuspendForm"
                        class="px-2.5 py-1.5 rounded-lg border border-[#e2e8f0] text-xs text-[#0f172a] bg-white outline-none focus:border-[#b45309] cursor-pointer">
                        <option value="">Keep current ({{ $currentClientStatus }})</option>
                        @foreach($clientStatuses as $st)
                            <option value="{{ $st }}">Change to {{ $st }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <button type="submit" form="authSuspendForm"
                    onclick="return confirm('Suspend this authorization? Hours stop counting from the date above and the month\'s compliance updates. The client status only changes if you picked one.')"
                    class="text-xs font-bold text-[#b45309] border border-[#fde68a] rounded-lg px-3 py-1.5 hover:bg-[#fffbeb] bg-white transition">Suspend as of date</button>
        </div>

        {{-- Reactivate: record the resume date + optional status change (when currently suspended) --}}
        <div x-show="editingSuspended" x-cloak class="space-y-2">
            <div class="flex flex-wrap items-end gap-2">
                <div>
                    <label class="block text-[10px] font-bold text-[#94a3b8] uppercase tracking-wide mb-1">Resumed as of</label>
                    <input type="date" x-model="editingResumedAt" form="authReactivateForm" name="resumed_at"
                        @click="$event.target.showPicker && $event.target.showPicker()"
                        class="px-2.5 py-1.5 rounded-lg border border-[#e2e8f0] text-xs text-[#0f172a] bg-white outline-none focus:border-[#166534] cursor-pointer">
                </div>
                <div class="flex-1 min-w-[140px]">
                    <label class="block text-[10px] font-bold text-[#94a3b8] uppercase tracking-wide mb-1">Reason</label>
                    <input type="text" name="reason" form="authReactivateForm" maxlength="255" placeholder="e.g. MCO reinstated services"
                        class="w-full px-2.5 py-1.5 rounded-lg border border-[#e2e8f0] text-xs text-[#0f172a] bg-white outline-none focus:border-[#166534]">
                </div>
                <div>
                    <label class="block text-[10px] font-bold text-[#94a3b8] uppercase tracking-wide mb-1">Client status</label>
                    <select name="new_status" form="authReactivateForm"
                        class="px-2.5 py-1.5 rounded-lg border border-[#e2e8f0] text-xs text-[#0f172a] bg-white outline-none focus:border-[#166534] cursor-pointer">
                        <option value="">Keep current ({{ $currentClientStatus }})</option>
                        @foreach($clientStatuses as $st)
                            <option value="{{ $st }}">Change to {{ $st }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <button type="submit" form="authReactivateForm"
                    class="text-xs font-bold text-[#166534] border border-[#bbf7d0] rounded-lg px-3 py-1.5 hover:bg-[#f0fdf4] bg-white transition">Reactivate (resume)</button>
        </div>
    </div>
</template>
<form id="authOverrideForm" method="POST" class="hidden"
      :action="'{{ url('/clients/'.$client->id.'/care-details') }}/' + editingId + '/status'">
    @csrf
    <input type="hidden" name="action" value="activate">
</form>
<form id="authSuspendForm" method="POST" class="hidden"
      :action="'{{ url('/clients/'.$client->id.'/care-details') }}/' + editingId + '/status'">
    @csrf
    <input type="hidden" name="action" value="suspend">
</form>
<form id="authReactivateForm" method="POST" class="hidden"
      :action="'{{ url('/clients/'.$client->id.'/care-details') }}/' + editingId + '/status'">
    @csrf
    <input type="hidden" name="action" value="reactivate">
</form>
