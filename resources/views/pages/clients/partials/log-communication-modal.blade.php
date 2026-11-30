{{-- Shared "log a communication" modal.
     Opened from any tab via: $dispatch('open-log-comm', { wellness: true|false })
     Writes a real Communication row (staff-logged) so the Compliance +
     Communications tabs pick it up — the manual counterpart to the AI agents. --}}
<div x-data="{
        open: false, wellness: false, party: '', subject: '',
        editId: null, channel: 'call', direction: 'outbound', occurredOn: @js(now()->toDateString()), body: '',
        recordingUrl: '', recordingName: '',
        missedDates: [], newMissed: '', missedMode: 'single', rangeFrom: '', rangeTo: '',
        {{-- Client the log is written against. Defaults to the page's $client (client
             chart); the caregiver chart opens this same modal but passes clientId in
             the event so the write lands on the right client and both charts stay synced. --}}
        clientsBase: @js(url('/clients')),
        defaultClientId: @js(optional($client ?? null)->id),
        clientId: @js(optional($client ?? null)->id),
        get storeUrl() { return this.clientsBase + '/' + this.clientId + '/log-communication'; },
        get updateBase() { return this.clientsBase + '/' + this.clientId + '/communications'; },
        get formAction() { return this.editId ? (this.updateBase + '/' + this.editId) : this.storeUrl; },
        fmt(dt) { return dt.getFullYear() + '-' + String(dt.getMonth() + 1).padStart(2, '0') + '-' + String(dt.getDate()).padStart(2, '0'); },
        addSingleMissed() {
            if (this.newMissed && !this.missedDates.includes(this.newMissed)) {
                this.missedDates.push(this.newMissed);
                this.missedDates.sort();
            }
            this.newMissed = '';
        },
        addRangeMissed() {
            if (!this.rangeFrom || !this.rangeTo) return;
            const p = s => s.split('-').map(Number);
            const a = p(this.rangeFrom), b = p(this.rangeTo);
            let cur = new Date(a[0], a[1] - 1, a[2]); const end = new Date(b[0], b[1] - 1, b[2]);
            if (isNaN(cur) || isNaN(end) || end < cur) return;
            let guard = 0;
            while (cur <= end && guard < 400) {
                const iso = this.fmt(cur);
                if (!this.missedDates.includes(iso)) this.missedDates.push(iso);
                cur.setDate(cur.getDate() + 1); guard++;
            }
            this.missedDates.sort();
            this.rangeFrom = ''; this.rangeTo = '';
        }
     }"
     @open-log-comm.window="
        const d = $event.detail || {};
        open = true;
        editId = d.id || null;
        clientId = d.clientId || defaultClientId;
        wellness = d.wellness || false;
        channel = d.channel || (wellness ? 'call' : 'call');
        direction = d.direction || 'outbound';
        occurredOn = d.occurred_on || @js(now()->toDateString());
        party = d.party || (wellness ? @js($caregiver ? trim($caregiver->first_name.' '.$caregiver->last_name) : '') : '');
        subject = d.subject || (wellness ? 'Monthly wellness check' : '');
        body = d.body || '';
        recordingUrl = d.recordingUrl || '';
        recordingName = d.recordingName || '';
        missedDates = Array.isArray(d.missedDates) ? [...d.missedDates] : [];
        newMissed = ''; missedMode = 'single'; rangeFrom = ''; rangeTo = '';
     ">
    <template x-teleport="body">
        <div x-show="open" x-cloak class="fixed inset-0 z-[999999] flex items-center justify-center p-4" @keydown.escape.window="open = false">
            <div class="fixed inset-0 bg-black/40 backdrop-blur-sm" @click="open = false"></div>
            <div class="relative w-full max-w-lg bg-white rounded-[20px] shadow-2xl overflow-hidden" @click.stop>
                <form method="POST" :action="formAction" enctype="multipart/form-data">
                    @csrf
                    <input type="hidden" name="_method" :value="editId ? 'PUT' : 'POST'">
                    <input type="hidden" name="is_wellness" :value="wellness ? 1 : 0">
                    <div class="px-7 py-5 border-b border-[#eef2f9] flex justify-between items-center">
                        <h3 class="text-base font-bold text-[#0f172a]" x-text="editId ? (wellness ? 'Edit compliance / wellness call' : 'Edit communication') : (wellness ? 'Log compliance / wellness call' : 'Log a communication')"></h3>
                        <button type="button" @click="open = false" class="text-[#94a3b8] hover:text-[#475569] text-xl leading-none">&times;</button>
                    </div>
                    <div class="p-7 space-y-4 max-h-[70vh] overflow-y-auto">
                        <div x-show="wellness" x-cloak class="rounded-xl border border-[#d1e7e2] bg-[#f2f8f5] px-3.5 py-2.5 text-xs text-[#33564d] leading-relaxed">
                            Upload the call recording here (Visits &amp; Compliance → Log compliance call). It files under <span class="font-semibold">Documents → Compliance Forms</span> and can be played or downloaded from the check summary.
                        </div>
                        <div class="grid grid-cols-2 gap-4">
                            <div x-show="!wellness">
                                <label class="block text-xs font-semibold text-[#94a3b8] uppercase tracking-wide mb-1.5">Channel</label>
                                <select name="channel" x-model="channel" class="w-full px-3.5 py-2.5 rounded-[9px] border border-card-border bg-white text-sm outline-none focus:border-[#E569B6]">
                                    <option value="call">Phone call</option>
                                    <option value="sms">Text (SMS)</option>
                                    <option value="email">Email</option>
                                    <option value="fax">Fax</option>
                                    <option value="note">Note</option>
                                </select>
                            </div>
                            <template x-if="wellness"><input type="hidden" name="channel" value="call"></template>
                            <div>
                                <label class="block text-xs font-semibold text-[#94a3b8] uppercase tracking-wide mb-1.5">Direction</label>
                                <select name="direction" x-model="direction" class="w-full px-3.5 py-2.5 rounded-[9px] border border-card-border bg-white text-sm outline-none focus:border-[#E569B6]">
                                    <option value="outbound">Outbound (we reached out)</option>
                                    <option value="inbound">Inbound (they reached us)</option>
                                </select>
                            </div>
                        </div>
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-semibold text-[#94a3b8] uppercase tracking-wide mb-1.5">Who <span class="normal-case text-[#cbd5e1]" x-show="wellness">(caregiver — edit to override)</span></label>
                                <input type="text" name="party_name" x-model="party" placeholder="e.g. {{ $caregiver ? trim($caregiver->first_name.' '.$caregiver->last_name) : 'Caregiver' }}" class="w-full px-3.5 py-2.5 rounded-[9px] border border-card-border bg-white text-sm outline-none focus:border-[#E569B6]">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-[#94a3b8] uppercase tracking-wide mb-1.5">Date</label>
                                <input type="date" name="occurred_on" x-model="occurredOn" @click="$event.target.showPicker && $event.target.showPicker()" class="w-full px-3.5 py-2.5 rounded-[9px] border border-card-border bg-white text-sm outline-none focus:border-[#E569B6] cursor-pointer">
                            </div>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-[#94a3b8] uppercase tracking-wide mb-1.5">Subject <span class="normal-case text-[#cbd5e1]">(optional)</span></label>
                            <input type="text" name="subject" x-model="subject" :placeholder="wellness ? 'Monthly wellness check' : 'Short subject'" class="w-full px-3.5 py-2.5 rounded-[9px] border border-card-border bg-white text-sm outline-none focus:border-[#E569B6]">
                        </div>

                        {{-- Call recording — filed under Compliance Forms for download / AI summary. --}}
                        <div x-show="wellness" x-cloak>
                            <label class="block text-xs font-semibold text-[#94a3b8] uppercase tracking-wide mb-1.5">Compliance call recording <span class="normal-case text-[#cbd5e1]">(optional — mp3/wav/m4a; saved to Compliance Forms)</span></label>
                            {{-- Existing recording on the check (edit mode) — play it, or attach a new one to replace it. --}}
                            <div x-show="recordingUrl" x-cloak class="mb-2 rounded-[9px] border border-[#d1fadf] bg-[#ecfdf3] px-3 py-2 flex items-center justify-between gap-3">
                                <div class="flex items-center gap-2 min-w-0">
                                    <svg class="w-4 h-4 text-[#067647] shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/></svg>
                                    <span class="text-xs font-semibold text-[#067647] truncate" x-text="recordingName || 'Recording attached'"></span>
                                </div>
                                <a :href="recordingUrl" target="_blank" class="text-xs font-semibold text-[#E569B6] hover:text-[#C94A9A] shrink-0">Play / download</a>
                            </div>
                            <input type="file" name="recording" accept="audio/*,.mp3,.wav,.m4a,.ogg"
                                class="block w-full text-xs text-[#475569] file:mr-3 file:py-1.5 file:px-3 file:rounded-md file:border-0 file:text-xs file:font-semibold file:bg-[#eff4ff] file:text-[#E569B6] hover:file:bg-[#dbe6ff] cursor-pointer">
                            <p x-show="recordingUrl" x-cloak class="text-[11px] text-[#94a3b8] mt-1">Choosing a file replaces the recording above.</p>
                        </div>

                        {{-- Missed / hospital days captured on the check — deducted from paid
                             hours and marked on the calendar. Add a specific date OR a whole
                             range, as many as needed; the total is deducted. --}}
                        <div x-show="wellness" x-cloak>
                            <label class="block text-xs font-semibold text-[#94a3b8] uppercase tracking-wide mb-1.5">Missed / hospital days <span class="normal-case text-[#cbd5e1]">(deducted from pay &amp; flagged on the calendar)</span></label>
                            <div class="inline-flex rounded-lg border border-[#e2e8f0] p-0.5 mb-2">
                                <button type="button" @click="missedMode='single'" :class="missedMode==='single' ? 'bg-[#F8F9FB] text-[#E569B6]' : 'text-[#64748b]'" class="text-xs font-semibold rounded-md px-3 py-1">Specific date</button>
                                <button type="button" @click="missedMode='range'" :class="missedMode==='range' ? 'bg-[#F8F9FB] text-[#E569B6]' : 'text-[#64748b]'" class="text-xs font-semibold rounded-md px-3 py-1">Date range</button>
                            </div>
                            <div x-show="missedMode==='single'" class="flex gap-2">
                                <input type="date" x-model="newMissed" @click="$event.target.showPicker && $event.target.showPicker()" class="flex-1 px-3.5 py-2.5 rounded-[9px] border border-card-border bg-white text-sm outline-none focus:border-[#E569B6] cursor-pointer">
                                <button type="button" @click="addSingleMissed()" class="px-4 py-2 rounded-[9px] border border-[#d8e2f0] text-[#475569] text-sm font-semibold hover:bg-[#f8fafc]">Add</button>
                            </div>
                            <div x-show="missedMode==='range'" x-cloak class="flex gap-2 items-end">
                                <div class="flex-1">
                                    <span class="block text-[10px] font-bold text-[#94a3b8] uppercase tracking-wide mb-1">From</span>
                                    <input type="date" x-model="rangeFrom" @click="$event.target.showPicker && $event.target.showPicker()" class="w-full px-3 py-2.5 rounded-[9px] border border-card-border bg-white text-sm outline-none focus:border-[#E569B6] cursor-pointer">
                                </div>
                                <div class="flex-1">
                                    <span class="block text-[10px] font-bold text-[#94a3b8] uppercase tracking-wide mb-1">To</span>
                                    <input type="date" x-model="rangeTo" @click="$event.target.showPicker && $event.target.showPicker()" class="w-full px-3 py-2.5 rounded-[9px] border border-card-border bg-white text-sm outline-none focus:border-[#E569B6] cursor-pointer">
                                </div>
                                <button type="button" @click="addRangeMissed()" class="px-4 py-2 rounded-[9px] border border-[#d8e2f0] text-[#475569] text-sm font-semibold hover:bg-[#f8fafc]">Add</button>
                            </div>
                            <div class="flex flex-wrap gap-1.5 mt-2" x-show="missedDates.length">
                                <template x-for="(d, i) in missedDates" :key="d">
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-[#fef3f2] border border-[#fecdca] text-[#b42318] text-xs font-semibold px-2.5 py-1">
                                        <span x-text="d"></span>
                                        <button type="button" @click="missedDates.splice(i, 1)" class="text-[#b42318] hover:text-[#7a271a]">&times;</button>
                                        <input type="hidden" name="missed_dates[]" :value="d">
                                    </span>
                                </template>
                            </div>
                            <p x-show="missedDates.length" x-cloak class="text-[11px] font-bold text-[#b42318] mt-2">Total missed: <span x-text="missedDates.length"></span> <span x-text="missedDates.length === 1 ? 'day' : 'days'"></span> — deducted from this period.</p>
                            <p x-show="!missedDates.length" class="text-[11px] text-[#94a3b8] mt-1">None — the full authorized hours will be paid for this period.</p>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-[#94a3b8] uppercase tracking-wide mb-1.5">Summary / outcome <span class="text-[#dc2626]">*</span> <span class="normal-case text-[#cbd5e1]" x-show="wellness">— AI-generated from the recording once connected</span></label>
                            <textarea name="body" rows="4" required x-model="body" :placeholder="wellness ? 'Auto-generated from the check: what was confirmed, anything missed/not done, and any concerns raised. Edit as needed.' : 'What was said / the outcome.'" class="w-full px-3.5 py-2.5 rounded-[9px] border border-card-border bg-white text-sm outline-none focus:border-[#E569B6]"></textarea>
                        </div>
                    </div>
                    <div class="px-7 py-4 border-t border-[#eef2f9] flex justify-end gap-2.5">
                        <x-ui.btn variant="outline" type="button" x-on:click="open = false">Cancel</x-ui.btn>
                        <button type="submit" class="inline-flex items-center justify-center font-semibold rounded-[9px] text-sm px-4 py-2 bg-[#E569B6] text-white hover:bg-[#C94A9A] transition" x-text="editId ? 'Save changes' : (wellness ? 'Log wellness check' : 'Log communication')"></button>
                    </div>
                </form>
            </div>
        </div>
    </template>
</div>
