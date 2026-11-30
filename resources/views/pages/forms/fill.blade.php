@extends('layouts.app')

@section('content')
@php
    $primaryEmail = $subject['email'] ?? null;
@endphp
<div
    class="max-w-2xl mx-auto space-y-6"
    x-data='{
        fields: @json($prefill),
        signatureName: @json($prefill["full_name"] ?? ""),
        esignOpen: false,
        esignChoice: "primary",
        esignPrimaryEntered: "",
        esignSecondary: "",
        esignAlsoPrimary: true,
        esignProvider: "auto",
        esignError: "",
        showEsignProvider: true,
        primaryEmail: @json($primaryEmail),
        openEsign() {
            this.esignError = "";
            this.esignChoice = "primary";
            this.esignOpen = true;
        },
        confirmEsignSend() {
            this.esignError = "";
            const emailOk = (v) => !!v && /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v);
            if (this.esignChoice === "primary") {
                const p = this.primaryEmail || (this.esignPrimaryEntered || "").trim();
                if (!emailOk(p)) {
                    this.esignError = "Enter a valid primary email address.";
                    return;
                }
            }
            if (this.esignChoice === "secondary") {
                const v = (this.esignSecondary || "").trim();
                if (!emailOk(v)) {
                    this.esignError = "Enter a valid secondary email address.";
                    return;
                }
            }
            const form = document.getElementById("form-fill");
            if (!form) return;
            form.querySelector("#esign_email_choice").value = this.esignChoice;
            form.querySelector("#esign_primary_email").value = !this.primaryEmail && this.esignChoice === "primary"
                ? (this.esignPrimaryEntered || "").trim()
                : (!this.primaryEmail ? (this.esignPrimaryEntered || "").trim() : "");
            form.querySelector("#esign_secondary_email").value = this.esignChoice === "secondary" ? this.esignSecondary.trim() : "";
            form.querySelector("#esign_also_primary").value = this.esignAlsoPrimary ? "1" : "0";
            form.querySelector("#esign_provider").value = this.esignProvider;
            let action = form.querySelector("input[name=action][data-esign-action]");
            if (!action) {
                action = document.createElement("input");
                action.type = "hidden";
                action.name = "action";
                action.dataset.esignAction = "1";
                form.appendChild(action);
            }
            action.value = "send_signature";
            this.esignOpen = false;
            form.requestSubmit();
        }
    }'
>

    <div>
        <a href="{{ route('forms') }}" class="text-[12px] font-semibold text-[#E569B6]">← Back to Forms</a>
        <h1 class="text-[24px] font-extrabold text-[#0f172a] mt-2">{{ $template['name'] }}</h1>
        <p class="text-[13px] text-[#64748b]">Fill out for a {{ strtolower($template['target_label']) }}</p>
    </div>

    @if(!$subject)
        <form method="GET" action="{{ route('forms.fill', $template['id']) }}" class="rounded-2xl border border-[#e6eef9] bg-white p-5 space-y-4">
            <label class="block text-[13px] font-semibold text-[#0f172a]">Select person</label>
            <select name="subject_id" required class="w-full rounded-lg border border-[#e2e8f0] px-3 py-2 text-[13px]">
                <option value="">Choose…</option>
                @foreach($subjects as $s)
                    <option value="{{ $s['id'] }}">{{ $s['name'] }}</option>
                @endforeach
            </select>
            <x-ui.btn variant="primary" type="submit">Continue</x-ui.btn>
        </form>
    @else
        <form method="POST" action="{{ route('forms.store', $template['id']) }}" class="rounded-2xl border border-[#e6eef9] bg-white p-5 space-y-4" id="form-fill">
            @csrf
            <input type="hidden" name="subject_id" value="{{ $subject['id'] }}">
            <input type="hidden" name="fields[signature_image]" id="signature_image" value="">
            <input type="hidden" name="esign_email_choice" id="esign_email_choice" value="primary">
            <input type="hidden" name="esign_primary_email" id="esign_primary_email" value="">
            <input type="hidden" name="esign_secondary_email" id="esign_secondary_email" value="">
            <input type="hidden" name="esign_also_primary" id="esign_also_primary" value="0">
            <input type="hidden" name="esign_provider" id="esign_provider" value="auto">

            <div class="rounded-xl bg-[#f8fbff] border border-[#e6eef9] px-4 py-3 text-[12px] text-[#64748b]">
                Pre-filled for <strong class="text-[#0f172a]">{{ $subject['name'] }}</strong>
                @if(!empty($subject['email']))
                    <span class="block mt-1">Primary email: <strong class="text-[#0f172a]">{{ $subject['email'] }}</strong></span>
                @else
                    <span class="block mt-1 text-[#b91c1c]">No primary email on file — you can enter one when sending for e-signature.</span>
                @endif
            </div>

            @foreach($template['fields'] as $field)
                @include('partials.form-field-input', ['field' => $field])
            @endforeach

            @if($template['requires_signature'])
                <div class="border-t border-[#e2e8f0] pt-4 space-y-3">
                    <div>
                        <label class="block text-[12px] font-semibold text-[#64748b] mb-1">E-Signature (type full name)</label>
                        <input type="text" name="fields[signature_name]" x-model="signatureName"
                               class="w-full rounded-lg border border-[#e2e8f0] px-3 py-2 text-[13px] font-serif italic">
                    </div>
                    <div>
                        <label class="block text-[12px] font-semibold text-[#64748b] mb-1">Or draw signature</label>
                        <canvas id="signature-pad" width="520" height="160"
                                class="w-full border border-[#e2e8f0] rounded-lg bg-white touch-none"></canvas>
                        <button type="button" id="clear-signature" class="mt-2 text-[12px] font-semibold text-[#64748b]">Clear pad</button>
                    </div>
                </div>
            @endif

            <div class="flex flex-wrap gap-2 pt-2">
                <x-ui.btn variant="outline" type="submit" name="action" value="save">Save draft</x-ui.btn>
                @if($template['requires_signature'])
                    <x-ui.btn variant="outline" type="button" @click="openEsign()">Send for e-signature</x-ui.btn>
                @endif
                <x-ui.btn variant="primary" type="submit" name="action" value="sign">Sign now</x-ui.btn>
            </div>
        </form>

        @if($template['requires_signature'])
            @include('partials.forms-esign-send-modal')
        @endif
    @endif
</div>

@if($subject && !empty($template['requires_signature']))
<script src="{{ asset('js/signature.js') }}"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const pad = new SignaturePad('signature-pad');
    document.getElementById('clear-signature')?.addEventListener('click', () => pad.clear());
    document.getElementById('form-fill')?.addEventListener('submit', function () {
        const input = document.getElementById('signature_image');
        if (input) input.value = pad.getBase64();
    });
});
</script>
@endif
@endsection
