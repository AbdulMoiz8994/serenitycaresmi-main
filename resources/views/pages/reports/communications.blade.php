@extends('layouts.app')

@section('content')
@php
    $q = fn (array $extra = []) => array_filter(array_merge($f, $extra), fn ($v) => $v !== '' && $v !== null);
    $maxCh = max(1, max($byChannel ?: [0]));
    $maxMo = max(1, max($byMonth ?: [0]));
    $rangeLabel = $f['range'] === '1' ? $from->format('F Y') : $from->format('M Y').' – '.$to->format('M Y');
@endphp
<style>
.cr{--ink:#0f172a;--muted:#64748b;--faint:#94a3b8;--line:#e2e8f0;--sink:#f1f5f4;--brand:#E569B6;--brand2:#C94A9A;--soft:#FCE8F5;--amber:#6ECED9;--amberSoft:#f7ecd4;--amberInk:#3a2a06;--crit:#bc443b;--critSoft:#f8e4e2;--good:#C94A9A;--goodSoft:#dcefe6;color:var(--ink)}
.cr .card{background:#fff;border:1px solid var(--line);border-radius:16px}
.cr .filters{display:flex;flex-wrap:wrap;gap:8px;align-items:center}
.cr .seg{display:inline-flex;background:var(--sink);border-radius:12px;padding:3px}
.cr .seg a{padding:6px 12px;border-radius:9px;font-size:12.5px;font-weight:600;color:var(--muted);text-decoration:none;white-space:nowrap}
.cr .seg a.on{background:#fff;color:var(--brand);box-shadow:0 1px 2px rgba(15,23,42,.08)}
.cr select,.cr .srch{height:36px;border:1px solid var(--line);border-radius:10px;background:#fff;font-size:12.5px;padding:0 10px;color:var(--ink)}
.cr .srch{min-width:220px;flex:1 1 220px;max-width:360px}
.cr .chip{display:inline-flex;align-items:center;gap:6px;background:var(--soft);color:var(--brand2);border-radius:999px;padding:5px 10px;font-size:12px;font-weight:600;text-decoration:none}
.cr .kpis{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:10px}
.cr .kpi{padding:14px 16px}
.cr .kpi b{display:block;font-size:24px;font-weight:800;letter-spacing:-.02em;font-variant-numeric:tabular-nums}
.cr .kpi span{font-size:12px;color:var(--muted)}
.cr .kpi.warn b{color:#b4761a}.cr .kpi.crit b{color:var(--crit)}
.cr a.kpi{text-decoration:none;color:inherit}.cr a.kpi:hover{border-color:#cbd5e1}
.cr .charts{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.3fr);gap:10px}
.cr .chart{padding:16px 18px}
.cr .chart h4{font-size:13px;font-weight:700;margin:0 0 12px}
.cr .hb{display:grid;grid-template-columns:96px minmax(0,1fr) 44px;gap:10px;align-items:center;font-size:12.5px;margin:7px 0;text-decoration:none;color:inherit}
.cr .hb div{height:12px;background:var(--sink);border-radius:6px;overflow:hidden}
.cr .hb i{display:block;height:100%;background:var(--brand);border-radius:6px}
.cr .hb b{text-align:right;font-variant-numeric:tabular-nums}
.cr .cols{display:flex;align-items:flex-end;gap:8px;height:170px;padding-top:6px}
.cr .col{flex:1;display:flex;flex-direction:column;align-items:center;justify-content:flex-end;gap:4px;min-width:0;height:100%}
.cr .col i{display:block;width:100%;max-width:44px;background:#F5C6E4;border-radius:6px 6px 2px 2px;min-height:2px}
.cr .col i.cur{background:var(--brand)}
.cr .col b{font-size:11.5px;font-variant-numeric:tabular-nums}
.cr .col span{font-size:11px;color:var(--muted)}
.cr .tw{overflow-x:auto}
.cr table{width:100%;border-collapse:collapse;font-size:13px}
.cr th{text-align:left;font-size:11px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:var(--faint);padding:10px 12px;border-bottom:1px solid var(--line);white-space:nowrap}
.cr td{padding:10px 12px;border-bottom:1px solid #f1f5f9;vertical-align:top}
.cr tr.rw{cursor:pointer}.cr tr.rw:hover td{background:#f8fafc}
.cr td.when{white-space:nowrap;color:var(--muted);font-variant-numeric:tabular-nums}
.cr td .sub{display:block;font-size:11.5px;color:var(--faint)}
.cr .cht{display:inline-block;font-size:11.5px;font-weight:700;background:var(--sink);border-radius:6px;padding:2px 7px}
.cr .pill{display:inline-block;font-size:11.5px;font-weight:700;border-radius:999px;padding:3px 9px;white-space:nowrap}
.cr .p-good{background:var(--goodSoft);color:var(--good)}.cr .p-warn{background:var(--amberSoft);color:#8a5a12}.cr .p-crit{background:var(--critSoft);color:var(--crit)}.cr .p-soft{background:var(--sink);color:var(--muted)}
.cr .foot{padding:10px 14px;font-size:12px;color:var(--muted)}
.cr .empty{padding:36px;text-align:center;color:var(--muted)}
.cr .btn{display:inline-flex;align-items:center;gap:6px;padding:9px 14px;font-size:12.5px;font-weight:600;border-radius:12px;border:1px solid var(--line);background:#fff;color:#475569;text-decoration:none}
.cr .btn.pri{background:var(--brand);border-color:var(--brand);color:#fff}
.cr .btn.pri:hover{background:var(--brand2)}
@media (max-width:1100px){.cr .kpis{grid-template-columns:repeat(3,minmax(0,1fr))}.cr .charts{grid-template-columns:1fr}}
@media (max-width:640px){.cr .kpis{grid-template-columns:repeat(2,minmax(0,1fr))}.cr .srch{max-width:none}}
</style>

<div class="cr space-y-5">
    <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
        <div>
            <p class="text-[13px] text-[#64748b]"><a href="{{ route('reports.index', ['category' => 'operational']) }}" class="text-[#E569B6] font-semibold hover:underline">‹ Reports</a> · Operational</p>
            <h1 class="text-[28px] font-extrabold text-[#0f172a] tracking-tight leading-tight mt-1">Communications</h1>
            <p class="text-[13px] text-[#64748b] mt-1.5">Every call, email, text, app message and fax — who it was with, who handled it, and what happened. To answer or follow up, use <a class="text-[#E569B6] font-semibold" href="{{ route('communications.inbox') }}">Inbox</a> and <a class="text-[#E569B6] font-semibold" href="{{ route('msgs.index') }}">Messages</a>.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2 shrink-0">
            <a class="btn" href="{{ route('msgs.index', ['tab' => 'calls']) }}">Calls &amp; voicemail</a>
            <a class="btn pri" href="{{ route('reports.communications.export', $q()) }}">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12m0 0-4-4m4 4 4-4M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/></svg>
                Export CSV
            </a>
        </div>
    </div>

    <form method="GET" action="{{ route('reports.communications') }}" class="filters" id="crForm">
        <div class="seg" role="group" aria-label="Date range">
            @foreach($ranges as $k => $label)
                <a href="{{ route('reports.communications', $q(['range' => $k])) }}" class="{{ $f['range'] === (string) $k ? 'on' : '' }}">{{ $label }}</a>
            @endforeach
        </div>
        <input type="hidden" name="range" value="{{ $f['range'] }}">
        @if($f['person'])<input type="hidden" name="person" value="{{ $f['person'] }}">@endif
        @if($f['only'])<input type="hidden" name="only" value="{{ $f['only'] }}">@endif
        <label class="sr-only" for="crCh">Channel</label>
        <select id="crCh" name="ch" onchange="this.form.submit()"><option value="">All channels</option>@foreach($channels as $k => $l)<option value="{{ $k }}" @selected($f['ch'] === $k)>{{ $l }}</option>@endforeach</select>
        <label class="sr-only" for="crParty">With</label>
        <select id="crParty" name="party" onchange="this.form.submit()"><option value="">Everyone</option>@foreach($parties as $k => $l)<option value="{{ $k }}" @selected($f['party'] === $k)>{{ $l }}</option>@endforeach</select>
        <label class="sr-only" for="crBy">Handled by</label>
        <select id="crBy" name="by" onchange="this.form.submit()"><option value="">Handled by anyone</option>@foreach($handlers as $k => $l)<option value="{{ $k }}" @selected($f['by'] === $k)>{{ $l }}</option>@endforeach</select>
        <label class="sr-only" for="crQ">Search</label>
        <input id="crQ" class="srch" type="search" name="q" value="{{ $f['q'] }}" placeholder="Search name, summary or staff — press Enter">
        @if($personLabel)
            <a class="chip" href="{{ route('reports.communications', $q(['person' => ''])) }}" title="Show everyone">Only {{ $personLabel }} ✕</a>
        @endif
        @if($f['only'] === 'open')
            <a class="chip" href="{{ route('reports.communications', $q(['only' => ''])) }}">Only open items ✕</a>
        @endif
    </form>

    <div class="kpis">
        <div class="card kpi"><b>{{ number_format($kpis['total']) }}</b><span>Contacts · {{ $rangeLabel }}</span></div>
        <div class="card kpi"><b>{{ $kpis['agent_pct'] }}%</b><span>Handled by agents</span></div>
        <a class="card kpi {{ $kpis['open'] ? 'warn' : '' }}" href="{{ route('reports.communications', $q(['only' => 'open'])) }}"><b>{{ $kpis['open'] }}</b><span>Still need a reply or follow-up</span></a>
        <a class="card kpi {{ $kpis['concerns'] ? 'crit' : '' }}" href="{{ route('msgs.index', ['tab' => 'calls']) }}"><b>{{ $kpis['concerns'] }}</b><span>Concerns flagged on calls</span></a>
        <div class="card kpi"><b>{{ $kpis['returned_pct'] === null ? '—' : $kpis['returned_pct'].'%' }}</b><span>{{ $kpis['missed'] ? 'Missed calls returned same day ('.$kpis['missed'].' missed)' : 'Missed calls returned same day' }}</span></div>
    </div>

    <div class="charts">
        <div class="card chart">
            <h4>By channel · {{ $rangeLabel }}</h4>
            @foreach($byChannel as $k => $v)
                <a class="hb" href="{{ route('reports.communications', $q(['ch' => $k])) }}" title="Show only {{ $channels[$k] ?? $k }}"><span>{{ $channels[$k] ?? $k }}</span><div><i style="width: {{ $v ? max(2, round($v / $maxCh * 100)) : 0 }}%"></i></div><b>{{ number_format($v) }}</b></a>
            @endforeach
        </div>
        <div class="card chart">
            <h4>Contacts per month{{ $f['ch'] ? ' · '.($channels[$f['ch']] ?? $f['ch']) : '' }}</h4>
            <div class="cols" role="img" aria-label="Contacts per month">
                @foreach($byMonth as $ym => $v)
                    @php $m = \Carbon\Carbon::createFromFormat('!Y-m', $ym); @endphp
                    <div class="col" title="{{ $m->format('F Y') }}: {{ number_format($v) }}"><b>{{ number_format($v) }}</b><i class="{{ $loop->last ? 'cur' : '' }}" style="height: {{ round($v / $maxMo * 130) }}px"></i><span>{{ $m->format(count($byMonth) > 6 ? 'M' : 'M y') }}</span></div>
                @endforeach
            </div>
        </div>
    </div>

    <div class="card">
        <div class="tw">
            <table>
                <thead><tr><th>When</th><th>With</th><th>Channel</th><th>Summary</th><th>Handled by</th><th>Status</th></tr></thead>
                <tbody>
                @forelse($shown as $r)
                    <tr class="rw" onclick="if(!event.target.closest('a')) window.location='{{ $r['link'] }}'">
                        <td class="when">{{ \Carbon\Carbon::parse($r['at'])->format('D M j, g:i A') }}</td>
                        <td><b>{{ $r['with'] }}</b><span class="sub">{{ $parties[$r['party']] ?? 'Unknown' }}</span></td>
                        <td class="whitespace-nowrap"><span class="cht">{{ $r['ch'] }}</span> <span class="text-[12px] text-[#94a3b8]">{{ $r['dir'] === 'in' ? 'in' : 'out' }}</span></td>
                        <td><a href="{{ $r['link'] }}" class="text-[#0f172a] hover:text-[#E569B6]">{{ $r['summary'] }}</a></td>
                        <td>{!! $r['handled'] ? e($r['handled']) : '<span class="text-[#94a3b8]">—</span>' !!}</td>
                        <td><span class="pill p-{{ $r['tone'] }}">{{ $r['status'] }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="empty"><b>Nothing matches.</b> Try a longer range or clear a filter.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="foot">Showing {{ number_format($shown->count()) }} of {{ number_format($rows->count()) }}{{ $rows->count() > $shown->count() ? ' — export CSV for the full list' : '' }} · click a row to open it where it lives (the log, Inbox or Messages)</div>
    </div>
</div>
@endsection
