<?php

namespace App\Services;

use App\Models\CareDetail;
use App\Models\Client;
use App\Support\BillingRates;
use Carbon\Carbon;

/**
 * Generates the MSA-1904 "Home Help Agency Invoice" (MDHHS).
 *
 * Fidelity approach: we do NOT reproduce the form — we stamp the client's data
 * directly onto the state's own form. Ali's official Word file is converted once
 * (offline) to a clean, blank vector PDF that ships with the app
 * (resources/invoices/msa1904/msa1904_template.pdf). At runtime FPDI (pure PHP,
 * no binaries — works on shared cPanel hosting) imports that exact form and
 * writes the header fields, the day-by-day service X-marks, the totals and the
 * signature at coordinates measured from the form itself, so every checkbox X
 * lands dead-center in its box. Because the background IS the state form, the
 * output is a document the county actually accepts.
 *
 * What gets sent is the filled invoice — page 3 (personal care), plus page 4
 * (complex care) only when the client has complex-care tasks. That is what
 * render()/forClientPdf() produce. Pass ['include_instructions' => true] to
 * prepend the two state instruction pages for a full reference copy.
 *
 * Everything the human sees the AI agent can trigger too — buildForClient()
 * assembles the invoice straight from the client record, the agency profile,
 * the billing engine and the DHS Time & Task authorization.
 */
class HomeHelpInvoiceGenerator
{
    /** Page-3 personal-care grid columns, left→right (verbatim from the form). */
    public const COLS = [
        'Bathing', 'Dressing', 'Eating', 'Grooming', 'Mobility', 'Toileting',
        'Transferring', 'Housework', 'Laundry', 'Travel Time for Laundry',
        'Medication', 'Meal Preparation', 'Shopping', 'Travel Time for Shopping',
        'Hospital/Nursing Facility Stay',
    ];

    /** Page-4 complex-care grid columns, left→right (verbatim from the form). */
    public const COMPLEX_COLS = [
        'Bowel Program', 'Catheters for Leg Bags', 'Colostomy Care',
        'Eating or Feeding Assistance', 'Peritoneal Dialysis',
        'Range of Motion Exercises', 'Specialized Skin Care', 'Suctioning',
        'Wound Care',
    ];

    // Checkbox centre coordinates (pt, top-left origin) measured from the
    // official template. 15 columns × 31 rows on page 3; 9 × 31 on page 4.
    private const P3_COLS = [83.9, 118.8, 153.7, 188.6, 223.5, 258.4, 293.3, 328.2, 363.1, 398.0, 432.9, 467.8, 502.7, 537.6, 574.1];

    private const P3_ROWS = [272.8, 286.1, 299.2, 312.4, 325.5, 338.7, 351.8, 365.0, 378.1, 391.3, 404.4, 417.6, 430.7, 443.9, 457.0, 470.2, 483.3, 496.5, 509.6, 522.8, 535.9, 549.1, 562.2, 575.4, 588.5, 601.7, 614.8, 628.0, 641.1, 654.3, 667.4];

    private const P4_COLS = [106.3, 163.2, 220.1, 277.0, 333.9, 390.8, 447.7, 504.7, 563.2];

    private const P4_ROWS = [231.3, 244.5, 257.6, 270.8, 283.9, 297.1, 310.2, 323.4, 336.5, 349.7, 362.8, 376.0, 389.1, 402.3, 415.4, 428.6, 441.7, 454.9, 468.0, 481.2, 494.3, 507.5, 520.6, 533.8, 546.9, 560.1, 573.2, 586.4, 599.5, 612.7, 625.8];

    /**
     * Map a free-text task label to a page-3 personal-care column index, or null
     * (complex-care tasks go on page 4).
     */
    public static function columnForTask(string $label): ?int
    {
        $l = strtolower($label);

        if (str_contains($l, 'travel') && str_contains($l, 'laundry')) {
            return array_search('Travel Time for Laundry', self::COLS, true);
        }
        if (str_contains($l, 'travel') && (str_contains($l, 'shop') || str_contains($l, 'errand'))) {
            return array_search('Travel Time for Shopping', self::COLS, true);
        }
        $keywords = [
            'Bathing' => ['bath', 'hygiene'],
            'Dressing' => ['dress'],
            'Eating' => ['eat', 'feed'],
            'Grooming' => ['groom'],
            'Mobility' => ['mobil', 'ambulat', 'walk'],
            'Toileting' => ['toilet', 'incontinence', 'contine'],
            'Transferring' => ['transfer'],
            'Housework' => ['house', 'clean', 'homemak'],
            'Laundry' => ['laundry'],
            'Medication' => ['medic'],
            'Meal Preparation' => ['meal', 'cook', 'nutrition'],
            'Shopping' => ['shop', 'errand', 'grocery'],
        ];
        foreach ($keywords as $col => $needles) {
            foreach ($needles as $n) {
                if (str_contains($l, $n)) {
                    return array_search($col, self::COLS, true);
                }
            }
        }

        return null;
    }

    /** Map a free-text task label to a page-4 complex-care column index, or null. */
    public static function complexColumnForTask(string $label): ?int
    {
        $l = strtolower($label);
        $keywords = [
            'Bowel Program' => ['bowel'],
            'Catheters for Leg Bags' => ['catheter', 'leg bag'],
            'Colostomy Care' => ['colostomy', 'ostomy'],
            'Eating or Feeding Assistance' => ['tube feed', 'g-tube', 'gtube', 'feeding assist', 'peg '],
            'Peritoneal Dialysis' => ['dialysis', 'peritoneal'],
            'Range of Motion Exercises' => ['range of motion', 'rom exercise', 'range-of-motion'],
            'Specialized Skin Care' => ['skin care', 'specialized skin', 'pressure', 'decubitus'],
            'Suctioning' => ['suction'],
            'Wound Care' => ['wound'],
        ];
        foreach ($keywords as $col => $needles) {
            foreach ($needles as $n) {
                if (str_contains($l, $n)) {
                    return array_search($col, self::COMPLEX_COLS, true);
                }
            }
        }

        return null;
    }

    /**
     * Turn a set of per-task weekly/monthly frequencies into day-by-day X-marks,
     * evenly spread across each week and skipping hospital / non-served days.
     *
     * @param  array<int, array{col:int, count:float, unit:string}>  $tasks
     * @param  array<int>  $hospitalDays
     * @return array<int, array{0:int,1:int}>  list of [day, colIndex]
     */
    public static function distribute(array $tasks, int $daysInMonth, array $hospitalDays, ?array $servedDays = null, int $columnCount = 15, ?int $hospitalCol = null): array
    {
        $checks = [];
        $seen = [];
        $add = function (int $day, int $col) use (&$checks, &$seen, $columnCount) {
            if ($col < 0 || $col >= $columnCount) {
                return;
            }
            $k = $day.':'.$col;
            if (! isset($seen[$k])) {
                $seen[$k] = true;
                $checks[] = [$day, $col];
            }
        };

        $inService = fn (int $d) => $servedDays === null ? true : in_array($d, $servedDays, true);

        $blocks = [];
        for ($d = 1; $d <= $daysInMonth; $d += 7) {
            $blocks[] = range($d, min($d + 6, $daysInMonth));
        }
        $allAvail = array_values(array_filter(range(1, $daysInMonth), fn ($d) => ! in_array($d, $hospitalDays, true) && $inService($d)));

        foreach ($tasks as $t) {
            $col = $t['col'];
            $count = (float) $t['count'];
            if ($count <= 0) {
                continue;
            }
            if (($t['unit'] ?? 'week') === 'month') {
                foreach (self::spread($allAvail, (int) round(min($count, count($allAvail)))) as $day) {
                    $add($day, $col);
                }

                continue;
            }
            foreach ($blocks as $block) {
                $avail = array_values(array_filter($block, fn ($d) => ! in_array($d, $hospitalDays, true) && $inService($d)));
                $k = (int) round(min($count, count($avail)));
                foreach (self::spread($avail, $k) as $day) {
                    $add($day, $col);
                }
            }
        }

        if ($hospitalCol !== null) {
            foreach ($hospitalDays as $day) {
                if ($day >= 1 && $day <= $daysInMonth) {
                    $add($day, $hospitalCol);
                }
            }
        }

        return $checks;
    }

    /**
     * @param  array<int>  $av
     * @return array<int>
     */
    private static function spread(array $av, int $k): array
    {
        $n = count($av);
        if ($k >= $n) {
            return $av;
        }
        if ($k <= 0) {
            return [];
        }
        if ($k === 1) {
            return [$av[intdiv($n, 2)]];
        }
        $out = [];
        for ($i = 0; $i < $k; $i++) {
            $out[] = $av[(int) round($i * ($n - 1) / ($k - 1))];
        }

        return $out;
    }

    /** hours (float) → "hh:mm". */
    public static function hoursToHhmm(float $hours): string
    {
        $h = (int) floor($hours);
        $m = (int) round(($hours - $h) * 60);
        if ($m === 60) {
            $h++;
            $m = 0;
        }

        return sprintf('%d:%02d', $h, $m);
    }

    /**
     * Assemble the invoice data for a client + month.
     *
     * @return array<string, mixed>
     */
    public function buildForClient(Client $client, ?Carbon $month = null): array
    {
        $month = $month ? $month->copy()->startOfMonth() : Carbon::now()->startOfMonth();
        $daysInMonth = (int) $month->daysInMonth;

        $org = app(AgencyIdentityService::class)->primaryOrganization();
        $bill = app(BillingCalculator::class)->forClient($client, $month);
        $rate = BillingRates::dhsHourlyRate();
        $hours = (float) ($bill['claims'][0]['hours'] ?? 0);

        $caregiver = $client->primary_caregiver;
        $caregiverName = $caregiver
            ? trim(($caregiver->first_name ?? '').' '.($caregiver->last_name ?? ''))
            : '';

        $asw = method_exists($client, 'aswContact') ? $client->aswContact() : null;
        $aswName = $asw?->name ?? '';

        $county = trim((string) ($client->county ?? ''));
        $billTo = $county !== '' ? $county.' County MDHHS' : '';

$hospitalDays = $this->hospitalDaysFor($client, $month);
$assignment = $client->active_assignment ?? null;
$serviceStart = $assignment && $assignment->assigned_since
? Carbon::parse($assignment->assigned_since)->startOfDay()
: null;
$hospitalCol = array_search('Hospital/Nursing Facility Stay', self::COLS, true);

// Each day is marked from the Time & Task sheet that covered THAT day, so a
// mid-month sheet change shows the old sheet's tasks before the change and
// the new sheet's after it (and a past month never borrows a later sheet).
$segments = [];
$coveredDays = [];
for ($i = 0; $i < $daysInMonth; $i++) {
$day = $month->copy()->addDays($i);
$a = $client->authorizationForDate($day);
if (! $a || ($serviceStart && $day->lt($serviceStart)) || $a->suspendedDaysBetween($day->copy(), $day->copy()) > 0) {
continue;
}
$segments[$a->id] ??= ['auth' => $a, 'days' => []];
$segments[$a->id]['days'][] = (int) $day->day;
$coveredDays[] = (int) $day->day;
}

$checks = [];
$complexChecks = [];
$hasComplex = false;
$auth = null;
$mostDays = -1;
foreach ($segments as $seg) {
[$p, $c] = $this->tasksFromAuthorization($seg['auth']);
$checks = array_merge($checks, self::distribute($p, $daysInMonth, $hospitalDays, $seg['days'], count(self::COLS), null));
if (! empty($c)) {
$hasComplex = true;
$complexChecks = array_merge($complexChecks, self::distribute($c, $daysInMonth, $hospitalDays, $seg['days'], count(self::COMPLEX_COLS), null));
}
if (count($seg['days']) > $mostDays) {
$mostDays = count($seg['days']);
$auth = $seg['auth'];
}
}
if ($hospitalCol !== false && $hospitalCol !== null) {
foreach ($hospitalDays as $hd) {
if (in_array((int) $hd, $coveredDays, true)) {
$checks[] = [(int) $hd, $hospitalCol];
}
}
}

        // Split the month's service time between the personal-care tasks (page 3)
        // and the complex-care tasks (page 4), pro-rated by each group's approved
        // minutes on the Time & Task sheet. Page 3 shows only the time for the
        // tasks checked there; page 4 shows the complex time; and the billing
        // period total is page 3 + page 4.
        [$personalMin, $complexMin] = $this->splitTaskMinutes($auth);
        $totalMin = $personalMin + $complexMin;
        if ($hasComplex) {
            if ($totalMin > 0) {
                $complexHours = round($hours * ($complexMin / $totalMin), 2);
                $personalHours = round($hours - $complexHours, 2);
            } else {
                // No per-task minutes — fall back to the share of checked marks.
                $pc = count($checks);
                $cc = count($complexChecks);
                $tt = $pc + $cc;
                $complexHours = $tt > 0 ? round($hours * ($cc / $tt), 2) : 0.0;
                $personalHours = round($hours - $complexHours, 2);
            }
        } else {
            $personalHours = $hours;
            $complexHours = 0.0;
        }

        $page3Total = self::hoursToHhmm($personalHours);

        return [
            'agency' => [
                'name' => $org?->name ?? '',
                'champs' => $org?->champs_provider_number ?? '',
                'phone' => $org?->main_phone ?? '',
                'contact' => $org?->contact_person ?? '',
            ],
            'client_name' => trim(($client->first_name ?? '').' '.($client->last_name ?? '')),
            'medicaid' => (string) ($client->member_id ?? ''),
            'billto' => $billTo,
            'attention' => $aswName,
            'billing_period' => $month->copy()->startOfMonth()->format('m/d/Y').' - '.$month->copy()->endOfMonth()->format('m/d/Y'),
            'date_submitted' => Carbon::now()->format('m/d/Y'),
            'hourly_rate' => '$'.number_format($rate, 2),
            'total' => $page3Total,
            'complex_services_above' => self::hoursToHhmm($complexHours),
            'complex_previous_page' => $page3Total,
            'complex_period_total' => self::hoursToHhmm($personalHours + $complexHours),
            'caregiver' => $caregiverName,
            // Certify line reads "I certify that <certifier> has provided ..." —
            // standardised to the agency name so it is fixed (never per-caregiver).
            'certifier' => $org?->name ?? '',
            'days_in_month' => $daysInMonth,
            'checks' => $checks,
            'complex_checks' => $complexChecks,
            'has_complex' => $hasComplex,
            'signature_img' => self::signatureDataUri($org),
            'rep_name' => $org?->rep_signature_name ?: ($org?->contact_person ?: ''),
            'rep_title' => $org?->rep_signature_title ?: '',
        ];
    }

    /** Read the agency signature image (private disk) as a data URI, or null. */
    public static function signatureDataUri($org): ?string
    {
        $path = $org?->rep_signature_path;
        if (! $path) {
            return null;
        }
        $disk = \Illuminate\Support\Facades\Storage::disk('local');
        if (! $disk->exists($path)) {
            return null;
        }
        $bytes = $disk->get($path);
        $mime = $disk->mimeType($path) ?: 'image/png';

        return 'data:'.$mime.';base64,'.base64_encode((string) $bytes);
    }

    /**
     * @return array{0: array<int, array{col:int, count:float, unit:string}>, 1: array<int, array{col:int, count:float, unit:string}>}
     */
    protected function tasksFromAuthorization(?CareDetail $auth): array
    {
        $personal = [];
        $complex = [];
        $schedule = is_array($auth?->task_schedule) ? $auth->task_schedule : [];
        foreach ($schedule as $row) {
            $label = (string) ($row['task'] ?? $row['label'] ?? $row['name'] ?? '');
            if ($label === '') {
                continue;
            }
            $count = (float) ($row['count'] ?? $row['days_per_week'] ?? $row['frequency'] ?? 0);
            $unit = (string) ($row['unit'] ?? 'week');
            if ($count <= 0) {
                continue;
            }

            $col = self::columnForTask($label);
            if ($col !== null) {
                $personal[] = ['col' => $col, 'count' => $count, 'unit' => $unit];

                continue;
            }
            $cx = self::complexColumnForTask($label);
            if ($cx !== null) {
                $complex[] = ['col' => $cx, 'count' => $count, 'unit' => $unit];
            }
        }

        return [$personal, $complex];
    }

    /**
     * Approved minutes per month for personal-care vs complex-care tasks, summed
     * from the Time & Task sheet (minutes/day × monthly occurrences).
     *
     * @return array{0: float, 1: float}  [personalMinutes, complexMinutes]
     */
    protected function splitTaskMinutes(?CareDetail $auth): array
    {
        $personal = 0.0;
        $complex = 0.0;
        $schedule = is_array($auth?->task_schedule) ? $auth->task_schedule : [];
        foreach ($schedule as $task) {
            $label = (string) ($task['task'] ?? $task['label'] ?? $task['name'] ?? '');
            if ($label === '') {
                continue;
            }
            $minutes = (float) ($task['minutes_per_day'] ?? 0);
            $count = (float) ($task['count'] ?? $task['days_per_week'] ?? $task['frequency'] ?? 0);
            $unit = $task['unit'] ?? 'week';
            $perMonth = $unit === 'month' ? $count : $count * CareDetail::WEEKS_PER_MONTH;
            $mins = $minutes * $perMonth;
            if ($mins <= 0) {
                continue;
            }
            if (self::columnForTask($label) !== null) {
                $personal += $mins;
            } elseif (self::complexColumnForTask($label) !== null) {
                $complex += $mins;
            }
        }

        return [$personal, $complex];
    }

    /**
     * Days in the month the client was in a hospital / nursing facility.
     *
     * @return array<int>
     */
    protected function hospitalDaysFor(Client $client, Carbon $month): array
    {
        $form = \App\Models\ComplianceForm::query()
            ->where('client_id', $client->id)
            ->where('period', $month->format('Y-m'))
            ->latest('id')
            ->first();

        if (! $form) {
            return [];
        }

        $hospital = [];

        if (is_array($form->days)) {
            foreach ($form->days as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $state = strtolower(trim((string) ($row['state'] ?? '')));
                if (in_array($state, ['excluded', 'hospital', 'hospitalized', 'facility', 'nursing'], true)) {
                    $day = (int) ($row['day'] ?? 0);
                    if ($day >= 1 && $day <= (int) $month->daysInMonth) {
                        $hospital[] = $day;
                    }
                }
            }
        }

        if (is_array($form->missed_dates)) {
            foreach ($form->missed_dates as $d) {
                try {
                    $c = \Carbon\Carbon::parse($d);
                    if ($c->format('Y-m') === $month->format('Y-m')) {
                        $hospital[] = (int) $c->day;
                    }
                } catch (\Throwable $e) {
                    // ignore unparseable
                }
            }
        }

        return array_values(array_unique($hospital));
    }

    // ---------------------------------------------------------------------
    //  Rendering — FPDI stamping onto the official state form.
    // ---------------------------------------------------------------------

    /** Absolute path to the blank official-form template shipped with the app. */
    public static function templatePath(): string
    {
        // Ali's cleaned 2-page template (agency details come from Settings) wins
        // when it's on the server; otherwise the original 4-page state form.
        return self::usesValoraTemplate()
            ? resource_path('invoices/msa1904/msa1904_valora.pdf')
            : resource_path('invoices/msa1904/msa1904_template.pdf');
    }

    /** True when the cleaned VALORA template (page 1 = services, page 2 = complex care) is installed. */
    public static function usesValoraTemplate(): bool
    {
        return is_file(resource_path('invoices/msa1904/msa1904_valora.pdf'));
    }

    /**
     * Register the bundled FPDF + FPDI (pure PHP, no composer autoload changes).
     * Idempotent and self-contained so it works on shared hosting.
     */
    public static function bootstrapPdfLibrary(): void
    {
        if (class_exists(\setasign\Fpdi\Fpdi::class, false)) {
            return;
        }
        $lib = base_path('lib');
        if (! class_exists('FPDF', false)) {
            require_once $lib.'/fpdf/fpdf.php';
        }
        spl_autoload_register(function (string $class) use ($lib): void {
            $prefix = 'setasign\\Fpdi\\';
            if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
                return;
            }
            $rel = substr($class, strlen($prefix));
            $path = $lib.'/fpdi/src/'.str_replace('\\', '/', $rel).'.php';
            if (is_file($path)) {
                require $path;
            }
        });
    }

    /**
     * Render the completed invoice PDF by stamping onto the official form.
     *
     * @param  array<string, mixed>  $d
     * @param  array{include_instructions?: bool}  $opts
     */
    public function render(array $d, array $opts = []): string
    {
        self::bootstrapPdfLibrary();

        $pdf = new \setasign\Fpdi\Fpdi('P', 'pt', [612, 792]);
        $pdf->SetAutoPageBreak(false);
        $pdf->SetMargins(0, 0, 0);
        $pdf->setSourceFile(self::templatePath());
        $pdf->SetTextColor(0, 0, 0);

        $tmpFiles = [];

        if (! empty($opts['include_instructions']) && ! self::usesValoraTemplate()) {
            foreach ([1, 2] as $pageNo) {
                $pdf->AddPage();
                $pdf->useTemplate($pdf->importPage($pageNo), 0, 0, 612, 792);
            }
        }

        $this->stampInvoicePage($pdf, $d, $tmpFiles);

        if (! empty($d['has_complex'])) {
            $this->stampComplexPage($pdf, $d, $tmpFiles);
        }

        $out = (string) $pdf->Output('S');

        foreach ($tmpFiles as $f) {
            @unlink($f);
        }

        return $out;
    }

    /** Latin-1 encode for FPDF core fonts. */
    private function t($s): string
    {
        $s = (string) $s;
        $conv = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $s);

        return $conv !== false ? $conv : $s;
    }

    /** Write a text value at an absolute coordinate (pt, baseline at $y). */
    private function put(\setasign\Fpdi\Fpdi $pdf, float $x, float $y, $s, float $size = 10, bool $bold = false): void
    {
        if ($s === null || $s === '') {
            return;
        }
        // One font, one size for every value we type onto the form (Ali, Oct 2026):
        // Helvetica (= Arial metrics) 12pt regular, matching the form's own text.
        $pdf->SetFont('Helvetica', '', 12);
        $pdf->Text($x, $y, $this->t($s));
    }

    /**
     * Write a value centred between $xStart and $xEnd, at $maxSize when it fits and
     * exactly scaled down to fit (never past $minSize) otherwise — so the caregiver
     * name stays on the certify line without colliding with the printed sentence.
     */
    private function putFit(\setasign\Fpdi\Fpdi $pdf, float $xStart, float $xEnd, float $y, $s, float $maxSize = 9, float $minSize = 6, bool $bold = true): void
    {
        if ($s === null || $s === '') {
            return;
        }
        $s = $this->t($s);
        $w = $xEnd - $xStart;
        $style = $bold ? 'B' : '';
        $pdf->SetFont('Helvetica', $style, $maxSize);
        $wAtMax = $pdf->GetStringWidth($s);
        $size = ($wAtMax <= $w || $wAtMax <= 0)
            ? $maxSize
            : max($minSize, $maxSize * $w / $wAtMax);
        $pdf->SetFont('Helvetica', $style, $size);
        $sw = $pdf->GetStringWidth($s);
        $x = $xStart + max(0.0, ($w - $sw) / 2);
        $pdf->Text($x, $y, $s);
    }

    /** Page 3 — billing info + personal-care grid, stamped onto the form. */
    private function stampInvoicePage(\setasign\Fpdi\Fpdi $pdf, array $d, array &$tmpFiles): void
    {
        $pdf->AddPage();
        $v2 = self::usesValoraTemplate();
        $pdf->useTemplate($pdf->importPage($v2 ? 1 : 3), 0, 0, 612, 792);

        $a = $d['agency'] ?? [];

        // Header fields written below (or after) their printed labels.
        $this->put($pdf, 29, 89, $a['name'] ?? '', 10);
        $this->put($pdf, 308, 89, $a['champs'] ?? '', 10);
        $this->put($pdf, 461, 89, $a['phone'] ?? '', 10);
        $this->put($pdf, 28, 118, $a['contact'] ?? '', 10);
        $this->put($pdf, 235, 118, $d['billing_period'] ?? '', 10);
        $this->put($pdf, 397, 118, $d['date_submitted'] ?? '', 10);
        $this->put($pdf, 491, 118, $d['hourly_rate'] ?? '', 10);
        $this->put($pdf, 100, 135, $d['client_name'] ?? '', 10);       // after "Client Name:"
        $this->put($pdf, 450, 135, $d['medicaid'] ?? '', 10);          // after "Client Medicaid ID Number:"
        $this->put($pdf, 72, 149.5, $d['billto'] ?? '', 10);           // after "Bill To:" (extra gap)
        $this->put($pdf, 363, 149.5, $d['attention'] ?? '', 10);       // after "Attention:"

        $this->stampGrid($pdf, self::P3_COLS, self::P3_ROWS, $d['checks'] ?? []);

        $this->put($pdf, $v2 ? 252 : 209, 686, $d['total'] ?? '', 10, true);
        if ($v2) {
            // The cleaned template leaves the agency out of the certify line — fill it from Settings.
            $this->put($pdf, 92.2, 700.9, ($d['certifier'] ?? '').' has provided all the services as checked above.');
        }       // Total Time for Services Above:
        // The certify sentence ("I certify that <agency> has provided …") is baked
        // into the form template at full size, so nothing is stamped here.

        // Signature on the signing line (~y730) and the date on its line.
        $this->stampSignature($pdf, $d, 32, 728, 410, 726, $tmpFiles, 26);
    }

    /** Page 4 — complex-care grid, stamped onto the form. */
    private function stampComplexPage(\setasign\Fpdi\Fpdi $pdf, array $d, array &$tmpFiles): void
    {
        $pdf->AddPage();
        $v2 = self::usesValoraTemplate();
        $pdf->useTemplate($pdf->importPage($v2 ? 2 : 4), 0, 0, 612, 792);

        // Top identity strip (Client Name / Adult Services Worker Name / Billing Period).
        $this->put($pdf, 29, 54, $d['client_name'] ?? '', 10);
        $this->put($pdf, 178, 54, $d['attention'] ?? '', 10);
        $this->put($pdf, 393, 54, $d['billing_period'] ?? '', 10);

        $this->stampGrid($pdf, self::P4_COLS, self::P4_ROWS, $d['complex_checks'] ?? []);

        $this->put($pdf, $v2 ? 262 : 210, $v2 ? 645.9 : 644, $d['complex_services_above'] ?? '', 10, true);
        $this->put($pdf, $v2 ? 262 : 213, $v2 ? 659.8 : 658, $d['complex_previous_page'] ?? '', 10, true);
        $this->put($pdf, $v2 ? 262 : 197, $v2 ? 673.5 : 672, $d['complex_period_total'] ?? '', 10, true);
        if ($v2) {
            $this->put($pdf, 93, 687.2, ($d['certifier'] ?? '').' has provided all');
        }
        // Certify sentence is baked into the template (wraps to two lines here);
        // the signing line sits ~14pt lower than page 3 as a result.
        $this->stampSignature($pdf, $d, 32, 729, 410, 727, $tmpFiles, 24);
    }

    /**
     * Stamp X-marks centred in each checkbox.
     *
     * @param  array<int,float>  $colX
     * @param  array<int,float>  $rowY
     * @param  array<int, array{0:int,1:int}>  $checks
     */
    private function stampGrid(\setasign\Fpdi\Fpdi $pdf, array $colX, array $rowY, array $checks): void
    {
        // Clean drawn check marks (not a typed "X"), identical in every box and
        // centred on the box centre.
        $pdf->SetDrawColor(0, 0, 0);
        $pdf->SetLineWidth(1.25);
        $nCols = count($colX);
        $nRows = count($rowY);
        foreach ($checks as [$day, $col]) {
            if ($day < 1 || $day > $nRows || $col < 0 || $col >= $nCols) {
                continue;
            }
            $cx = $colX[$col];
            $cy = $rowY[$day - 1];
            $pdf->Line($cx - 3.1, $cy + 0.1, $cx - 0.9, $cy + 2.6);
            $pdf->Line($cx - 0.9, $cy + 2.6, $cx + 3.3, $cy - 3.0);
        }
        $pdf->SetLineWidth(0.2);
    }

    /**
     * Stamp the agency signature image on the signing line and the date on its line.
     */
    private function stampSignature(\setasign\Fpdi\Fpdi $pdf, array $d, float $sigX, float $sigBaseline, float $dateX, float $dateBaseline, array &$tmpFiles, float $sigHeight = 26): void
    {
        $img = $d['signature_img'] ?? null;
        if ($img && preg_match('#^data:(image/[a-z]+);base64,(.+)$#s', $img, $m)) {
            $ext = $m[1] === 'image/jpeg' ? 'jpg' : 'png';
            $bytes = base64_decode($m[2], true);
            if ($bytes !== false) {
                $tmp = tempnam(sys_get_temp_dir(), 'sig_').'.'.$ext;
                file_put_contents($tmp, $bytes);
                $tmpFiles[] = $tmp;
                try {
                    // Signature sits just above the signing line; width auto-scales.
                    $pdf->Image($tmp, $sigX, $sigBaseline - $sigHeight, 0, $sigHeight);
                } catch (\Throwable $e) {
                    // fall through to typed name
                    $this->put($pdf, $sigX, $sigBaseline, $d['rep_name'] ?? '', 10);
                }
            }
        } elseif (! empty($d['rep_name'])) {
            $this->put($pdf, $sigX, $sigBaseline, $d['rep_name'], 10);
        }

        $this->put($pdf, $dateX, $dateBaseline, $d['date_submitted'] ?? '', 10);
    }

    /** Blank / reference form — all four official pages, unstamped. */
    public function blankFormPdf(): string
    {
        self::bootstrapPdfLibrary();
        $pdf = new \setasign\Fpdi\Fpdi('P', 'pt', [612, 792]);
        $pdf->SetAutoPageBreak(false);
        $n = $pdf->setSourceFile(self::templatePath());
        for ($p = 1; $p <= $n; $p++) {
            $pdf->AddPage();
            $pdf->useTemplate($pdf->importPage($p), 0, 0, 612, 792);
        }

        return (string) $pdf->Output('S');
    }

    /** Convenience: build + render for a client/month (sent invoice). */
    public function forClientPdf(Client $client, ?Carbon $month = null, array $opts = []): string
    {
        return $this->render($this->buildForClient($client, $month), $opts);
    }

    /** Standardised document title: "DHS Home Help Invoice — July 2025 — Grace Whitfield". */
    public static function documentTitle(Client $client, ?Carbon $month = null): string
    {
        $month = $month ? $month->copy() : Carbon::now();
        $name = trim(($client->first_name ?? '').' '.($client->last_name ?? '')) ?: 'Client';

        return 'DHS Home Help Invoice — '.$month->format('F Y').' — '.$name;
    }

    /** Suggested download filename, mirroring the standardised title. */
    public function filename(Client $client, ?Carbon $month = null): string
    {
        // ASCII-only filename — the em dash came out as "â€" in browsers.
        return str_replace('—', '-', self::documentTitle($client, $month)).'.pdf';
    }
}
