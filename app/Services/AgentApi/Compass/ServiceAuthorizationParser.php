<?php

namespace App\Services\AgentApi\Compass;

use Carbon\Carbon;
use Smalot\PdfParser\Parser;

/**
 * Reads a DAAA Compass "Service Authorization" report (PDF) — the prior authorization the agency
 * keeps in the client's file. Only the CURRENT SERVICES section is used; PAST SERVICES is history.
 *
 * Units per week are computed from the "Repeating Date-Anytime" lines (units × days per week),
 * e.g. "10 unit(s) … on Sunday" + "6 unit(s) … on Monday … and Saturday" = 10 + 36 = 46.
 * Compass bills 15-minute units, so hours per week = units / 4.
 */
class ServiceAuthorizationParser
{
    private const DAYS = ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'];

    public function parsePdf(string $pdfBytes): ?array
    {
        return $this->parseText((new Parser())->parseContent($pdfBytes)->getText());
    }

    /**
     * @return array{compass_id:string,last_name:string,first_name:string,services:array<int,array<string,mixed>>,
     *               service:?string,pa_start:?string,pa_end:?string,units_per_week:int,hours_per_week:float,
     *               rate:?float,fund_source:?string,sdl:?string}|null  null when the text is not a service authorization
     */
    public function parseText(string $text): ?array
    {
        $text = preg_replace('/[ \t]+/', ' ', str_replace("\r", '', $text));

        if (! preg_match('/(\d{4,6}-\d{2})\s+([A-Z][A-Z\'\- ]*?),\s*([A-Z][A-Z\'\- ]*?)\s*\n/', $text, $who)) {
            return null;
        }

        $current = $this->between($text, 'CURRENT SERVICES', 'PAST SERVICES');
        if ($current === null) {
            return null;
        }

        // One block per "Vendor:" entry inside CURRENT SERVICES.
        $services = [];
        foreach (preg_split('/\n(?=Vendor:)/', $current) as $block) {
            if (! preg_match('/Service:\s*([A-Z0-9]+)\s*-*\s*([^\n]*)/', $block, $svc)) {
                continue;
            }
            $lines = $this->schedules($block);
            if ($lines === []) {
                continue;
            }
            $services[] = [
                'service' => $svc[1],
                'description' => trim($svc[2]),
                'fund_source' => preg_match('/Fund Source:\s*([^\n]+)/', $block, $m) ? trim($m[1]) : null,
                'sdl' => preg_match('/SDL:\s*(\d+)/', $block, $m) ? $m[1] : null,
                'units_per_week' => array_sum(array_map(fn ($l) => $l['units'] * $l['days'], $lines)),
                'rate' => $lines[0]['rate'],
                'start' => min(array_column($lines, 'start')),
                'end' => max(array_column($lines, 'end')),
                'schedule' => $lines,
            ];
        }

        if ($services === []) {
            return null;
        }

        // Personal care (T1019) is what the agency bills; otherwise the first service.
        $main = collect($services)->firstWhere('service', 'T1019') ?? $services[0];

        return [
            'compass_id' => $who[1],
            'last_name' => trim($who[2]),
            'first_name' => trim($who[3]),
            'services' => $services,
            'service' => $main['service'],
            'pa_start' => $main['start'],
            'pa_end' => $main['end'],
            'units_per_week' => $main['units_per_week'],
            'hours_per_week' => round($main['units_per_week'] / 4, 2),
            'rate' => $main['rate'],
            'fund_source' => $main['fund_source'],
            'sdl' => $main['sdl'],
        ];
    }

    /** @return array<int,array{units:int,rate:?float,days:int,start:string,end:string}> */
    private function schedules(string $block): array
    {
        $out = [];
        $pattern = '/Repeating Date-Anytime:\s*(\d+)\s*unit\(s\)(?:\s*at\s*\$([\d.]+)\/unit\*?)?\s*Occurs every Week on\s*(.+?)\s*starting on\s*(\d{1,2}\/\d{1,2}\/\d{4})\s*until\s*(\d{1,2}\/\d{1,2}\/\d{4})/s';
        preg_match_all($pattern, $block, $all, PREG_SET_ORDER);

        foreach ($all as $m) {
            $days = count(array_filter(self::DAYS, fn ($d) => stripos($m[3], $d) !== false));
            $out[] = [
                'units' => (int) $m[1],
                'rate' => $m[2] !== '' ? (float) $m[2] : null,
                'days' => max($days, 1),
                'start' => Carbon::createFromFormat('m/d/Y', $m[4])->toDateString(),
                'end' => Carbon::createFromFormat('m/d/Y', $m[5])->toDateString(),
            ];
        }

        return $out;
    }

    private function between(string $text, string $from, string $to): ?string
    {
        $start = strpos($text, $from);
        if ($start === false) {
            return null;
        }
        $start += strlen($from);
        $end = strpos($text, $to, $start);

        return trim($end === false ? substr($text, $start) : substr($text, $start, $end - $start));
    }
}
