@extends('layouts.app')

@section('content')
@php
    $f = $filters;
    $m2 = fn ($n) => ($n < 0 ? '−' : '').'$'.number_format(abs((float) $n), 2);
    $m0 = fn ($n) => ($n < 0 ? '−' : '').'$'.number_format(abs((float) $n), 0);
    $url = function (array $x = []) use ($f) {
        $p = array_merge(['view' => $f['view'], 'month' => $f['month'], 'program' => $f['program'], 'tab' => $f['tab'], 'q' => $f['q']], $x);
        $p = array_filter($p, fn ($v, $k) => $v !== null && $v !== '' && ! ($v === 'all' && in_array($k, ['month', 'program', 'pm', 'pp'], true)) && ! ($k === 'tab' && $v === 'rej') && ! ($k === 'view' && $v === 'bills'), ARRAY_FILTER_USE_BOTH);
        return route('billing-claims-audit.index', $p);
    };
    $tabLabels = ['rej' => 'Rejected', 'nb' => 'Not billed', 'ready' => 'Ready to send', 'wait' => 'Awaiting payment', 'paid' => 'Paid', 'all' => 'All', 'dup' => 'Billed twice'];
    $tabDesc = [
        'rej' => 'Denied by the payer. Fix the reason and resubmit.',
        'nb' => 'No bill for '.($target_label ?? 'this month').' yet, and why. A bill is built once the compliance call verifies the month and an authorization covers it. Clock-in / clock-out never blocks a bill.',
        'ready' => 'Built and ready to go out through its program\'s channel. Warnings never stop a bill.',
        'wait' => 'Sent and waiting on the Sigma posting (DHS), the EOB (MICH / ICO) or Compass (DAAA). AI asks for status at 14, 30, 45 and 60 days.',
        'paid' => 'Payment posted. Confirm it reached the bank on Deposits.',
        'all' => 'Most urgent first: rejected, not billed, ready to send, awaiting payment, paid, then closed rejections.',
        'dup' => 'The same client, month and caregiver billed more than once. Blocked unless you override with a reason.',
    ];
    $tone = ['rej' => 'r', 'nb' => 'm', 'ready' => 'a', 'wait' => 'b', 'paid' => 'g', 'closed' => 'm'];
    $statusText = ['rej' => 'Rejected', 'nb' => 'Not billed', 'ready' => 'Ready to send', 'wait' => 'Awaiting payment', 'paid' => 'Paid', 'closed' => 'Closed'];
    $drawerRows = collect($rows->items())->merge($payments['list'])->keyBy('id');
    $sendLabel = fn ($r) => $r['program'] === 'DHS' ? 'Email to ASW' : ($r['program'] === 'DAAA' ? 'Mark keyed in Compass' : 'Submit to Claim.MD');
    $billMonth = $f['month'] !== 'all' ? $f['month'] : optional(\Carbon\Carbon::createFromFormat('M Y', $target_label ?? now()->format('M Y')))->format('Y-m');
    $sigmaOrgId = auth()->user()?->isSuperAdmin() ? null : auth()->user()?->organization_id;
    $latestSigmaStatement = \App\Models\SigmaStatement::query()
        ->when($sigmaOrgId !== null, fn ($q) => $q->where('organization_id', $sigmaOrgId))
        ->latest('id')
        ->first();
    $meta = [
        'csrf' => csrf_token(),
        'submitBase' => url('/billing-claims-audit'),
        'depositUrl' => route('billing-board.deposit-confirm'),
        'bulkUrl' => route('billing-board.request-status-bulk'),
        'generateUrl' => route('billing-claims-audit.generate-submit'),
        'period' => $billMonth,
        'plaidToken' => route('billing-board.plaid-link-token'),
        'plaidExchange' => route('billing-board.plaid-exchange'),
        'readyCount' => $counts['ready'],
        'statementUrl' => $latestSigmaStatement
            ? route('billing-board.sigma-statement.download', $latestSigmaStatement)
            : null,
        'sigmaImportStart' => route('billing-board.sigma-import.start'),
        'sigmaImportProgressTpl' => route('billing-board.sigma-import.progress', ['run' => '__ID__']),
        'sigmaImportStopTpl' => route('billing-board.sigma-import.stop', ['run' => '__ID__']),
        'paymentsReviewUrl' => url('/billing-claims-audit?view=pay&pk=review'),
    ];
    $pm = $payments; $dp = $deposits;
@endphp

<div class="vx-page bb" x-data="billingBoard(@js($drawerRows), @js($pm['reviews']), @js($meta))" @keydown.escape.window="close()">

  @if(session('billing_import') || session('billing_import_error') || $errors->any())
    <div role="alert"
         class="fixed top-4 left-1/2 -translate-x-1/2 z-[1000] max-w-2xl w-[92%] {{ session('billing_import_error') || $errors->any() ? 'bg-[#dc2626]' : 'bg-[#0F766E]' }} text-white rounded-xl shadow-2xl px-4 py-3 text-[13px] font-medium flex items-start gap-3">
      <span class="flex-1">
        @if($errors->any())
          {{ $errors->first() }}
        @else
          {{ session('billing_import') ?? session('billing_import_error') }}
        @endif
      </span>
      <button type="button" class="opacity-80 hover:opacity-100" onclick="this.parentElement.remove()" aria-label="Dismiss">×</button>
    </div>
  @endif

  {{-- Header --}}
  <div class="bb-head">
    <div class="bb-titlewrap">
      <h1 class="vx-h1">Billing &amp; Claims <button type="button" class="bb-info" @click.stop="info = !info" aria-label="How each program is billed">i</button></h1>
      <p class="bb-sub">Bill each client once a month, after the compliance call is done. <b>{{ $m0($header['outstanding']) }} outstanding</b> across all months ({{ $header['over90'] }} bill{{ $header['over90'] === 1 ? '' : 's' }} over 90 days) · <a href="{{ route('billing-claims-audit.aging') }}">Aging report</a></p>
      <div class="bb-pop" x-show="info" x-cloak @click.outside="info = false">
        <b>How each program is billed</b>
        <ul>
          <li><b>DHS</b> Home Help invoice emailed to the ASW · $27/hr · payment posts in the Sigma Portal.</li>
          <li><b>MICH / ICO</b> 837P through Claim.MD · T1019 · $7.50 per unit (hours × 4, decimals allowed).</li>
          <li><b>DAAA</b> Keyed into Compass monthly · $7.46 per unit.</li>
        </ul>
        <span>An unpaid earlier bill is a warning, never a hold. Missing EVV never blocks a bill. Paid within $5 counts as paid in full.</span>
      </div>
    </div>
    <div class="bb-acts">
      <form method="GET" action="{{ route('billing-claims-audit.index') }}" x-show="view === 'bills'">
        <input type="hidden" name="program" value="{{ $f['program'] !== 'all' ? $f['program'] : '' }}">
        <select name="month" class="bb-sel" onchange="this.form.submit()" aria-label="Service month">
          <option value="all" @selected($f['month'] === 'all')>All months</option>
          @foreach ($months as $mo)
            <option value="{{ $mo['value'] }}" @selected($f['month'] === $mo['value'])>{{ $mo['label'] }}</option>
          @endforeach
        </select>
      </form>
      <a class="bb-btn" href="{{ route('billing-claims-audit.export', array_filter(['period' => $f['month'] !== 'all' ? $f['month'] : null, 'program' => $f['program'] !== 'all' && $f['program'] !== 'DAAA' ? $f['program'] : null])) }}">Export</a>
      <button type="button" class="bb-btn" @click="importOpen = true">Import Sigma report</button>
      <button type="button" class="bb-btn bb-money" @click="askGenerate()">Generate &amp; submit</button>
    </div>
  </div>

  {{-- Views --}}
  <nav class="bb-views">
    <a href="{{ $url(['view' => 'bills', 'pk' => null]) }}" class="{{ $f['view'] === 'bills' ? 'on' : '' }}"><b>Bills</b><small>Build, send, track each bill</small></a>
    <a href="{{ $url(['view' => 'pay', 'tab' => null]) }}" class="{{ $f['view'] === 'pay' ? 'on' : '' }}"><b>Payments @if ($reviews_open)<span class="c r">{{ $reviews_open }} to match</span>@endif</b><small>What came back vs what we billed</small></a>
    <a href="{{ $url(['view' => 'dep', 'tab' => null]) }}" class="{{ $f['view'] === 'dep' ? 'on' : '' }}"><b>Deposits @if ($dp['awaiting_n'])<span class="c a">{{ $dp['awaiting_n'] }}</span>@endif</b><small>Confirm the money hit the bank</small></a>
  </nav>

  {{-- ============================ BILLS ============================ --}}
  @if ($f['view'] === 'bills')
    {{-- Program filter + four clickable numbers (Serenity Cares option A, Sep 28 2026) --}}
    <div class="bb-prog" role="group" aria-label="Program">
        <span class="lbl">Program</span>
        @foreach (['all' => 'All'] + collect($cards)->mapWithKeys(fn ($c) => [$c['key'] => $c['label']])->all() as $pk => $pl)
        <a href="{{ $url(['program' => $pk, 'page' => null]) }}" class="{{ $f['program'] === $pk ? 'on' : '' }}" @if ($f['program'] === $pk) aria-current="true" @endif>{{ $pl }}@if ($pk !== 'all')<em>{{ $cards[$pk]['rate'] }}</em>@endif</a>
        @endforeach
    </div>
    @php
        $kpis = [
            ['rej', 'Rejected', $m0($tiles['rej']), $counts['rej'].' bill'.($counts['rej'] === 1 ? '' : 's').' to fix and resubmit', $counts['rej'] ? 'k-r' : ''],
            ['nb', 'Not billed', number_format($counts['nb']), 'client'.($counts['nb'] === 1 ? '' : 's').' with no bill for '.($target_label ?? 'this month'), $counts['nb'] ? 'k-a' : ''],
            ['ready', 'Ready to send', number_format($counts['ready']), 'built, not sent yet', ''],
            ['wait', 'Awaiting payment', $m0($tiles['wait']), $counts['wait'].' bill'.($counts['wait'] === 1 ? '' : 's').' · '.$tiles['over90'].' over 90 days', 'k-g'],
        ];
    @endphp
    <div class="bb-kpis">
        @foreach ($kpis as [$k, $l, $v, $s, $cls])
        <a href="{{ $url(['tab' => $k, 'page' => null]) }}" class="bb-kpi {{ $cls }} {{ $f['tab'] === $k ? 'on' : '' }}" @if ($f['tab'] === $k) aria-current="true" @endif>
            <span class="l">{{ $l }}</span>
            <span class="v num">{{ $v }}</span>
            <span class="s">{{ $s }}</span>
        </a>
        @endforeach
    </div>

    
@if (count($attention))
      <div class="bb-attn">
        <span class="lbl">Needs attention</span>
        @foreach ($attention as $i => $a)
          @if ($i)<span class="dot">·</span>@endif
          <a href="{{ $a['key'] === 'payrev' ? $url(['view' => 'pay', 'pk' => 'review', 'tab' => null]) : $url(['tab' => 'dup', 'page' => null]) }}"><b>{{ $a['n'] }}</b> {{ $a['text'] }}</a>
        @endforeach
      </div>
    @endif

    <div class="bb-tabs">
      @foreach (\App\Services\Billing\BillingBoardService::TABS as $t)
        <a href="{{ $url(['tab' => $t, 'page' => null]) }}" class="{{ $f['tab'] === $t ? 'on' : '' }}">{{ $tabLabels[$t] }} <span class="c {{ in_array($t, ['rej'], true) && $counts[$t] ? 'r' : (in_array($t, ['nb', 'ready'], true) && $counts[$t] ? 'a' : ($t === 'paid' ? 'g' : '')) }}">{{ number_format($counts[$t]) }}</span></a>
      @endforeach
      @if ($f['tab'] === 'dup')<a href="{{ $url(['tab' => 'dup']) }}" class="on">Billed twice <span class="c">{{ $counts['dup'] }}</span></a>@endif
    </div>

    <form method="GET" action="{{ route('billing-claims-audit.index') }}" class="bb-search">
      @foreach (['month' => $f['month'], 'program' => $f['program'], 'tab' => $f['tab']] as $k => $v)
        @if ($v && $v !== 'all')<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
      @endforeach
      <input type="search" name="q" value="{{ $f['q'] }}" placeholder="Search client or claim #…" aria-label="Search">
    </form>

    <section class="bb-list">
      <div class="bb-lh">
        <h2>{{ $tabLabels[$f['tab']] }} · {{ $f['month'] === 'all' ? 'All months' : \Carbon\Carbon::createFromFormat('!Y-m', $f['month'])->format('F Y') }}{{ $f['program'] !== 'all' ? ' · '.\App\Services\Billing\BillingBoardService::programLabel($f['program']) : '' }}</h2>
        <p>{{ $tabDesc[$f['tab']] }}</p>
        @if ($f['tab'] === 'wait' && $rows->total())
          <button type="button" class="bb-btn sm" @click="askBulk(@js(collect($rows->items())->pluck('id')->implode(',')), {{ count($rows->items()) }})">Request status for these {{ count($rows->items()) }}</button>
        @endif
      </div>
      <div class="bb-tw">
        <table class="bb-t">
          <thead><tr><th>Client</th><th>Hours → billed</th><th>Amount</th><th>Status</th><th class="r">Next step</th></tr></thead>
          <tbody>
            @if ($f['tab'] === 'all' && $nb_rows->count() && ! $f['q'])
              <tr class="sum"><td colspan="4"><b>{{ $nb_rows->count() }} client{{ $nb_rows->count() === 1 ? '' : 's' }} not billed for {{ $target_label }}</b><span>No bill this month yet. Open the list to see why.</span></td><td class="r"><a class="bb-btn sm" href="{{ $url(['tab' => 'nb', 'page' => null]) }}">Show {{ $nb_rows->count() }}</a></td></tr>
            @endif
            @if ($f['tab'] === 'nb')
              @forelse ($nb_rows as $n)
                <tr>
                  <td><div class="nm"><b>{{ $n['name'] }}</b><span><em class="pg {{ strtolower($n['program']) }}">{{ \App\Services\Billing\BillingBoardService::programLabel($n['program']) }}</em>{{ $n['month'] }}</span></div></td>
                  <td><div class="hr"><b class="muted">—</b><span>@if ($n['last_hours'] > 0 || $n['last_amount'] > 0){{ $n['prev_month'] }}: {{ rtrim(rtrim(number_format($n['last_hours'], 2), '0'), '.') }} hrs @else New · not billed in {{ $n['prev_month'] }} @endif</span></div></td>
                  <td><div class="am"><b class="muted">—</b><span>@if ($n['last_amount'] > 0){{ $n['prev_month'] }}: {{ $m2($n['last_amount']) }}@endif</span></div></td>
                  <td><span class="st {{ $n['reason_tone'] ?? 'm' }}">{{ $n['reason'] ?? 'Not billed' }}</span><small class="sub">{{ $n['reason_help'] ?? '' }}</small></td>
                  <td class="r">@if ($n['url'])<a class="bb-btn sm" href="{{ $n['url'] }}">Open chart</a>@endif</td>
                </tr>
              @empty
                <tr><td colspan="5" class="empty"><b>Every client has a bill for this month.</b></td></tr>
              @endforelse
            @else
              @forelse ($rows as $r)
                <tr class="row" @click="open({{ $r['id'] }})">
                  <td><div class="nm"><b>{{ $r['name'] }}</b><span><em class="pg {{ strtolower($r['program']) }}">{{ $r['program_label'] }}</em>{{ $r['month'] }}{{ $r['payer'] ? ' · '.$r['payer'] : '' }}</span></div></td>
                  <td><div class="hr">
                    <b>{{ $r['hours'] !== null ? rtrim(rtrim(number_format($r['hours'], 2), '0'), '.').' hrs' : '—' }}</b>
                    <span>{{ $r['units'] !== null ? rtrim(rtrim(number_format($r['units'], 2), '0'), '.').' units × $'.number_format($r['unit_rate'], 2) : ($r['days'] ?: 'Hourly · $'.number_format($r['rate'], 2)) }}</span>
                  </div></td>
                  <td><div class="am"><b>{{ $m2($r['amount']) }}</b><span>{{ $r['claim'] }}</span></div></td>
                  <td>
                    <span class="st {{ $tone[$r['key']] }}">{{ $statusText[$r['key']] }}</span>
                    <small class="sub">{{ $r['sub'] }}</small>
                    @foreach ($r['chips'] as $chip)@if (! empty($chip['url']))<a class="chip {{ $chip['tone'] }}" href="{{ $chip['url'] }}" title="{{ $chip['tip'] }}" @click.stop style="text-decoration:none">{{ $chip['text'] }}</a>@else<span class="chip {{ $chip['tone'] }}" title="{{ $chip['tip'] }}">{{ $chip['text'] }}</span>@endif @endforeach
                  </td>
                  <td class="r" @click.stop>
                    @switch($r['key'])
                      @case('ready')
                        @if ($r['duplicate'] && ! $r['duplicate_override'])
                          <button type="button" class="bb-btn sm" @click="open({{ $r['id'] }})">Review duplicate</button>
                        @elseif ($r['blocked'])
                          <button type="button" class="bb-btn sm" @click="open({{ $r['id'] }})">Fix first</button>
                        @elseif ($r['program'] === 'DAAA')
                          <button type="button" class="bb-btn sm" @click="open({{ $r['id'] }})">Open</button>
                        @else
                          <button type="button" class="bb-btn sm bb-money" @click="askSend({{ $r['id'] }})">{{ $sendLabel($r) }}</button>
                        @endif
                        @break
                      @case('rej') <button type="button" class="bb-btn sm pri" @click="open({{ $r['id'] }})">Fix &amp; resubmit</button> @break
                      @case('wait') <button type="button" class="bb-btn sm" @click="askRequest({{ $r['id'] }})">{{ $r['requested'] ? 'Ask again' : 'Request status' }}</button> @break
                      @default <button type="button" class="bb-btn sm" @click="open({{ $r['id'] }})">View</button>
                    @endswitch
                    <a class="bb-kebab" href="{{ $r['urls']['show'] }}" title="Open full claim page" aria-label="Open full claim page">⋯</a>
                  </td>
                </tr>
              @empty
                <tr><td colspan="5" class="empty"><b>Nothing here.</b> {{ $f['q'] ? 'No match for "'.$f['q'].'".' : 'Try All.' }}</td></tr>
              @endforelse
            @endif
          </tbody>
        </table>
      </div>
      @if ($f['tab'] !== 'nb' && $rows->hasPages())<div class="bb-pager">{{ $rows->links() }}</div>@endif
    </section>
  @endif

  {{-- ============================ PAYMENTS ============================ --}}
  @if ($f['view'] === 'pay')
    <div class="bb-srcs">
      <div class="src {{ $pm['sources']['claimmd_connected'] ? '' : 'off' }}">
        <i></i><div><b>Claim.MD · EOBs sync automatically</b>
        <span>{{ $pm['sources']['claimmd_connected'] ? 'MICH / ICO and DAAA payments (835) post to their bills on their own · last sync '.($pm['sources']['claimmd_last'] ?: 'not yet') : 'Not connected. Add the Claim.MD account key in Settings → Integrations to turn on EOB sync.' }}</span></div>
        @if ($pm['sources']['claimmd_connected'])
          <form method="POST" action="{{ route('billing-claims-audit.refresh-claimmd-status') }}">@csrf<button class="bb-btn sm">Check now</button></form>
        @endif
      </div>
      <div class="src">
        <i></i><div><b>Sigma Portal · reports imported by the agent</b>
        <span>DHS remittances are matched to bills · last import {{ $pm['sources']['sigma_last'] ?: 'not yet' }}</span></div>
        <button type="button" class="bb-btn sm" @click="importOpen = true">Import report</button>
      </div>
      <a class="src {{ $pm['counts']['review'] ? 'warn' : '' }}" href="{{ $url(['view' => 'pay', 'pk' => 'review', 'tab' => null]) }}">
        <i></i><div><b>{{ $pm['counts']['review'] }} couldn't be matched</b><span>{{ $pm['counts']['review'] ? 'Review and pick the right bill' : 'Everything matched on its own' }}</span></div>
      </a>
    </div>

    @php $t = $pm['tiles']; @endphp
    <div class="bb-tiles">
      <div class="tile t-b"><span>Billed</span><b>{{ $m0($t['billed']) }}</b><small>{{ number_format($t['billed_n']) }} bills</small></div>
      <a class="tile t-g {{ $pm['pk'] === 'full' ? 'on' : '' }}" href="{{ $url(['view' => 'pay', 'pk' => 'full', 'tab' => null, 'pm' => $pm['pm'], 'pp' => $pm['pp']]) }}"><span>Received</span><b>{{ $m0($t['received']) }}</b><small>{{ number_format($t['full_n']) }} paid in full</small></a>
      <div class="tile t-o"><span>Not yet paid</span><b>{{ $m0($t['open']) }}</b><small>{{ number_format($t['open_n']) }} bills awaiting</small></div>
      <a class="tile t-r {{ $pm['pk'] === 'under' ? 'on' : '' }}" href="{{ $url(['view' => 'pay', 'pk' => 'under', 'tab' => null, 'pm' => $pm['pm'], 'pp' => $pm['pp']]) }}"><span>Underpaid</span><b>{{ $m0($t['under']) }}</b><small>{{ $t['under_n'] }} short</small></a>
      <a class="tile t-a {{ $pm['pk'] === 'over' ? 'on' : '' }}" href="{{ $url(['view' => 'pay', 'pk' => 'over', 'tab' => null, 'pm' => $pm['pm'], 'pp' => $pm['pp']]) }}"><span>Overpaid</span><b>+{{ $m0($t['over']) }}</b><small>{{ $t['over_n'] }} over</small></a>
    </div>
    @if ($t['billed'] > 0)
      @php $open = max(0, $t['billed'] - $t['received']); @endphp
      <div class="bb-stand">
        <div class="hd"><span class="eyebrow">Where the billed dollars stand</span><span>Collected <b>{{ number_format(100 * $t['received'] / max(1, $t['billed'])) }}%</b> · {{ $m0($t['received']) }} of {{ $m0($t['billed']) }}</span></div>
        <div class="bar"><i class="k-paid" style="flex: {{ max(0, $t['received']) }}"></i><i class="k-wait" style="flex: {{ $t['open'] }}"></i><i class="k-rej" style="flex: {{ abs($t['under']) }}"></i><i class="k-ready" style="flex: {{ $t['over'] }}"></i></div>
        <div class="lg"><span><i class="k-paid"></i>Received</span><span><i class="k-wait"></i>Not yet paid</span><span><i class="k-rej"></i>Underpaid</span><span><i class="k-ready"></i>Overpaid</span></div>
      </div>
    @endif

    <div class="bb-pfil">
      <div class="bb-seg">
        @foreach (['review' => "Couldn't match", 'under' => 'Underpaid', 'over' => 'Overpaid', 'full' => 'Paid in full'] as $k => $lbl)
          <a href="{{ $url(['view' => 'pay', 'pk' => $k, 'tab' => null, 'pm' => $pm['pm'], 'pp' => $pm['pp']]) }}" class="{{ $pm['pk'] === $k ? 'on' : '' }}">{{ $lbl }} <span class="c {{ in_array($k, ['review', 'under'], true) && $pm['counts'][$k] ? 'r' : ($k === 'over' && $pm['counts'][$k] ? 'a' : '') }}">{{ number_format($pm['counts'][$k]) }}</span></a>
        @endforeach
      </div>
      <form method="GET" action="{{ route('billing-claims-audit.index') }}" class="bb-inline">
        <input type="hidden" name="view" value="pay"><input type="hidden" name="pk" value="{{ $pm['pk'] }}">
        <select name="pm" class="bb-sel" onchange="this.form.submit()" aria-label="Month">
          <option value="all" @selected($pm['pm'] === 'all')>All months</option>
          @foreach ($months as $mo)<option value="{{ $mo['value'] }}" @selected($pm['pm'] === $mo['value'])>{{ $mo['label'] }}</option>@endforeach
        </select>
        <select name="pp" class="bb-sel" onchange="this.form.submit()" aria-label="Program">
          <option value="all" @selected($pm['pp'] === 'all')>All programs</option>
          <option value="DHS" @selected($pm['pp'] === 'DHS')>DHS</option>
          <option value="DAAA" @selected($pm['pp'] === 'DAAA')>DAAA</option>
          <option value="MICH" @selected($pm['pp'] === 'MICH')>MICH / ICO</option>
        </select>
      </form>
    </div>

    <section class="bb-list">
      @if ($pm['pk'] === 'review')
        <div class="bb-lh"><h2>Couldn't match</h2><p>Remittance lines (Claim.MD ERA or Wednesday Sigma/DHS CSV) that didn’t uniquely match one bill. Monthly bills are created by Serenity Cares billing — not by caregivers or the CSV upload. Pick the right bill once; the name is remembered for next time.</p></div>
        <div class="bb-tw"><table class="bb-t">
          <thead><tr><th>Source</th><th>What came in</th><th>Amount</th><th>Why it wasn't matched</th><th class="r">Next step</th></tr></thead>
          <tbody>
            @forelse ($pm['reviews'] as $rv)
              <tr class="row" @click="openReview({{ $rv['id'] }})">
                <td><div class="nm"><b>{{ $rv['source'] }}</b><span>{{ $rv['reference'] ?: 'No reference' }} · {{ $rv['created'] }}</span></div></td>
                <td>{{ $rv['came'] }}@if ($rv['period'])<div class="muted small">{{ $rv['period'] }}</div>@endif</td>
                <td class="num">{{ $m2($rv['amount']) }}</td>
                <td><span class="st a">{{ $rv['reason'] }}</span></td>
                <td class="r" @click.stop><button type="button" class="bb-btn sm pri" @click="openReview({{ $rv['id'] }})">Match</button></td>
              </tr>
            @empty
              <tr><td colspan="5" class="empty"><b>Nothing to match.</b> Every payment that came in found its bill.</td></tr>
            @endforelse
          </tbody>
        </table></div>
      @else
        <div class="bb-lh"><h2>{{ ['under' => 'Underpaid', 'over' => 'Overpaid', 'full' => 'Paid in full'][$pm['pk']] }}</h2>
          <p>{{ ['under' => 'Paid more than $5 less than billed. Each stays here until you settle it: ask the ASW, carry to next month, apply in Payroll, or write off. Caregiver pay never changes automatically.', 'over' => 'Paid more than $5 over the bill. Check it isn\'t meant for another month or client, then accept it.', 'full' => 'Paid within $5 of the bill. Confirm the deposit on Deposits.'][$pm['pk']] }}</p></div>
        <div class="bb-tw"><table class="bb-t">
          <thead><tr><th>Client</th><th>Hours billed → paid</th><th>Billed</th><th>Paid</th><th>Difference</th><th class="r">Next step</th></tr></thead>
          <tbody>
            @forelse ($pm['list'] as $r)
              <tr class="row" @click="open({{ $r['id'] }}, 'variance')">
                <td><div class="nm"><b>{{ $r['name'] }}</b><span><em class="pg {{ strtolower($r['program']) }}">{{ $r['program_label'] }}</em>{{ $r['month'] }}{{ $r['paid_on'] ? ' · paid '.$r['paid_on'] : '' }}</span></div></td>
                <td><div class="hr"><b>{{ $r['hours'] !== null ? rtrim(rtrim(number_format($r['hours'], 2), '0'), '.') : '—' }} → {{ $r['paid_hours'] !== null ? rtrim(rtrim(number_format($r['paid_hours'], 2), '0'), '.') : '?' }} hrs</b>
                  <span class="{{ $r['paid_hours'] !== null && $r['hours'] - $r['paid_hours'] > 1 ? 'cut' : '' }}">{{ $r['paid_hours'] !== null ? rtrim(rtrim(number_format($r['hours'] - $r['paid_hours'], 2), '0'), '.').' hrs not paid' : 'Paid hours not on the remittance' }}</span></div></td>
                <td class="num">{{ $m2($r['amount']) }}</td>
                <td class="num">{{ $m2($r['paid']) }}</td>
                <td><span class="diff {{ ($r['variance'] ?? 0) < 0 ? 'neg' : 'pos' }}">{{ $r['variance'] !== null ? (($r['variance'] > 0 ? '+' : '').$m2($r['variance'])) : '—' }}</span>@if ($r['variance_resolution'] === 'ask_asw')<small class="sub">Asked the ASW</small>@endif</td>
                <td class="r" @click.stop><button type="button" class="bb-btn sm" @click="open({{ $r['id'] }}, 'variance')">{{ $pm['pk'] === 'full' ? 'View' : 'Settle' }}</button></td>
              </tr>
            @empty
              <tr><td colspan="6" class="empty"><b>Nothing here{{ $pm['pp'] !== 'all' || $pm['pm'] !== 'all' ? ' for this filter' : '' }}.</b>{{ $pm['pk'] === 'under' ? ' No bill is short by more than $5.' : '' }}</td></tr>
            @endforelse
          </tbody>
        </table></div>
      @endif
    </section>
  @endif

  {{-- ============================ DEPOSITS ============================ --}}
  @if ($f['view'] === 'dep')
    <div class="bb-dsum">
      <div class="big">{{ $m2($dp['awaiting_total']) }}<small>Waiting for the bank · {{ $dp['awaiting_n'] }} check{{ $dp['awaiting_n'] === 1 ? '' : 's' }} / EFT{{ $dp['awaiting_n'] === 1 ? '' : 's' }}{{ $dp['oldest'] !== null ? ' · oldest '.$dp['oldest'].' days' : '' }}</small></div>
      <div class="sep"></div>
      <div class="big g">{{ $m2($dp['today_total']) }}<small>Confirmed today · {{ $dp['today_n'] }} line{{ $dp['today_n'] === 1 ? '' : 's' }}</small></div>
      <div class="sep"></div>
      <div class="big g">{{ $m2($dp['confirmed_total']) }}<small>Confirmed to date · {{ $dp['confirmed_n'] }} line{{ $dp['confirmed_n'] === 1 ? '' : 's' }}</small></div>
    </div>

    <div class="bb-bank">
      <div class="logo">BofA</div>
      <div class="txt">
        @if ($dp['bank']['connected'])
          <b>{{ $dp['bank']['institution'] }} · connected through Plaid</b><span>Deposits and withdrawals sync automatically · last sync {{ $dp['bank']['last_synced'] ?: 'pending' }}</span>
        @elseif ($dp['bank']['plaid_configured'])
          <b>Bank of America · ready to connect</b><span>Connect once through Plaid (read-only). Every deposit and withdrawal flows in on its own.</span>
        @else
          <b>Bank of America · not connected</b><span>Plaid isn't set up yet. Until then, import a statement (CSV from Bank of America) to match deposits. {{ $dp['bank']['imported_n'] ? $dp['bank']['imported_n'].' transactions on file · last import '.$dp['bank']['last_import'].'.' : '' }}</span>
        @endif
      </div>
      <div class="acts">
        @if ($dp['bank']['connected'])
          <form method="POST" action="{{ route('billing-board.plaid-sync') }}">@csrf<button class="bb-btn sm">Sync now</button></form>
        @elseif ($dp['bank']['plaid_configured'])
          <button type="button" class="bb-btn sm pri" @click="connectPlaid()">Connect Bank of America</button>
        @endif
        <form method="POST" action="{{ route('billing-board.bank-import') }}" enctype="multipart/form-data" class="bb-upl">@csrf
          <label class="bb-btn sm">Import statement<input type="file" name="statement" accept=".csv,text/csv" onchange="this.form.submit()"></label>
        </form>
      </div>
    </div>

    <p class="bb-rule"><b>Nothing is marked received without your click.</b> A paid EOB or Sigma advice isn't money in the bank until the deposit shows up. Red = 14+ days. Tracking payments from {{ $dp['start'] }}.</p>

    <div class="bb-tabs">
      <a href="{{ $url(['view' => 'dep', 'dt' => 'wait', 'tab' => null]) }}" class="{{ $dp['dt'] === 'wait' ? 'on' : '' }}">Awaiting bank confirmation <span class="c a">{{ $dp['awaiting_n'] }}</span></a>
      <a href="{{ $url(['view' => 'dep', 'dt' => 'done', 'tab' => null]) }}" class="{{ $dp['dt'] === 'done' ? 'on' : '' }}">Confirmed <span class="c g">{{ $dp['confirmed_n'] }}</span></a>
    </div>

    <section class="bb-list">
      @if ($dp['dt'] === 'wait')
        @forelse ($dp['groups'] as $g)
          <div class="bb-ck" x-data="{ o: false }" :class="o && 'open'">
            <div class="h" @click="o = !o">
              <svg class="tw" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M9 6l6 6-6 6"/></svg>
              <div class="nm"><b>{{ $g['label'] }}</b><span>{{ $g['program'] }} · paid {{ $g['paid_on'] ?: 'date not recorded' }}</span></div>
              <span class="muted small hm">{{ $g['count'] }} patient{{ $g['count'] === 1 ? '' : 's' }}</span>
              <b class="num">{{ $m2($g['total']) }}</b>
              <span class="age {{ $g['late'] ? 'r' : '' }}">{{ $g['age'] !== null ? $g['age'].' days' : 'no date' }}</span>
              <button type="button" class="bb-btn sm pri" @click.stop="askDeposit(@js($g['key']), @js($g['label']), {{ $g['total'] }}, {{ $g['count'] }}, @js($g['match']))">Confirm</button>
            </div>
            <div class="b">
              @if ($g['match'])<div class="mt">✓ Possible match: {{ $g['match']['text'] }}</div>@elseif ($dp['bank']['connected'] || $dp['bank']['imported_n'])<div class="mt no">No matching bank deposit yet.</div>@endif
              @foreach ($g['lines'] as $ln)
                <div class="ln">{{ $ln['name'] }} <em>{{ $ln['month'] }}</em>@if ($ln['note'])<span class="chip warn">{{ $ln['note'] }}</span>@endif<span class="num">{{ $m2($ln['amount']) }}</span></div>
              @endforeach
            </div>
          </div>
        @empty
          <div class="empty pad"><b>Nothing waiting.</b> Every payment since {{ $dp['start'] }} has been confirmed.</div>
        @endforelse
      @else
        <div class="bb-tw"><table class="bb-t">
          <thead><tr><th>Check / EFT</th><th>Program</th><th>Patients</th><th>Amount</th><th>Confirmed</th></tr></thead>
          <tbody>
            @forelse ($dp['confirmed_groups'] as $g)
              <tr><td><b>{{ $g['label'] }}</b></td><td>{{ $g['program'] }}</td><td>{{ $g['count'] }}</td><td class="num">{{ $m2($g['total']) }}</td><td>{{ $g['when'] }}</td></tr>
            @empty
              <tr><td colspan="5" class="empty"><b>Nothing confirmed yet.</b></td></tr>
            @endforelse
          </tbody>
        </table></div>
      @endif
    </section>
  @endif

  {{-- ============================ Drawer ============================ --}}
  <div class="bb-scrim" x-show="drawer || review" x-cloak @click="close()"></div>
  <aside class="bb-drawer" x-show="drawer || review" x-cloak x-transition.opacity>
    {{-- Bill drawer --}}
    <template x-if="drawer">
      <div class="in">
        <div class="dh">
          <div><h3 x-text="drawer.name + ' · ' + drawer.month"></h3><p x-text="[drawer.program_label, drawer.payer, drawer.claim, drawer.caregiver ? 'caregiver ' + drawer.caregiver : null].filter(Boolean).join(' · ')"></p></div>
          <button type="button" class="dx" @click="close()" aria-label="Close">×</button>
        </div>
        <div class="db">
          <div class="hero">
            <div><span>Billed</span><b x-text="money(drawer.amount)"></b></div>
            <div><span>Paid</span><b x-text="drawer.paid > 0 ? money(drawer.paid) : '—'"></b><small x-show="drawer.paid_on" x-text="drawer.paid_on"></small></div>
            <div><span>Difference</span><b :class="drawer.variance !== null && drawer.variance < -5 ? 'neg' : ''" x-text="drawer.variance !== null ? money(drawer.variance, true) : '—'"></b></div>
          </div>

          <template x-if="drawer.key === 'rej'"><div class="note crit"><b>Rejected.</b> <span x-text="drawer.rejection ? drawer.rejection : 'No reason recorded. Add it below from the Sigma posting or EOB, fix the bill, then resubmit.'"></span></div></template>
          <template x-if="drawer.key === 'rej' && !drawer.deduction">
            <details class="sec cantfix">
              <summary><b>Can't fix this rejection?</b> <span>Charge it back to the caregiver or close it as a loss</span></summary>
              <form method="POST" :action="drawer.urls.settle" x-data="{ res: drawer.caregiver_active ? 'caregiver_deduct' : 'caregiver_repay' }">
                <input type="hidden" name="_token" :value="meta.csrf">
                <label class="opt" :class="!drawer.caregiver_active && 'off'"><input type="radio" name="resolution" value="caregiver_deduct" x-model="res" :disabled="!drawer.caregiver_active"><div><b>Caregiver owes it · deduct from next month's hours</b><span x-text="drawer.caregiver_active ? 'Automatic. Carries into later months until it\'s paid off.' : 'Caregiver is no longer active.'"></span></div></label>
                <label class="opt"><input type="radio" name="resolution" value="caregiver_repay" x-model="res"><div><b>Request repayment from the caregiver</b><span>Someone confirms it was received before it's closed</span></div></label>
                <label class="opt"><input type="radio" name="resolution" value="write_off" x-model="res"><div><b>Write it off as a loss</b><span>Closes the bill; logged as a loss</span></div></label>
                <label class="opt" x-show="drawer.program === 'DHS'"><input type="radio" name="resolution" value="ask_asw" x-model="res"><div><b>Ask the ASW first</b><span>Status email; the bill stays in Rejected</span></div></label>
                <label class="hrs" x-show="res === 'caregiver_deduct' || res === 'caregiver_repay'">Hours the caregiver owes<input type="number" step="0.01" min="0.01" name="hours" class="inp" :value="drawer.owed_hours" :disabled="!(res === 'caregiver_deduct' || res === 'caregiver_repay')"></label>
                <input name="note" class="inp" placeholder="Why it can't be fixed">
                <button class="bb-btn pri">Save</button>
              </form>
            </details>
          </template>
          <template x-if="drawer.deduction">
            <div class="note" :class="drawer.deduction.active ? 'warn' : 'ok'">
              <b x-text="drawer.deduction.label"></b>
              <span x-text="' · ' + drawer.deduction.hours + ' hrs owed' + (drawer.deduction.method === 'payroll' ? ', ' + drawer.deduction.applied + ' taken from payroll so far, ' + drawer.deduction.remaining + ' left' : '')"></span>
              <div class="ovr" x-show="drawer.deduction.status === 'repayment_requested'">
                <form method="POST" :action="drawer.deduction.urls.repaid"><input type="hidden" name="_token" :value="meta.csrf"><button class="bb-btn sm pri">Repayment received</button></form>
                <form method="POST" :action="drawer.deduction.urls.payroll" x-show="drawer.caregiver_active"><input type="hidden" name="_token" :value="meta.csrf"><button class="bb-btn sm">Take it from pay instead</button></form>
                <form method="POST" :action="drawer.deduction.urls.write_off"><input type="hidden" name="_token" :value="meta.csrf"><button class="bb-btn sm">Write off</button></form>
              </div>
            </div>
          </template>
          <template x-if="drawer.earlier"><div class="note warn"><b>Earlier bill unpaid:</b> <span x-text="drawer.earlier.label"></span>. Send this bill anyway; chase the old one. <a :href="drawer.earlier.url">Open it</a></div></template>
          <template x-if="drawer.blocked"><div class="note crit"><b>Needs a fix before sending:</b> the authorization is missing, expired or exceeded. Update it on the client's chart, then refresh the bill on the full claim page.</div></template>

          <template x-if="drawer.duplicate">
            <div class="note warn">
              <b>Billed twice this month by the same caregiver.</b>
              <span x-show="!drawer.duplicate_override">Blocked as a duplicate. To resend a corrected bill, override with a reason (logged).</span>
              <span x-show="drawer.duplicate_override" x-text="'Override on file: ' + drawer.duplicate_override"></span>
              <form method="POST" :action="drawer.urls.override" x-show="!drawer.duplicate_override" class="ovr">
                <input type="hidden" name="_token" :value="meta.csrf">
                <input name="reason" required minlength="5" placeholder="Why this second bill is correct (e.g. corrected resend)">
                <button class="bb-btn sm">Override</button>
              </form>
            </div>
          </template>

          {{-- Variance (Payments) --}}
          <template x-if="kind === 'variance' && drawer.variance_key === 'under' && !drawer.deduction">
            <form method="POST" :action="drawer.urls.settle" class="sec" x-data="{ res: 'ask_asw' }">
              <input type="hidden" name="_token" :value="meta.csrf">
              <div class="note crit" x-show="drawer.paid_hours !== null"><b x-text="(drawer.hours - drawer.paid_hours).toFixed(2) + ' hours not paid (' + money(Math.abs(drawer.variance)) + ').'"></b> DHS paid fewer hours than billed. Check the Time/Task sheet and the check-in.</div>
              <span class="eyebrow">How do you want to settle the difference?</span>
              <label class="opt"><input type="radio" name="resolution" value="ask_asw" x-model="res"><div><b>Ask the ASW to pay the difference</b><span>Status email with the invoice and the Sigma line; stays under review until paid</span></div></label>
              <label class="opt"><input type="radio" name="resolution" value="carry_forward" x-model="res"><div><b>Carry it to next month</b><span>Recorded as owed on this client</span></div></label>
              <label class="opt" :class="!drawer.caregiver_active && 'off'"><input type="radio" name="resolution" value="caregiver_deduct" x-model="res" :disabled="!drawer.caregiver_active"><div><b>Caregiver owes it · deduct from next month's hours</b><span x-text="drawer.caregiver_active ? 'Comes off ' + (drawer.caregiver || 'the caregiver') + '\'s next payroll hours automatically; anything that doesn\'t fit carries to the month after. Shows on the caregiver and client charts.' : 'Caregiver is no longer active: request repayment or write it off.'"></span></div></label>
              <label class="opt"><input type="radio" name="resolution" value="caregiver_repay" x-model="res"><div><b>Request repayment from the caregiver</b><span>The caregiver is asked to pay it back; someone confirms it was received</span></div></label>
              <label class="opt"><input type="radio" name="resolution" value="write_off" x-model="res"><div><b>Write it off as a loss</b><span>Closes the bill; logged as a loss with your note</span></div></label>
              <label class="hrs" x-show="res === 'caregiver_deduct' || res === 'caregiver_repay'">Hours the caregiver owes<input type="number" step="0.01" min="0.01" name="hours" class="inp" :value="drawer.owed_hours" :disabled="!(res === 'caregiver_deduct' || res === 'caregiver_repay')"></label>
              <input name="note" class="inp" placeholder="Note (e.g. Time/Task sheet caps at 56.5 hrs)">
              <p class="muted small">Caregiver pay only changes if you pick "Caregiver owes it".</p>
              <button class="bb-btn pri">Save</button>
            </form>
          </template>
          <template x-if="kind === 'variance' && drawer.variance_key === 'over'">
            <form method="POST" :action="drawer.urls.settle" class="sec">
              <input type="hidden" name="_token" :value="meta.csrf"><input type="hidden" name="resolution" value="accept_over">
              <div class="note warn">Paid <b x-text="money(drawer.variance)"></b> more than billed. Make sure it isn't a payment meant for another month or client.</div>
              <input name="note" class="inp" placeholder="Note">
              <button class="bb-btn pri">Accept overpayment</button>
            </form>
          </template>

          <div class="sec" x-show="['ready', 'rej'].includes(drawer.key)">
            <span class="eyebrow">Before sending</span>
            <div class="chk"><i class="ok">✓</i>Check-in for the month <em>linked when the bill is built</em></div>
            <div class="chk"><i :class="drawer.blocked ? 'no' : 'ok'" x-text="drawer.blocked ? '×' : '✓'"></i><span x-text="'Authorization ' + (drawer.auth || 'on file')"></span></div>
            <div class="chk"><i :class="drawer.earlier ? 'wa' : 'ok'" x-text="drawer.earlier ? '!' : '✓'"></i><span x-text="drawer.earlier ? 'Earlier bill unpaid (warning only)' : 'No unpaid earlier bill'"></span></div>
          </div>

          <div class="sec">
            <span class="eyebrow">Bill</span>
            <table class="bl"><tbody>
              <tr><td x-text="drawer.program === 'DHS' ? 'Home Help · hourly' : 'T1019 · personal care, 15 min'"></td>
                  <td class="num" x-text="drawer.units !== null ? drawer.units + ' units' : (drawer.hours + ' hrs')"></td>
                  <td class="num" x-text="drawer.units !== null ? '$' + Number(drawer.unit_rate).toFixed(2) + ' / unit' : '$' + Number(drawer.rate).toFixed(2) + ' / hr'"></td>
                  <td class="num" x-text="money(drawer.amount)"></td></tr>
              <tr class="ft" x-show="drawer.units !== null"><td colspan="3" x-text="drawer.hours + ' hrs × 4 = ' + drawer.units + ' units'"></td><td class="num" x-text="money(drawer.amount)"></td></tr>
            </tbody></table>
          </div>

          <div class="sec" x-show="drawer.key === 'wait'">
            <span class="eyebrow">Payment status</span>
            <div class="kv"><div><span>Automatic follow-up</span><b x-text="'AI asks ' + (drawer.program === 'DHS' ? 'the ASW by email' : 'Claim.MD') + ' at 14, 30, 45 and 60 days'"></b></div>
              <div><span>Last request</span><b x-text="drawer.requested ? drawer.requested + ' (' + drawer.request_count + ' so far)' : 'None yet'"></b></div></div>
            <form method="POST" :action="drawer.urls.set" class="grid2" x-data="{ s: 'processing' }">
              <input type="hidden" name="_token" :value="meta.csrf">
              <label>Set status<select name="status" x-model="s"><option value="processing">Still processing</option><option value="paid">Paid</option><option value="partial">Partially paid</option><option value="denied">Denied</option><option value="needs_info">Needs info from us</option></select></label>
              <label>Reply date<input type="date" name="reply_date" :max="new Date().toISOString().slice(0,10)"></label>
              <label x-show="s === 'paid' || s === 'partial'">Amount paid<input type="number" step="0.01" min="0" name="paid_amount" :required="s === 'paid' || s === 'partial'"></label>
              <label class="full">What they said<input name="note" placeholder="e.g. ASW says posting Friday"></label>
              <button class="bb-btn">Save status</button>
            </form>
          </div>

          <div class="sec">
            <span class="eyebrow">Progress</span>
            <ul class="tl">
              <li class="done"><i></i><div>Built</div><small x-text="drawer.claim || ''"></small></li>
              <li :class="drawer.submitted ? 'done' : 'now'"><i></i><div x-text="drawer.program === 'DHS' ? 'Emailed to ASW' : (drawer.program === 'DAAA' ? 'Keyed in Compass' : 'Submitted to Claim.MD')"></div><small x-text="drawer.submitted || 'Not sent'"></small></li>
              <li :class="drawer.key === 'paid' ? 'done' : (drawer.key === 'wait' ? 'now' : (drawer.key === 'rej' ? 'now bad' : ''))"><i></i><div x-text="drawer.key === 'rej' ? 'Rejected' : 'Paid'"></div><small x-text="drawer.paid_on || '—'"></small></li>
              <li :class="drawer.deposit ? 'done' : (drawer.key === 'paid' ? 'now' : '')"><i></i><div>Deposit confirmed</div><small x-text="drawer.deposit || '—'"></small></li>
            </ul>
          </div>
        </div>
        <div class="df">
          <a class="bb-btn" :href="drawer.urls.show">Full claim page</a>
          <template x-if="drawer.has_pdf"><a class="bb-btn" :href="drawer.urls.pdf">PDF</a></template>
          <template x-if="!drawer.has_pdf">
            <span class="bb-btn" style="opacity:.65;cursor:default;pointer-events:none" title="Paying a DHS claim does not attach a per-claim PDF. Remittance advice is stored separately.">No claim PDF</span>
          </template>
          <template x-if="!drawer.has_pdf && drawer.program === 'DHS' && meta.statementUrl">
            <a class="bb-btn" :href="meta.statementUrl">Remittance PDF</a>
          </template>
          <template x-if="drawer.key === 'ready' && !drawer.blocked && !(drawer.duplicate && !drawer.duplicate_override) && drawer.program !== 'DAAA'"><button type="button" class="bb-btn bb-money" @click="askSend(drawer.id)" x-text="drawer.program === 'DHS' ? 'Email to ASW' : 'Submit to Claim.MD'"></button></template>
          <template x-if="drawer.key === 'rej'"><button type="button" class="bb-btn pri" @click="askSend(drawer.id, true)">Resubmit</button></template>
          <template x-if="drawer.key === 'wait'"><button type="button" class="bb-btn pri" @click="askRequest(drawer.id)">Request status now</button></template>
          <template x-if="drawer.key === 'paid' && !drawer.deposit"><a class="bb-btn pri" href="{{ $url(['view' => 'dep', 'tab' => null]) }}">Confirm deposit</a></template>
        </div>
      </div>
    </template>

    {{-- Review drawer --}}
    <template x-if="review">
      <form method="POST" :action="review.link_url" class="in">
        <input type="hidden" name="_token" :value="meta.csrf">
        <div class="dh"><div><h3>Match a payment</h3><p x-text="review.source + (review.reference ? ' · ' + review.reference : '')"></p></div><button type="button" class="dx" @click="close()" aria-label="Close">×</button></div>
        <div class="db">
          <div class="hero two"><div><span>What came in</span><b x-text="money(review.amount)"></b><small x-text="review.came"></small></div><div><span>Why it wasn't matched</span><b class="sm" x-text="review.reason"></b><small x-text="review.period || ''"></small></div></div>
          <span class="eyebrow">Which bill is it?</span>
          <template x-for="(c, i) in review.candidates" :key="c.id">
            <label class="opt"><input type="radio" name="bill_id" :value="c.id" :checked="i === 0" required><div><b x-text="c.label"></b><span x-text="c.detail"></span></div></label>
          </template>
          <label class="opt"><input type="radio" name="bill_id" value="" x-ref="other"><div><b>Another bill</b><span>Enter the bill number from the Bills list (shown on the full claim page URL)</span><input type="number" class="inp" placeholder="Bill #" @input="$refs.other.value = $event.target.value; $refs.other.checked = true"></div></label>
          <label class="remember"><input type="checkbox" name="remember" value="1" checked> Remember this name for next time</label>
          <div class="note ok">Once linked, the payment posts to that bill and paid, underpaid or overpaid is worked out automatically.</div>
        </div>
        <div class="df">
          <button type="submit" class="bb-btn" :formaction="review.dismiss_url" formnovalidate>Not ours</button>
          <button type="submit" class="bb-btn pri">Link to bill</button>
        </div>
      </form>
    </template>
  </aside>

  {{-- Confirm dialog (all sends / money actions go through here) --}}
  <div class="bb-confirm" x-show="confirm" x-cloak>
    <form method="POST" :action="confirm && confirm.action" class="box" @click.outside="confirm = null">
      <input type="hidden" name="_token" :value="meta.csrf">
      <template x-for="(v, k) in (confirm ? confirm.fields : {})" :key="k"><input type="hidden" :name="k" :value="v"></template>
      <h3 x-text="confirm && confirm.title"></h3>
      <p x-text="confirm && confirm.text"></p>
      <ul><template x-for="it in (confirm ? confirm.items : [])" :key="it"><li x-text="it"></li></template></ul>
      <div class="row2"><button type="button" class="bb-btn" @click="confirm = null">Cancel</button><button type="submit" class="bb-btn" :class="confirm && confirm.money ? 'bb-money' : 'pri'" x-text="confirm && confirm.label"></button></div>
    </form>
  </div>

  {{-- Import Sigma report (async progress, Drive-sync style) --}}
  <div class="bb-confirm" x-show="importOpen" x-cloak
       @keydown.escape.window="if (importOpen && (!importRunning || importStopping || importProgress.done)) dismissSigmaImport()">
    <div class="box" style="max-width:28rem" @click.outside="if (!importRunning || importStopping || importProgress.done) dismissSigmaImport()">
      <h3>Import a Sigma report</h3>
      <template x-if="!importRunning">
        <div>
          <p>Upload the Sigma (DHS) remittance as CSV or Excel (the Wednesday Checks/EFT export). Bills already exist from monthly billing; this file only posts payments. Lines that don’t uniquely match one bill go to Payments → Couldn’t match. Normally the agent posts via API.</p>
          <input type="file" x-ref="sigmaFile" accept=".csv,.txt,.xlsx,.xls,text/csv,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" class="inp" @change="importError = ''">
          <p x-show="importError" x-text="importError" class="text-[12px] font-semibold text-[#991b1b] mt-2 mb-0"></p>
          <div class="row2">
            <button type="button" class="bb-btn" @click="dismissSigmaImport()">Cancel</button>
            <button type="button" class="bb-btn pri" @click="startSigmaImport()" :disabled="importBusy">Import</button>
          </div>
        </div>
      </template>
      <template x-if="importRunning">
        <div>
          <div class="flex items-start justify-between gap-3 mb-3 flex-wrap">
            <div class="text-[13px] font-bold text-[#0f172a] min-w-0"
                 x-text="importStopping ? 'Stopping… finishing current chunk' : (importProgress.progress_message || 'Matching remittance lines…')"></div>
            <div class="flex items-center gap-2 shrink-0">
              <button type="button" class="bb-btn sm" style="color:#b45309;border-color:#fde68a;background:#fffbeb"
                      x-show="!importProgress.done && !importStopping" @click="stopSigmaImport(false)">Stop</button>
              <button type="button" class="bb-btn sm" style="color:#991b1b;border-color:#fecaca;background:#fef2f2"
                      x-show="!importProgress.done && importStopping" @click="stopSigmaImport(true)">Force close</button>
            </div>
          </div>
          <div class="h-2 rounded-full bg-[#e2e8f0] overflow-hidden mb-3">
            <div class="h-full bg-[#E569B6] transition-all" :style="'width:' + (importProgress.progress_percent || 0) + '%'"></div>
          </div>
          <div class="grid grid-cols-2 gap-2 text-[12px] text-[#64748b] mb-2">
            <div>Processed: <b class="text-[#0f172a]" x-text="(importProgress.lines_processed || 0) + ' / ' + (importProgress.lines_total || 0)"></b></div>
            <div>Posted: <b class="text-[#0f172a]" x-text="importProgress.posted || 0"></b></div>
            <div>Skipped: <b class="text-[#0f172a]" x-text="importProgress.skipped || 0"></b></div>
            <div>Couldn't match: <b class="text-[#0f172a]" x-text="importProgress.review || 0"></b></div>
            <div class="col-span-2">Posted $: <b class="text-[#0f172a]" x-text="money(importProgress.posted_amount || 0)"></b></div>
          </div>
          <p x-show="importProgress.done && importProgress.status === 'completed'" class="mb-0 text-[13px] font-semibold text-[#067647]"
             x-text="importProgress.progress_message || 'Import finished.'"></p>
          <p x-show="importProgress.done && importProgress.status === 'cancelled'" class="mb-0 text-[13px] font-semibold text-[#b45309]">Import stopped.</p>
          <p x-show="importProgress.done && importProgress.status === 'failed'" class="mb-0 text-[13px] font-semibold text-[#991b1b]"
             x-text="importProgress.error_message || importProgress.progress_message || 'Import failed.'"></p>
          <div class="row2" x-show="importProgress.done" style="margin-top:12px">
            <a x-show="(importProgress.review || 0) > 0" class="bb-btn" :href="meta.paymentsReviewUrl">Open Couldn't match</a>
            <button type="button" class="bb-btn pri" @click="finishSigmaImport()">Done</button>
          </div>
        </div>
      </template>
    </div>
  </div>
</div>

@push('scripts')
<script>
function billingBoard(rows, reviews, meta) {
  return {
    view: @js($f['view']), rows, reviews: Object.fromEntries((reviews || []).map(r => [r.id, r])), meta,
    info: false, drawer: null, review: null, kind: null, confirm: null, importOpen: false,
    importBusy: false, importRunning: false, importStopping: false, importRunId: null, importPollTimer: null,
    importError: '', importProgress: { progress_percent: 0, done: false },
    money(n, signed) { const v = Number(n || 0); return (v < 0 ? '−' : (signed && v > 0 ? '+' : '')) + '$' + Math.abs(v).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); },
    sigmaUrl(tpl, id) { return String(tpl || '').replace('__ID__', String(id)); },
    dismissSigmaImport() {
      if (this.importRunning && !this.importStopping && !this.importProgress.done) return;
      clearInterval(this.importPollTimer);
      this.importPollTimer = null;
      this.importOpen = false;
      this.importBusy = false;
      this.importRunning = false;
      this.importStopping = false;
      this.importError = '';
      this.importProgress = { progress_percent: 0, done: false };
    },
    finishSigmaImport() {
      const review = Number(this.importProgress.review || 0);
      this.dismissSigmaImport();
      if (review > 0) {
        window.location.href = this.meta.paymentsReviewUrl;
      } else {
        window.location.reload();
      }
    },
    async startSigmaImport() {
      const input = this.$refs.sigmaFile;
      const file = input && input.files && input.files[0];
      if (!file) { this.importError = 'Choose a CSV or Excel file first.'; return; }
      this.importBusy = true;
      this.importError = '';
      try {
        const body = new FormData();
        body.append('_token', this.meta.csrf);
        body.append('file', file);
        const res = await fetch(this.meta.sigmaImportStart, {
          method: 'POST', body,
          headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok || data.ok === false) {
          throw new Error(data.message || 'Could not start import.');
        }
        this.importRunning = true;
        this.importStopping = false;
        this.importRunId = data.run_id;
        this.importProgress = Object.assign({ done: false, progress_percent: 0 }, data.progress || {});
        this.startSigmaPoll(data.run_id);
      } catch (e) {
        this.importError = e.message || 'Import failed to start.';
      } finally {
        this.importBusy = false;
      }
    },
    startSigmaPoll(runId) {
      clearInterval(this.importPollTimer);
      const ms = this.importStopping ? 1000 : 1500;
      this.importPollTimer = setInterval(() => this.pollSigmaImport(runId), ms);
      this.pollSigmaImport(runId);
    },
    async pollSigmaImport(runId) {
      try {
        const res = await fetch(this.sigmaUrl(this.meta.sigmaImportProgressTpl, runId), {
          headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        const data = await res.json();
        if (!data.ok) return;
        const progress = data.progress || {};
        if (progress.cancel_requested) this.importStopping = true;
        const done = !!(progress.done || ['cancelled', 'failed', 'completed'].includes(progress.status));
        if (this.importStopping && !done) {
          progress.progress_message = 'Stopping… finishing current chunk';
        }
        this.importProgress = Object.assign({}, progress, { done });
        if (done) {
          this.importStopping = false;
          clearInterval(this.importPollTimer);
          this.importPollTimer = null;
        }
      } catch (e) { /* keep polling */ }
    },
    async stopSigmaImport(force) {
      if (!this.importRunId || this.importProgress.done) return;
      if (this.importStopping && !force) return;
      this.importStopping = true;
      this.startSigmaPoll(this.importRunId);
      try {
        const body = new FormData();
        body.append('_token', this.meta.csrf);
        if (force) body.append('force', '1');
        const res = await fetch(this.sigmaUrl(this.meta.sigmaImportStopTpl, this.importRunId), {
          method: 'POST', body,
          headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        const data = await res.json().catch(() => ({}));
        if (data.progress) {
          const progress = data.progress;
          const done = !!(progress.done || ['cancelled', 'failed', 'completed'].includes(progress.status));
          this.importProgress = Object.assign({}, progress, { done });
          if (done) {
            this.importStopping = false;
            clearInterval(this.importPollTimer);
            this.importPollTimer = null;
          }
        }
        if (force) this.dismissSigmaImport();
      } catch (e) {
        if (force) this.dismissSigmaImport();
      }
    },
    open(id, kind) { const r = this.rows[id]; if (!r) return; this.review = null; this.drawer = r; this.kind = kind || 'bill'; },
    openReview(id) { this.drawer = null; this.review = this.reviews[id]; },
    close() { this.drawer = null; this.review = null; this.kind = null; },
    askSend(id, resubmit) {
      const r = this.rows[id]; if (!r) return;
      const via = r.program === 'DHS' ? 'Email the invoice to the ASW' : 'Submit the 837P claim to Claim.MD';
      this.confirm = { title: (resubmit ? 'Resubmit: ' : '') + via + '?', text: r.name + ' · ' + r.month + ' · ' + this.money(r.amount),
        items: [r.earlier ? 'Warning: ' + r.earlier.label + ' (doesn\'t stop this bill)' : 'No unpaid earlier bill', 'Logged with your name and time'],
        action: r.urls.submit, fields: {}, label: resubmit ? 'Resubmit' : 'Send', money: true };
    },
    askRequest(id) {
      const r = this.rows[id]; if (!r) return;
      this.confirm = { title: 'Request status for ' + r.name + '?', text: r.program === 'DHS' ? 'Emails the ASW asking whether the ' + r.month + ' invoice (' + this.money(r.amount) + ') has posted in Sigma.' : 'Checks the claim in Claim.MD.',
        items: [r.program === 'DHS' ? 'Staged in Communications with the invoice details' : 'Result shows on the bill', 'Logged on the bill'], action: r.urls.request, fields: {}, label: 'Request status' };
    },
    askBulk(ids, n) {
      this.confirm = { title: 'Request status for these ' + n + ' bills?', text: 'DHS bills: an email to each client\'s ASW. MICH / ICO: a Claim.MD check.',
        items: ['Bills asked in the last 7 days are skipped', 'Logged on each bill'], action: this.meta.bulkUrl, fields: { ids }, label: 'Send requests' };
    },
    askDeposit(group, label, total, count, match) {
      this.confirm = { title: 'Mark ' + label + ' as received?', text: this.money(total) + ' · ' + count + ' patient line' + (count === 1 ? '' : 's') + (match ? ' · matches the bank deposit' : ' · no bank match on file'),
        items: ['Marks each line deposited', 'Logged with your name and time'], action: this.meta.depositUrl, fields: { group, bank_transaction_id: match ? match.id : '' }, label: 'Confirm received' };
    },
    askGenerate() {
      this.confirm = { title: 'Generate & submit bills for ' + (this.meta.period || 'this month') + '?', text: 'Builds bills for clients whose check-in is done, then sends every bill that is ready. Warnings never stop a bill; authorization problems and duplicates do.',
        items: ['DHS: invoices emailed to the ASW', 'MICH / ICO: claims to Claim.MD (once connected)'], action: this.meta.generateUrl, fields: { period: this.meta.period || '' }, label: 'Generate & submit', money: true };
    },
    async connectPlaid() {
      try {
        const res = await fetch(this.meta.plaidToken, { method: 'POST', headers: { 'X-CSRF-TOKEN': this.meta.csrf, 'Accept': 'application/json' } });
        const j = await res.json();
        if (!j.ok) { alert(j.message); return; }
        await new Promise((ok, bad) => { if (window.Plaid) return ok(); const s = document.createElement('script'); s.src = 'https://cdn.plaid.com/link/v2/stable/link-initialize.js'; s.onload = ok; s.onerror = bad; document.head.appendChild(s); });
        const handler = window.Plaid.create({ token: j.link_token, onSuccess: async (publicToken, md) => {
          const r = await fetch(this.meta.plaidExchange, { method: 'POST', headers: { 'X-CSRF-TOKEN': this.meta.csrf, 'Accept': 'application/json', 'Content-Type': 'application/json' }, body: JSON.stringify({ public_token: publicToken, institution: md && md.institution ? md.institution.name : null }) });
          const k = await r.json(); window.location.href = window.location.pathname + '?view=dep'; if (!k.ok) alert(k.message);
        } });
        handler.open();
      } catch (e) { alert('Could not open Plaid: ' + e.message); }
    },
  };
}
</script>
@endpush
@endsection
