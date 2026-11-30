{{-- Activity & Comms — Serenity Cares v3: ONE timeline (communications + notes + record
     changes) with ONE filter row. Replaces the separate "Communication Log" and
     "Notes & Activity" feeds (notes.blade.php is now empty). Every action is kept:
     Log a communication, Open Communications log, Open in log, note composer
     (category + pin) and Pin / Unpin. --}}
@php
    $cgName = $caregiver ? $caregiver->first_name.' '.$caregiver->last_name : 'Caregiver';
    $coordName = $coordinator?->name ?? 'Case Coordinator';
    $first = $client->first_name;
    $vxAsw = $client->aswContact();

    $vxIcons = [
        'fax' => '<path d="M6 9V2h12v7"/><rect x="6" y="13" width="12" height="8"/><path d="M6 13H4a2 2 0 0 0-2 2v3a2 2 0 0 0 2 2h2"/><path d="M18 13h2a2 2 0 0 1 2 2v3a2 2 0 0 1-2 2h-2"/>',
        'call' => '<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.13.96.36 1.9.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.91.34 1.85.57 2.81.7A2 2 0 0 1 22 16.92z"/>',
        'wellness' => '<path d="M12 20s-7-4.4-7-10a4 4 0 017-2.6A4 4 0 0119 10c0 5.6-7 10-7 10z"/>',
        'sms' => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
        'email' => '<rect x="3" y="5" width="18" height="14" rx="2"/><polyline points="3 7 12 13 21 7"/>',
        'note' => '<path d="M5 3h10l4 4v14H5z"/><path d="M9 12h6M9 16h4"/>',
        'change' => '<path d="M4 20h4L19 9l-4-4L4 16z"/>',
        'other' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/>',
    ];
    $vxTagTone = ['General' => 'gray', 'Reminder' => 'amber', 'Concern' => 'red', 'Approval' => 'green'];

    // Build one list, newest first.
    $vxItems = collect();
    foreach (($clientCommunications ?? collect()) as $p) {
        $f = match (true) {
            $p->isWellnessCall() => 'wellness',
            $p->channelIcon() === 'fax' => 'fax',
            $p->channelIcon() === 'email' => 'email',
            $p->channelIcon() === 'sms' => 'sms',
            $p->channelIcon() === 'call' => 'call',
            default => 'other',
        };
        $comm = $p->communication();
        $vxItems->push([
            'kind' => 'comm', 'f' => $f, 'p' => $p,
            'ts' => $comm?->created_at ? \Carbon\Carbon::parse($comm->created_at)->timestamp : 0,
            'hay' => strtolower($p->partyName().' '.$p->partyContext().' '.$p->summary()),
            'pinned' => false,
        ]);
    }
    foreach (($notesFeed ?? collect()) as $e) {
        $isNote = ($e['type'] ?? '') === 'note';
        $vxItems->push([
            'kind' => $isNote ? 'note' : 'change', 'f' => $isNote ? 'note' : 'change', 'e' => $e,
            'ts' => ! empty($e['when']) ? \Carbon\Carbon::parse($e['when'])->timestamp : 0,
            'hay' => strtolower(($e['author'] ?? '').' '.($e['body'] ?? '')),
            'pinned' => (bool) ($e['pinned'] ?? false),
        ]);
    }
    $vxItems = $vxItems->sortByDesc('ts')->values();

    $vxContacts = [['n' => $client->first_name.' '.$client->last_name, 'r' => 'Client']];
    if ($caregiver) { $vxContacts[] = ['n' => $cgName, 'r' => 'Caregiver']; }
    if ($coordinator) { $vxContacts[] = ['n' => $coordName, 'r' => 'Case Coordinator']; }
    if ($vxAsw && $vxAsw->name && $vxAsw->name !== $coordName) { $vxContacts[] = ['n' => $vxAsw->name, 'r' => 'Adult Services Worker']; }
    $vxInit = function ($n) { $p = preg_split('/\s+/', trim((string) $n)) ?: ['?']; return strtoupper(mb_substr($p[0] ?? '?', 0, 1).mb_substr($p[1] ?? '', 0, 1)); };
@endphp

<div x-show="activeTab === 'communications'" x-cloak class="space-y-4 vx-act"
     x-data="{ filter: 'all', who: '',
        match(f, pinned, hay) {
            if (this.who && ! hay.includes(this.who)) return false;
            if (this.filter === 'all') return true;
            if (this.filter === 'pinned') return pinned;
            return this.filter === f;
        },
        get visibleCount() { return [...this.$refs.tl.querySelectorAll('[data-vxi]')].filter(el => this.match(el.dataset.f, el.dataset.pin === '1', el.dataset.hay)).length; }
     }">

    {{-- Contacts (click = show only activity with that person) + actions --}}
    <div class="vx-act-top">
        <div class="vx-contacts">
            @foreach($vxContacts as $c)
                <button type="button" class="vx-contact" :class="who === @js(strtolower($c['n'])) && 'is-on'"
                        @click="who = (who === @js(strtolower($c['n'])) ? '' : @js(strtolower($c['n'])))" title="Show only activity with {{ $c['n'] }}">
                    <span class="vx-cav">{{ $vxInit($c['n']) }}</span>
                    <span><b>{{ $c['n'] }}</b><small>{{ $c['r'] }}</small></span>
                </button>
            @endforeach
        </div>
        <div class="vx-act-btns">
            @can('send', \App\Models\Communication::class)
                <a href="{{ route('reports.communications', ['person' => 'client:'.$client->id, 'p' => 'all']) }}" class="vx-btn">Open log</a>
            @endcan
            <button type="button" @click="$dispatch('open-log-comm', { wellness: false })" class="vx-btn vx-pri">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>
                Log a communication
            </button>
        </div>
    </div>

    {{-- Note composer — saves to the client's notes (same route + fields as before) --}}
    <form method="POST" action="{{ route('clients.notes.store', $client->id) }}" class="vx-composer" x-data="{ pin: false, cat: 'General' }">
        @csrf
        <textarea name="body" rows="2" required placeholder="Add a note about {{ $first }}…"></textarea>
        <input type="hidden" name="category" :value="cat">
        <input type="checkbox" name="is_pinned" value="1" class="hidden" :checked="pin">
        <div class="vx-composer-row">
            <div class="vx-seg" role="group" aria-label="Note category">
                @foreach(['General','Reminder','Concern','Approval'] as $cat)
                    <button type="button" @click="cat = '{{ $cat }}'" :class="cat === '{{ $cat }}' && 'is-on'">{{ $cat }}</button>
                @endforeach
            </div>
            <button type="button" @click="pin = !pin" class="vx-btn vx-pinbtn" :class="pin && 'is-on'">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 3h6l-1 6 4 4H6l4-4zM12 13v8"/></svg>
                <span x-text="pin ? 'Pinned' : 'Pin'"></span>
            </button>
            <span class="vx-spacer"></span>
            <button type="submit" class="vx-btn vx-pri">Save note</button>
        </div>
    </form>

    {{-- ONE filter row --}}
    <div class="vx-fchips">
        @foreach([['all','All'],['note','Notes'],['call','Calls'],['sms','SMS'],['email','Email'],['fax','Fax'],['wellness','Wellness'],['change','Record changes'],['pinned','Pinned']] as [$f,$label])
            <button type="button" @click="filter = '{{ $f }}'" :class="filter === '{{ $f }}' && 'is-on'">{{ $label }}</button>
        @endforeach
        <span class="vx-fclear" x-show="who" x-cloak>Showing activity with <b x-text="who"></b> · <button type="button" @click="who = ''">clear</button></span>
    </div>

    {{-- ONE timeline, newest first --}}
    <div class="vx-card vx-tlcard">
        <div class="vx-tl" x-ref="tl">
            @foreach($vxItems as $it)
                <div class="vx-it {{ $it['pinned'] ? 'is-pin' : '' }}" data-vxi data-f="{{ $it['f'] }}" data-pin="{{ $it['pinned'] ? '1' : '0' }}" data-hay="{{ $it['hay'] }}"
                     x-show="match($el.dataset.f, $el.dataset.pin === '1', $el.dataset.hay)">
                    <span class="vx-ic vx-ic-{{ $it['kind'] === 'comm' ? ($it['f'] === 'wellness' ? 'well' : 'comm') : $it['kind'] }}">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">{!! $vxIcons[$it['kind'] === 'comm' ? $it['f'] : $it['kind']] ?? $vxIcons['other'] !!}</svg>
                    </span>
                    <div class="vx-bub">
                        @if($it['kind'] === 'comm')
                            @php
                                $p = $it['p'];
                                $badgeTone = match ($p->handledTone()) { 'green' => 'green', 'amber', 'orange' => 'amber', default => 'gray' };
                                $chan = ['wellness' => 'Wellness call', 'call' => 'Call', 'sms' => 'SMS', 'email' => 'Email', 'fax' => 'Fax'][$it['f']] ?? 'Message';
                            @endphp
                            <div class="vx-bh">
                                <b>{{ $p->partyName() }}</b>
                                @if($p->partyContext())<span class="vx-mut">({{ $p->partyContext() }})</span>@endif
                                <span class="vx-pill vx-t-prog">{{ $p->profileDirectionLabel() ?: $chan }}</span>
                                <span class="vx-pill vx-t-{{ $badgeTone }}">{{ $p->handledLabel() }}</span>
                                @if($p->hasArabicTag())<span class="vx-pill vx-t-gray">AR</span>@endif
                                <time>{{ $p->whenLabel() }}</time>
                            </div>
                            <p>{{ $p->summary() }}</p>
                            <div class="vx-ba">
                                <span class="vx-mut">{{ $p->profileMetaLabel() }}</span>
                                <a href="{{ route('communications.show', $p->communication()) }}">Open in log</a>
                            </div>
                        @elseif($it['kind'] === 'note')
                            @php $e = $it['e']; @endphp
                            <div class="vx-bh">
                                <b>{{ $e['author'] }}</b>
                                <span class="vx-pill vx-t-{{ $vxTagTone[$e['tag']] ?? 'gray' }}">Note · {{ $e['tag'] }}</span>
                                @if($e['pinned'])<span class="vx-pill vx-t-amber">Pinned</span>@endif
                                <time>{{ $e['when'] ? \Carbon\Carbon::parse($e['when'])->format('M j, Y · g:i A') : '' }}</time>
                            </div>
                            <p>{{ $e['body'] }}</p>
                            <div class="vx-ba">
                                <form method="POST" action="{{ route('clients.notes.pin', ['id' => $client->id, 'note' => $e['noteId']]) }}">
                                    @csrf
                                    <button type="submit">{{ $e['pinned'] ? 'Unpin' : 'Pin' }}</button>
                                </form>
                            </div>
                        @else
                            @php $e = $it['e']; @endphp
                            <div class="vx-bh">
                                <b>{{ $e['author'] }}</b>
                                <span class="vx-pill vx-t-gray">{{ $e['tag'] }}</span>
                                @if(! empty($e['role']))<span class="vx-mut">{{ $e['role'] }}</span>@endif
                                <time>{{ $e['when'] ? \Carbon\Carbon::parse($e['when'])->format('M j, Y · g:i A') : '' }}</time>
                            </div>
                            <p class="vx-mut2">{{ $e['body'] }}</p>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
        <div class="vx-empty2" x-show="visibleCount === 0" x-cloak>
            @if($vxItems->isEmpty())
                Nothing yet. Add the first note above, or log a communication — everything for {{ $first }} lands here.
            @else
                Nothing here for this filter.
            @endif
        </div>
    </div>
</div>
