{{--
    Official MDHHS Live-In Caregiver Attestation (BPHASA-2421). The three state-form
    pages are rendered as full-page backgrounds; the caregiver (Section 1) and
    beneficiary (Section 2) fields are overlaid on page 2 at coordinates measured
    from the real form. Signature + Date Signed are left blank for wet signing.
--}}
@php
    $cg = $caregiver;
    $cgFirst = $cg->first_name ?? '';
    $cgLast  = $cg->last_name ?? '';
    $cgAddr  = $cg->address ?? '';
    $cgCity  = $cg->city ?? '';
    $cgState = $cg->state ?? '';
    $cgZip   = $cg->zip_code ?? '';
    $cgEmail = $cg->email ?? '';
    $cgPhone = $cg->phone ?? '';
    $cgChamps = $cg->champs_provider_id ?? '';

    $clFirst = $client->first_name ?? '';
    $clLast  = $client->last_name ?? '';
    $clMember = $client->member_id ?? '';
    $clAddr  = $client->address ?? '';
    $clCity  = $client->city ?? '';
    $clState = $client->state ?? '';
    $clZip   = $client->zip ?? '';

    // Purpose of Attestation: Initial Request by default; a Renewal once a prior
    // live-in exemption has already been approved for this assignment.
    $purpose = ($assignment?->live_in_exemption_approved_at) ? 'renewal' : 'initial';

    // Program box: DHS Home Help defaults to "Home Help"; MICH waiver → "MI Health Link".
    $programBox = $program === 'MICH' ? 'mi_health_link' : 'home_help';

    // Checkbox X centres (pt), then offset to place the glyph inside the printed square.
    $purposeXY = [
        'initial'    => [234.0, 86.0],
        'address'    => [340.6, 86.0],
        'renewal'    => [459.4, 86.0],
    ];
    $programXY = [
        'behavioral'     => [112.6, 376.7],
        'home_help'      => [234.0, 376.7],
        'mi_choice'      => [323.4, 376.7],
        'mi_health_link' => [406.8, 376.7],
    ];
    $pX = $purposeXY[$purpose];
    $gX = $programXY[$programBox];

    $img1 = public_path('form-assets/liform-1.png');
    $img2 = public_path('form-assets/liform-2.png');
    $img3 = public_path('form-assets/liform-3.png');
@endphp
<!DOCTYPE html>
<html>
<head><meta charset="utf-8">
    
    <style>
        @page { margin: 0; }
        html, body { margin: 0; padding: 0; }
        .page { position: relative; width: 612pt; height: 792pt; page-break-after: always; overflow: hidden; }
        .page:last-child { page-break-after: auto; }
        .bg { position: absolute; top: 0; left: 0; width: 612pt; height: 792pt; }
        .f { position: absolute; font-family: Arial, Helvetica, sans-serif; font-size: 10pt; color: #10233f; line-height: 1; }
        .x { position: absolute; font-family: Arial, Helvetica, sans-serif; font-size: 11pt; font-weight: bold; color: #10233f; line-height: 1; }
    </style>
</head>
<body>
    {{-- Page 1 — instructions (no data) --}}
    <div class="page"><img class="bg" src="{{ $img1 }}"></div>

    {{-- Page 2 — the fillable form --}}
    <div class="page">
        <img class="bg" src="{{ $img2 }}">

        {{-- Purpose of Attestation --}}
        <div class="x" style="left: {{ $pX[0] }}pt; top: {{ $pX[1] }}pt;">X</div>

        {{-- SECTION 1 — Caregiver --}}
        <div class="f" style="left: 28pt; top: 141pt;">{{ $cgFirst }}</div>
        <div class="f" style="left: 292pt; top: 141pt;">{{ $cgLast }}</div>
        <div class="f" style="left: 28pt; top: 188pt;">{{ $cgAddr }}</div>
        <div class="f" style="left: 310pt; top: 188pt;">{{ $cgCity }}</div>
        <div class="f" style="left: 423pt; top: 188pt;">{{ $cgState }}</div>
        <div class="f" style="left: 499pt; top: 188pt;">{{ $cgZip }}</div>
        <div class="f" style="left: 28pt; top: 236pt;">{{ $cgEmail }}</div>
        <div class="f" style="left: 214pt; top: 236pt;">{{ $cgPhone }}</div>
        <div class="f" style="left: 406pt; top: 236pt;">{{ $cgChamps }}</div>

        {{-- SECTION 2 — Beneficiary (client) --}}
        <div class="f" style="left: 28pt; top: 306pt;">{{ $clFirst }}</div>
        <div class="f" style="left: 203pt; top: 306pt;">{{ $clLast }}</div>
        <div class="f" style="left: 399pt; top: 306pt;">{{ $clMember }}</div>
        <div class="f" style="left: 28pt; top: 354pt;">{{ $clAddr }}</div>
        <div class="f" style="left: 214pt; top: 354pt;">{{ $clCity }}</div>
        <div class="f" style="left: 403pt; top: 354pt;">{{ $clState }}</div>
        <div class="f" style="left: 499pt; top: 354pt;">{{ $clZip }}</div>

        {{-- Program --}}
        <div class="x" style="left: {{ $gX[0] }}pt; top: {{ $gX[1] }}pt;">X</div>
    </div>

    {{-- Page 3 — staff signature + notices (no data) --}}
    <div class="page"><img class="bg" src="{{ $img3 }}"></div>
</body>
</html>
