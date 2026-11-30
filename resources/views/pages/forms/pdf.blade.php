{{--
    In-app form PDF (signed copy, e-sign copy, and blank print) — Supportive Solutions Home Care letterhead.
    Matches the SSHC form design (v2.2): logo header, leaf section headers, write-on lines,
    green signature band, Suite 200 footer. Sep 2026.
    Vars: $template, $fields, $values, $subjectName, $submission (null = blank form).
    Field types: text (default) · textarea · date · time · select (options) · section (heading only).
--}}
@php
    $submission = $submission ?? null;
    $blank = empty($submission);
    $values = $values ?? [];
    $fields = array_values($fields ?? ($template->fields ?? []));
    $agency = 'Supportive Solutions Home Care LLC';
    $addr = '24423 Southfield Rd, Suite 200, Southfield, MI 48075';
    $contact = '(313) 977-6888  ·  Fax (313) 887-8709  ·  supportivesolutionshomecare.com';
    $logoPath = public_path('form-assets/sshc-logo.png');
    $logo = is_file($logoPath) ? 'data:image/png;base64,'.base64_encode(file_get_contents($logoPath)) : null;
    $leaf = 'data:image/svg+xml;base64,'.base64_encode('<svg xmlns="http://www.w3.org/2000/svg" width="14" height="13" viewBox="0 0 14 13"><path d="M2 12 C4 5 9 3 13 3 C12 9 7 12 2 12 Z" fill="#8CC63F"/><path d="M2 12 C1 7 3 3 6 1 C7 6 5 10 2 12 Z" fill="#0071BC"/></svg>');
    $forClient = ($template->target_type ?? 'client') !== 'employee';
    $isIncident = str_contains(strtolower($template->name ?? ''), 'incident');
    $code = 'SSHC-'.strtoupper(\Illuminate\Support\Str::of($template->name ?? 'Form')->explode(' ')->map(fn ($w) => mb_substr($w, 0, 1))->implode(''));

    // Group fields into sections; consecutive short fields pair up two per row.
    $sections = [];
    $cur = null;
    foreach ($fields as $f) {
        if (($f['type'] ?? '') === 'section') {
            if ($cur) { $sections[] = $cur; }
            $cur = ['title' => $f['label'] ?? '', 'fields' => []];
            continue;
        }
        if (in_array($f['key'] ?? '', ['signature_image', 'signature_name'], true)) { continue; }
        if (! $cur) { $cur = ['title' => 'Details', 'fields' => []]; }
        $cur['fields'][] = $f;
    }
    if ($cur) { $sections[] = $cur; }
    $rowsFor = function (array $fs) {
        $rows = []; $pair = [];
        foreach ($fs as $f) {
            $wide = in_array($f['type'] ?? 'text', ['textarea', 'select'], true) || ! empty($f['wide']);
            if ($wide) { if ($pair) { $rows[] = $pair; $pair = []; } $rows[] = [$f]; continue; }
            $pair[] = $f;
            if (count($pair) === 2) { $rows[] = $pair; $pair = []; }
        }
        if ($pair) { $rows[] = $pair; }
        return $rows;
    };
    $val = function ($f) use ($values, $blank) {
        if ($blank) { return ''; }
        $v = $values[$f['key'] ?? ''] ?? '';
        if (is_array($v)) { $v = implode(', ', $v); }
        if (($f['type'] ?? '') === 'date' && $v) {
            try { $v = \Carbon\Carbon::parse($v)->format('m/d/Y'); } catch (\Throwable $e) {}
        }
        return trim((string) $v);
    };
    $ink = $blank ? null : ($submission->signature_image ?: data_get($submission->field_values, 'signature_image'));
    // A signature pad that was never drawn on still saves a transparent PNG; treat that as no ink.
    if ($ink && function_exists('imagecreatefromstring') && str_contains($ink, 'base64,')) {
        $im = @imagecreatefromstring(base64_decode(substr($ink, strpos($ink, 'base64,') + 7)));
        if ($im) {
            $w = imagesx($im); $h = imagesy($im); $hasInk = false;
            for ($yy = 0; $yy < $h && ! $hasInk; $yy += 3) {
                for ($xx = 0; $xx < $w; $xx += 3) {
                    $c = imagecolorsforindex($im, imagecolorat($im, $xx, $yy));
                    if ($c['alpha'] < 100 && ($c['red'] + $c['green'] + $c['blue']) < 600) { $hasInk = true; break; }
                }
            }
            imagedestroy($im);
            if (! $hasInk) { $ink = null; }
        }
    }
    $typedSig = $blank ? null : (data_get($submission->field_values, 'signature_name') ?: $submission->signed_by_name);
@endphp
<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8">

<title>{{ $template->name }}</title>
<style>
    @page { margin: 26px 42px 58px 42px; }
    * { box-sizing: border-box; }
    body { font-family: Helvetica, Arial, sans-serif; font-size: 10px; color: #1E2A36; margin: 0; }
    table { border-collapse: collapse; width: 100%; }
    .hd td { vertical-align: middle; }
    .hd .logo img { width: 112px; }
    .hd .ttl { text-align: right; }
    .kick { font-size: 7.5px; font-weight: bold; letter-spacing: 1.2px; color: #4C8A24; text-transform: uppercase; }
    .title { font-size: 22px; font-weight: bold; color: #0071BC; line-height: 1.1; margin-top: 2px; }
    .sub { font-size: 8.5px; color: #667384; margin-top: 3px; }
    .rule { margin: 7px 0 10px; height: 3px; }
    .rule td { height: 3px; padding: 0; }
    .meta { background: #F4F8FC; border: 1px solid #DCE4EC; border-radius: 4px; padding: 7px 10px; font-size: 9px; color: #0B3A5E; margin-bottom: 12px; }
    .meta b { color: #0B3A5E; }
    .sec { margin-top: 9px; }
    .sh td { padding: 0 0 4px; border-bottom: 1px solid #DCE4EC; }
    .sh img { width: 12px; height: 11px; vertical-align: -1px; margin-right: 5px; }
    .sh span { font-size: 10.5px; font-weight: bold; color: #0B3A5E; text-transform: uppercase; letter-spacing: .6px; }
    .fr td { padding: 5px 0 0; vertical-align: top; }
    .fr td.gap { width: 18px; }
    .lb { font-size: 6.8px; font-weight: bold; color: #667384; text-transform: uppercase; letter-spacing: .5px; }
    .ln { border-bottom: 1px solid #B9C6D3; min-height: 16px; padding: 3px 1px 1px; font-size: 10.5px; color: #0B3A5E; }
    .ln.tall { min-height: 46px; }
    .ln.empty.tall { min-height: 0; border-bottom: 0; }
    .ruled div { border-bottom: 1px solid #B9C6D3; height: 16px; }
    .opts { margin-top: 3px; }
    .opts td { padding: 2px 0; font-size: 9.5px; color: #1E2A36; width: 33%; vertical-align: middle; }
    .box { display: inline-block; width: 8px; height: 8px; border: 1px solid #0071BC; margin-right: 5px; vertical-align: -1px; }
    .note { margin-top: 10px; border-left: 3px solid #8CC63F; background: #F5FAEE; padding: 6px 9px; font-size: 8.5px; color: #1E2A36; }
    .sig { margin-top: 12px; background: #F5FAEE; border: 1px solid #8CC63F; border-radius: 4px; padding: 10px 12px; }
    .sig td { vertical-align: bottom; padding: 0 8px 0 0; }
    .sig .ink img { max-width: 220px; max-height: 58px; }
    .sig .nm { font-size: 14px; font-style: italic; font-weight: bold; color: #0B3A5E; }
    .sig .sl { border-bottom: 1px solid #0B3A5E; height: 26px; }
    .sig .cap { font-size: 6.8px; font-weight: bold; color: #4C8A24; text-transform: uppercase; letter-spacing: .5px; padding-top: 3px; }
    .sig .lock { font-size: 7.5px; color: #667384; margin-top: 6px; }
    .ft { position: fixed; bottom: -46px; left: 0; right: 0; border-top: 1px solid #DCE4EC; padding-top: 5px; font-size: 7px; color: #667384; }
    .ft td { vertical-align: top; }
    .ft b { color: #0071BC; font-size: 7.5px; }
</style>
</head>
<body>
<div class="ft">
    <table><tr>
        <td><b>{{ $agency }}</b><br>{{ $addr }}  ·  {{ $contact }}</td>
        <td style="text-align:right; width: 150px;">{{ $code }}  Rev. 09/2026<br>@if(! $blank)Record #{{ $submission->id }}@else&nbsp;@endif</td>
    </tr></table>
</div>

<table class="hd"><tr>
    <td class="logo">@if($logo)<img src="{{ $logo }}" alt="Supportive Solutions Home Care">@else<b style="color:#0071BC;font-size:14px">SUPPORTIVE</b>@endif</td>
    <td class="ttl">
        <div class="kick">{{ $forClient ? 'Client record' : 'Caregiver record' }}</div>
        <div class="title">{{ $template->name }}</div>
        <div class="sub">{{ $blank ? 'Please print clearly' : ($template->description ?: 'Completed in Serenity Cares') }}</div>
    </td>
</tr></table>
<table class="rule"><tr><td style="width:38%; background:#0071BC"></td><td style="background:#8CC63F"></td></tr></table>

@if(! $blank)
<div class="meta">
    <b>{{ $forClient ? 'Client' : 'Caregiver' }}:</b> {{ $subjectName }}
    &nbsp;·&nbsp; <b>Record #</b>{{ $submission->id }}
    &nbsp;·&nbsp; <b>Created</b> {{ $submission->created_at?->format('M j, Y') }}
</div>
@endif

@foreach($sections as $s)
<div class="sec">
    <table class="sh"><tr><td><img src="{{ $leaf }}" alt=""><span>{{ $s['title'] }}</span></td></tr></table>
    @foreach($rowsFor($s['fields']) as $row)
    <table class="fr"><tr>
        @foreach($row as $i => $f)
            @if($i === 1)<td class="gap"></td>@endif
            @php $v = $val($f); $t = $f['type'] ?? 'text'; @endphp
            <td style="width: {{ count($row) === 1 ? '100%' : '48%' }}">
                <div class="lb">{{ $f['label'] ?? $f['key'] }}</div>
                @if($t === 'select' && $blank && ! empty($f['options']))
                    <table class="opts">@foreach(array_chunk($f['options'], 3) as $chunk)<tr>@foreach($chunk as $o)<td><span class="box"></span>{{ $o }}</td>@endforeach @for($k = count($chunk); $k < 3; $k++)<td></td>@endfor</tr>@endforeach</table>
                @elseif($t === 'textarea' && $v === '')
                    <div class="ruled"><div></div><div></div>@if(! empty($f['lines']) && $f['lines'] > 2)<div></div>@endif</div>
                @elseif($t === 'textarea')
                    <div class="ln tall">{!! nl2br(e($v)) !!}</div>
                @else
                    <div class="ln">{{ $v !== '' ? $v : ($blank ? '' : '—') }}</div>
                @endif
            </td>
        @endforeach
        @if(count($row) === 1 && ! in_array($row[0]['type'] ?? 'text', ['textarea', 'select'], true) && empty($row[0]['wide']))<td class="gap"></td><td style="width:48%"></td>@endif
    </tr></table>
    @endforeach
</div>
@endforeach

@if($isIncident)
<div class="note"><b>Suspected abuse, neglect or exploitation?</b> Call Michigan Adult Protective Services right away at <b>855-444-3911</b> (24 hours a day), then complete this report. In an emergency, call 911 first.</div>
@endif

@if($template->requires_signature ?? true)
<div class="sig">
    <table><tr>
        <td style="width:46%">
            @if($ink)<div class="ink"><img src="{{ $ink }}" alt="Signature"></div>
            @elseif($typedSig)<div class="nm">{{ $typedSig }}</div>
            @else<div class="sl"></div>@endif
            <div class="cap">Signature</div>
        </td>
        <td style="width:32%">
            <div class="sl" style="padding-top:10px; font-size:10px; color:#0B3A5E;">{{ $blank ? '' : $submission->signed_by_name }}</div>
            <div class="cap">Printed name</div>
        </td>
        <td style="width:22%">
            <div class="sl" style="padding-top:10px; font-size:10px; color:#0B3A5E;">{{ $blank ? '' : $submission->signed_at?->format('m/d/Y') }}</div>
            <div class="cap">Date</div>
        </td>
    </tr></table>
    @if(! $blank && $submission->signed_at)
    <div class="lock">Electronically signed {{ $submission->signed_at->format('M j, Y g:i A') }} · This document is locked and cannot be edited.</div>
    @endif
</div>
@endif
</body>
</html>
