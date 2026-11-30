{{-- Reports › Communications inside the Reports hub (Sep 28 2026). Uses the hub's period (?p=) plus its own filters. --}}
@php
    $cq = fn (array $extra = []) => array_filter(array_merge(['report' => 'communications', 'p' => $range['key'] === 'last' ? null : $range['key']], $cf, $extra), fn ($v) => $v !== '' && $v !== null);
    $maxCh = max(1, max($cByChannel ?: [0]));
    $maxMo = max(1, max($cByMonth ?: [0]));
@endphp
<style>
.rp .cfl{display:flex;flex-wrap:wrap;gap:8px;align-items:center}
.rp .cfl select,.rp .cfl .srch{height:36px;border:1px solid var(--line2);border-radius:10px;background:#fff;font-size:12.5px;padding:0 10px;color:var(--ink)}
.rp .cfl .srch{min-width:220px;flex:1 1 220px;max-width:360px}
.rp .chip{display:inline-flex;align-items:center;gap:6px;background:var(--soft);color:var(--brand2);border-radius:999px;padding:5px 10px;font-size:12px;font-weight:600;text-decoration:none}
.rp .cht{display:inline-block;font-size:11.5px;font-weight:700;background:var(--sink);border-radius:6px;padding:2px 7px}
.rp td .sub{display:block;font-size:11.5px;color:var(--faint)}
.rp td.when{white-space:nowrap;color:var(--muted);font-variant-numeric:tabular-nums}
</style>

<form method="GET" action="{{ route('reports.communications') }}" class="cfl">
  @if($range['key'] !== 'last')<input type="hidden" name="p" value="{{ $range['key'] }}">@endif
  @if($cf['person'])<input type="hidden" name="person" value="{{ $cf['person'] }}">@endif
  @if($cf['only'])<input type="hidden" name="only" value="{{ $cf['only'] }}">@endif
  <label class="sr-only" for="crCh">Channel</label>
  <select id="crCh" name="ch" onchange="this.form.submit()"><option value="">All channels</option>@foreach($cChannels as $k => $l)<option value="{{ $k }}" @selected($cf['ch'] === $k)>{{ $l }}</option>@endforeach</select>
  <label class="sr-only" for="crParty">With</label>
  <select id="crParty" name="party" onchange="this.form.submit()"><option value="">Everyone</option>@foreach($cParties as $k => $l)<option value="{{ $k }}" @selected($cf['party'] === $k)>{{ $l }}</option>@endforeach</select>
  <label class="sr-only" for="crBy">Handled by</label>
  <select id="crBy" name="by" onchange="this.form.submit()"><option value="">Handled by anyone</option>@foreach($cHandlers as $k => $l)<option value="{{ $k }}" @selected($cf['by'] === $k)>{{ $l }}</option>@endforeach</select>
  <label class="sr-only" for="crQ">Search</label>
  <input id="crQ" class="srch" type="search" name="q" value="{{ $cf['q'] }}" placeholder="Search name, summary or staff — press Enter">
  @if($cPersonLabel)<a class="chip" href="{{ route('reports.show', $cq(['person' => null])) }}" title="Show everyone">Only {{ $cPersonLabel }} ✕</a>@endif
  @if($cf['only'] === 'open')<a class="chip" href="{{ route('reports.show', $cq(['only' => null])) }}">Only open items ✕</a>@endif
  <a class="btn" href="{{ route('msgs.index', ['tab' => 'calls']) }}" style="margin-left:auto">Calls &amp; voicemail</a>
</form>

<div class="kpis">
  <div class="kpi"><b>{{ number_format($cKpis['total']) }}</b><span>Contacts · {{ $range['short'] }}</span></div>
  <div class="kpi"><b>{{ $cKpis['agent_pct'] }}%</b><span>Handled by agents</span></div>
  <a class="kpi {{ $cKpis['open'] ? 'warn' : '' }}" href="{{ route('reports.show', $cq(['only' => 'open'])) }}"><b>{{ $cKpis['open'] }}</b><span>Still need a reply or follow-up</span></a>
  <a class="kpi {{ $cKpis['concerns'] ? 'crit' : '' }}" href="{{ route('msgs.index', ['tab' => 'calls']) }}"><b>{{ $cKpis['concerns'] }}</b><span>Concerns flagged on calls</span></a>
  <div class="kpi"><b>{{ $cKpis['returned_pct'] === null ? '—' : $cKpis['returned_pct'].'%' }}</b><span>Missed calls returned same day</span>@if($cKpis['missed'])<small>{{ $cKpis['missed'] }} missed</small>@endif</div>
</div>

<div class="charts">
  <div class="chart">
    <h4>By channel · {{ $range['short'] }}</h4>
    @foreach($cByChannel as $k => $v)
      <a class="hb" style="text-decoration:none;color:inherit" href="{{ route('reports.show', $cq(['ch' => $k])) }}" title="Show only {{ $cChannels[$k] ?? $k }}"><span>{{ $cChannels[$k] ?? $k }}</span><div><i class="c-brand" style="width: {{ $v ? max(2, round($v / $maxCh * 100)) : 0 }}%"></i></div><b>{{ number_format($v) }}</b></a>
    @endforeach
  </div>
  <div class="chart">
    <h4>Contacts per month{{ $cf['ch'] ? ' · '.($cChannels[$cf['ch']] ?? $cf['ch']) : '' }}</h4>
    <div class="cols" role="img" aria-label="Contacts per month">
      @foreach($cByMonth as $ym => $v)
        @php $m = \Carbon\Carbon::createFromFormat('!Y-m', $ym); @endphp
        <div class="col" title="{{ $m->format('F Y') }}: {{ number_format($v) }}"><div class="bars"><i class="{{ $loop->last ? 'c-brand' : 'c-mint' }}" style="height: {{ round($v / $maxMo * 140) }}px;width:60%;max-width:40px"></i></div><span>{{ $m->format('M') }} · {{ number_format($v) }}</span></div>
      @endforeach
    </div>
  </div>
</div>

<div class="tw"><table>
  <thead><tr><th>When</th><th>With</th><th>Channel</th><th>Summary</th><th>Handled by</th><th>Status</th></tr></thead>
  <tbody>
  @forelse($cShown as $r)
    <tr class="click" onclick="if(!event.target.closest('a')) window.location='{{ $r['link'] }}'">
      <td class="when">{{ \Carbon\Carbon::parse($r['at'])->format('D M j, g:i A') }}</td>
      <td><b>{{ $r['with'] }}</b><span class="sub">{{ $cParties[$r['party']] ?? 'Unknown' }}</span></td>
      <td style="white-space:nowrap"><span class="cht">{{ $r['ch'] }}</span> <span style="font-size:12px;color:var(--faint)">{{ $r['dir'] }}</span></td>
      <td><a href="{{ $r['link'] }}" style="color:inherit;text-decoration:none">{{ $r['summary'] }}</a></td>
      <td>{!! $r['handled'] ? e($r['handled']) : '<span style="color:var(--faint)">—</span>' !!}</td>
      <td><span class="pill p-{{ $r['tone'] }}">{{ $r['status'] }}</span></td>
    </tr>
  @empty
    <tr><td colspan="6" style="text-align:center;color:var(--muted);padding:22px"><b>Nothing matches.</b> Try “All” or clear a filter.</td></tr>
  @endforelse
  </tbody>
</table></div>
<div class="tfoot">Showing {{ number_format($cShown->count()) }} of {{ number_format($cRows->count()) }}{{ $cRows->count() > $cShown->count() ? ' — Export has every row' : '' }} · click a row to open it where it lives (the log, Inbox or Messages).</div>
