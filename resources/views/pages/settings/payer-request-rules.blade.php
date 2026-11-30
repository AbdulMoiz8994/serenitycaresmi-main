@extends('pages.settings.shell')

@section('settings_body')
<div class="vx-page va va-rules">
    <div class="vx-lhead">
        <div>
            <h1 class="vx-h1">Payer request rules</h1>
            <p class="va-sub">How each insurance company wants an authorization requested. The Authorizations page uses these to build every request.</p>
        </div>
    </div>

    @if(session('success'))
        <div class="va-flash va-flash-ok">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="va-flash va-flash-warn">{{ $errors->first() }}</div>
    @endif

    <div class="va-note">
        A payer set to <b>Default</b> gets an email draft to the case coordinator on the client's chart, which is how requests have always worked.
        Payers come from <b>Directory → Payers / MCOs</b>. DHS Home Help clients (no MCO) use the <b>{{ \App\Support\PayerRequestRules::DHS_PAYER }}</b> rule.
        Nothing sends automatically: every request is staged as a draft for review.
    </div>

    <form method="POST" action="{{ route('settings.payer-request-rules.update') }}">
        @csrf
        <div class="va-rulelist">
            @foreach($payers as $i => $payer)
                @php
                    $r = $rules[mb_strtolower($payer)] ?? null;
                    $o = fn ($k, $d = '') => old('rows.'.$i.'.'.$k, $r[$k] ?? $d);
                @endphp
                <section class="va-rule" x-data="{ m: @js((string) $o('method')), to: @js((string) $o('send_to', 'coord')) }">
                    <input type="hidden" name="rows[{{ $i }}][payer]" value="{{ $payer }}">
                    <div class="va-rule-h">
                        <div>
                            <h2>{{ $payer }}</h2>
                            <span>{{ $counts[mb_strtolower($payer)] ?? 0 }} active client{{ ($counts[mb_strtolower($payer)] ?? 0) === 1 ? '' : 's' }}</span>
                        </div>
                        <div class="va-meth" role="radiogroup" aria-label="Method for {{ $payer }}">
                            <label><input type="radio" name="rows[{{ $i }}][method]" value="" x-model="m"> Default</label>
                            @foreach(\App\Support\PayerRequestRules::METHODS as $k => $lbl)
                                <label><input type="radio" name="rows[{{ $i }}][method]" value="{{ $k }}" x-model="m"> {{ $lbl }}</label>
                            @endforeach
                        </div>
                    </div>
                    <div class="va-rule-b" x-show="m !== ''" x-cloak>
                        <div class="va-fld">
                            <label>Send to</label>
                            <select name="rows[{{ $i }}][send_to]" x-model="to">
                                @foreach(\App\Support\PayerRequestRules::SEND_TO as $k => $lbl)
                                    <option value="{{ $k }}">{{ $lbl }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="va-fld">
                            <label x-text="m === 'fax' ? 'Payer fax number' : (m === 'portal' ? 'Portal name or link' : 'Payer email address')"></label>
                            <input name="rows[{{ $i }}][destination]" value="{{ $o('destination') }}" :placeholder="to === 'payer' || m === 'portal' ? 'Required' : 'Only when sending to the payer directly'">
                        </div>
                        <div class="va-fld">
                            <label>Form or template</label>
                            <select name="rows[{{ $i }}][template]">
                                <option value="">Automatic (by program)</option>
                                @foreach(\App\Support\PayerRequestRules::TEMPLATES as $k => $lbl)
                                    <option value="{{ $k }}" @selected($o('template') === $k)>{{ $lbl }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="va-fld">
                            <label>Always attach</label>
                            <input name="rows[{{ $i }}][attach]" value="{{ $o('attach') }}" placeholder="e.g. Fax cover sheet, Current authorization">
                        </div>
                        <div class="va-fld va-span">
                            <label>Notes for staff</label>
                            <input name="rows[{{ $i }}][note]" value="{{ $o('note') }}" placeholder="e.g. Allow 5 business days; call the UM line if no reply">
                        </div>
                    </div>
                    <p class="va-rule-d" x-show="m === ''">Email draft to the case coordinator on the chart{{ $payer === \App\Support\PayerRequestRules::DHS_PAYER ? ' (ASW if no coordinator)' : '' }}.</p>
                </section>
            @endforeach
        </div>
        <div class="va-savebar">
            <a href="{{ route('authorizations') }}" class="va-btn">Back to Authorizations</a>
            <button type="submit" class="va-btn va-btn-pri">Save rules</button>
        </div>
    </form>
</div>
@endsection
