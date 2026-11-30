<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
    @page { margin: 0; }
    * { box-sizing: border-box; }
    body { margin: 0; font-family: DejaVu Sans, Arial, sans-serif; color: #111827; }
    .page { width: 612pt; padding: 54pt 54pt 40pt; }
    .agency { font-size: 16pt; font-weight: bold; letter-spacing: 0.3pt; }
    .agency-sub { font-size: 9pt; color: #374151; margin-top: 3pt; white-space: pre-line; line-height: 1.4; }
    .rule { border-bottom: 2pt solid #111827; margin: 14pt 0; }
    .title { font-size: 22pt; font-weight: bold; letter-spacing: 1pt; text-align: right; }
    .title-sub { font-size: 9pt; color: #6b7280; text-align: right; margin-top: 2pt; }
    table.meta { width: 100%; border-collapse: collapse; margin-top: 6pt; }
    table.meta td { padding: 7pt 0; vertical-align: top; font-size: 10.5pt; border-bottom: 0.75pt solid #e5e7eb; }
    .label { font-size: 8pt; font-weight: bold; text-transform: uppercase; letter-spacing: 0.5pt; color: #6b7280; }
    .value { font-size: 11pt; font-weight: bold; margin-top: 2pt; }
    .msg-label { font-size: 8pt; font-weight: bold; text-transform: uppercase; letter-spacing: 0.5pt; color: #6b7280; margin-top: 22pt; }
    .msg { font-size: 10.5pt; line-height: 1.6; margin-top: 6pt; white-space: pre-line; }
    .conf { position: fixed; bottom: 34pt; left: 54pt; right: 54pt; border-top: 0.75pt solid #d1d5db; padding-top: 8pt; font-size: 7.5pt; color: #6b7280; line-height: 1.4; }
</style>
</head>
<body>
<div class="page">
    <table style="width:100%; border-collapse:collapse;">
        <tr>
            <td style="vertical-align:top; width:58%;">
                <div class="agency">{{ $from['name'] }}</div>
                @if($from['address'] || $from['phone'] || $from['fax'])
                    <div class="agency-sub">{{ trim(($from['address'] ? $from['address']."\n" : '').($from['phone'] ? 'Phone: '.$from['phone'] : '').($from['phone'] && $from['fax'] ? '   ·   ' : '').($from['fax'] ? 'Fax: '.$from['fax'] : '')) }}</div>
                @endif
            </td>
            <td style="vertical-align:top; width:42%;">
                <div class="title">FAX</div>
                <div class="title-sub">Cover Sheet</div>
            </td>
        </tr>
    </table>

    <div class="rule"></div>

    <table class="meta">
        <tr>
            <td style="width:60%;"><div class="label">To</div><div class="value">{{ $to ?: '—' }}</div></td>
            <td style="width:40%;"><div class="label">Date</div><div class="value">{{ $date }}</div></td>
        </tr>
        <tr>
            <td><div class="label">Attn</div><div class="value">{{ $attn ?: '—' }}</div></td>
            <td><div class="label">Pages (incl. cover)</div><div class="value">{{ $pages !== '' ? $pages : '—' }}</div></td>
        </tr>
        <tr>
            <td><div class="label">Fax number</div><div class="value">{{ $recipient_fax ?: '—' }}</div></td>
            <td><div class="label">From</div><div class="value">{{ $from['name'] }}</div></td>
        </tr>
        <tr>
            <td colspan="2"><div class="label">Re</div><div class="value">{{ $re ?: '—' }}</div></td>
        </tr>
    </table>

    <div class="msg-label">Message</div>
    <div class="msg">{{ $message }}</div>

    <div class="conf">{{ $confidentiality }}</div>
</div>
</body>
</html>
