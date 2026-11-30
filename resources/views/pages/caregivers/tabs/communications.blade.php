@php
    $c = $caregiver;
    $comms = $c->communications->sortByDesc('occurred_at');
    $org = app(\App\Services\AgencyIdentityService::class)->primaryOrganization();
    $icon = fn($ch) => match($ch) {
        'Call' => 'C', 'SMS' => 'S', 'Email' => 'E', 'Wellness' => 'W', 'Note' => 'N', default => 'M',
    };
    $tagTone = fn($t) => str_contains((string)$t, 'AI') ? 'bg-green-50 text-green-600' : 'bg-[#FCE8F5] text-[#E569B6]';

    $sc = $servedClient;
    $scName = $sc ? trim(($sc->first_name ?? '').' '.($sc->last_name ?? '')) : null;
    $cgDigits = preg_replace('/[^0-9+]/', '', (string) $c->phone);
    $scDigits = $sc ? preg_replace('/[^0-9+]/', '', (string) $sc->phone) : '';
    $orgDigits = $org ? preg_replace('/[^0-9+]/', '', (string) $org->main_phone) : '';
@endphp

<div x-data="{ logOpen: false }" @open-log-communication.window="logOpen = true" class="grid grid-cols-1 lg:grid-cols-3 gap-5">
    {{-- Log --}}
    <div class="lg:col-span-2 bg-white rounded-[20px] border border-[#e2e8f0] p-6">
        <div class="flex items-center justify-between mb-4">
            <h3 class="text-[15px] font-bold text-[#1e293b]">Communication Log</h3>
            <button type="button" @click="logOpen = true"
                class="px-4 py-2 bg-[#E569B6] text-white rounded-lg text-[12px] font-bold shadow-lg shadow-blue-100">Log communication</button>
        </div>
        <div class="space-y-3">
            @forelse($comms as $m)
            <div class="flex items-start gap-3 p-4 rounded-xl border border-[#f1f5f9] hover:bg-[#FCE8F5]/30">
                <div class="w-10 h-10 rounded-lg bg-[#FCE8F5] text-[#E569B6] flex items-center justify-center text-[13px] font-bold shrink-0">{{ $icon($m->channel) }}</div>
                <div class="flex-1 min-w-0">
                    <div class="flex items-center gap-2 flex-wrap">
                        <p class="text-[13px] font-bold text-[#1e293b]">{{ $m->title }}</p>
                        @if($m->direction)<span class="text-[10px] font-semibold text-[#94a3b8]">{{ $m->direction }}</span>@endif
                        @if($m->tag)<span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $tagTone($m->tag) }}">{{ $m->tag }}</span>@endif
                    </div>
                    @if($m->body)<p class="text-[12px] text-[#475569] mt-1 leading-relaxed">{{ $m->body }}</p>@endif
                    @if($m->meta)<p class="text-[10px] text-[#94a3b8] mt-1.5">{{ $m->meta }}</p>@endif
                </div>
                <span class="text-[11px] text-[#94a3b8] shrink-0">{{ $m->occurred_at?->format('M j') }}</span>
            </div>
            @empty
            <p class="text-center text-[#94a3b8] italic py-8">No communications logged yet.</p>
            @endforelse
        </div>
    </div>

    {{-- Right column --}}
    <div class="space-y-5">
        <div class="bg-white rounded-[20px] border border-[#e2e8f0] p-6">
            <h3 class="text-[14px] font-bold text-[#1e293b] mb-4">Quick Contacts</h3>
            <div class="space-y-2">
                {{-- Caregiver --}}
                <div class="flex items-center justify-between gap-2 p-2.5 rounded-xl hover:bg-[#FCE8F5]/40">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <span class="w-9 h-9 rounded-full bg-[#FCE8F5] text-[#C94A9A] flex items-center justify-center text-[11px] font-bold shrink-0">{{ strtoupper(Str::substr($c->name,0,2)) }}</span>
                        <div class="min-w-0"><p class="text-[12.5px] font-bold text-[#1e293b] truncate">{{ $c->name }}</p><p class="text-[10px] text-[#94a3b8]">Caregiver · {{ $c->preferred_language ?? 'English' }}</p></div>
                    </div>
                    <div class="flex items-center gap-1.5 shrink-0">
                        @if($cgDigits)<a href="tel:{{ $cgDigits }}" title="Call {{ $c->phone }}" class="w-8 h-8 rounded-lg bg-white border border-[#e2e8f0] text-[#475569] flex items-center justify-center text-[11px] font-bold hover:border-[#F5C6E4]">C</a>@endif
                        @if($c->email)<a href="mailto:{{ $c->email }}" title="Email {{ $c->email }}" class="w-8 h-8 rounded-lg bg-white border border-[#e2e8f0] text-[#475569] flex items-center justify-center text-[11px] font-bold hover:border-[#F5C6E4]">E</a>@endif
                    </div>
                </div>

                {{-- Clients served — every client this caregiver is assigned to --}}
                @foreach($c->assignments->map(fn ($a) => $a->client)->filter()->unique('id')->values() as $svc)
                    @php $svcName = trim($svc->first_name.' '.$svc->last_name); $svcDigits = preg_replace('/\D/', '', (string) $svc->phone); @endphp
                    <div class="flex items-center justify-between gap-2 p-2.5 rounded-xl hover:bg-[#FCE8F5]/40">
                        <div class="flex items-center gap-2.5 min-w-0">
                            <span class="w-9 h-9 rounded-full bg-violet-100 text-violet-700 flex items-center justify-center text-[11px] font-bold shrink-0">{{ strtoupper(Str::substr($svcName,0,2)) }}</span>
                            <div class="min-w-0"><p class="text-[12.5px] font-bold text-[#1e293b] truncate">{{ $svcName }}</p><p class="text-[10px] text-[#94a3b8]">Client served</p></div>
                        </div>
                        <div class="flex items-center gap-1.5 shrink-0">
                            @if($svcDigits)<a href="tel:{{ $svcDigits }}" title="Call {{ $svc->phone }}" class="w-8 h-8 rounded-lg bg-white border border-[#e2e8f0] text-[#475569] flex items-center justify-center text-[11px] font-bold hover:border-[#F5C6E4]">C</a>@endif
                            <a href="{{ route('clients.show', $svc->id) }}" title="Open client profile" class="w-8 h-8 rounded-lg bg-white border border-[#e2e8f0] text-[#475569] flex items-center justify-center text-[11px] font-bold hover:border-[#F5C6E4]">&rarr;</a>
                        </div>
                    </div>
                @endforeach

                {{-- Agency office --}}
                <div class="flex items-center justify-between gap-2 p-2.5 rounded-xl hover:bg-[#FCE8F5]/40">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <span class="w-9 h-9 rounded-full bg-slate-100 text-slate-600 flex items-center justify-center text-[11px] font-bold shrink-0">SS</span>
                        <div class="min-w-0"><p class="text-[12.5px] font-bold text-[#1e293b] truncate">{{ $org->name ?? 'Agency office' }}</p><p class="text-[10px] text-[#94a3b8]">Agency line</p></div>
                    </div>
                    <div class="flex items-center gap-1.5 shrink-0">
                        @if($orgDigits)<a href="tel:{{ $orgDigits }}" title="Call {{ $org->main_phone }}" class="w-8 h-8 rounded-lg bg-white border border-[#e2e8f0] text-[#475569] flex items-center justify-center text-[11px] font-bold hover:border-[#F5C6E4]">C</a>
                        @else<span class="text-[10px] text-[#94a3b8]">No number on file</span>@endif
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Log communication modal --}}
    <div x-show="logOpen" x-cloak @keydown.escape.window="logOpen = false"
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4" style="display:none;">
        <div @click.outside="logOpen = false" class="bg-white rounded-[20px] w-full max-w-md p-6 shadow-2xl">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-[15px] font-bold text-[#1e293b]">Log communication</h3>
                <button type="button" @click="logOpen = false" class="text-[#94a3b8] hover:text-[#475569] text-[18px] leading-none">&times;</button>
            </div>
            <form method="POST" action="{{ route('caregivers.communications.log', $c->id) }}" class="space-y-3.5">
                @csrf
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-bold text-[#475569] mb-1.5">Channel</label>
                        <select name="channel" required class="w-full px-3 py-2 bg-white border border-[#e2e8f0] rounded-lg text-[12px] text-[#1e293b]">
                            @foreach(['Call','SMS','Email','Note'] as $ch)<option>{{ $ch }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-[#475569] mb-1.5">Direction</label>
                        <select name="direction" class="w-full px-3 py-2 bg-white border border-[#e2e8f0] rounded-lg text-[12px] text-[#1e293b]">
                            <option>Outbound</option><option>Inbound</option>
                        </select>
                    </div>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-[#475569] mb-1.5">Subject</label>
                    <input type="text" name="title" required maxlength="160" placeholder="e.g. Reminded about timesheet due Friday"
                        class="w-full px-3 py-2 bg-white border border-[#e2e8f0] rounded-lg text-[12px] text-[#1e293b]">
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-[#475569] mb-1.5">Notes <span class="font-normal text-[#94a3b8]">(optional)</span></label>
                    <textarea name="body" rows="3" maxlength="5000" placeholder="What was discussed…"
                        class="w-full px-3 py-2 bg-white border border-[#e2e8f0] rounded-lg text-[12px] text-[#1e293b] resize-none"></textarea>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-[#475569] mb-1.5">Date</label>
                    <input type="date" name="occurred_on" value="{{ now()->format('Y-m-d') }}"
                        class="w-full px-3 py-2 bg-white border border-[#e2e8f0] rounded-lg text-[12px] text-[#1e293b]">
                </div>
                <div class="flex items-center justify-end gap-2 pt-1">
                    <button type="button" @click="logOpen = false" class="px-4 py-2 bg-white border border-[#e2e8f0] rounded-lg text-[12px] font-bold text-[#475569]">Cancel</button>
                    <button type="submit" class="px-5 py-2 bg-[#E569B6] text-white rounded-lg text-[12px] font-bold shadow-lg shadow-blue-100">Save entry</button>
                </div>
            </form>
        </div>
    </div>
</div>
