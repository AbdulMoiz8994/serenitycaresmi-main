{{-- ════════════════ WELLNESS CALLS (moved from the Communications tab, Sep 28 2026) ════════════════ --}}
<section x-show="section === 'wellness'" x-cloak class="vw">
<style>
.vw .vw-head{display:flex;justify-content:space-between;gap:16px;flex-wrap:wrap;align-items:flex-start}
.vw .vw-head h2{font-size:20px;font-weight:800;letter-spacing:-.01em;margin:0}
.vw .vw-head p{font-size:13px;color:#64748b;margin:4px 0 0;max-width:680px}
.vw .vw-kpis{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;margin-top:14px}
.vw .vw-k{background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:12px 14px;text-decoration:none;color:inherit}
.vw .vw-k b{display:block;font-size:22px;font-weight:800;font-variant-numeric:tabular-nums}
.vw .vw-k span{font-size:12px;color:#64748b}
.vw .vw-k.crit b{color:#bc443b}.vw .vw-k.warn b{color:#b4761a}
.vw .vw-bar{height:10px;border-radius:6px;background:#f7ecd4;overflow:hidden;margin-top:12px}
.vw .vw-bar i{display:block;height:100%;background:#E569B6}
.vw .vw-note{font-size:12.5px;color:#64748b;margin-top:8px}
.vw .vw-f{display:flex;gap:6px;flex-wrap:wrap;margin:14px 0 8px}
.vw .vw-f button{font-size:12.5px;font-weight:600;border:1px solid #e2e8f0;background:#fff;border-radius:999px;padding:5px 12px;color:#475569}
.vw .vw-f button.on{background:#E569B6;border-color:#E569B6;color:#fff}
.vw table{width:100%;border-collapse:collapse;font-size:13px}
.vw th{text-align:left;font-size:11px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:#94a3b8;padding:9px 12px;border-bottom:1px solid #e2e8f0}
.vw td{padding:10px 12px;border-bottom:1px solid #f1f5f9;vertical-align:middle}
.vw td small{display:block;color:#94a3b8;font-size:11.5px}
.vw .pill{display:inline-block;font-size:11.5px;font-weight:700;border-radius:999px;padding:3px 9px}
.vw .p-good{background:#dcefe6;color:#C94A9A}.vw .p-warn{background:#f7ecd4;color:#8a5a12}.vw .p-crit{background:#f8e4e2;color:#bc443b}.vw .p-soft{background:#f1f5f4;color:#64748b}
.vw .vw-a{display:flex;gap:10px;justify-content:flex-end;flex-wrap:wrap;white-space:nowrap}
.vw .vw-a a,.vw .vw-a button{font-size:12.5px;font-weight:600;color:#E569B6;background:none;border:0;padding:0;cursor:pointer;text-decoration:none}
@media (max-width:900px){.vw .vw-kpis{grid-template-columns:repeat(2,minmax(0,1fr))}}
</style>
<div class="va-card" style="padding:18px 20px" x-data="{ g: 'open' }">
  <div class="vw-head">
    <div>
      <h2>Monthly wellness &amp; compliance calls · {{ $wc['month'] }}</h2>
      <p>Every active client gets one call a month to confirm care and hours. {{ $wc['retell'] ? 'The AI Secretary calls on the 2nd of the month in the client’s language;' : 'The AI Secretary isn’t connected yet;' }} calls you make yourself count too — log them in Messages › Calls. Concerns go to Messages › Calls for follow-up.</p>
    </div>
    <div class="flex flex-wrap gap-2">
      <a class="va-btn" href="{{ route('msgs.index', ['tab' => 'calls']) }}">Open Calls</a>
      <a class="va-btn" href="{{ route('reports.communications', ['ch' => 'Call', 'p' => 'last']) }}">Call log</a>
      @can('send', \App\Models\Communication::class)
      <a class="va-btn va-btn-pri" href="{{ route('msgs.index', ['tab' => 'calls', 'log' => 'new']) }}">{!! $ico['plus'] !!} Log a call</a>
      @endcan
    </div>
  </div>
  <div class="vw-kpis">
    <button type="button" class="vw-k" @click="g = 'all'"><b>{{ $wc['reached'] }} / {{ $wc['total'] }}</b><span>Clients reached · {{ $wc['pct'] }}%</span></button>
    <button type="button" class="vw-k {{ $wc['pending'] ? 'warn' : '' }}" @click="g = 'open'"><b>{{ $wc['pending'] }}</b><span>Still to reach{{ $wc['no_phone'] ? ' · '.$wc['no_phone'].' with no phone' : '' }}</span></button>
    <button type="button" class="vw-k {{ $wc['concerns'] ? 'crit' : '' }}" @click="g = 'concern'"><b>{{ $wc['concerns'] }}</b><span>Concerns flagged</span></button>
    <a class="vw-k" href="{{ route('msgs.index', ['tab' => 'calls']) }}"><b>→</b><span>Follow up in Messages › Calls</span></a>
  </div>
  <div class="vw-bar" role="img" aria-label="{{ $wc['pct'] }}% reached"><i style="width: {{ $wc['pct'] }}%"></i></div>
  @unless($wc['can_call'])
  <p class="vw-note">Placing calls from this page is off while Serenity Cares is in test mode. Scheduled AI calls and calls you log still count.</p>
  @endunless
  <div class="vw-f" role="group" aria-label="Show">
    <button type="button" :class="g === 'open' && 'on'" @click="g = 'open'">Still to reach &amp; concerns</button>
    <button type="button" :class="g === 'concern' && 'on'" @click="g = 'concern'">Concerns</button>
    <button type="button" :class="g === 'reached' && 'on'" @click="g = 'reached'">Reached</button>
    <button type="button" :class="g === 'all' && 'on'" @click="g = 'all'">All clients</button>
  </div>
  <div style="overflow-x:auto">
  <table>
    <thead><tr><th>Client</th><th>Last call</th><th>Result</th><th></th></tr></thead>
    <tbody>
    @forelse($wc['rows'] as $r)
      <tr x-show="g === 'all' || (g === 'open' && @js($r['group']) !== 'reached') || g === @js($r['group'])">
        <td><a href="{{ $r['chart'] }}" class="font-semibold text-[#0f172a] hover:text-[#E569B6]">{{ $r['name'] }}</a><small>{{ $r['phone'] ?: 'No phone on file' }}</small></td>
        <td>{{ $r['when'] }}@if($r['by'])<small>{{ $r['by'] }}</small>@endif</td>
        <td><span class="pill p-{{ $r['tone'] }}">{{ $r['result'] }}</span></td>
        <td><div class="vw-a">
          @if($r['log'])<a href="{{ $r['log'] }}">Open call</a>@endif
          @can('send', \App\Models\Communication::class)
          <a href="{{ route('msgs.index', ['tab' => 'calls', 'log' => 'client:'.$r['id']]) }}">Log a call</a>
          @if($wc['can_call'] && $wc['retell'] && $r['group'] !== 'reached' && $r['phone'])
          <form method="POST" action="{{ route('clients.wellness-call', $r['id']) }}" style="display:inline">@csrf<button type="submit">AI call now</button></form>
          @endif
          @endcan
        </div></td>
      </tr>
    @empty
      <tr><td colspan="4" style="padding:28px;text-align:center;color:#64748b">No active clients.</td></tr>
    @endforelse
    </tbody>
  </table>
  </div>
</div>
</section>

