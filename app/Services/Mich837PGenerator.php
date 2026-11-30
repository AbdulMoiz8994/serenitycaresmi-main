<?php

namespace App\Services;

use App\Models\Client;
use Carbon\Carbon;

/**
 * Emits an ANSI X12 5010 837P (professional claim) file from the same assembled
 * claim data MichClaimBuilder produces. Upload it to a clearinghouse (Office
 * Ally / Availity) or hand it to a biller — this is the electronic twin of the
 * printed CMS-1500 sheet, so the data is entered once and used both ways.
 *
 * This produces a structurally valid 837P. Interchange IDs (ISA/GS submitter &
 * receiver), the test/production flag, and payer IDs are finalized at EDI
 * enrollment with each clearinghouse — until then the file is a working export.
 * Humana (DAAA portal) is manual-only and is not exported to an 837P.
 */
class Mich837PGenerator
{
    private const SEG = "~\n";
    private const EL = '*';
    private const SUB = ':';

    public function __construct(protected MichClaimBuilder $builder) {}

    public function forClient(Client $client, ?Carbon $month = null, ?Carbon $now = null): string
    {
        $d = $this->builder->buildForClient($client, $month);

        return $this->build($d, $now ?: Carbon::now());
    }

    /**
     * @param  array<string,mixed>  $d  claim data from MichClaimBuilder
     */
    public function build(array $d, ?Carbon $now = null): string
    {
        $now = $now ?: Carbon::now();
        $bp = $d['billing_provider'];
        $sub = $d['subscriber'];
        $pay = $d['payer'];
        $dx = $d['diagnosis'];
        $svc = $d['service'];

        $submitterId = $this->alnum($bp['npi'] ?: $bp['tax_id'] ?: 'SUBMITTER');
        $receiverId = $this->alnum($pay['payer_id'] ?: 'RECEIVER');
        $ctrl = $now->format('ymdHi');           // 10-digit-ish control seed
        $icn = substr($ctrl, -9);                 // interchange control number

        $seg = [];

        // --- Transaction set (ST … SE) built first so we can count segments ---
        $t = [];
        $t[] = $this->s('ST', '837', '0001', '005010X222A1');
        $t[] = $this->s('BHT', '0019', '00', substr($ctrl, -9), $now->format('Ymd'), $now->format('Hi'), 'CH');

        // 1000A Submitter
        $t[] = $this->s('NM1', '41', '2', $this->up($bp['name']), '', '', '', '', '46', $submitterId);
        $t[] = $this->s('PER', 'IC', $this->up($bp['name']), 'TE', $this->digits($bp['phone']));
        // 1000B Receiver
        $t[] = $this->s('NM1', '40', '2', $this->up($pay['mco']), '', '', '', '', '46', $receiverId);

        // 2000A Billing provider
        $t[] = $this->s('HL', '1', '', '20', '1');
        if (! empty($bp['taxonomy'])) {
            $t[] = $this->s('PRV', 'BI', 'PXC', $bp['taxonomy']);
        }
        // 2010AA Billing provider name + address + tax id
        $t[] = $this->s('NM1', '85', '2', $this->up($bp['name']), '', '', '', '', 'XX', $this->digits($bp['npi']));
        [$street, $city, $st, $zip] = $this->splitAddress($bp['address']);
        $t[] = $this->s('N3', $this->up($street));
        $t[] = $this->s('N4', $this->up($city), $this->up($st), $this->digits($zip));
        $t[] = $this->s('REF', 'EI', $this->digits($bp['tax_id']));

        // 2000B Subscriber (patient = subscriber)
        $t[] = $this->s('HL', '2', '1', '22', '0');
        $t[] = $this->s('SBR', 'P', '18', '', '', '', '', '', '', 'MC');
        [$last, $first] = $this->splitName($sub['name']);
        $t[] = $this->s('NM1', 'IL', '1', $this->up($last), $this->up($first), '', '', '', 'MI', $this->alnum($sub['member_id']));
        [$sStreet, $sCity, $sSt, $sZip] = $this->splitAddress($sub['address']);
        $t[] = $this->s('N3', $this->up($sStreet));
        $t[] = $this->s('N4', $this->up($sCity), $this->up($sSt), $this->digits($sZip));
        $t[] = $this->s('DMG', 'D8', $this->d8($sub['dob']), $this->sex($sub['gender']));
        // 2010BB Payer
        $t[] = $this->s('NM1', 'PR', '2', $this->up($pay['mco']), '', '', '', '', 'PI', $receiverId);

        // 2300 Claim loops — one per half-month
        $claimSeq = 0;
        $billMonth = ! empty($d['meta']['month_key']) ? Carbon::createFromFormat('!Y-m', $d['meta']['month_key']) : $now;
foreach ($d['claims'] as $c) {
// A half with no billable units (not covered, or every day missed) is not a claim.
if ((int) ($c['units'] ?? 0) <= 0) {
continue;
}
$claimSeq++;
            $charge = $c['held'] ? 0 : (float) $c['charge'];
            // CLM01 must be unique per claim: client + service month + half.
$claimId = ! empty($d['meta']['client_id'])
? $d['meta']['client_id'].'-'.$billMonth->format('Ym').'-'.$claimSeq
: $now->format('ymd').'-'.$claimSeq;
            // CLM05 = POS:B:frequency(1 original)
            $t[] = $this->s('CLM', $claimId, $this->money($charge), '', '', $svc['pos'].self::SUB.'B'.self::SUB.'1', 'Y', 'A', 'Y', 'Y');
            if (! empty($d['authorization']['number'])) {
                $t[] = $this->s('REF', 'G1', $this->alnum($d['authorization']['number']));
            }
            // HI — diagnoses: principal (ABK) first, then additional (ABF), up to 12.
            $dxList = ! empty($d['diagnoses']) ? $d['diagnoses'] : (! empty($dx['code']) ? [$dx] : []);
            $hi = [];
            foreach (array_values($dxList) as $i => $dxItem) {
                $code = $this->diag($dxItem['code'] ?? '');
                if ($code === '') {
                    continue;
                }
                $hi[] = ($i === 0 ? 'ABK' : 'ABF').self::SUB.$code;
                if (count($hi) >= 12) {
                    break;
                }
            }
            if (! empty($hi)) {
                $t[] = $this->s('HI', ...$hi);
            }
            // 2400 Service line
            $proc = 'HC'.self::SUB.$svc['procedure'].($svc['modifier'] !== '' ? self::SUB.$svc['modifier'] : '');
            $t[] = $this->s('LX', '1');
            $t[] = $this->s('SV1', $proc, $this->money($charge), 'UN', (string) ($c['units'] ?? 0), '', '', '1');
            [$from, $to] = $this->periodDates($c['period_label'], $billMonth);
if (! empty($c['from']) && ! empty($c['to'])) {
$from = Carbon::parse($c['from'])->format('Ymd');
$to = Carbon::parse($c['to'])->format('Ymd');
}
            $t[] = $this->s('DTP', '472', 'RD8', $from.'-'.$to);
        }

        $t[] = $this->s('SE', (string) (count($t) + 1), '0001'); // +1 to include SE itself

        // --- Envelopes ---
        $seg[] = $this->isa($submitterId, $receiverId, $now, $icn);
        $seg[] = $this->s('GS', 'HC', $submitterId, $receiverId, $now->format('Ymd'), $now->format('Hi'), '1', 'X', '005010X222A1');
        foreach ($t as $line) {
            $seg[] = $line;
        }
        $seg[] = $this->s('GE', '1', '1');
        $seg[] = $this->s('IEA', '1', $icn);

        return implode(self::SEG, $seg).self::SEG;
    }

    // ---- helpers ----

    private function s(string ...$elems): string
    {
        // Trim trailing empty elements for a cleaner segment.
        while (count($elems) > 1 && end($elems) === '') {
            array_pop($elems);
        }

        return implode(self::EL, $elems);
    }

    private function isa(string $submitter, string $receiver, Carbon $now, string $icn): string
    {
        return implode(self::EL, [
            'ISA', '00', str_repeat(' ', 10), '00', str_repeat(' ', 10),
            'ZZ', str_pad(substr($submitter, 0, 15), 15),
            'ZZ', str_pad(substr($receiver, 0, 15), 15),
            $now->format('ymd'), $now->format('Hi'),
            '^', '00501', str_pad($icn, 9, '0', STR_PAD_LEFT), '0', 'T', self::SUB,
        ]);
    }

    private function up(?string $v): string { return strtoupper(trim((string) $v)); }
    private function alnum(?string $v): string { return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $v)); }
    private function digits(?string $v): string { return preg_replace('/\D/', '', (string) $v); }
    private function diag(?string $v): string { return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $v)); }
    private function money(float $v): string { return number_format($v, 2, '.', ''); }

    private function sex(?string $g): string
    {
        $g = strtoupper(trim((string) $g));

        return match (true) {
            str_starts_with($g, 'M') => 'M',
            str_starts_with($g, 'F') => 'F',
            default => 'U',
        };
    }

    private function d8(?string $mdY): string
    {
        $mdY = trim((string) $mdY);
        if ($mdY === '') {
            return '';
        }
        try {
            return Carbon::parse($mdY)->format('Ymd');
        } catch (\Throwable $e) {
            return '';
        }
    }

    /** @return array{0:string,1:string} [last, first] */
    private function splitName(string $full): array
    {
        $parts = preg_split('/\s+/', trim($full));
        if (count($parts) <= 1) {
            return [$full, ''];
        }
        $last = array_pop($parts);

        return [$last, implode(' ', $parts)];
    }

    /** @return array{0:string,1:string,2:string,3:string} [street, city, state, zip] */
    private function splitAddress(string $addr): array
    {
        // "Street[, Suite], City, ST Zip" — read from the END so a suite / unit
// part never shifts the city and state.
$bits = array_values(array_filter(array_map('trim', explode(',', $addr)), fn ($b) => $b !== ''));
$stZip = count($bits) >= 3 ? array_pop($bits) : '';
$city = count($bits) >= 2 ? array_pop($bits) : '';
$street = implode(' ', $bits);
        $st = '';
        $zip = '';
        if ($stZip !== '' && preg_match('/([A-Za-z]{2})\s*(\d{5})?/', $stZip, $m)) {
            $st = $m[1] ?? '';
            $zip = $m[2] ?? '';
        }

        return [$street, $city, $st, $zip];
    }

    /**
     * Turn a half-month label into RD8 from-to dates. Uses the current month/year.
     *
     * @return array{0:string,1:string}
     */
    private function periodDates(string $label, Carbon $now): array
    {
        $start = $now->copy()->startOfMonth();
        $end = $now->copy()->endOfMonth();
        // Second half if the label references 16
        if (str_contains($label, '16')) {
            return [$start->copy()->day(16)->format('Ymd'), $end->format('Ymd')];
        }

        return [$start->format('Ymd'), $start->copy()->day(15)->format('Ymd')];
    }

    public function filename(Client $client, ?Carbon $month = null): string
    {
        $month = $month ? $month->copy() : Carbon::now();
        $name = trim(($client->first_name ?? '').' '.($client->last_name ?? ''));
        $slug = preg_replace('/[^A-Za-z0-9]+/', '_', $name) ?: 'client';

        return '837P_'.$slug.'_'.$month->format('Y-m').'.txt';
    }
}