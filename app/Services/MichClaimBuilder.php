<?php

namespace App\Services;

use App\Models\Client;
use App\Support\BillingRates;
use Carbon\Carbon;
use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * Assembles a MICH (Mi Coordinated Health) professional claim for a client and
 * month, and renders it as a clean, complete, CMS-1500-style claim sheet that a
 * human or AI agent can key into a clearinghouse or MCO portal (Humana runs
 * through the DAAA portal, which is manual-only).
 *
 * This is the channel-agnostic claim: the same assembled data feeds the printed
 * sheet now and an 837P file later, with no rework. Nothing is transmitted here.
 *
 * MICH bills T1019 in 15-minute units (4 = 1 hr), twice a month (1st–15th and
 * 16th–end of month), at the per-MCO unit rate in Settings → Billing Rates.
 * Claims bill under the AGENCY's single NPI (rendering = billing provider).
 */
class MichClaimBuilder
{
    public const PROCEDURE_CODE = 'T1019';
    public const PLACE_OF_SERVICE = '12'; // Home

    public function __construct(protected BillingCalculator $billing) {}

    /**
     * @return array<string, mixed>
     */
    public function buildForClient(Client $client, ?Carbon $month = null): array
    {
        $month = $month ? $month->copy()->startOfMonth() : Carbon::now()->startOfMonth();
        $org = app(AgencyIdentityService::class)->primaryOrganization();

        // Numbers come straight from the program-aware billing engine.
        $bill = $this->billing->forClient($client, $month);

        $mco = $client->mco_name ?: '';
        $rate = BillingRates::unitRateForMco($mco);
        $modifier = BillingRates::modifierForMco($mco);
        $payerId = BillingRates::payerIdForMco($mco);
        $channel = BillingRates::channelForMco($mco);

        $auth = method_exists($client, 'currentAuthorization') ? $client->currentAuthorization() : null;

        // Rendering = agency NPI (single-NPI billing); fall back to the Type-2 NPI.
        $renderingNpi = $org?->rendering_npi ?: $org?->agency_npi;

        $claims = [];
        foreach (($bill['claims'] ?? []) as $half) {
            $units = (int) ($half['units'] ?? round(((float) ($half['hours'] ?? 0)) * 4));
            $charge = $half['amount'];
            $claims[] = [
                'period_label' => $half['label'] ?? '',
                'hours' => (float) ($half['hours'] ?? 0),
                'units' => $units,
                'unit_rate' => $rate,
                'charge' => $charge,
'held' => $charge === null,
'from' => $half['from'] ?? null,
'to' => $half['to'] ?? null,
];
        }

        return [
            'meta' => [
                'month_label' => $bill['monthLabel'] ?? $month->format('F Y'),
'month_key' => $month->format('Y-m'),
'client_id' => $client->id,
                'program' => $bill['program'] ?? $client->program_label,
                'channel' => $channel,
                'missing_rate' => (bool) ($bill['missingRate'] ?? false),
                'generated' => Carbon::now()->format('m/d/Y'),
            ],
            'billing_provider' => [
                'name' => $org?->name ?: ($org?->legal_business_name ?? ''),
                'npi' => $org?->agency_npi ?? '',
                'tax_id' => $org?->tax_id_ein ?? '',
                'taxonomy' => $org?->taxonomy_code ?? '',
                'address' => trim(($org?->legal_address_street ?? '').', '.($org?->legal_address_city ?? '').', '.($org?->legal_address_state ?? '').' '.($org?->legal_address_zip ?? ''), ', '),
                'phone' => $org?->main_phone ?? '',
            ],
            'rendering_provider' => [
                'npi' => $renderingNpi ?: '',
                'taxonomy' => $org?->taxonomy_code ?? '',
            ],
            'payer' => [
                'mco' => $mco ?: '—',
                'payer_id' => $payerId,
                'channel' => $channel,
            ],
            'subscriber' => [
                'name' => trim(($client->first_name ?? '').' '.($client->last_name ?? '')),
                'dob' => $client->dob ? Carbon::parse($client->dob)->format('m/d/Y') : '',
                'gender' => $client->gender ?: '',
                'address' => trim(($client->address ?? '').', '.($client->city ?? '').', '.($client->state ?? '').' '.($client->zip ?? ''), ', '),
                'member_id' => $client->health_plan_id ?: ($client->member_id ?: ''),
                'medicaid_id' => $client->member_id ?: '',
                'medicare_id' => $client->medicare_id ?: '',
            ],
            'diagnosis' => [
                'code' => $client->diagnosis_code ?: '',
                'description' => $client->diagnosis_description ?: '',
            ],
            // Every diagnosis on the chart (CMS-1500 Box 21 A–L, 837P HI segment),
            // capped at the 12 the professional claim allows. First = primary.
            'diagnoses' => $this->diagnosesFor($client),
            'authorization' => [
                'number' => $auth?->authorization_number ?? '',
            ],
            'service' => [
                'procedure' => self::PROCEDURE_CODE,
                'modifier' => $modifier,
                'pos' => self::PLACE_OF_SERVICE,
            ],
            'claims' => $claims,
            'total' => $bill['total'] ?? 0,
            // Agency authorized-rep signature on file → stamped at Box 31.
            'signature_img' => \App\Services\HomeHelpInvoiceGenerator::signatureDataUri($org),
            'rep_name' => $org?->rep_signature_name ?: ($org?->contact_person ?: ''),
        ];
    }

    /**
     * All ICD-10 diagnoses on the client, primary first, deduped and capped at
     * 12 (the professional-claim maximum). Falls back to the single
     * diagnosis_code column for charts that pre-date the multi-diagnosis field.
     *
     * @return array<int, array{code:string, description:string}>
     */
    protected function diagnosesFor($client): array
    {
        $rows = collect($client->diagnoses ?? [])
            ->map(fn ($r) => [
                'code' => trim((string) ($r['code'] ?? '')),
                'description' => trim((string) ($r['description'] ?? '')),
            ])
            ->filter(fn ($r) => $r['code'] !== '')
            ->unique('code')
            ->values();

        if ($rows->isEmpty() && $client->diagnosis_code) {
            $rows = collect([['code' => $client->diagnosis_code, 'description' => $client->diagnosis_description ?: '']]);
        }

        return $rows->take(12)->values()->all();
    }

    public function render(array $d): string
    {
        $esc = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES);
        $bp = $d['billing_provider'];
        $sub = $d['subscriber'];
        $pay = $d['payer'];
        $dx = $d['diagnosis'];
        $svc = $d['service'];
        $meta = $d['meta'];

        $channelNote = $pay['channel'] === 'manual_portal'
            ? 'Manual entry only — this payer (Humana) is billed through the DAAA / Detroit Area Agency on Aging portal, which cannot be connected. A human or AI agent keys this claim into the portal.'
            : 'Submit via clearinghouse (837P) or the payer portal. Nothing is transmitted automatically.';

        $warn = '';
        if ($meta['missing_rate']) {
            $warn = '<div style="background:#fff7ed;border:1px solid #fed7aa;color:#9a3412;padding:8px 12px;border-radius:8px;margin-bottom:12px;font-size:11px;">'
                .'No per-unit rate on file for '.$esc($pay['mco']).' — amounts are held until you set the rate in Settings → Billing Rates.</div>';
        }

        $row = fn ($label, $val, $box = null) =>
            '<tr><td style="padding:3px 8px;color:#64748b;font-size:10px;white-space:nowrap;">'
            .($box ? '<b>'.$esc($box).'</b> ' : '').$esc($label).'</td>'
            .'<td style="padding:3px 8px;font-size:12px;font-weight:600;color:#0f172a;">'.($val === '' || $val === null ? '<span style="color:#cbd5e1;">—</span>' : $esc($val)).'</td></tr>';

        // Service lines
        $lines = '';
        foreach ($d['claims'] as $c) {
            $amt = $c['held'] ? 'HELD' : '$'.number_format((float) $c['charge'], 2);
            $unitRate = $c['unit_rate'] !== null ? '$'.number_format((float) $c['unit_rate'], 4) : '—';
            $lines .= '<tr>'
                .'<td style="border:1px solid #e2e8f0;padding:6px 8px;font-size:11px;">'.$esc($c['period_label']).'</td>'
                .'<td style="border:1px solid #e2e8f0;padding:6px 8px;font-size:11px;text-align:center;">'.$esc($svc['pos']).'</td>'
                .'<td style="border:1px solid #e2e8f0;padding:6px 8px;font-size:11px;text-align:center;font-weight:700;">'.$esc($svc['procedure']).'</td>'
                .'<td style="border:1px solid #e2e8f0;padding:6px 8px;font-size:11px;text-align:center;">'.($svc['modifier'] !== '' ? $esc($svc['modifier']) : '—').'</td>'
                .'<td style="border:1px solid #e2e8f0;padding:6px 8px;font-size:11px;text-align:right;">'.number_format($c['hours'], 2).'</td>'
                .'<td style="border:1px solid #e2e8f0;padding:6px 8px;font-size:11px;text-align:right;font-weight:700;">'.$esc($c['units']).'</td>'
                .'<td style="border:1px solid #e2e8f0;padding:6px 8px;font-size:11px;text-align:right;">'.$unitRate.'</td>'
                .'<td style="border:1px solid #e2e8f0;padding:6px 8px;font-size:11px;text-align:right;font-weight:700;">'.$amt.'</td>'
                .'</tr>';
        }

        $totalStr = is_numeric($d['total']) ? '$'.number_format((float) $d['total'], 2) : (string) $d['total'];

        $html = '<html><head><meta charset="utf-8"><style>'
            .'@page{margin:34px 40px;size:letter;}body{font-family:Arial,sans-serif;color:#0f172a;margin:0;}'
            .'h1{font-size:16px;margin:0;}h2{font-size:12px;margin:16px 0 6px;color:#334155;border-bottom:1px solid #e2e8f0;padding-bottom:3px;}'
            .'table.kv{border-collapse:collapse;width:100%;}'
            .'</style></head><body>';

        $html .= '<div style="display:flex;justify-content:space-between;">'
            .'<div><h1>MICH Professional Claim (CMS-1500 / 837P)</h1>'
            .'<div style="font-size:11px;color:#64748b;margin-top:2px;">'.$esc($meta['month_label']).' · procedure '.$esc($svc['procedure']).' (personal care, 15-min units) · generated '.$esc($meta['generated']).'</div></div>'
            .'</div>';

        $html .= '<div style="background:#eff6ff;border:1px solid #bfdbfe;color:#1e40af;padding:8px 12px;border-radius:8px;margin:12px 0;font-size:11px;"><b>Submission:</b> '.$channelNote.'</div>';
        $html .= $warn;

        // Payer + provider
        $html .= '<table style="width:100%;border-collapse:collapse;"><tr style="vertical-align:top;">';
        $html .= '<td style="width:50%;padding-right:12px;"><h2>Payer</h2><table class="kv">'
            .$row('Insurance company (MCO)', $pay['mco'], 'Box 1')
            .$row('Payer ID (837P routing)', $pay['payer_id'])
            .$row('Submission channel', $pay['channel'] === 'manual_portal' ? 'DAAA portal — manual only' : 'Clearinghouse / 837P')
            .'</table></td>';
        $html .= '<td style="width:50%;"><h2>Billing provider (agency)</h2><table class="kv">'
            .$row('Name', $bp['name'], 'Box 33')
            .$row('NPI', $bp['npi'], 'Box 33a')
            .$row('Rendering NPI', $d['rendering_provider']['npi'], 'Box 24J')
            .$row('Tax ID (EIN)', $bp['tax_id'], 'Box 25')
            .$row('Taxonomy', $bp['taxonomy'])
            .$row('Address', $bp['address'])
            .$row('Phone', $bp['phone'])
            .'</table></td>';
        $html .= '</tr></table>';

        // Subscriber + diagnosis/auth
        $html .= '<table style="width:100%;border-collapse:collapse;"><tr style="vertical-align:top;">';
        $html .= '<td style="width:50%;padding-right:12px;"><h2>Patient / subscriber</h2><table class="kv">'
            .$row('Name', $sub['name'], 'Box 2')
            .$row('Date of birth', $sub['dob'], 'Box 3')
            .$row('Sex', $sub['gender'])
            .$row('Address', $sub['address'], 'Box 5')
            .$row('MCO member ID', $sub['member_id'], 'Box 1a')
            .$row('Medicaid ID', $sub['medicaid_id'])
            .$row('Medicare ID (dual)', $sub['medicare_id'])
            .'</table></td>';
        $dxList = ! empty($d['diagnoses']) ? $d['diagnoses'] : array_filter([$dx], fn ($x) => ($x['code'] ?? '') !== '');
        $dxPointers = range('A', 'L');
        $dxRows = '';
        foreach (array_values($dxList) as $i => $dxItem) {
            $dxRows .= $row('Diagnosis '.($dxPointers[$i] ?? '').' (ICD-10)', trim($dxItem['code'].' '.$dxItem['description']), $i === 0 ? 'Box 21' : '');
        }
        if ($dxRows === '') {
            $dxRows = $row('Diagnosis (ICD-10)', '—', 'Box 21');
        }
        $html .= '<td style="width:50%;"><h2>Diagnosis & authorization</h2><table class="kv">'
            .$dxRows
            .$row('Prior authorization #', $d['authorization']['number'], 'Box 23')
            .'</table></td>';
        $html .= '</tr></table>';

        // Service lines (Box 24)
        $html .= '<h2>Service lines — Box 24 (two claims per month: 1st–15th, 16th–end)</h2>';
        $html .= '<table style="width:100%;border-collapse:collapse;">'
            .'<tr style="background:#f8fafc;">'
            .'<th style="border:1px solid #e2e8f0;padding:6px 8px;font-size:10px;text-align:left;">Service period (24A)</th>'
            .'<th style="border:1px solid #e2e8f0;padding:6px 8px;font-size:10px;">POS (24B)</th>'
            .'<th style="border:1px solid #e2e8f0;padding:6px 8px;font-size:10px;">CPT (24D)</th>'
            .'<th style="border:1px solid #e2e8f0;padding:6px 8px;font-size:10px;">Mod</th>'
            .'<th style="border:1px solid #e2e8f0;padding:6px 8px;font-size:10px;">Hours</th>'
            .'<th style="border:1px solid #e2e8f0;padding:6px 8px;font-size:10px;">Units (24G)</th>'
            .'<th style="border:1px solid #e2e8f0;padding:6px 8px;font-size:10px;">Rate/unit</th>'
            .'<th style="border:1px solid #e2e8f0;padding:6px 8px;font-size:10px;">Charge (24F)</th>'
            .'</tr>'.$lines
            .'<tr><td colspan="7" style="border:1px solid #e2e8f0;padding:6px 8px;font-size:11px;text-align:right;font-weight:700;">Total charge (Box 28)</td>'
            .'<td style="border:1px solid #e2e8f0;padding:6px 8px;font-size:12px;text-align:right;font-weight:800;">'.$esc($totalStr).'</td></tr>'
            .'</table>';

        // Box 31 — signature of authorized representative (auto-stamped from file).
        $sigImg = $d['signature_img'] ?? null;
        $repName = $d['rep_name'] ?? '';
        $html .= '<div style="margin-top:18px;border-top:1px solid #e2e8f0;padding-top:8px;">'
            .'<div style="font-size:10px;color:#64748b;font-weight:700;">Box 31 — Signature of Physician or Supplier (authorized representative)</div>'
            .'<div style="height:34px;">'.($sigImg ? '<img src="'.$sigImg.'" style="height:30px;max-width:240px;">' : '').'</div>'
            .'<div style="font-size:11px;color:#0f172a;font-weight:600;border-top:1px solid #cbd5e1;display:inline-block;padding-top:2px;min-width:240px;">'
            .$esc($repName).($repName ? ' · ' : '').$esc($meta['generated']).'</div></div>';

        $html .= '<div style="margin-top:14px;font-size:10px;color:#94a3b8;line-height:1.5;">'
            .'Personal care (T1019) is billed in 15-minute units (4 units = 1 hour), place of service 12 (home). '
            .'Claims exclude hospital / nursing-facility days. Figures come from verified delivered hours and the per-MCO rate in Settings &gt; Billing Rates. '
            .'This sheet is a record and keying reference; it is not transmitted.</div>';

        $html .= '</body></html>';

        $opts = new Options();
        $opts->set('isRemoteEnabled', true);
        $opts->set('defaultFont', 'Arial');
        $dompdf = new Dompdf($opts);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('letter');
        $dompdf->render();

        return (string) $dompdf->output();
    }

    public function forClientPdf(Client $client, ?Carbon $month = null): string
    {
        return $this->render($this->buildForClient($client, $month));
    }

    /** Standardised document title: "MICH Claim (CMS-1500) — July 2025 — Robert Ellison". */
    public static function documentTitle(Client $client, ?Carbon $month = null): string
    {
        $month = $month ? $month->copy() : Carbon::now();
        $name = trim(($client->first_name ?? '').' '.($client->last_name ?? '')) ?: 'Client';

        return 'MICH Claim (CMS-1500) — '.$month->format('F Y').' — '.$name;
    }

    public function filename(Client $client, ?Carbon $month = null): string
    {
        return self::documentTitle($client, $month).'.pdf';
    }
}