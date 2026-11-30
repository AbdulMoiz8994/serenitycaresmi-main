{{-- Client > Billing tab for people without "See dollar amounts" (Sep 29 2026). Same wrapper as the full tab. --}}
<div x-show="activeTab === 'billing'" x-cloak>
@php
  $vxLabels = \App\Http\Controllers\BillingStatusController::LABELS;
  $vxClaims = \App\Models\BillingClaimAudit::query()->where('client_id', $client->id)
      ->select(['id', 'claim_number', 'billing_period', 'claim_status', 'payer_name', 'updated_at'])
      ->orderByDesc('billing_period')->limit(24)->get();
@endphp
<div style="background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:16px 18px">
  <div style="font-weight:700;font-size:15px;color:#0F172A">Bills for this client</div>
  <div style="font-size:12.5px;color:#46615c;margin:2px 0 12px">Status only. Dollar amounts are hidden for your account.</div>
  <div style="overflow-x:auto"><table style="width:100%;border-collapse:collapse;font-size:13px">
    <thead><tr style="text-align:left;font-size:11px;text-transform:uppercase;letter-spacing:.05em;color:#7b8f8b"><th style="padding:7px 8px">Month</th><th style="padding:7px 8px">Claim #</th><th style="padding:7px 8px">Payer</th><th style="padding:7px 8px">Status</th><th style="padding:7px 8px">Last update</th></tr></thead>
    <tbody>
    @forelse($vxClaims as $c)
      <tr style="border-top:1px solid #F8F9FB"><td style="padding:8px">{{ $c->billing_period ? \Carbon\Carbon::parse($c->billing_period)->format('M Y') : '—' }}</td><td style="padding:8px">{{ $c->claim_number ?: '—' }}</td><td style="padding:8px">{{ str_starts_with((string) $c->payer_name, 'MDHHS') ? 'MDHHS' : ($c->payer_name ?: '—') }}</td><td style="padding:8px;font-weight:600">{{ $vxLabels[$c->claim_status] ?? ucfirst(str_replace('_', ' ', (string) $c->claim_status)) }}</td><td style="padding:8px">{{ $c->updated_at?->format('M j, Y') }}</td></tr>
    @empty
      <tr><td colspan="5" style="padding:8px;color:#7b8f8b">No bills yet.</td></tr>
    @endforelse
    </tbody></table></div>
</div>
</div>
