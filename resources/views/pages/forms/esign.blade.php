<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign {{ $templateName }} | Serenity Cares</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="{{ asset('js/signature.js') }}"></script>
</head>
<body class="bg-[#EEF3F0] min-h-screen">
<div class="max-w-xl mx-auto py-10 px-4 space-y-6">
    <header class="flex items-center gap-3">
        <div class="w-10 h-10 rounded-[10px] bg-[#C94A9A] text-white font-bold text-[16px] flex items-center justify-center" aria-hidden="true">V</div>
        <div>
            <p class="text-[18px] font-bold text-[#C94A9A] tracking-tight leading-none">Serenity Cares</p>
            <p class="text-[11px] font-semibold uppercase tracking-wide text-[#54655F] mt-1">Electronic signature</p>
        </div>
    </header>

    <div>
        <h1 class="text-[24px] font-extrabold text-[#122420] mt-1">{{ $templateName }}</h1>
        <p class="text-[13px] text-[#54655F] mt-1">Please review and sign for {{ $signerName }}.</p>
    </div>

    @if($errors->any())
        <div class="rounded-xl border border-[#fecaca] bg-[#fef2f2] px-4 py-3 text-[13px] text-[#b91c1c]">
            {{ $errors->first() }}
        </div>
    @endif

    <div class="rounded-2xl border border-[#E3EAE6] bg-white p-5 space-y-3">
        @foreach($fields as $field)
            <div>
                <div class="text-[11px] font-semibold text-[#849790] uppercase">{{ $field['label'] ?? $field['key'] }}</div>
                <div class="text-[14px] text-[#122420] mt-0.5">{{ $values[$field['key'] ?? ''] ?? '—' }}</div>
            </div>
        @endforeach
    </div>

    <form method="POST" action="{{ url('/esign/'.$token) }}" class="rounded-2xl border border-[#E3EAE6] bg-white p-5 space-y-4" id="esign-form">
        @csrf
        <div>
            <label class="block text-[12px] font-semibold text-[#54655F] mb-1">Full legal name</label>
            <input type="text" name="signed_by_name" value="{{ old('signed_by_name', $signerName) }}" required
                   class="w-full rounded-lg border border-[#E3EAE6] px-3 py-2 text-[13px] focus:outline-none focus:ring-2 focus:ring-[#C94A9A]/40">
        </div>
        <div>
            <label class="block text-[12px] font-semibold text-[#54655F] mb-1">Draw signature</label>
            <canvas id="signature-pad" width="480" height="160"
                    class="w-full border border-[#E3EAE6] rounded-lg bg-white touch-none"></canvas>
            <input type="hidden" name="signature_image" id="signature_image">
            <button type="button" id="clear-signature" class="mt-2 text-[12px] font-semibold text-[#54655F]">Clear</button>
        </div>
        <button type="submit" class="inline-flex items-center px-4 py-2.5 rounded-xl bg-[#C94A9A] hover:bg-[#0B5E50] text-white text-[13px] font-semibold">
            Sign &amp; submit
        </button>
    </form>

    <p class="text-center text-[12px] text-[#849790]">Sent via Serenity Cares</p>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const pad = new SignaturePad('signature-pad');
    document.getElementById('clear-signature')?.addEventListener('click', () => pad.clear());
    document.getElementById('esign-form')?.addEventListener('submit', function () {
        document.getElementById('signature_image').value = pad.getBase64();
    });
});
</script>
</body>
</html>
