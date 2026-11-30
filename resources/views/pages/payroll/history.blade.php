@extends('layouts.app')

@section('content')
@php
    $card = 'background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:18px 20px;margin-bottom:16px';
    $lbl = 'display:block;font-size:11px;font-weight:700;color:#64748b;text-transform:uppercase;letter-spacing:.04em;margin-bottom:4px';
    $inp = 'width:100%;padding:8px 10px;border:1px solid #e2e8f0;border-radius:8px;font-size:14px;background:#fff';
    $btn = 'padding:9px 16px;border-radius:8px;border:0;background:#E569B6;color:#fff;font-weight:700;font-size:14px;cursor:pointer';
    $btn2 = 'padding:9px 16px;border-radius:8px;border:1px solid #cbd5e1;background:#fff;color:#0f172a;font-weight:700;font-size:14px;cursor:pointer';
@endphp
<div style="max-width:1100px;margin:0 auto;padding:8px 4px 40px;font-family:Outfit,system-ui,sans-serif"
     x-data="payrollHistory({
        csrf: @js(csrf_token()),
        stageUrl: @js(route('payroll.history.import.stage')),
        chunkUrl: @js(route('payroll.history.import.chunk')),
        stubsUrl: @js(route('payroll.history.stubs')),
        chunkSize: 100,
     })">
    <div style="display:flex;justify-content:space-between;align-items:flex-end;gap:12px;margin-bottom:14px;flex-wrap:wrap">
        <div>
            <a href="{{ route('payroll') }}" style="font-size:13px;color:#E569B6;font-weight:700;text-decoration:none">← Payroll</a>
            <h1 style="font-size:24px;font-weight:900;color:#0f172a;margin:4px 0 2px">Past payroll</h1>
            <p style="font-size:14px;color:#64748b;margin:0;max-width:720px">Payments made before Serenity Cares (Smartsheet / Payroll Relief). They are saved as <b>Paid</b>, never go into a batch, show in each caregiver's pay history, and make any second payment for the same caregiver and month show the "paid twice" flag on the desk.</p>
        </div>
        <div style="font-size:13px;color:#475569;background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:8px 12px">
            Serenity Cares start month: <b>{{ $start ? \Carbon\Carbon::createFromFormat('!Y-m', $start)->format('F Y') : 'not set' }}</b>
            · <a href="{{ route('settings.employment-defaults') }}" style="color:#E569B6;font-weight:700">change</a>
        </div>
    </div>

    <div class="ph-toast-host" aria-live="polite" aria-atomic="true">
        <template x-for="t in toasts" :key="t.id">
            <div class="ph-toast" :data-tone="t.tone" x-show="t.visible" x-transition.opacity.duration.200ms>
                <span class="ph-toast-dot" aria-hidden="true"></span>
                <span x-text="t.message"></span>
            </div>
        </template>
    </div>

    @foreach (['success' => ['#ecfdf5', '#065f46'], 'status' => ['#eff6ff', '#1e40af'], 'warning' => ['#fff7ed', '#9a3412']] as $k => $c)
        @if (session($k))
            <div style="background:{{ $c[0] }};color:{{ $c[1] }};border-radius:10px;padding:10px 14px;margin-bottom:12px;font-size:14px;font-weight:600">{{ session($k) }}</div>
        @endif
    @endforeach
    @if ($errors->any())
        <div style="background:#fef2f2;color:#991b1b;border-radius:10px;padding:10px 14px;margin-bottom:12px;font-size:14px">{{ implode(' ', $errors->all()) }}</div>
    @endif
    @if ($result && ! empty($result['problems']))
        <div style="background:#fff7ed;border:1px solid #fed7aa;border-radius:10px;padding:10px 14px;margin-bottom:12px;font-size:13px;color:#7c2d12">
            <b>Rows that need a look ({{ count($result['problems']) }}):</b>
            <ul style="margin:6px 0 0 18px;padding:0">@foreach (array_slice($result['problems'], 0, 60) as $p)<li>{{ $p }}</li>@endforeach</ul>
        </div>
    @endif

    {{-- Live progress --}}
    <div x-show="showProgress" x-cloak style="{{ $card }};border-color:#99f6e4;margin-bottom:16px">
        <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:flex-start;margin-bottom:12px">
            <div style="min-width:0;flex:1">
                <div style="display:flex;align-items:center;gap:8px;margin-bottom:4px">
                    <span x-show="running" class="ph-pulse" aria-hidden="true"
                          style="width:10px;height:10px;border-radius:999px;background:#E569B6;flex-shrink:0"></span>
                    <h2 style="font-size:16px;font-weight:900;margin:0" x-text="progressTitle"></h2>
                </div>
                <div style="font-size:14px;font-weight:600;color:#0f172a" x-text="headline"></div>
                <div style="font-size:12px;color:#64748b;margin-top:2px" x-text="statusMessage"></div>
            </div>
            <div style="font-size:28px;font-weight:900;color:#E569B6;font-variant-numeric:tabular-nums;min-width:3ch;text-align:right"
                 x-text="percent + '%'"></div>
        </div>

        <div class="ph-progress-track ph-progress-track-lg" style="margin-bottom:14px"
             :style="{ '--ph-pct': percent + '%' }">
            <div class="ph-progress-fill" aria-hidden="true"></div>
        </div>

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(110px,1fr));gap:8px;margin-bottom:14px;font-size:12px">
            <template x-for="stat in liveStats" :key="stat.label">
                <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:8px 10px">
                    <div style="font-size:10px;font-weight:700;color:#64748b;text-transform:uppercase" x-text="stat.label"></div>
                    <div style="font-size:18px;font-weight:900" x-text="stat.value"></div>
                </div>
            </template>
        </div>

        <div style="font-size:12px;font-weight:700;color:#64748b;text-transform:uppercase;margin-bottom:6px">Activity</div>
        <div style="max-height:240px;overflow:auto;background:#0f172a;color:#e2e8f0;border-radius:10px;padding:10px 12px;font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:12px;line-height:1.45"
             x-ref="activityLog">
            <template x-for="(line, idx) in activities.slice().reverse().slice(0, 60)" :key="idx + '-' + (line.message || '')">
                <div style="padding:2px 0;border-bottom:1px solid rgba(148,163,184,.15)">
                    <span style="color:#5eead4" x-text="(line.stage || '') + ':'"></span>
                    <span x-text="line.message || ''"></span>
                </div>
            </template>
            <div x-show="!activities.length" style="color:#94a3b8">Waiting for the first update…</div>
        </div>

        <div x-show="problems.length" x-cloak style="margin-top:14px;background:#fff7ed;border:1px solid #fed7aa;border-radius:10px;padding:10px 14px;font-size:13px;color:#7c2d12">
            <b x-text="'Rows that need a look (' + problems.length + '):'"></b>
            <ul style="margin:6px 0 0 18px;padding:0;max-height:180px;overflow:auto">
                <template x-for="(p, i) in problems.slice(0, 80)" :key="i">
                    <li x-text="p"></li>
                </template>
            </ul>
        </div>
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:16px">
        <div style="{{ $card }}">
            <h2 style="font-size:16px;font-weight:900;margin:0 0 4px">Import from a sheet</h2>
            <p style="font-size:13px;color:#64748b;margin:0 0 12px">
                Accepts <b>Payroll Relief paystubs.csv</b> (<code>paycheck_id</code>, <code>payroll_employee_id</code>, pay period, hours, rate, gross, net, payment method, check #)
                or a simple sheet: <b>Caregiver</b> (or Employee ID), <b>Month</b>, <b>Gross</b> (optional Client, Hours, Net, Pay date, Check #).
                Always use <b>Preview first</b>. Progress and activity update live while rows are matched — unmatched caregivers stay in problems, never guessed.
            </p>
            <input type="file" x-ref="sheetFile" accept=".csv,.txt,.xlsx,.xls"
                   @change="onSheetPicked($event)"
                   :disabled="running || staging"
                   style="{{ $inp }};margin-bottom:10px">
            <div x-show="sheetName" x-cloak style="font-size:12px;color:#475569;margin:-4px 0 8px">
                Selected: <b x-text="sheetName"></b>
            </div>
            <div x-show="staging" x-cloak style="font-size:12px;font-weight:650;color:#0f766e;margin:0 0 10px">
                Uploading and checking the sheet…
            </div>
            <div x-show="sheetError" x-cloak style="font-size:12px;font-weight:650;color:#991b1b;background:#fef2f2;border:1px solid #fecaca;border-radius:8px;padding:8px 10px;margin:0 0 10px"
                 x-text="sheetError"></div>
            <div x-show="sheetReady && !staging" x-cloak style="font-size:12px;font-weight:650;color:#065f46;background:#ecfdf5;border:1px solid #a7f3d0;border-radius:8px;padding:8px 10px;margin:0 0 10px"
                 x-text="sheetReadyMessage"></div>
            <div style="display:flex;gap:8px;flex-wrap:wrap">
                <button type="button"
                        class="ph-action ph-action-secondary"
                        style="{{ $btn2 }}"
                        @click="guardSheetAction(true)"
                        disabled
                        :disabled="!canRunSheet"
                        :aria-disabled="(!canRunSheet).toString()"
                        :title="sheetActionTitle"
                        x-text="running && mode === 'preview' ? 'Previewing…' : 'Preview first'"></button>
                <button type="button"
                        class="ph-action ph-action-primary"
                        style="{{ $btn }}"
                        @click="guardSheetAction(false)"
                        disabled
                        :disabled="!canRunSheet"
                        :aria-disabled="(!canRunSheet).toString()"
                        :title="sheetActionTitle"
                        x-text="running && mode === 'import' ? 'Importing…' : 'Import'"></button>
            </div>
            <p x-show="!sheetReady && !staging && !sheetError" x-cloak style="font-size:12px;color:#94a3b8;margin:10px 0 0">
                Choose a CSV/Excel file — Preview and Import stay disabled until it uploads successfully.
            </p>
        </div>

        <div style="{{ $card }}">
            <h2 style="font-size:16px;font-weight:900;margin:0 0 4px">Attach pay stubs</h2>
            <p style="font-size:13px;color:#64748b;margin:0 0 12px">Select many PDFs at once. Each file is matched by the caregiver's <b>first and last name</b> plus the <b>month worked</b> in the file name, e.g. <i>Ashleigh Kunze 2026-03.pdf</i>. Progress updates file by file.</p>
            <input type="file" x-ref="stubFiles" multiple accept=".pdf,.png,.jpg,.jpeg"
                   @change="onStubsPicked($event)"
                   :disabled="running || staging"
                   style="{{ $inp }};margin-bottom:10px">
            <div x-show="stubCount" x-cloak style="font-size:12px;color:#475569;margin:-4px 0 10px">
                <span x-text="stubCount + ' file(s) selected'"></span>
            </div>
            <button type="button"
                    class="ph-action ph-action-primary"
                    style="{{ $btn }}"
                    @click="guardStubAction()"
                    disabled
                    :disabled="!canRunStubs"
                    :aria-disabled="(!canRunStubs).toString()"
                    :title="stubActionTitle"
                    x-text="running && mode === 'stubs' ? 'Attaching…' : 'Attach stubs'"></button>
            <p x-show="!stubCount && !running" x-cloak style="font-size:12px;color:#94a3b8;margin:10px 0 0">
                Choose one or more PDF/image files — Attach stays disabled until then.
            </p>
        </div>

        <form method="POST" action="{{ route('payroll.history.store') }}" style="{{ $card }}">
            @csrf
            <h2 style="font-size:16px;font-weight:900;margin:0 0 12px">Add one past payment</h2>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
                <div style="grid-column:1/-1"><label style="{{ $lbl }}">Caregiver</label>
                    <select name="employee_id" required style="{{ $inp }}"><option value="">Choose…</option>@foreach ($caregivers as $e)<option value="{{ $e->id }}" @selected(old('employee_id') == $e->id)>{{ $e->last_name }}, {{ $e->first_name }}</option>@endforeach</select></div>
                <div style="grid-column:1/-1"><label style="{{ $lbl }}">Client (optional)</label>
                    <select name="client_id" style="{{ $inp }}"><option value="">No client</option>@foreach ($clients as $c)<option value="{{ $c->id }}" @selected(old('client_id') == $c->id)>{{ $c->last_name }}, {{ $c->first_name }}</option>@endforeach</select></div>
                <div><label style="{{ $lbl }}">Month worked</label><input type="month" name="month" required value="{{ old('month') }}" style="{{ $inp }}"></div>
                <div><label style="{{ $lbl }}">Pay date</label><input type="date" name="paid_date" value="{{ old('paid_date') }}" style="{{ $inp }}"></div>
                <div><label style="{{ $lbl }}">Hours</label><input type="number" step="0.01" min="0" name="hours" value="{{ old('hours') }}" style="{{ $inp }}"></div>
                <div><label style="{{ $lbl }}">Gross $</label><input type="number" step="0.01" min="0" name="gross" required value="{{ old('gross') }}" style="{{ $inp }}"></div>
                <div><label style="{{ $lbl }}">Net $ (optional)</label><input type="number" step="0.01" min="0" name="net" value="{{ old('net') }}" style="{{ $inp }}"></div>
                <div><label style="{{ $lbl }}">Check # (optional)</label><input type="text" name="check" maxlength="40" value="{{ old('check') }}" style="{{ $inp }}"></div>
                <div style="grid-column:1/-1"><label style="{{ $lbl }}">Note (optional)</label><input type="text" name="note" maxlength="300" value="{{ old('note') }}" style="{{ $inp }}"></div>
            </div>
            <button type="submit" style="{{ $btn }};margin-top:12px" :disabled="running">Save as paid</button>
        </form>
    </div>

    <div style="{{ $card }};padding:0;overflow:auto">
        <div style="padding:14px 20px;border-bottom:1px solid #e2e8f0;display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
            <b style="font-size:15px">
                On file ({{ number_format($filteredTotal) }})
                @if ($filteredTotal > 0 && $missingStubCount > 0)
                    <span style="margin-left:8px;background:#fff7ed;color:#9a3412;border-radius:999px;padding:2px 10px;font-size:12px">{{ number_format($missingStubCount) }} missing a pay stub</span>
                @elseif ($filteredTotal > 0)
                    <span style="margin-left:8px;background:#ecfdf5;color:#065f46;border-radius:999px;padding:2px 10px;font-size:12px">every payment has a stub</span>
                @endif
            </b>
            <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap">
                @if ($missingStubCount > 0)
                    <form method="POST" action="{{ route('payroll.history.stubs.from-imports') }}" style="margin:0"
                          onsubmit="return confirm('Link PDFs from storage/app/payroll-imports/paystubs to rows that still need a stub?')">
                        @csrf
                        <button type="submit" style="{{ $btn2 }};font-size:13px;padding:7px 12px">Link stubs from import folder</button>
                    </form>
                @endif
                <span style="font-size:13px;color:#64748b">Total {{ '$'.number_format((float) $filteredGross, 2) }}</span>
            </div>
        </div>

        <form method="GET" action="{{ route('payroll.history') }}" style="padding:14px 20px;border-bottom:1px solid #e2e8f0;display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:10px;align-items:end;background:#f8fafc">
            <div style="grid-column:span 2;min-width:180px">
                <label style="{{ $lbl }}">Search</label>
                <input type="text" name="q" value="{{ $filters['q'] }}" placeholder="Caregiver, paycheck id, check #" style="{{ $inp }}">
            </div>
            <div>
                <label style="{{ $lbl }}">Caregiver</label>
                <select name="cg" style="{{ $inp }}">
                    <option value="">All</option>
                    @foreach ($caregivers as $e)
                        <option value="{{ $e->id }}" @selected(($filters['cg'] ?? null) === (int) $e->id)>{{ $e->last_name }}, {{ $e->first_name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label style="{{ $lbl }}">Month</label>
                <select name="month" style="{{ $inp }}">
                    <option value="">All</option>
                    @foreach ($months as $m)
                        <option value="{{ $m }}" @selected(($filters['month'] ?? '') === $m)>
                            {{ \Carbon\Carbon::createFromFormat('!Y-m', $m)->format('F Y') }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div>
                <label style="{{ $lbl }}">How</label>
                <select name="how" style="{{ $inp }}">
                    <option value="" @selected(($filters['how'] ?? '') === '')>All</option>
                    <option value="paystubs" @selected(($filters['how'] ?? '') === 'paystubs')>Paystubs</option>
                    <option value="imported" @selected(($filters['how'] ?? '') === 'imported')>Imported</option>
                    <option value="api" @selected(($filters['how'] ?? '') === 'api')>API</option>
                    <option value="manual" @selected(($filters['how'] ?? '') === 'manual')>By hand</option>
                </select>
            </div>
            <div>
                <label style="{{ $lbl }}">Pay stub</label>
                <select name="stub" style="{{ $inp }}">
                    <option value="" @selected(($filters['stub'] ?? '') === '')>All</option>
                    <option value="with" @selected(($filters['stub'] ?? '') === 'with')>Has stub</option>
                    <option value="missing" @selected(($filters['stub'] ?? '') === 'missing')>Missing stub</option>
                </select>
            </div>
            <div>
                <label style="{{ $lbl }}">Per page</label>
                <select name="per_page" style="{{ $inp }}">
                    @foreach ([10, 20, 50, 100] as $size)
                        <option value="{{ $size }}" @selected((int) ($filters['per_page'] ?? 20) === $size)>{{ $size }}</option>
                    @endforeach
                </select>
            </div>
            <div style="display:flex;gap:8px;flex-wrap:wrap">
                <button type="submit" style="{{ $btn }};padding:8px 14px">Apply</button>
                <a href="{{ route('payroll.history') }}" style="{{ $btn2 }};padding:8px 14px;text-decoration:none;display:inline-block">Reset</a>
            </div>
        </form>

        <table style="width:100%;border-collapse:collapse;font-size:13px">
            <thead><tr style="background:#f8fafc;text-align:left;color:#64748b">
                <th style="padding:8px 12px">Month</th><th style="padding:8px 12px">Caregiver</th><th style="padding:8px 12px">Client</th>
                <th style="padding:8px 12px;text-align:right">Hours</th><th style="padding:8px 12px;text-align:right">Gross</th><th style="padding:8px 12px">Paid</th><th style="padding:8px 12px">How</th><th style="padding:8px 12px">Pay stub</th><th></th>
            </tr></thead>
            <tbody>
            @forelse ($records as $r)
                <tr style="border-top:1px solid #f1f5f9">
                    <td style="padding:8px 12px">{{ $r->period }}</td>
                    <td style="padding:8px 12px">{{ $r->employee ? $r->employee->first_name.' '.$r->employee->last_name : '—' }}</td>
                    <td style="padding:8px 12px">{{ $r->client ? $r->client->first_name.' '.$r->client->last_name : '—' }}</td>
                    <td style="padding:8px 12px;text-align:right">{{ $r->hours !== null ? number_format((float) $r->hours, 2) : '—' }}</td>
                    <td style="padding:8px 12px;text-align:right">{{ '$'.number_format((float) $r->gross, 2) }}</td>
                    <td style="padding:8px 12px">{{ optional($r->paid_date)->format('M j, Y') ?? '—' }}</td>
                    <td style="padding:8px 12px;color:#64748b">{{ match ($r->adjustment_reason) {
                        \App\Services\Payroll\PayrollImportService::HISTORY_PAYSTUBS => 'Paystubs',
                        \App\Services\Payroll\PayrollImportService::HISTORY_API => 'API',
                        \App\Services\Payroll\PayrollImportService::HISTORY_IMPORTED => 'Imported',
                        default => 'By hand',
                    } }}</td>
                    <td style="padding:8px 12px">
                        @if ($r->stub_path)
                            <a href="{{ route('payroll.stub', $r->id) }}" target="_blank" style="color:#E569B6;font-weight:700">View</a>
                        @else
                            <form method="POST" action="{{ route('payroll.history.stub', $r->id) }}" enctype="multipart/form-data" style="margin:0;display:flex;gap:6px;align-items:center">
                                @csrf
                                <input type="file" name="file" accept=".pdf,.png,.jpg,.jpeg" required style="font-size:11px;max-width:170px">
                                <button type="submit" style="border:0;background:#E569B6;color:#fff;border-radius:6px;padding:4px 8px;font-size:11px;font-weight:700;cursor:pointer">Attach</button>
                            </form>
                        @endif
                    </td>
                    <td style="padding:8px 12px;text-align:right">
                        <form method="POST" action="{{ route('payroll.history.destroy', $r->id) }}" onsubmit="return confirm('Remove this past payment?')" style="margin:0">
                            @csrf @method('DELETE')
                            <button type="submit" style="border:0;background:none;color:#b91c1c;font-weight:700;cursor:pointer;font-size:12px">Remove</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="9" style="padding:18px 12px;color:#64748b">No past payroll matches these filters.</td></tr>
            @endforelse
            </tbody>
        </table>

        @if ($records->hasPages())
            <div style="padding:12px 20px;border-top:1px solid #e2e8f0;display:flex;justify-content:flex-end">
                {{ $records->onEachSide(1)->links('pagination.payroll-history') }}
            </div>
        @endif
    </div>
</div>

<style>
[x-cloak]{display:none!important}
.ph-progress-track{
  height:12px;background:#ccfbf1;border-radius:999px;overflow:hidden;position:relative;--ph-pct:0%;
}
.ph-progress-track-lg{height:14px;background:#e2e8f0}
.ph-progress-fill{
  display:block;height:100%;width:var(--ph-pct,0%);max-width:100%;
  background:linear-gradient(90deg,#0f766e,#E569B6 55%,#2dd4bf);
  border-radius:999px;transition:width .28s ease;
  box-shadow:0 0 12px rgba(45,212,191,.45);
}
.ph-pulse{
  animation:phPulse 1.2s ease-in-out infinite;
  box-shadow:0 0 0 0 rgba(229,105,182,.45);
}
@keyframes phPulse{
  0%{transform:scale(1);box-shadow:0 0 0 0 rgba(229,105,182,.45)}
  70%{transform:scale(1.15);box-shadow:0 0 0 8px rgba(229,105,182,0)}
  100%{transform:scale(1);box-shadow:0 0 0 0 rgba(229,105,182,0)}
}
.ph-toast-host{
  position:fixed;top:18px;right:18px;z-index:10050;
  display:flex;flex-direction:column;gap:10px;
  max-width:min(420px, calc(100vw - 28px));pointer-events:none;
}
.ph-toast{
  display:flex;align-items:flex-start;gap:10px;padding:12px 14px;border-radius:12px;
  font-size:13px;font-weight:650;line-height:1.4;color:#0f172a;background:#fff;
  border:1px solid #e2e8f0;box-shadow:0 12px 32px rgba(15,23,42,.12);
}
.ph-toast[data-tone="info"]{border-color:#99f6e4;background:#f0fdfa;color:#134e4a}
.ph-toast[data-tone="ok"]{border-color:#a7f3d0;background:#ecfdf5;color:#065f46}
.ph-toast[data-tone="warn"]{border-color:#fcd34d;background:#fffbeb;color:#92400e}
.ph-toast[data-tone="err"]{border-color:#fecaca;background:#fef2f2;color:#991b1b}
.ph-toast-dot{width:8px;height:8px;border-radius:999px;margin-top:5px;flex-shrink:0;background:#E569B6}
.ph-toast[data-tone="warn"] .ph-toast-dot{background:#d97706}
.ph-toast[data-tone="err"] .ph-toast-dot{background:#dc2626}
.ph-toast[data-tone="ok"] .ph-toast-dot{background:#0F766E}
.ph-pager-nav{display:flex;flex-wrap:wrap;gap:6px;align-items:center}
.ph-page{
  display:inline-flex;align-items:center;justify-content:center;
  min-width:34px;height:34px;padding:0 10px;border-radius:8px;
  border:1px solid #e2e8f0;background:#fff;color:#0f172a;
  font-size:13px;font-weight:700;text-decoration:none;line-height:1;
}
.ph-page:hover{border-color:#99f6e4;background:#f0fdfa;color:#134e4a}
.ph-page-current{background:#E569B6;border-color:#E569B6;color:#fff}
.ph-page-current:hover{background:#E569B6;border-color:#E569B6;color:#fff}
.ph-page-disabled{color:#cbd5e1;background:#f8fafc;cursor:default}
.ph-page-disabled:hover{border-color:#e2e8f0;background:#f8fafc;color:#cbd5e1}
.ph-action:disabled,
.ph-action[disabled],
.ph-action[aria-disabled="true"]{
  opacity:.45!important;
  cursor:not-allowed!important;
  pointer-events:none!important;
  filter:grayscale(.2);
  box-shadow:none!important;
}
</style>

<script>
window.payrollHistory = function payrollHistory(cfg) {
    return {
        csrf: cfg.csrf,
        stageUrl: cfg.stageUrl,
        chunkUrl: cfg.chunkUrl,
        stubsUrl: cfg.stubsUrl,
        chunkSize: cfg.chunkSize || 40,

        running: false,
        showProgress: false,
        mode: null,
        percent: 0,
        headline: '',
        statusMessage: '',
        progressTitle: 'Live progress',
        sheetFile: null,
        sheetName: '',
        sheetReady: false,
        sheetError: '',
        sheetReadyMessage: '',
        stageToken: null,
        stagedMeta: null,
        staging: false,
        stubFiles: [],
        stubCount: 0,
        activities: [],
        problems: [],
        toasts: [],
        toastSeq: 0,

        totals: { added: 0, skipped: 0, problems: 0, multi_month: 0, after_start: 0, amount: 0, processed: 0, payment_count: 0 },

        allowedSheetExt: ['csv', 'txt', 'xlsx', 'xls'],

        get canRunSheet() {
            return !!(this.sheetReady && this.stageToken && !this.running && !this.staging);
        },

        get canRunStubs() {
            return !!(this.stubCount > 0 && !this.running && !this.staging);
        },

        get sheetActionTitle() {
            if (this.running) return 'Wait for the current job to finish';
            if (this.staging) return 'Wait — sheet is still uploading';
            if (! this.sheetReady || ! this.stageToken) return 'Choose a valid CSV/Excel file and wait until upload succeeds';
            return '';
        },

        get stubActionTitle() {
            if (this.running) return 'Wait for the current job to finish';
            if (! this.stubCount) return 'Choose one or more pay stub files first';
            return '';
        },

        get liveStats() {
            if (this.mode === 'stubs') {
                return [
                    { label: 'Attached', value: this.totals.added },
                    { label: 'Unmatched', value: this.totals.problems },
                    { label: 'Done', value: this.totals.processed + '/' + this.totals.payment_count },
                ];
            }
            return [
                { label: this.mode === 'preview' ? 'Would add' : 'Added', value: this.totals.added },
                { label: 'On file', value: this.totals.skipped },
                { label: 'Problems', value: this.totals.problems },
                { label: 'Multi-mo', value: this.totals.multi_month },
                { label: 'Gross $', value: this.totals.amount.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) },
                { label: 'Rows', value: this.totals.processed + '/' + this.totals.payment_count },
            ];
        },

        onSheetPicked(e) {
            const f = e.target.files && e.target.files[0] ? e.target.files[0] : null;
            this.resetSheetStage();
            this.sheetFile = f;
            this.sheetName = f ? f.name : '';
            if (! f) return;

            const ext = (f.name.split('.').pop() || '').toLowerCase();
            if (! this.allowedSheetExt.includes(ext)) {
                this.sheetError = 'Use a .csv, .txt, .xlsx, or .xls file.';
                this.sheetFile = null;
                if (this.$refs.sheetFile) this.$refs.sheetFile.value = '';
                return;
            }
            if (f.size <= 0) {
                this.sheetError = 'That file is empty. Choose a valid payroll sheet.';
                this.sheetFile = null;
                if (this.$refs.sheetFile) this.$refs.sheetFile.value = '';
                return;
            }

            this.stageSelectedSheet();
        },

        resetSheetStage() {
            this.sheetReady = false;
            this.sheetError = '';
            this.sheetReadyMessage = '';
            this.stageToken = null;
            this.stagedMeta = null;
        },

        async stageSelectedSheet() {
            if (! this.sheetFile || this.staging || this.running) return;
            this.staging = true;
            this.sheetError = '';
            this.sheetReady = false;
            try {
                const staged = await this.uploadStage(this.sheetFile, {
                    onUpload(pct) {
                        this.sheetReadyMessage = pct >= 100
                            ? 'Checking sheet…'
                            : ('Uploading… ' + Math.round(pct) + '%');
                    },
                    onWaiting() {
                        this.sheetReadyMessage = 'Checking sheet headers and row count…';
                    },
                });
                if (! staged.ok || ! staged.token || ! (staged.sheet_row_count > 0)) {
                    throw new Error(staged.message || 'Sheet did not upload correctly.');
                }
                this.stageToken = staged.token;
                this.stagedMeta = staged;
                this.sheetReady = true;
                const kind = staged.format === 'paystubs' ? 'Payroll Relief paystubs' : 'legacy sheet';
                this.sheetReadyMessage = 'Uploaded OK — ' + kind + ' · ' + staged.sheet_row_count + ' row(s). Preview is unlocked.';
                this.toast('Sheet uploaded successfully', 'ok');
            } catch (err) {
                this.resetSheetStage();
                this.sheetFile = null;
                this.sheetName = '';
                if (this.$refs.sheetFile) this.$refs.sheetFile.value = '';
                this.sheetError = err.message || 'Upload failed. Fix the file and try again.';
                this.toast(this.sheetError, 'err');
            } finally {
                this.staging = false;
            }
        },

        onStubsPicked(e) {
            const files = e.target.files ? Array.from(e.target.files) : [];
            const allowed = ['pdf', 'png', 'jpg', 'jpeg'];
            const bad = files.filter(f => ! allowed.includes((f.name.split('.').pop() || '').toLowerCase()));
            if (bad.length) {
                this.stubFiles = [];
                this.stubCount = 0;
                if (this.$refs.stubFiles) this.$refs.stubFiles.value = '';
                this.toast('Use PDF, PNG, or JPG pay stub files only.', 'warn');
                return;
            }
            this.stubFiles = files;
            this.stubCount = files.length;
        },

        guardSheetAction(preview) {
            if (! this.canRunSheet) {
                this.toast(this.sheetActionTitle || 'Choose and upload a valid sheet first.', 'warn');
                return;
            }
            this.runSheet(preview);
        },

        guardStubAction() {
            if (! this.canRunStubs) {
                this.toast(this.stubActionTitle || 'Choose pay stub files first.', 'warn');
                return;
            }
            this.runStubs();
        },

        resetRun(mode) {
            this.mode = mode;
            this.showProgress = true;
            this.percent = 0;
            this.activities = [];
            this.problems = [];
            this.totals = { added: 0, skipped: 0, problems: 0, multi_month: 0, after_start: 0, amount: 0, processed: 0, payment_count: 0 };
            this.progressTitle = mode === 'stubs' ? 'Stub attach progress' : (mode === 'preview' ? 'Preview progress' : 'Import progress');
            this.headline = mode === 'stubs' ? 'Matching pay stubs…' : (mode === 'preview' ? 'Previewing sheet…' : 'Importing past payments…');
            this.statusMessage = 'Starting…';
        },

        pushActivity(stage, message) {
            this.activities.push({ stage, message, at: Date.now() });
            this.$nextTick(() => {
                const el = this.$refs.activityLog;
                if (el) el.scrollTop = 0;
            });
        },

        toast(message, tone = 'info') {
            const id = ++this.toastSeq;
            this.toasts.push({ id, message, tone, visible: true });
            setTimeout(() => {
                const t = this.toasts.find(x => x.id === id);
                if (t) t.visible = false;
            }, 4200);
            setTimeout(() => {
                this.toasts = this.toasts.filter(x => x.id !== id);
            }, 4800);
        },

        async runSheet(preview) {
            if (this.running || this.staging || ! this.sheetReady || ! this.stageToken) {
                this.toast('Upload a valid CSV/Excel sheet first — Preview stays locked until that succeeds.', 'warn');
                return;
            }
            this.running = true;
            this.resetRun(preview ? 'preview' : 'import');
            this.pushActivity('stage', 'Using uploaded sheet ' + (this.sheetName || ''));
            this.toast(preview ? 'Preview started' : 'Import started', 'info');

            try {
                const staged = this.stagedMeta || {};
                this.percent = 5;
                this.totals.payment_count = staged.payment_count || staged.sheet_row_count || 0;
                this.problems = [];
                this.pushActivity('stage', staged.message || ('Ready as ' + staged.format));
                this.statusMessage = (staged.format === 'paystubs' ? 'Payroll Relief paystubs' : 'Legacy sheet')
                    + ' · ' + (staged.sheet_row_count || 0) + ' rows — matching caregivers in batches';

                let offset = 0;
                const total = staged.payment_count || staged.sheet_row_count || 0;
                const token = this.stageToken;
                if (total === 0) {
                    this.percent = 100;
                    this.headline = 'Nothing to process';
                    this.statusMessage = 'No payment rows found in the sheet.';
                    this.pushActivity('done', 'No payment rows to process');
                    this.toast('No payment rows found after staging', 'warn');
                    return;
                }

                while (offset < total) {
                    const chunk = await this.postJson(this.chunkUrl, {
                        token,
                        offset,
                        limit: this.chunkSize,
                        preview: preview ? 1 : 0,
                    });
                    if (!chunk.ok) throw new Error(chunk.message || 'Chunk failed');

                    this.totals.added += chunk.added || 0;
                    this.totals.skipped += chunk.skipped || 0;
                    this.totals.multi_month += chunk.multi_month || 0;
                    this.totals.after_start += chunk.after_start || 0;
                    this.totals.amount += Number(chunk.total || 0);
                    this.totals.processed = chunk.processed || offset;
                    this.totals.payment_count = chunk.payment_count || total;
                    if (Array.isArray(chunk.problems) && chunk.problems.length) {
                        this.problems = this.problems.concat(chunk.problems);
                    }
                    this.totals.problems = this.problems.length;
                    (chunk.activities || []).forEach(a => this.pushActivity(a.stage || 'row', a.message || ''));

                    const ratio = total ? (chunk.processed / total) : 1;
                    this.percent = Math.min(99, 5 + Math.round(ratio * 95));
                    this.statusMessage = 'Matched ' + chunk.processed + ' of ' + total + ' rows';
                    offset = chunk.next_offset;
                    if (chunk.done) break;
                    await new Promise(r => setTimeout(r, 0));
                }

                this.percent = 100;
                this.headline = preview ? 'Preview complete' : 'Import complete';
                const multi = this.totals.multi_month ? ', ' + this.totals.multi_month + ' multi-month flagged' : '';
                this.statusMessage = preview
                    ? (this.totals.added + ' would be added ($' + this.totals.amount.toFixed(2) + '), '
                        + this.totals.skipped + ' already on file, ' + this.totals.problems + ' need a look' + multi)
                    : (this.totals.added + ' past payments added ($' + this.totals.amount.toFixed(2) + '), '
                        + this.totals.skipped + ' already on file, ' + this.totals.problems + ' need a look' + multi);
                this.toast(this.statusMessage, this.totals.problems ? 'warn' : 'ok');

                if (preview) {
                    // Keep upload session so Import can run on the same staged sheet.
                    this.sheetReadyMessage = 'Preview done — you can Import this sheet, or choose a new file.';
                } else {
                    this.resetSheetStage();
                    this.sheetFile = null;
                    this.sheetName = '';
                    if (this.$refs.sheetFile) this.$refs.sheetFile.value = '';
                    if (this.totals.added > 0) {
                        this.pushActivity('ui', 'Refreshing the on-file list…');
                        setTimeout(() => window.location.reload(), 900);
                    }
                }
            } catch (err) {
                this.headline = 'Stopped';
                this.statusMessage = err.message || 'Something went wrong';
                this.pushActivity('error', this.statusMessage);
                this.toast(this.statusMessage, 'err');
                this.resetSheetStage();
                this.sheetFile = null;
                this.sheetName = '';
                if (this.$refs.sheetFile) this.$refs.sheetFile.value = '';
                this.sheetError = 'Upload the sheet again before retrying Preview/Import.';
            } finally {
                this.running = false;
            }
        },

        async runStubs() {
            if (this.running || !this.stubFiles.length) return;
            this.running = true;
            this.resetRun('stubs');
            this.totals.payment_count = this.stubFiles.length;
            this.pushActivity('stubs', 'Attaching ' + this.stubFiles.length + ' file(s)');
            this.toast('Stub attach started', 'info');

            try {
                for (let i = 0; i < this.stubFiles.length; i++) {
                    const file = this.stubFiles[i];
                    this.statusMessage = 'Matching ' + file.name + ' (' + (i + 1) + '/' + this.stubFiles.length + ')';
                    this.pushActivity('file', file.name);

                    const fd = new FormData();
                    fd.append('files[]', file);
                    const res = await this.postForm(this.stubsUrl, fd);
                    const saved = Array.isArray(res.saved) ? res.saved : [];
                    const unmatched = Array.isArray(res.unmatched) ? res.unmatched : [];
                    this.totals.added += saved.length;
                    this.totals.processed = i + 1;
                    if (saved.length) {
                        saved.forEach(s => this.pushActivity('attached', s));
                    }
                    if (unmatched.length) {
                        unmatched.forEach(u => {
                            this.problems.push(u);
                            this.pushActivity('problem', u);
                        });
                        this.totals.problems = this.problems.length;
                    }
                    this.percent = Math.round(((i + 1) / this.stubFiles.length) * 100);
                }

                this.headline = 'Stub attach complete';
                this.statusMessage = this.totals.added + ' stub(s) attached'
                    + (this.totals.problems ? ', ' + this.totals.problems + ' not matched' : '');
                this.toast(this.statusMessage, this.totals.problems ? 'warn' : 'ok');
                if (this.totals.added > 0) {
                    this.pushActivity('ui', 'Refreshing the on-file list…');
                    setTimeout(() => window.location.reload(), 900);
                }
            } catch (err) {
                this.headline = 'Stopped';
                this.statusMessage = err.message || 'Stub attach failed';
                this.pushActivity('error', this.statusMessage);
                this.toast(this.statusMessage, 'err');
            } finally {
                this.running = false;
            }
        },

        uploadStage(file, hooks = {}) {
            const onUpload = typeof hooks.onUpload === 'function' ? hooks.onUpload.bind(this) : null;
            const onWaiting = typeof hooks.onWaiting === 'function' ? hooks.onWaiting.bind(this) : null;
            return new Promise((resolve, reject) => {
                const xhr = new XMLHttpRequest();
                xhr.open('POST', this.stageUrl);
                xhr.setRequestHeader('X-CSRF-TOKEN', this.csrf);
                xhr.setRequestHeader('Accept', 'application/json');
                xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
                let waitingNotified = false;
                xhr.upload.onprogress = (e) => {
                    if (! e.lengthComputable || ! onUpload) return;
                    const pct = (e.loaded / e.total) * 100;
                    onUpload(pct);
                    if (pct >= 100 && ! waitingNotified && onWaiting) {
                        waitingNotified = true;
                        onWaiting();
                    }
                };
                xhr.upload.onload = () => {
                    if (! waitingNotified && onWaiting) {
                        waitingNotified = true;
                        onWaiting();
                    }
                };
                xhr.onload = () => {
                    let data = {};
                    try { data = JSON.parse(xhr.responseText || '{}'); } catch (_) {}
                    if (xhr.status >= 200 && xhr.status < 300 && data.ok) resolve(data);
                    else reject(new Error(data.message || data.error || ('Upload failed (' + xhr.status + ')')));
                };
                xhr.onerror = () => reject(new Error('Network error while uploading'));
                const fd = new FormData();
                fd.append('file', file);
                xhr.send(fd);
            });
        },

        async postJson(url, body) {
            const res = await fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': this.csrf,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify(body),
                credentials: 'same-origin',
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) throw new Error(data.message || ('Request failed (' + res.status + ')'));
            return data;
        },

        async postForm(url, formData) {
            const res = await fetch(url, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': this.csrf,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: formData,
                credentials: 'same-origin',
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) throw new Error(data.message || ('Request failed (' + res.status + ')'));
            return data;
        },
    };
};
</script>
@endsection
