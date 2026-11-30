{{-- Activity & Comms — Serenity Cares v3: ONE timeline (communications + notes + record changes)
with ONE filter row, same as the client chart. Keeps every action: note composer
(caregivers.notes.store), Log communication (caregivers.communications.log),
quick-contact call / email links, and the full read-only audit trail with exports. --}}
@php
$c = $caregiver;
$org = app(\App\Services\AgencyIdentityService::class)->primaryOrganization();
$vxIcons = [
    'call' => '<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.13.96.36 1.9.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.91.34 1.85.57 2.81.7A2 2 0 0 1 22 16.92z"/>',
    'wellness' => '<path d="M12 20s-7-4.4-7-10a4 4 0 017-2.6A4 4 0 0119 10c0 5.6-7 10-7 10z"/>',
    'sms' => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
    'email' => '<rect x="3" y="5" width="18" height="14" rx="2"/><polyline points="3 7 12 13 21 7"/>',
    'note' => '<path d="M5 3h10l4 4v14H5z"/><path d="M9 12h6M9 16h4"/>',
    'change' => '<path d="M4 20h4L19 9l-4-4L4 16z"/>',
    'other' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/>',
];
$vxTagTone = ['General' => 'gray', 'Reminder' => 'amber', 'Concern' => 'red', 'Approval' => 'green', 'Pay' => 'green', 'Checks' => 'green', 'Activity' => 'prog'];
$vxItems = collect();
foreach ($c->caregiverNotes as $n) {
    $vxItems->push(['kind' => 'note', 'f' => 'note', 'n' => $n, 'ts' => $n->noted_at ? $n->noted_at->timestamp : 0,
        'hay' => strtolower(($n->author_name ?? '').' '.($n->body ?? '')), 'pinned' => (bool) ($n->pinned ?? false)]);
}
foreach ($c->communications as $m) {
    $f = match (strtolower((string) $m->channel)) { 'call' => 'call', 'sms' => 'sms', 'email' => 'email', 'wellness' => 'wellness', 'note' => 'note', default => 'other' };
    $vxItems->push(['kind' => 'comm', 'f' => $f, 'm' => $m, 'ts' => $m->occurred_at ? $m->occurred_at->timestamp : 0,
        'hay' => strtolower(($m->title ?? '').' '.($m->body ?? '').' '.($m->meta ?? '').' '.($m->tag ?? '')), 'pinned' => false]);
}
foreach ($c->auditLogs as $a) {
    $vxItems->push(['kind' => 'change', 'f' => 'change', 'a' => $a, 'ts' => $a->occurred_at ? $a->occurred_at->timestamp : 0,
        'hay' => strtolower(($a->actor_name ?? '').' '.($a->action ?? '').' '.($a->entity ?? '').' '.($a->detail ?? '')), 'pinned' => false]);
}
$vxItems = $vxItems->sortByDesc('ts')->values();
$vxInit = function ($n) { $p = preg_split('/\s+/', trim((string) $n)) ?: ['?']; return strtoupper(mb_substr($p[0] ?? '?', 0, 1).mb_substr($p[1] ?? '', 0, 1)); };
$vxDigits = fn ($p) => preg_replace('/[^0-9+]/', '', (string) $p);
$vxContacts = [['n' => $c->name, 'r' => 'Caregiver'.($c->preferred_language ? ' · '.$c->preferred_language : ''), 'tel' => $vxDigits($c->phone), 'mail' => $c->email, 'url' => null]];
foreach ($c->assignments->map(fn ($a) => $a->client)->filter()->unique('id')->values() as $svc) {
    $vxContacts[] = ['n' => trim($svc->first_name.' '.$svc->last_name), 'r' => 'Client', 'tel' => $vxDigits($svc->phone), 'mail' => null, 'url' => route('clients.show', $svc->id)];
}
$vxContacts[] = ['n' => $org->name ?? 'Agency office', 'r' => 'Agency line', 'tel' => $org ? $vxDigits($org->main_phone) : '', 'mail' => null, 'url' => null];
@endphp

<div class="space-y-4 vx-act" x-data="{ filter: 'all', who: '', logOpen: false,
    match(f, pinned, hay) {
        if (this.who && ! hay.includes(this.who)) return false;
        if (this.filter === 'all') return true;
        if (this.filter === 'pinned') return pinned;
        return this.filter === f;
    },
    get visibleCount() { return [...this.$refs.tl.querySelectorAll('[data-vxi]')].filter(el => this.match(el.dataset.f, el.dataset.pin === '1', el.dataset.hay)).length; }
}" @open-log-communication.window="logOpen = true">

{{-- Contacts (click = only activity with that person; call / email / open) + actions --}}
<div class="vx-act-top">
<div class="vx-contacts">
@foreach($vxContacts as $ct)
<div role="button" tabindex="0" class="vx-contact vcg-contact" :class="who === @js(strtolower($ct['n'])) && 'is-on'"
@click="who = (who === @js(strtolower($ct['n'])) ? '' : @js(strtolower($ct['n'])))" title="Show only activity with {{ $ct['n'] }}">
<span class="vx-cav">{{ $vxInit($ct['n']) }}</span>
<span><b>{{ $ct['n'] }}</b><small>{{ $ct['r'] }}</small></span>
<span class="vcg-ctl">
@if($ct['tel'])<a href="tel:{{ $ct['tel'] }}" @click.stop title="Call"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">{!! $vxIcons['call'] !!}</svg></a>@endif
@if($ct['mail'])<a href="mailto:{{ $ct['mail'] }}" @click.stop title="Email"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">{!! $vxIcons['email'] !!}</svg></a>@endif
@if($ct['url'])<a href="{{ $ct['url'] }}" @click.stop title="Open client profile"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 6l6 6-6 6"/></svg></a>@endif
</span>
</div>
@endforeach
</div>
<div class="vx-act-btns">
<button type="button" @click="logOpen = true" class="vx-btn vx-pri">+ Log a communication</button>
</div>
</div>

{{-- Note composer — caregivers.notes.store (body + tag) --}}
<form method="POST" action="{{ route('caregivers.notes.store', $c->id) }}" class="vx-composer vcg-note" x-data="{ cat: 'General' }">
@csrf
<textarea name="body" rows="2" required placeholder="Add a note about {{ $c->first_name }}…"></textarea>
<input type="hidden" name="tag" :value="cat">
<div class="vx-composer-row">
<div class="vx-seg" role="group" aria-label="Note category">
@foreach(['General','Reminder','Concern','Activity'] as $cat)
<button type="button" @click="cat = '{{ $cat }}'" :class="cat === '{{ $cat }}' && 'is-on'">{{ $cat }}</button>
@endforeach
</div>
<span class="vx-spacer"></span>
<button type="submit" class="vx-btn vx-pri">Save note</button>
</div>
</form>

{{-- ONE filter row --}}
<div class="vx-fchips">
@foreach([['all','All'],['note','Notes'],['call','Calls'],['sms','SMS'],['email','Email'],['wellness','Wellness'],['change','Record changes'],['pinned','Pinned']] as [$f,$label])
<button type="button" @click="filter = '{{ $f }}'" :class="filter === '{{ $f }}' && 'is-on'">{{ $label }}</button>
@endforeach
<span class="vx-fclear" x-show="who" x-cloak>Showing activity with <b x-text="who"></b> · <button type="button" @click="who = ''">clear</button></span>
</div>

{{-- ONE timeline, newest first --}}
<div class="vx-card vx-tlcard rounded-2xl">
<div class="vx-tl" x-ref="tl">
@foreach($vxItems as $it)
<div class="vx-it {{ $it['pinned'] ? 'is-pin' : '' }}" data-vxi data-f="{{ $it['f'] }}" data-pin="{{ $it['pinned'] ? '1' : '0' }}" data-hay="{{ $it['hay'] }}"
x-show="match($el.dataset.f, $el.dataset.pin === '1', $el.dataset.hay)">
<span class="vx-ic vx-ic-{{ $it['kind'] === 'comm' ? ($it['f'] === 'wellness' ? 'well' : 'comm') : $it['kind'] }}">
<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">{!! $vxIcons[$it['f']] ?? $vxIcons['other'] !!}</svg>
</span>
<div class="vx-bub">
@if($it['kind'] === 'comm')
@php $m = $it['m']; @endphp
<div class="vx-bh">
<b>{{ $m->title }}</b>
<span class="vx-pill vx-t-prog">{{ trim(($m->channel ?? 'Message').' '.($m->direction ? '· '.$m->direction : '')) }}</span>
@if($m->tag)<span class="vx-pill vx-t-{{ str_contains((string) $m->tag, 'AI') ? 'green' : 'gray' }}">{{ $m->tag }}</span>@endif
<time>{{ $m->occurred_at?->format('M j, Y · g:i A') }}</time>
</div>
@if($m->body)<p>{{ $m->body }}</p>@endif
@if($m->meta)<div class="vx-ba"><span class="vx-mut">{{ $m->meta }}</span></div>@endif
@elseif($it['kind'] === 'note')
@php $n = $it['n']; @endphp
<div class="vx-bh">
<b>{{ $n->author_name }}</b>
@if($n->author_role)<span class="vx-mut">{{ $n->author_role }}</span>@endif
<span class="vx-pill vx-t-{{ $vxTagTone[$n->tag] ?? 'gray' }}">Note · {{ $n->tag }}</span>
@if($it['pinned'])<span class="vx-pill vx-t-amber">Pinned</span>@endif
<time>{{ $n->noted_at?->format('M j, Y · g:i A') }}</time>
</div>
<p>{{ $n->body }}</p>
@else
@php $a = $it['a']; @endphp
<div class="vx-bh">
<b>{{ $a->actor_name }}</b>
<span class="vx-pill vx-t-gray">{{ $a->action }}</span>
@if($a->actor_role)<span class="vx-mut">{{ $a->actor_role }}</span>@endif
<time>{{ $a->occurred_at?->format('M j, Y · g:i A') }}</time>
</div>
<p class="vx-mut2">{{ $a->entity }}@if($a->value_after) · @if($a->value_before){{ $a->value_before }} → @endif{{ $a->value_after }}@endif{{ $a->detail ? ' · '.$a->detail : '' }}</p>
@endif
</div>
</div>
@endforeach
</div>
<div class="vx-empty2" x-show="visibleCount === 0" x-cloak>
@if($vxItems->isEmpty())
Nothing yet. Add the first note above, or log a communication — everything for {{ $c->first_name }} lands here.
@else
Nothing here for this filter.
@endif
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