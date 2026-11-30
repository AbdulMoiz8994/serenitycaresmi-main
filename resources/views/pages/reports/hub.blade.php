@extends('layouts.app')

@section('content')
@php
    $H = \App\Services\Reports\ReportsHubService::class;
    $meta = $H::REPORTS[$slug];
    $keep = collect(request()->query())->except(['p', 'page'])->all();
    $url = fn (string $s, array $q = []) => route('reports.show', array_filter(array_merge(['report' => $s, 'p' => $range['key'] === 'last' ? null : $range['key']], $q), fn ($v) => $v !== null && $v !== ''));
    $cell = function ($c) {
        if (is_array($c) && ($c[0] ?? null) === 'pill') {
            return '<span class="pill p-'.e($c[1]).'">'.e($c[2]).'</span>';
        }
        return e((string) $c);
    };
    $fmt = function ($v, $f) use ($H) {
        return match ($f) { 'money' => $H::money((float) $v, true), 'pct' => rtrim(rtrim(number_format((float) $v, 1), '0'), '.').'%', default => number_format((float) $v) };
    };
    $groups = collect($H::REPORTS)->groupBy(fn ($r) => $r['group'], true);
@endphp
<style>
.rp{--ink:#122420;--muted:#54655F;--faint:#849790;--line:#E3EAE6;--line2:#D3DED8;--p2:#F5F8F6;--sink:#EEF3F0;--brand:#C94A9A;--brand2:#E569B6;--brand3:#E569B6;--soft:#FCE8F5;--mint:#F5C6E4;--amber:#6ECED9;--amberInk:#3a2a06;--amberSoft:#F7ECD4;--good:#C94A9A;--goodSoft:#DCEEE6;--warn:#B4761A;--warnSoft:#F6EAD3;--crit:#BC443B;--critSoft:#F8E4E2;color:var(--ink)}
.rp .num{font-variant-numeric:tabular-nums}
.rp .top{display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:12px}
.rp .top h1{font-size:26px;font-weight:800;letter-spacing:-.02em;margin:0}
.rp .per{display:flex;align-items:center;gap:8px;margin-left:auto;flex-wrap:wrap}
.rp .per label{font-size:12px;color:var(--muted);font-weight:600}
.rp .per select{height:38px;border:1px solid var(--line2);border-radius:10px;background:#fff;padding:0 10px;font-weight:600;font-size:13px;min-width:230px}
.rp .fresh{font-size:12px;color:var(--muted);background:#fff;border:1px solid var(--line);border-radius:999px;padding:5px 10px;display:inline-flex;gap:6px;align-items:center;white-space:nowrap}
.rp .dot{width:8px;height:8px;border-radius:50%;background:var(--good)}
.rp .lay{display:grid;grid-template-columns:240px minmax(0,1fr);gap:12px;align-items:start}
.rp .card{background:#fff;border:1px solid var(--line);border-radius:16px;min-width:0}
.rp .rail{padding:10px 8px;position:sticky;top:12px}
.rp .grp{font-size:10.5px;letter-spacing:.09em;text-transform:uppercase;color:var(--faint);font-weight:700;padding:12px 10px 4px}
.rp .fl{display:flex;align-items:center;gap:8px;width:100%;border-radius:10px;padding:7px 10px;color:var(--muted);font-weight:500;font-size:13.5px;text-decoration:none}
.rp .fl:hover{background:var(--p2)}
.rp .fl.on{background:var(--soft);color:var(--brand);font-weight:700}
.rp .fl .b{margin-left:auto;font-size:11px;font-weight:700;border-radius:999px;padding:1px 7px;white-space:nowrap;flex:none}
.rp .b.crit{background:var(--critSoft);color:var(--crit)}.rp .b.warn{background:var(--warnSoft);color:var(--warn)}
.rp .railnote{font-size:11.5px;color:var(--faint);padding:10px;border-top:1px solid var(--line);margin-top:8px}
.rp .body{padding:18px 20px;display:flex;flex-direction:column;gap:14px}
.rp .rh{display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:flex-start}
.rp .rh h2{font-size:22px;font-weight:800;margin:0;letter-spacing:-.01em}
.rp .rh p{margin:3px 0 0;color:var(--muted);max-width:680px;font-size:13.5px}
.rp .merged{font-size:11.5px;color:var(--faint);margin-top:4px}
.rp .acts{display:flex;gap:6px;flex-wrap:wrap;align-items:flex-start}
.rp .btn{border:1px solid var(--line2);background:#fff;border-radius:10px;padding:7px 12px;font-weight:600;font-size:12.5px;display:inline-flex;align-items:center;gap:6px;color:var(--ink);text-decoration:none;white-space:nowrap}
.rp .btn:hover{border-color:var(--faint)}
.rp .btn.pri{background:var(--brand);color:#fff;border-color:var(--brand)}
.rp .btn.pri:hover{background:var(--brand2)}
.rp .menu{position:absolute;right:0;top:calc(100% + 4px);background:#fff;border:1px solid var(--line);border-radius:12px;box-shadow:0 8px 24px #C94A9A20;padding:4px;z-index:20;min-width:170px}
.rp .menu a{display:block;padding:7px 10px;border-radius:8px;font-size:12.5px;color:var(--ink);text-decoration:none}
.rp .menu a:hover{background:var(--p2)}
.rp .note{display:flex;gap:10px;align-items:flex-start;border-radius:12px;padding:10px 12px;font-size:12.5px;background:var(--amberSoft);color:var(--amberInk)}
.rp .kpis{display:grid;grid-template-columns:repeat(auto-fill,minmax(170px,1fr));gap:10px}
.rp .kpi{border:1px solid var(--line);border-radius:14px;padding:12px 14px;background:#fff;text-align:left;text-decoration:none;color:inherit;display:block}
.rp a.kpi:hover{border-color:var(--line2);background:var(--p2)}
.rp .kpi b{display:block;font-size:22px;font-weight:800;letter-spacing:-.01em;font-variant-numeric:tabular-nums}
.rp .kpi span{display:block;font-size:12px;color:var(--muted)}
.rp .kpi small{display:block;font-size:11.5px;color:var(--faint);margin-top:1px}
.rp .kpi i{font-style:normal;font-size:11.5px;font-weight:700;display:block;margin-top:2px}
.rp .d-good{color:var(--good)}.rp .d-bad{color:var(--crit)}.rp .d-flat{color:var(--faint)}
.rp .kpi.warn b{color:var(--warn)}.rp .kpi.crit b{color:var(--crit)}
.rp .tie{font-size:11px;color:var(--good);font-weight:600;margin-top:3px}
.rp .charts{display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:10px}
.rp .chart{border:1px solid var(--line);border-radius:14px;padding:14px 16px;min-width:0}
.rp .chart h4{margin:0 0 10px;font-size:13px;font-weight:700}
.rp .leg{display:flex;gap:12px;font-size:11.5px;color:var(--muted);margin-top:8px;flex-wrap:wrap}
.rp .leg i{display:inline-block;width:10px;height:10px;border-radius:3px;margin-right:4px;vertical-align:-1px}
.rp .cols{display:flex;align-items:flex-end;gap:8px;height:180px;overflow-x:auto}
.rp .col{flex:1;display:flex;flex-direction:column;align-items:center;justify-content:flex-end;gap:3px;height:100%;min-width:28px}
.rp .col .bars{display:flex;gap:3px;align-items:flex-end;width:100%;justify-content:center;flex:1}
.rp .col .bars i{display:block;width:42%;max-width:22px;border-radius:5px 5px 2px 2px;min-height:2px}
.rp .col span{font-size:11px;color:var(--muted);white-space:nowrap}
.rp .col.ip .bars i{opacity:.4}
.rp .hb{display:grid;grid-template-columns:minmax(90px,150px) minmax(0,1fr) 72px;gap:10px;align-items:center;font-size:12.5px;margin:7px 0}
.rp .hb>span{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.rp .hb div{height:12px;background:var(--sink);border-radius:6px;overflow:hidden}
.rp .hb i{display:block;height:100%;border-radius:6px}
.rp .hb b{text-align:right;font-variant-numeric:tabular-nums}
.rp .cfoot{font-size:11.5px;color:var(--faint);margin-top:6px}
.rp .c-brand{background:var(--brand)}.rp .c-brand3{background:var(--brand3)}.rp .c-mint{background:var(--mint)}.rp .c-amber{background:var(--amber)}.rp .c-warn{background:var(--warn)}.rp .c-crit{background:var(--crit)}
.rp .h3{font-size:13.5px;font-weight:700;margin:4px 0 -6px}
.rp .tw{overflow-x:auto;border:1px solid var(--line);border-radius:14px}
.rp table{width:100%;border-collapse:collapse;font-size:13px}
.rp th{text-align:left;font-size:11px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:var(--faint);padding:9px 12px;border-bottom:1px solid var(--line);white-space:nowrap;background:var(--p2)}
.rp td{padding:9px 12px;border-bottom:1px solid #f1f5f4;vertical-align:top}
.rp tr:last-child td{border-bottom:0}
.rp .r{text-align:right;font-variant-numeric:tabular-nums}
.rp tr.click{cursor:pointer}.rp tr.click:hover td{background:var(--p2)}
.rp .pill{display:inline-flex;font-size:11px;font-weight:700;border-radius:999px;padding:2px 8px;white-space:nowrap}
.rp .p-good{background:var(--goodSoft);color:var(--good)}.rp .p-warn,.rp .p-amb{background:var(--warnSoft);color:var(--warn)}.rp .p-crit{background:var(--critSoft);color:var(--crit)}.rp .p-soft{background:var(--sink);color:var(--muted)}
.rp .tfoot{font-size:12px;color:var(--muted);padding:6px 2px 0}
.rp .empty{padding:32px;text-align:center;color:var(--muted);border:1px dashed var(--line2);border-radius:14px}
.rp .more{border:0;background:none;color:var(--brand2);font-weight:600;font-size:12.5px;padding:6px 2px;cursor:pointer}
@media (max-width:1100px){.rp .lay{grid-template-columns:1fr}.rp .rail{position:static;display:flex;flex-wrap:wrap;gap:4px}.rp .grp{width:100%;padding:6px 6px 2px}.rp .fl{width:auto}.rp .railnote{display:none}}
</style>

<div class="rp">
  <div class="top">
    <h1>Reports</h1>
    <form method="GET" action="{{ route('reports.show', ['report' => $slug]) }}" class="per" id="rpPer">
      @foreach($keep as $k => $v) @if(is_scalar($v))<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif @endforeach
      <span class="fresh"><span class="dot"></span>Live data · {{ now()->format('M j, g:i A') }}</span>
      <label for="rpP">Period</label>
      <select id="rpP" name="p" onchange="this.form.submit()">
        <option value="last" @selected($range['key'] === 'last')>Last month · {{ now()->startOfMonth()->subMonthNoOverflow()->format('F Y') }}</option>
        <option value="3m" @selected($range['key'] === '3m')>Last 3 months · {{ now()->startOfMonth()->subMonthsNoOverflow(3)->format('M') }} – {{ now()->startOfMonth()->subMonthNoOverflow()->format('M Y') }}</option>
        <option value="all" @selected($range['key'] === 'all')>All</option>
        <optgroup label="A specific month">
          @foreach($dataMonths as $ym)
            <option value="{{ $ym }}" @selected($range['key'] === $ym)>{{ \Carbon\Carbon::createFromFormat('!Y-m', $ym)->format('F Y') }}{{ $ym === now()->format('Y-m') ? ' · so far' : '' }}</option>
          @endforeach
        </optgroup>
      </select>
      <noscript><button class="btn">Apply</button></noscript>
    </form>
  </div>

  <div class="lay">
    <aside class="card rail" aria-label="Reports">
      @foreach($groups as $g => $items)
        @if($g)<div class="grp">{{ $g }}</div>@endif
        @foreach($items as $s => $r)
        @continue(\App\Support\Access::hiddenReport($s))
          @php $bd = $badges[$s] ?? null; @endphp
          <a class="fl {{ $slug === $s ? 'on' : '' }}" href="{{ $url($s) }}">{{ $r['name'] }}@if($bd)<span class="b {{ $bd[0] }}">{{ $bd[1] }}</span>@endif</a>
        @endforeach
      @endforeach
      <div class="railnote">31 old reports merged into these. Every number is read from the page it comes from.</div>
    </aside>

    <section class="card body">
      <div class="rh">
        <div>
          <h2>{{ $meta['name'] }}</h2>
          <p>{{ $meta['desc'] }} <b>{{ $slug === 'custom' ? '' : $range['label'] }}</b></p>
          @if(!empty($meta['replaces']))<div class="merged">Replaces: {{ $meta['replaces'] }}</div>@endif
        </div>
        @if($slug !== 'custom')
        <div class="acts">
          @if($slug !== 'overview')
          <a class="btn" href="{{ route('reports.schedule', ['report' => $slug]) }}" title="Get this report by email">Email me this report</a>
          @endif
          <div style="position:relative" x-data="{ o: false }" @click.outside="o = false">
            <button type="button" class="btn pri" @click="o = !o">Export ▾</button>
            <div class="menu" x-show="o" x-cloak>
              @php $exp = $slug === 'communications' ? fn ($f) => route('reports.communications.export', array_merge(request()->query(), ['format' => $f])) : fn ($f) => route('reports.export', array_merge(['report' => $slug], request()->query(), ['format' => $f])); @endphp
              <a href="{{ $exp('csv') }}">CSV</a>
              @if($slug !== 'communications')<a href="{{ $exp('xlsx') }}">Excel (XLSX)</a><a href="{{ $exp('pdf') }}">PDF</a>@endif
            </div>
          </div>
        </div>
        @endif
      </div>

      @if($slug === 'communications')
        @include('pages.reports.partials.comms-body')
      @elseif($slug === 'custom')
        @include('pages.reports.types.custom-builder', ['data' => $data, 'period' => now()->startOfMonth(), 'filters' => $filters, 'definition' => ['name' => 'Build a report', 'slug' => 'custom-builder', 'category' => 'custom', 'schedule' => 'on_demand'], 'report' => 'custom-builder'])
      @else
        @foreach($data['notes'] ?? [] as $n)
          <div class="note"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="flex:none;margin-top:2px" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 16h.01"/></svg><div>{{ $n }}</div></div>
        @endforeach

        @if(!empty($data['empty']))
          <div class="empty"><b>Nothing recorded yet.</b><br>{{ $data['empty'] }}</div>
        @endif

        @if(!empty($data['kpis']))
        <div class="kpis">
          @foreach($data['kpis'] as $k)
            @php $tag = $k['go'] ? 'a' : 'div'; @endphp
            <{{ $tag }} class="kpi {{ $k['tone'] }}" @if($k['go']) href="{{ $url($k['go']) }}" @endif>
              <b>{{ $k['value'] }}</b><span>{{ $k['label'] }}</span>
              @if($k['sub'])<small>{{ $k['sub'] }}</small>@endif
              @if($k['delta'])<i class="d-{{ $k['delta']['dir'] }}">{{ $k['delta']['text'] }}</i>@endif
              @if($k['tie'])<div class="tie">✓ {{ $k['tie'] }}</div>@endif
            </{{ $tag }}>
          @endforeach
        </div>
        @endif

        @if(!empty($data['charts']))
        <div class="charts">
          @foreach($data['charts'] as $ch)
            <div class="chart">
              <h4>{{ $ch['title'] }}</h4>
              @if($ch['type'] === 'months')
                @php $mx = max(1, collect($ch['points'])->flatMap(fn ($p) => $p['values'])->max() ?: 1); @endphp
                <div class="cols" role="img" aria-label="{{ $ch['title'] }}">
                  @foreach($ch['points'] as $pt)
                    <div class="col {{ $pt['flag'] ?? '' }}" title="{{ $pt['title'] }}: @foreach($ch['series'] as $i => $se){{ $se[0] }} {{ $fmt($pt['values'][$i], $ch['fmt']) }}{{ $loop->last ? '' : ' · ' }}@endforeach">
                      <div class="bars">@foreach($ch['series'] as $i => $se)<i class="c-{{ $se[1] }}" style="height: {{ round($pt['values'][$i] / $mx * 150) }}px"></i>@endforeach</div>
                      <span>{{ $pt['label'] }}{{ ($pt['flag'] ?? '') === 'ip' ? '*' : '' }}</span>
                    </div>
                  @endforeach
                </div>
                <div class="leg">@foreach($ch['series'] as $se)<span><i class="c-{{ $se[1] }}"></i>{{ $se[0] }}</span>@endforeach @if(collect($ch['points'])->contains(fn ($p) => ($p['flag'] ?? '') === 'ip'))<span>* current month, not billed yet</span>@endif <span>Hover a bar for the numbers</span></div>
              @else
                @php $mx = max(1, collect($ch['rows'])->max(fn ($r) => $r[1]) ?: 1); @endphp
                @foreach($ch['rows'] as $r)
                  <div class="hb" title="{{ $r[2] }}"><span>{{ $r[0] }}</span><div><i class="c-{{ $r[3] ?? 'brand' }}" style="width: {{ $r[1] > 0 ? max(2, round($r[1] / $mx * 100)) : 0 }}%"></i></div><b>{{ $fmt($r[1], $ch['fmt']) }}</b></div>
                @endforeach
                @if(!empty($ch['foot']))<div class="cfoot">{{ $ch['foot'] }}</div>@endif
              @endif
            </div>
          @endforeach
        </div>
        @endif

        @foreach($data['sections'] ?? [] as $si => $sec)
          <div class="h3">{{ $sec['title'] }}</div>
          <div x-data="{ all: false }">
            <div class="tw"><table>
              <thead><tr>@foreach($sec['headers'] as $i => $h)<th class="{{ in_array($i, $sec['align'] ?? [], true) ? 'r' : '' }}">{{ $h }}</th>@endforeach</tr></thead>
              <tbody>
                @forelse($sec['rows'] as $ri => $row)
                  @php $ln = $sec['links'][$ri] ?? null; @endphp
                  <tr class="{{ $ln ? 'click' : '' }}" @if($ri >= 25) x-show="all" x-cloak @endif @if($ln) onclick="window.location='{{ $ln }}'" @endif>
                    @foreach($row as $i => $c)<td class="{{ in_array($i, $sec['align'] ?? [], true) ? 'r' : '' }}">{!! $cell($c) !!}</td>@endforeach
                  </tr>
                @empty
                  <tr><td colspan="{{ count($sec['headers']) }}" style="text-align:center;color:var(--muted);padding:18px">Nothing in this period.</td></tr>
                @endforelse
              </tbody>
            </table></div>
            @if(count($sec['rows']) > 25)<button type="button" class="more" x-show="!all" @click="all = true">Show all {{ count($sec['rows']) }} rows</button>@endif
            @if($sec['foot'])<div class="tfoot">{{ $sec['foot'] }}</div>@endif
          </div>
        @endforeach
      @endif
    </section>
  </div>
</div>
@endsection
