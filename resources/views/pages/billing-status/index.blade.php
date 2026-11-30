@extends('layouts.app')

@section('content')
<style>
.bs{color:#0F172A}
.bs h1{font-size:26px;font-weight:800;letter-spacing:-.02em;margin:0}
.bs .sub{font-size:13px;color:#46615c;margin-top:4px}
.bs .chips{display:flex;flex-wrap:wrap;gap:8px;margin:16px 0 12px}
.bs .chip{border:1px solid #e5e7eb;background:#fff;border-radius:999px;padding:6px 12px;font-size:12.5px;font-weight:600;color:#46615c;text-decoration:none}
.bs .chip.on{background:#3f1830;border-color:#3f1830;color:#fff}
.bs .chip b{font-weight:700;margin-left:4px}
.bs form.f{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px}
.bs form.f select,.bs form.f input{border:1px solid #e5e7eb;border-radius:9px;padding:7px 10px;font-size:13px;background:#fff}
.bs .tw{background:#fff;border:1px solid #e5e7eb;border-radius:12px;overflow-x:auto}
.bs table{width:100%;border-collapse:collapse;font-size:13px}
.bs th{text-align:left;font-size:11px;text-transform:uppercase;letter-spacing:.05em;color:#7b8f8b;background:#fafcfb;padding:9px 12px;border-bottom:1px solid #F8F9FB}
.bs td{padding:9px 12px;border-bottom:1px solid #F8F9FB}
.bs .p{font-size:11px;font-weight:700;border-radius:999px;padding:2px 9px;white-space:nowrap}
.bs .p.paid{background:#FDF5FA;color:#E569B6}.bs .p.awaiting_payment{background:#fdf3e2;color:#b45309}.bs .p.rejected{background:#fdecea;color:#b42318}.bs .p.not_submitted{background:#F8F9FB;color:#46615c}
.bs .mask{color:#9aaba7;font-family:ui-monospace,Menlo,monospace;letter-spacing:.1em}
.bs .note{font-size:12px;color:#7b8f8b;margin-top:10px}
</style>
<div class="bs">
  <h1>Invoice status</h1>
  <div class="sub">Where each client’s bill stands. Dollar amounts are hidden for your account.</div>

  <div class="chips">
    <a class="chip {{ !$status ? 'on' : '' }}" href="{{ request()->fullUrlWithQuery(['s' => null]) }}">All<b>{{ $counts->sum() }}</b></a>
    @foreach($labels as $k => $l)
      <a class="chip {{ $status === $k ? 'on' : '' }}" href="{{ request()->fullUrlWithQuery(['s' => $k]) }}">{{ $l }}<b>{{ $counts[$k] ?? 0 }}</b></a>
    @endforeach
  </div>

  <form class="f" method="GET">
    @if($status)<input type="hidden" name="s" value="{{ $status }}">@endif
    <select name="m" onchange="this.form.submit()"><option value="">All months</option>
      @foreach($months as $m)<option value="{{ $m }}" @selected($m === $month)>{{ \Carbon\Carbon::parse($m.'-01')->format('F Y') }}</option>@endforeach
    </select>
    <input name="q" value="{{ $q }}" placeholder="Search client">
  </form>

  <div class="tw"><table>
    <thead><tr><th>Client</th><th>Month</th><th>Program</th><th>Payer</th><th>Claim #</th><th>Status</th><th>Amount</th><th>Last update</th></tr></thead>
    <tbody>
    @forelse($rows as $r)
      <tr>
        <td>@if($r->client && (auth()->user()->isSuperAdmin() || auth()->user()->hasPermission('view_clients')))<a href="{{ url('/clients/'.$r->client_id) }}" style="color:#E569B6;font-weight:600;text-decoration:none">{{ trim($r->client->first_name.' '.$r->client->last_name) }}</a>@else{{ $r->client ? trim($r->client->first_name.' '.$r->client->last_name) : '—' }}@endif</td>
        <td>{{ $r->billing_period ? \Carbon\Carbon::parse($r->billing_period)->format('M Y') : '—' }}</td>
        <td>{{ str_contains(strtolower((string) $r->program_type), 'mich') ? 'MICH' : 'DHS Home Help' }}</td>
        <td>{{ str_starts_with((string) $r->payer_name, 'MDHHS') ? 'MDHHS' : ($r->payer_name ?: '—') }}</td>
        <td>{{ $r->claim_number ?: '—' }}</td>
        <td><span class="p {{ $r->claim_status }}">{{ $labels[$r->claim_status] ?? ucfirst(str_replace('_', ' ', (string) $r->claim_status)) }}</span></td>
        <td class="mask">•••••</td>
        <td>{{ $r->updated_at?->format('M j, Y') }}</td>
      </tr>
    @empty
      <tr><td colspan="8" style="color:#7b8f8b">No bills match.</td></tr>
    @endforelse
    </tbody></table></div>
  <div class="note">Showing up to 500. Amounts are never sent to this page or to exports for your account.</div>
</div>
@endsection
