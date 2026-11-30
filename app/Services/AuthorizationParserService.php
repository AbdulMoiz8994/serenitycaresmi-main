<?php

namespace App\Services;

/**
 * No-key parser for authorization source documents. Extracts embedded text from
 * a PDF with Ghostscript (txtwrite device — no OCR, no API key) and pulls the
 * fields out with tolerant label/value regex so it works across MCO letter
 * layouts (Aetna, Meridian, Molina…) and the DHS-1210 Time & Task Sheet.
 *
 * Image-only PDFs (scanned with no text layer) and photos yield no text from
 * Ghostscript; when Claude is configured, visionDhs() / visionMich() fill the
 * gaps. Staff always confirm before saving a Care Detail.
 */
class AuthorizationParserService
{
    /** Parse an uploaded file for the given program. Returns [] if nothing usable. */
    public function parse(string $absolutePath, string $program): array
    {
        $text = $this->extractText($absolutePath);
        $fields = trim($text) === '' ? [] : ($program === 'DHS' ? $this->parseDhs($text) : $this->parseMich($text));

        // Scanned / faxed pages often have no text layer. Fall back to Claude vision
        // for both DHS Time & Task sheets and MICH PA letters, filling only gaps.
        if ($program === 'DHS' && (empty($fields['monthly_hours']) && empty($fields['task_schedule']) && empty($fields['sheets']))) {
            $ai = $this->visionDhs($absolutePath);
            foreach ($ai as $k => $v) {
                if (! isset($fields[$k]) || $fields[$k] === '' || $fields[$k] === null) {
                    $fields[$k] = $v;
                }
            }
        }

        if ($program !== 'DHS' && (empty($fields['start_date']) || (empty($fields['units_per_period']) && empty($fields['total_units'])))) {
            $ai = $this->visionMich($absolutePath);
            foreach ($ai as $k => $v) {
                if (! isset($fields[$k]) || $fields[$k] === '' || $fields[$k] === null) {
                    $fields[$k] = $v;
                }
            }
        }

        return $fields;
    }

    /** Extract embedded text via pdftotext / Ghostscript txtwrite (no OCR / no key). */
    public function extractText(string $absolutePath): string
    {
        if (! is_file($absolutePath) || ! function_exists('shell_exec')) {
            return '';
        }

        // Only attempt PDFs; images have no text layer without OCR.
        $mime = @mime_content_type($absolutePath) ?: '';
        $ext = strtolower(pathinfo($absolutePath, PATHINFO_EXTENSION));
        if (! str_contains($mime, 'pdf') && $ext !== 'pdf') {
            return '';
        }

        // A .pdf name whose bytes are plain text (local fixtures, mislabeled exports).
        // Real PDFs start with %PDF and keep the Ghostscript / pdftotext path below.
        $rawHead = @file_get_contents($absolutePath, false, null, 0, 16);
        if (is_string($rawHead) && $rawHead !== '' && ! str_starts_with(ltrim($rawHead), '%PDF')) {
            $raw = (string) file_get_contents($absolutePath);
            $sample = substr($raw, 0, 2000);
            if (mb_check_encoding($sample, 'UTF-8') && preg_match('/[A-Za-z]{3,}/', $sample)) {
                return $raw;
            }
        }

        // Windows / Laragon: poppler pdftotext is often available when `gs` is not.
        $pdftotext = $this->resolveBinary([
            'pdftotext',
            'C:\\laragon\\bin\\git\\mingw64\\bin\\pdftotext.exe',
            'C:\\Program Files\\Git\\mingw64\\bin\\pdftotext.exe',
        ]);
        if ($pdftotext !== null) {
            $out = @shell_exec(escapeshellarg($pdftotext).' -layout '
                .escapeshellarg($absolutePath).' - 2>'.(PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null'));
            if (is_string($out) && trim($out) !== '') {
                return $out;
            }
        }

        $gs = $this->resolveBinary([
            'gs',
            'gswin64c',
            'gswin32c',
            'C:\\Program Files\\gs\\gs10.04.0\\bin\\gswin64c.exe',
            'C:\\Program Files\\gs\\gs10.03.1\\bin\\gswin64c.exe',
            'C:\\Program Files\\gs\\gs10.02.1\\bin\\gswin64c.exe',
        ]) ?? 'gs';

        $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';

        // Preferred: reconstruct the reading order from per-glyph bounding boxes
        // (txtwrite TextFormat=0 emits XML with a bbox on every glyph). MCO
        // letters and the DHS-1210 sheet use a two-column "label / value" layout
        // that the plain txtwrite device reorders — often emitting a value
        // *before* its label — which breaks label:value regexes. Rebuilding lines
        // from glyph positions keeps each "Label: value" pair intact.
        $xml = @shell_exec(escapeshellarg($gs)
            .' -q -dNOPAUSE -dBATCH -dSAFER -sDEVICE=txtwrite -dTextFormat=0 -sOutputFile=- '
            .escapeshellarg($absolutePath).' 2>'.$null);
        if (is_string($xml) && $xml !== '') {
            $reconstructed = $this->reconstructFromGlyphs($xml);
            if (trim($reconstructed) !== '') {
                return $reconstructed;
            }
        }

        // Fallback: plain txtwrite output (older Ghostscript, or if the glyph
        // reconstruction yields nothing).
        $out = @shell_exec(escapeshellarg($gs)
            .' -q -dNOPAUSE -dBATCH -dSAFER -sDEVICE=txtwrite -sOutputFile=- '
            .escapeshellarg($absolutePath).' 2>'.$null);

        if (is_string($out) && trim($out) !== '') {
            return $out;
        }

        // Plain-text files saved with a .pdf name (local fixtures). Real PDFs start with %PDF
        // and stay empty when they have no text layer, so scanned files are not treated as read.
        $raw = @file_get_contents($absolutePath);
        if (is_string($raw) && $raw !== '' && ! str_starts_with(ltrim($raw), '%PDF')) {
            $sample = substr($raw, 0, 2000);
            if (mb_check_encoding($sample, 'UTF-8') && preg_match('/[A-Za-z]{3,}/', $sample)) {
                return $raw;
            }
        }

        return '';
    }

    /**
     * @param  list<string>  $candidates
     */
    protected function resolveBinary(array $candidates): ?string
    {
        foreach ($candidates as $candidate) {
            if ($candidate === '') {
                continue;
            }
            if ((str_contains($candidate, '\\') || str_contains($candidate, '/')) && is_file($candidate)) {
                return $candidate;
            }
            if (PHP_OS_FAMILY === 'Windows') {
                $where = trim((string) @shell_exec('where.exe '.escapeshellarg($candidate).' 2>NUL'));
                if ($where !== '') {
                    $first = preg_split('/\r\n|\n/', $where)[0] ?? '';

                    return $first !== '' ? $first : null;
                }
            } else {
                $path = trim((string) @shell_exec('command -v '.escapeshellarg($candidate).' 2>/dev/null'));
                if ($path !== '') {
                    return $path;
                }
            }
        }

        return null;
    }

    /**
     * Rebuild text lines from txtwrite TextFormat=0 glyph bboxes, in reading
     * order (rows top-to-bottom, glyphs left-to-right). This mirrors what a
     * layout-preserving extractor (e.g. pdftotext -layout) produces.
     */
    private function reconstructFromGlyphs(string $xml): string
    {
        $lines = [];

        // Split per page so rows on different pages never merge into one line.
        foreach (preg_split('/<page\b/i', $xml) as $page) {
            if (! preg_match_all('/<char\s+bbox="([\d.\-]+) ([\d.\-]+) ([\d.\-]+) ([\d.\-]+)"\s+c="(.*?)"\s*\/>/s', $page, $matches, PREG_SET_ORDER)) {
                continue;
            }

            // Cluster glyphs into rows by their baseline (y0), rounded to absorb
            // sub-pixel drift between the label and value columns.
            $rows = [];
            foreach ($matches as $m) {
                $x0 = (float) $m[1];
                $y0 = (float) $m[2];
                $x1 = (float) $m[3];
                $c = $this->decodeGlyph($m[5]);
                if ($c === '') {
                    $c = ' ';
                }
                $rows[(int) round($y0 / 3.0)][] = [$x0, $x1, $c];
            }

            // PDF y grows upward, so higher keys sit higher on the page.
            krsort($rows);
            foreach ($rows as $glyphs) {
                usort($glyphs, fn ($a, $b) => $a[0] <=> $b[0]);
                $line = '';
                $prevX1 = null;
                foreach ($glyphs as [$x0, $x1, $c]) {
                    // Insert a space when there's a visible gap between glyphs.
                    if ($prevX1 !== null && ($x0 - $prevX1) > 1.5) {
                        $line .= ' ';
                    }
                    $line .= $c;
                    $prevX1 = $x1;
                }
                $lines[] = rtrim($line);
            }
        }

        return implode("\n", $lines);
    }

    /** txtwrite XML-escapes the c="" glyph attribute; turn entities back to text. */
    private function decodeGlyph(string $c): string
    {
        return str_replace(
            ['&amp;', '&lt;', '&gt;', '&quot;', '&#39;', '&apos;'],
            ['&', '<', '>', '"', "'", "'"],
            $c
        );
    }

    /** MICH prior authorization — label/value fields common to the MCO letters. */
    /**
 * Read a scanned / faxed MICH prior-authorization letter with Claude vision.
 * Returns the same keys parseMich() does; [] when AI isn't configured or the
 * letter can't be read. Values are only suggestions — staff confirm them.
 *
 * @return array<string, mixed>
 */
/**
 * Vision fallback for scanned DHS-1210 Time & Task sheets (no text layer).
 * Returns the same keys parseDhs() does; [] when AI isn't configured.
 *
 * @return array<string, mixed>
 */
public function visionDhs(string $absolutePath): array
{
    try {
        $claude = app(\App\Services\Ai\ClaudeService::class);
        if (! $claude->isConfigured() || ! is_file($absolutePath) || filesize($absolutePath) > 9 * 1024 * 1024) {
            return [];
        }
        $mime = @mime_content_type($absolutePath) ?: 'application/pdf';
        $data = base64_encode((string) file_get_contents($absolutePath));
        $block = str_contains($mime, 'pdf')
            ? ['type' => 'document', 'source' => ['type' => 'base64', 'media_type' => 'application/pdf', 'data' => $data]]
            : ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $mime, 'data' => $data]];
        $system = 'You read Michigan DHS-1210 Home Help Time and Task sheets for a home-care agency. '
            .'Return ONLY a JSON object with these keys: monthly_hours (decimal hours for "Total per month", e.g. 28.75 for 28 hours 45 minutes), '
            .'authorized_by (ASW / worker name if printed), start_date and end_date (YYYY-MM-DD when present — end is often the reassessment date), '
            .'task_schedule (array of {task, minutes_per_day, count, unit} where unit is "week" or "month"). '
            .'Use null or [] for anything you cannot read with confidence — never guess. JSON only, no prose.';
        $json = $claude->json([['role' => 'user', 'content' => [$block, ['type' => 'text', 'text' => 'Extract the Time & Task fields. JSON only.']]]], ['system' => $system, 'max_tokens' => 900]);
        $out = [];
        if (isset($json['monthly_hours']) && is_numeric(str_replace(',', '', (string) $json['monthly_hours']))) {
            $out['monthly_hours'] = round((float) str_replace(',', '', (string) $json['monthly_hours']), 4);
        }
        if (! empty($json['authorized_by']) && is_string($json['authorized_by'])) {
            $out['authorized_by'] = trim($json['authorized_by']);
        }
        foreach (['start_date', 'end_date'] as $k) {
            if (! empty($json[$k]) && ($d = $this->toIsoDate((string) $json[$k]))) {
                $out[$k] = $d;
            }
        }
        if (! empty($json['task_schedule']) && is_array($json['task_schedule'])) {
            $tasks = [];
            foreach ($json['task_schedule'] as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $task = trim((string) ($row['task'] ?? ''));
                $mins = isset($row['minutes_per_day']) ? (int) $row['minutes_per_day'] : 0;
                $count = isset($row['count']) ? (float) $row['count'] : 0;
                $unit = strtolower((string) ($row['unit'] ?? 'week'));
                if ($task === '' || $mins <= 0 || $count <= 0) {
                    continue;
                }
                $tasks[] = [
                    'task' => $task,
                    'minutes_per_day' => $mins,
                    'count' => $count,
                    'unit' => in_array($unit, ['week', 'month'], true) ? $unit : 'week',
                ];
            }
            if ($tasks !== []) {
                $out['task_schedule'] = $tasks;
            }
        }

        return $out;
    } catch (\Throwable $e) {
        report($e);

        return [];
    }
}

public function visionMich(string $absolutePath): array
{
try {
$claude = app(\App\Services\Ai\ClaudeService::class);
if (! $claude->isConfigured() || ! is_file($absolutePath) || filesize($absolutePath) > 9 * 1024 * 1024) {
return [];
}
$mime = @mime_content_type($absolutePath) ?: 'application/pdf';
$data = base64_encode((string) file_get_contents($absolutePath));
$block = str_contains($mime, 'pdf')
? ['type' => 'document', 'source' => ['type' => 'base64', 'media_type' => 'application/pdf', 'data' => $data]]
: ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $mime, 'data' => $data]];
$system = 'You read Michigan Medicaid managed-care (MI Health Link / MICH / ICO) prior-authorization letters for a home-care agency. '
.'Return ONLY a JSON object with these keys: authorization_number (the payer auth / reference number, e.g. "Reference#"; NOT the case ID or fax message number), '
.'billing_code (e.g. T1019), service_description, billing_modifier (null if none), units_per_period (authorized units per period as a number), '
.'frequency ("Weekly", "Monthly" or "Daily" — the period the units are per), total_units (whole-authorization total units), '
.'start_date and end_date (YYYY-MM-DD, the authorized service begin and end dates), diagnosis_code, diagnosis_description. '
.'Use null for anything you cannot read with confidence — never guess. JSON only, no prose.';
$json = $claude->json([['role' => 'user', 'content' => [$block, ['type' => 'text', 'text' => 'Extract the authorization fields. JSON only.']]]], ['system' => $system, 'max_tokens' => 600]);
$out = [];
foreach (['authorization_number', 'billing_code', 'service_description', 'billing_modifier', 'frequency', 'diagnosis_code', 'diagnosis_description'] as $k) {
if (isset($json[$k]) && is_string($json[$k]) && trim($json[$k]) !== '' && strcasecmp(trim($json[$k]), 'null') !== 0) {
$out[$k] = trim($json[$k]);
}
}
foreach (['units_per_period', 'total_units'] as $k) {
if (isset($json[$k]) && is_numeric(str_replace(',', '', (string) $json[$k]))) {
$out[$k] = (int) round((float) str_replace(',', '', (string) $json[$k]));
}
}
foreach (['start_date', 'end_date'] as $k) {
if (! empty($json[$k]) && ($d = $this->toIsoDate((string) $json[$k]))) {
$out[$k] = $d;
}
}
if (! empty($out['frequency'])) {
$out['frequency'] = ucfirst(strtolower($out['frequency']));
}
if (! empty($out['billing_code'])) {
$out['billing_code'] = strtoupper($out['billing_code']);
}

return $out;
} catch (\Throwable $e) {
report($e);

return [];
}
}

public function parseMich(string $text): array
{
$t = $this->normalize($text);
$out = [];

// Molina "Authorization Notification" / service plan wording.
if ($v = $this->firstMatch($t, ['/Reference\s*#[:\s]*([A-Z]{2,4}\d{6,})/i'])) {
$out['authorization_number'] = $v;
}
if ($v = $this->firstMatch($t, ['/Total\s*Units\s*Per\s*Week[:\s]+([\d.]{1,6})/i'])) {
$out['units_per_period'] = (int) round((float) $v);
$out['frequency'] = 'Weekly';
}
if ($v = $this->firstMatch($t, ['/Begin\s*Date[:\s]+([A-Z][a-z]{2,8}\.?\s+\d{1,2},?\s+\d{4}|\d{1,2}\/\d{1,2}\/\d{2,4})/i'])) {
$out['start_date'] = $this->toIsoDate($v);
}

        // Authorization / precertification number.
        if ($v = $this->firstMatch($t, [
            '/Authorization(?:\/Precertification)?\s*Number[:\s]+([A-Z0-9\-]{6,})/i',
            '/(?:Auth|PA)\s*(?:Number|#)[:\s]+([A-Z0-9\-]{6,})/i',
        ])) {
            $out['authorization_number'] = $v;
        }

        // Service code (T-code / HCPCS) — e.g. T1019.
        if ($v = $this->firstMatch($t, [
            '/Service\s*Code[:\s]+([A-Z]\d{4})/i',
            '/Authorized\s*Service[:\s]+([A-Z]\d{4})/i',
            '/\b(T1019)\b/i',
        ])) {
            $out['billing_code'] = strtoupper($v);
        }

        // Service description.
        if ($v = $this->firstMatch($t, [
            '/Service\s*Code\s*description[:\s]+([A-Z][A-Za-z0-9 ,\/\-]{8,80})/i',
            '/(PERSONAL CARE SERVICES[A-Za-z0-9 ,\/\-]{0,60})/i',
        ])) {
            $out['service_description'] = trim($v);
        }

        // Billing modifier.
        if ($v = $this->firstMatch($t, ['/Billing\s*Modifier[:\s]+([A-Za-z0-9]{1,10})/i'])) {
            if (strcasecmp($v, 'None') !== 0) {
                $out['billing_modifier'] = $v;
            }
        }

        // Total units.
        if ($v = $this->firstMatch($t, [
            '/Total\s*Service\s*Units[:\s]+([\d,]{1,7})/i',
            '/Number\s*of\s*Authorized\s*Services[:\s]+([\d,]{1,7})/i',
            '/Total\s*Units[:\s]+([\d,]{1,7})/i',
        ])) {
            $out['total_units'] = (int) str_replace(',', '', $v);
        }

        // Units per period + frequency (e.g. "Units: 96  Frequency: Weekly").
        if ($v = $this->firstMatch($t, ['/(?<!Total )(?<!Service )Units[:\s]+([\d,]{1,6})\b/i'])) {
            $out['units_per_period'] = (int) str_replace(',', '', $v);
        }
        if ($v = $this->firstMatch($t, ['/Frequency[:\s]+(Weekly|Monthly|Daily|Hourly)/i'])) {
            $out['frequency'] = ucfirst(strtolower($v));
        }

        // Dates — start/end (several phrasings, incl. "Valid from/to: a - b").
        if ($v = $this->firstMatch($t, [
            '/Service\s*Start\s*Date[:\s]+(\d{1,2}\/\d{1,2}\/\d{2,4})/i',
            '/Start\s*Date[:\s]+(\d{1,2}\/\d{1,2}\/\d{2,4})/i',
        ])) {
            $out['start_date'] = $this->toIsoDate($v);
        }
        if ($v = $this->firstMatch($t, [
            '/Service\s*End\s*Date[:\s]+(\d{1,2}\/\d{1,2}\/\d{2,4})/i',
            '/End\s*Date[:\s]+(\d{1,2}\/\d{1,2}\/\d{2,4})/i',
        ])) {
            $out['end_date'] = $this->toIsoDate($v);
        }
        // "Authorization Valid from/to: 04/23/2026 - 10/20/2026"
        if (preg_match('/Valid\s*from\/to[:\s]+(\d{1,2}\/\d{1,2}\/\d{2,4})\s*-\s*(\d{1,2}\/\d{1,2}\/\d{2,4})/i', $t, $m)) {
            $out['start_date'] = $out['start_date'] ?? $this->toIsoDate($m[1]);
            $out['end_date'] = $out['end_date'] ?? $this->toIsoDate($m[2]);
        }

        // Diagnosis code + description (e.g. "Z41.8- ENC OTH ...").
        if (preg_match('/Diagnosis(?:\s*code)?[:\s]+([A-Z]\d{1,2}(?:\.\d{1,3})?)[\-\s]*([A-Za-z][A-Za-z0-9 ,\/\-]{4,70})?/i', $t, $m)) {
            $out['diagnosis_code'] = strtoupper(rtrim($m[1], '-'));
            if (! empty($m[2])) {
                $out['diagnosis_description'] = trim($m[2]);
            }
        }

        return $out;
    }

    /** DHS Time & Task Sheet — monthly total, ASW, dates, and best-effort tasks. */
    public function parseDhs(string $text, bool $single = false): array
    {
        $t = $this->normalize($text);
        $out = [];

        // One PDF can carry more than one Time & Task sheet (e.g. an old and a
        // new sheet scanned together). Each sheet ends with its own "Total per
        // month" line, so split there and read each sheet on its own. When the
        // sheets differ, return them all as 'sheets' — the form asks which one
        // to use instead of silently mixing them.
        if (! $single && preg_match_all('/Total\s*per\s*month\s*\d{1,3}\s*hours?\s*\d{1,2}\s*minutes?/i', $t, $mm, PREG_OFFSET_CAPTURE) && count($mm[0]) > 1) {
            $sheets = [];
            $prev = 0;
            foreach ($mm[0] as [$str, $off]) {
                $end = $off + strlen($str);
                $sheets[] = $this->parseDhs(substr($t, $prev, $end - $prev), true);
                $prev = $end;
            }
            $uniq = [];
            foreach ($sheets as $s) {
                $k = json_encode([$s['monthly_hours'] ?? null, $s['start_date'] ?? null, $s['task_schedule'] ?? null]);
                $uniq[$k] = $s;
            }
            $uniq = array_values($uniq);
            if (count($uniq) > 1) {
                return ['sheets' => $uniq, 'sheet_count' => count($uniq)];
            }
            return $uniq[0];
        }

        // Monthly total: "Total per month 13 hours 11 minutes".
        if (preg_match('/Total\s*per\s*month\s*(\d{1,3})\s*hours?\s*(\d{1,2})\s*minutes?/i', $t, $m)) {
            $out['monthly_hours'] = round(((int) $m[1]) + ((int) $m[2]) / 60, 2);
        }

        // ASW name — guard against catching the adjacent column label
        // ("ASW Name  ASW Phone Number" sits on one line in some layouts).
        if ($v = $this->firstMatch($t, [
            '/Adult\s*Services\s*Worker\s*\(ASW\)\s*Name[:\s]+([A-Z][A-Za-z.\'\- ]{2,40})/i',
            '/ASW\s*Name[:\s]+([A-Z][A-Za-z.\'\- ]{2,40})/i',
        ])) {
            if (! preg_match('/\b(Phone|Number|Email|Address|Date|ASW)\b/i', $v)) {
                $out['authorized_by'] = trim($v);
            }
        }

        // Effective date (the sheet's Date field) + 6-month reassessment default.
        if ($v = $this->firstMatch($t, ['/\bDate[:\s]+(\d{1,2}\/\d{1,2}\/\d{2,4})/i'])) {
            $out['start_date'] = $this->toIsoDate($v);
        }

        // Best-effort task rows: "<Task> HH:MM <frequency> HH:MM".
        $tasks = [];
        $seen = [];
        // Case-insensitive match, so one entry per task (no duplicate casings).
        $known = ['Eating','Bathing','Toileting','Dressing','Grooming','Mobility','Transferring','Meal Preparation','Housework','Laundry','Shopping for Food/Meds','Medication','Travel for Shopping'];
        foreach ($known as $task) {
            $key = strtolower($task);
            if (isset($seen[$key])) {
                continue;
            }
            $pattern = '/'.preg_quote($task, '/').'\s+(\d{1,2}):(\d{2})\s+(.+?)\s+(\d{1,2}):(\d{2})\b/i';
            if (preg_match($pattern, $t, $m)) {
                $seen[$key] = true;
                $minutesPerDay = ((int) $m[1]) * 60 + (int) $m[2];
                [$count, $unit] = $this->parseFrequency($m[3]);
                $tasks[] = [
                    'task' => $task,
                    'minutes_per_day' => $minutesPerDay,
                    'count' => $count,
                    'unit' => $unit,
                ];
            }
        }
        if ($tasks) {
            $out['task_schedule'] = $tasks;
        }

        return $out;
    }

    /** "1 day per week" / "7 days per week" / "Twice per month" → [count, week|month]. */
    private function parseFrequency(string $freq): array
    {
        $f = strtolower(trim($freq));
        $words = ['once' => 1, 'twice' => 2, 'three times' => 3, 'four times' => 4];
        foreach ($words as $w => $n) {
            if (str_contains($f, $w)) {
                return [$n, str_contains($f, 'month') ? 'month' : 'week'];
            }
        }
        if (preg_match('/(\d+(?:\.\d+)?)\s*days?\s*per\s*week/i', $f, $m)) {
            return [(float) $m[1], 'week'];
        }
        if (preg_match('/(\d+(?:\.\d+)?)\s*(?:times?|x)\s*per\s*month/i', $f, $m)) {
            return [(float) $m[1], 'month'];
        }
        if (preg_match('/(\d+(?:\.\d+)?)/', $f, $m)) {
            return [(float) $m[1], str_contains($f, 'month') ? 'month' : 'week'];
        }

        return [1, 'week'];
    }

    private function normalize(string $text): string
    {
        // Collapse runs of whitespace so label/value pairs sit together regardless
        // of the extractor's column spacing.
        return trim(preg_replace('/[ \t]+/', ' ', str_replace(["\r", "\xC2\xA0"], [' ', ' '], $text)));
    }

    /** First capturing group across an ordered list of patterns, or null. */
    private function firstMatch(string $text, array $patterns): ?string
    {
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $m) && isset($m[1]) && trim($m[1]) !== '') {
                return trim($m[1]);
            }
        }

        return null;
    }

    /** m/d/Y (2- or 4-digit year) → Y-m-d, or null. */
    private function toIsoDate(string $date): ?string
    {
        $date = trim($date);
// Already ISO (YYYY-MM-DD) — e.g. from the vision read.
if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $date, $iso)) {
return checkdate((int) $iso[2], (int) $iso[3], (int) $iso[1]) ? sprintf('%04d-%02d-%02d', $iso[1], $iso[2], $iso[3]) : null;
}
// Month-name dates ("Feb 15, 2026").
if (preg_match('/[A-Za-z]/', $date)) {
$ts = strtotime($date);

return $ts ? date('Y-m-d', $ts) : null;
}
$parts = preg_split('/\//', $date);
if (count($parts) !== 3) {
return null;
}
        [$mo, $day, $yr] = array_map('intval', $parts);
        if ($yr < 100) {
            $yr += 2000;
        }
        if ($mo < 1 || $mo > 12 || $day < 1 || $day > 31) {
            return null;
        }

        return sprintf('%04d-%02d-%02d', $yr, $mo, $day);
    }
}