{{-- EVV rule per authorization + hours taken back from caregiver pay. Serenity Cares Sep 2026 --}}
@php
    $voRules = app(\App\Services\Evv\EvvRuleService::class);
    $voActive = $client->careDetails->filter(fn ($cd) => strcasecmp((string) $cd->status, \App\Models\CareDetail::STATUS_ACTIVE) === 0)->sortByDesc('id')->values();
    $voDed = \App\Models\CaregiverDeduction::where('client_id', $client->id)->where('status', '!=', 'cancelled')
        ->with(['employee', 'applications.payRecord'])->orderByDesc('id')->get();
    $voH = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
@endphp
<div class="vo-card">
    <div class="vo-hd"><div><h3>EVV rule</h3><p>How clock-ins are measured for this client. It drives the caregiver's EVV reminders (app → text → AI call). EVV never blocks billing or pay; the compliance call confirms days worked.</p></div></div>
    @forelse($voActive as $cd)
        @php $voProg = $voRules->programFor(null, $cd, $client); $voR = $voRules->ruleFor($cd, $voProg); @endphp
        <form method="POST" action="{{ route('clients.evv-rule.update', [$client->id, $cd->id]) }}" class="vo-rule"
              x-data="{ rule: @js($cd->evv_rule ?: 'default') }">
            @csrf
            <div class="vo-rule-h"><b>{{ $voProg === 'MICH' ? 'MICH / ICO' : $voProg }} · {{ $cd->authorization_number ?: 'Authorization #'.$cd->id }}</b><span>Now: {{ $voR['label'] }}{{ $voR['default'] ? ' (program default)' : '' }}</span>@if($voR['note'])<em>{{ $voR['note'] }}</em>@endif</div>
            <div class="vo-rule-f">
                <select name="evv_rule" x-model="rule" class="vo-in">
                    <option value="default">Program default ({{ $voProg === 'DHS' ? 'days per week' : ($voProg === 'DAAA' ? 'units on set days, else hours a week' : 'hours a week') }})</option>
                    @foreach(\App\Services\Evv\EvvRuleService::RULES as $k => $lbl)<option value="{{ $k }}">{{ $lbl }}</option>@endforeach
                </select>
                <label x-show="rule === 'days_per_week' || (rule === 'default' && @js($voProg === 'DHS'))">Days a week <input type="number" min="1" max="7" name="required_days_per_week" value="{{ $cd->required_days_per_week }}" class="vo-in s"></label>
                <span class="vo-days" x-show="rule === 'set_days'">
                    @foreach(\App\Services\Evv\EvvRuleService::WEEKDAYS as $k => $lbl)
                        <label><input type="checkbox" name="evv_set_days[]" value="{{ $k }}" @checked(in_array($k, $voRules->setDays($cd), true))>{{ $lbl }}</label>
                    @endforeach
                </span>
                <span class="vo-days" x-show="rule === 'day_units'">
@foreach(\App\Services\Evv\EvvRuleService::WEEKDAYS as $k => $lbl)
<label>{{ $lbl }} <input type="number" step="0.25" min="0" max="96" name="evv_day_units[{{ $k }}]" value="{{ $voRules->dayUnits($cd)[$k] ?? '' }}" class="vo-in s" style="width:64px" placeholder="0" aria-label="{{ $lbl }} units"></label>
@endforeach
</span>
<button class="vo-btn pri">Save</button>
            </div>
            <p class="vo-hint" x-show="rule === 'weekly_hours' || (rule === 'default' && @js($voProg !== 'DHS' && $voR['rule'] === 'weekly_hours'))">Uses the authorization's weekly hours{{ $voR['weekly_hours'] ? ' ('.$voH($voR['weekly_hours']).' hrs a week'.(! empty($voR['plan']) ? ', plan '.$voR['plan']['days'].' days × '.$voH($voR['plan']['per_day']).' hrs' : '').')' : '' }}. A period total (e.g. UnitedHealthcare) is spread over the weeks it covers. No set days; up to 8 hours a day count unless the visit is overridden.</p>
<p class="vo-hint" x-show="rule === 'day_units'">Enter the units per day from the Compass authorization (4 units = 1 hour). Each day with units is required; a hospital or not-served day is taken off the bill.</p>
<p class="vo-hint" x-show="rule === 'monthly_hours'">Uses the authorization's monthly hours{{ $voR['monthly_hours'] ? ' ('.$voH($voR['monthly_hours']).' hrs)' : '' }}. Reminders start if clocked hours fall well behind pace.</p>
        </form>
    @empty
        <p class="vo-empty">No active authorization.</p>
    @endforelse
</div>

@if($voDed->isNotEmpty())
<div class="vo-card">
    <div class="vo-hd"><div><h3>Hours taken back from caregiver pay</h3><p>Hours a caregiver owed from this client's underpaid or rejected bills, and where they came out.</p></div></div>
    <table class="vo-t">
        <thead><tr><th>Caregiver</th><th>Why</th><th>Hours</th><th>Deducted</th><th>Status</th></tr></thead>
        <tbody>
        @foreach($voDed as $d)
            <tr>
                <td><b>{{ optional($d->employee)->first_name }} {{ optional($d->employee)->last_name }}</b></td>
                <td><span>{{ $d->reason }}</span></td>
                <td class="n">{{ $voH($d->hours_owed) }}</td>
                <td>
                    @forelse($d->applications->sortBy('period_key') as $ap)
                        <span class="vo-ln">{{ \Carbon\Carbon::createFromFormat('!Y-m', $ap->period_key)->format('M Y') }}: −{{ $voH($ap->hours) }} hrs</span>
                    @empty
                        <span class="vo-ln"><em>{{ $d->method === 'payroll' ? 'Next payroll' : '—' }}</em></span>
                    @endforelse
                </td>
                <td><span class="vo-pill {{ $d->isActive() ? 'a' : ($d->status === 'written_off' ? 'r' : 'g') }}">{{ $d->statusLabel() }}</span></td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
@endif
