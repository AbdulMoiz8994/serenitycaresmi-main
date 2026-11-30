{{-- EVV (clock in / out) — program-aware reminders. Serenity Cares Sep 2026 --}}
@php
    $voEvv = app(\App\Services\Evv\EvvReminderService::class);
    $voPairs = $voEvv->assignments($caregiver->id)->map(fn ($a) => $voEvv->pairStatus($a))->values();
    $voRem = \App\Models\EvvReminder::where('employee_id', $caregiver->id)->with('client')->orderByDesc('id')->limit(12)->get();
    $voStep = fn ($r) => collect([
        $r->app_sent_at ? 'App '.$r->app_sent_at->format('M j').($r->app_status && $r->app_status !== 'sent' ? ' ('.$r->app_status.')' : '') : null,
        $r->text_sent_at ? 'Text '.$r->text_sent_at->format('M j').($r->text_status && $r->text_status !== 'sent' ? ' ('.$r->text_status.')' : '') : null,
        $r->call_placed_at ? 'AI call '.$r->call_placed_at->format('M j').($r->call_status && $r->call_status !== 'placed' ? ' ('.$r->call_status.')' : '') : null,
    ])->filter()->implode(' → ');
@endphp
<div class="vo-card">
    <div class="vo-hd">
        <div><h3>EVV (clock in / out)</h3><p>Required for every caregiver who isn't exempt. It never blocks a bill or pay: the monthly compliance call confirms the days worked, and EVV is the backup record. Missed clock-ins get an app notification, then a text the next day, then an AI check-in call near the end of the week.</p></div>
        @unless($voEvv->live())<span class="vo-pill m" title="EVV_REMINDERS_LIVE is off: texts and calls are logged, not sent">Texts &amp; calls staged</span>@endunless
    </div>
    @forelse($voPairs as $p)
        <div class="vo-evv">
            <div class="vo-evv-h">
                <b>{{ $p['client']->first_name }} {{ $p['client']->last_name }}</b>
                <span class="vo-pill m">{{ $p['program'] === 'MICH' ? 'MICH / ICO' : $p['program'] }}</span>
                <span class="vo-pill {{ $p['exempt']['exempt'] ? 'g' : ($p['exempt']['pending'] ? 'a' : 'b') }}">{{ $p['exempt']['label'] }}</span>
            </div>
            @unless($p['exempt']['exempt'])
                <div class="vo-evv-r"><span>Rule</span><b>{{ $p['rule']['label'] }}</b>@if($p['rule']['default'])<em>program default</em>@endif @if($p['rule']['note'])<em class="w">{{ $p['rule']['note'] }}</em>@endif</div>
                <div class="vo-evv-r"><span>Progress</span><b>{{ $p['progress'] }}</b></div>
<div class="vo-evv-r"><span></span><a href="{{ route('compliance', ['section' => 'evv', 'pair' => $p['assignment']->id]) }}" style="font-weight:600;color:#E569B6;text-decoration:none">Week-by-week detail in Compliance › EVV →</a></div>
            @endunless
        </div>
    @empty
        <p class="vo-empty">No active client assignments.</p>
    @endforelse

    @if($voRem->isNotEmpty())
        <div class="vo-sep">Reminders</div>
        <table class="vo-t">
            <tbody>
            @foreach($voRem as $r)
                <tr>
                    <td><b>{{ $r->title }}</b><span>{{ optional($r->client)->first_name }} {{ optional($r->client)->last_name }} · {{ $r->created_at->format('M j') }}</span></td>
                    <td>{{ $voStep($r) ?: 'Queued' }}</td>
                    <td class="r"><span class="vo-pill {{ $r->resolved_at ? 'g' : 'a' }}">{{ $r->resolved_at ? 'Resolved' : 'Open' }}</span>@if($r->resolved_reason)<span class="vo-sub">{{ $r->resolved_reason }}</span>@endif</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif
</div>
