<?php

namespace App\Services\Forms;

use App\Models\CaregiverAssignment;
use App\Models\Client;
use App\Models\Employee;
use App\Models\Organization;
use App\Support\CountyOffices;
use Illuminate\Support\Facades\Storage;

/**
 * Builds the prefill values for the forms library from a chart. Keys match the field
 * names inside the fillable PDFs (client_*, cg_*, agency_*, asw_*, svc_*, dhs390_* …).
 * Anything the chart doesn't have is simply left blank for the person to fill by hand.
 */
class FormPrefillService
{
    /** Services on the chart → checkbox keys used on the SSHC applications. */
    private const SERVICE_KEYS = [
        'eating' => 'svc_eating', 'bathing' => 'svc_bathing', 'toileting' => 'svc_toileting',
        'dressing' => 'svc_dressing', 'grooming' => 'svc_grooming', 'mobility' => 'svc_mobility',
        'transfer' => 'svc_transferring', 'medication' => 'svc_medication', 'meal' => 'svc_meal_prep',
        'housework' => 'svc_housework', 'laundry' => 'svc_laundry', 'shopping' => 'svc_shopping',
    ];

    public function organization(): ?Organization
    {
        return Organization::query()->orderBy('id')->first();
    }

    public function agency(): array
    {
        $org = $this->organization();
        $name = $org?->legal_business_name ?: ($org?->name ?: 'Supportive Solutions Home Care LLC');
        $street = $org?->legal_address_street;
        $city = $org?->legal_address_city;
        $state = $org?->legal_address_state;
        $zip = $org?->legal_address_zip;
        $full = $this->joinAddress($street, $city, $state, $zip);
        $rep = $org?->rep_signature_name ?: $org?->contact_person;
        $title = $org?->rep_signature_title;
        $ein = preg_replace('/\D/', '', (string) $org?->tax_id_ein);

        return $this->clean([
            'agency_name' => $name,
            'agency_address' => $street,
            'agency_city' => $city,
            'agency_state' => $state,
            'agency_zip' => $zip,
            'agency_address_full' => $full,
            'agency_name_address' => trim($name."\n".$full),
            'agency_phone' => $org?->main_phone,
            'agency_fax' => $org?->efax_number,
            'agency_ein' => strlen($ein) === 9 ? substr($ein, 0, 2).'-'.substr($ein, 2) : $org?->tax_id_ein,
            'agency_provider_id' => $org?->champs_provider_number ?: $org?->medicaid_provider_id,
            'agency_rep_name' => $rep,
            'agency_rep_title' => $title,
            'agency_rep_name_title' => trim((string) $rep.($title ? ', '.$title : '')),
            'today' => now()->format('m/d/Y'),
        ]);
    }

    /** The stored agency representative signature (Settings → Agency), for the MSA-4676 agency line. */
    public function agencySignature(): ?array
    {
        $path = $this->organization()?->rep_signature_path;
        if (! $path) {
            return null;
        }
        try {
            $disk = Storage::disk('local');
            if (! $disk->exists($path)) {
                return null;
            }
            $bytes = $disk->get($path);
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) ?: 'image/png';
            if (! in_array($mime, ['image/png', 'image/jpeg'], true)) {
                return null;
            }

            return ['mime' => $mime, 'b64' => base64_encode($bytes)];
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function forClient(Client $c): array
    {
        $c->loadMissing(['contacts', 'coverageType']);
        $first = trim((string) $c->first_name);
        $last = trim((string) $c->last_name);
        $full = trim($first.' '.$last);
        $program = $c->program_label;
        $street = $this->streetOnly($c->address, $c->city, $c->zip);
        $isDhs = $program === 'DHS';

        $d = [
            'client_first_name' => $first,
            'client_last_name' => $last,
            'client_full_name' => $full,
            'client_dob' => $this->date($c->dob),
            'client_ssn' => $this->ssn(fn () => $c->ssn_encrypted),
            'client_phone' => $c->phone,
            'client_email' => $c->email,
            // MSA-4676 prints "(   )" for the area code, so the number is split in two there.
            'msa4676_phone_area' => $this->phoneParts($c->phone)[0],
            'msa4676_phone_local' => $this->phoneParts($c->phone)[1],
            'client_address' => $street,
            'client_city' => $c->city,
            'client_state' => $c->state ?: 'MI',
            'client_zip' => $c->zip,
            'client_address_full' => $this->joinAddress($street, $c->city, $c->state ?: 'MI', $c->zip),
            'client_name_address' => trim($full."\n".$street."\n".trim($c->city.', '.($c->state ?: 'MI').' '.$c->zip, ', ')),
            'client_county' => $c->county,
            'client_language' => $c->preferred_language,
            'client_translator' => $this->yn($c->requires_translator),
            'client_receiving_care' => $this->yn($c->currently_receiving_care),
            'client_current_agency' => $c->current_home_care_agency,
            'client_medicaid_id' => $c->member_id,
            'client_has_medicaid' => $c->member_id ? 'yes' : null,
            'client_medicare_id' => $c->medicare_id,
            'client_health_plan' => $c->mco_name,
            'client_medical_conditions' => is_string($c->medical_conditions) ? $c->medical_conditions : null,
            'office_intake_date' => $this->date($c->intake_date),
            'office_taken_by' => $c->intake_taken_by,
            'office_program' => $program !== '—' ? $program : null,
            'office_chart_id' => (string) $c->id,
        ];

        // Emergency contact (Directory link with an "emergency · <relationship>" role).
        if ($ec = $c->emergencyContact()) {
            $role = (string) ($ec->pivot->role ?? '');
            $d['ec_name'] = $ec->name;
            $d['ec_relationship'] = str_contains($role, '·') ? trim(explode('·', $role, 2)[1]) : null;
            $d['ec_phone'] = $ec->phone;
        }

        // Primary care doctor.
        if ($pcp = $c->pcpContact()) {
            $d['pcp_name'] = $pcp->name;
            $d['pcp_phone'] = $pcp->phone;
            $d['pcp_fax'] = $pcp->fax;
            // MDHHS-6200 provider block: the doctor still completes and signs Section 3,
            // but their name, phone and NPI are typed in so the fax goes out ready.
            $d['md_name_title'] = $pcp->name;
            $d['md_phone'] = $pcp->phone;
            $npi = preg_replace('/\D/', '', (string) ($pcp->provider_id ?? ''));
            if (strlen($npi) === 10) {
                $d['md_npi'] = $npi;
            }
        }

        // County DHS office (where the DHS-4771 goes back to). Department-use boxes are never pre-filled.
        if ($office = CountyOffices::forClient($c)) {
            $d['dhs_county_office_name'] = $office->name;
            $d['dhs_county_office_address'] = trim(implode("\n", array_filter([
                $office->address_line1, $office->address_line2,
                trim(($office->city ? $office->city.', ' : '').($office->state ?? '').' '.($office->zip ?? '')),
            ])));
        }

        // Services requested → checkboxes.
        $d += $this->services($c->services_requested);

        // Caregiver on the case.
        $cg = $c->primary_caregiver;
        $assignment = $c->active_assignment;
        if ($cg) {
            $rel = $assignment?->relationship ?: $cg->relationship_to_client;
            $d['cg_name'] = trim($cg->first_name.' '.$cg->last_name);
            $d['cg_relationship'] = $rel;
            $d['cg_phone'] = $cg->phone;
            if ($rel && ! in_array(strtolower($rel), ['professional', 'none', 'n/a', 'agency'], true)) {
                $d['msa4676_relationship'] = $rel;
            }
        }
        // Only answer "caregiver lives with you" once there is a caregiver (or it's known to be yes);
        // otherwise leave it blank instead of printing "No".
        if ($cg || $c->lives_with_caregiver) {
            $d['cg_lives_with_client'] = $this->yn($c->lives_with_caregiver);
        }

        // DHS-390 checkboxes we can answer from the chart.
        if ($isDhs) {
            $d['dhs390_prog_home_help'] = true;
        }
        if ($c->member_id) {
            $d['dhs390_ma'] = true;
        }
        if ($cg) {
            $d['dhs390_caregiver_yes'] = true;
        }

        // Household & benefits captured at Enroll Client (DHS-390, marital status, MSA-4676 start date).
        $d += \App\Support\ClientHousehold::prefill($c->household_details ?? []);
        if ($cg) {
            unset($d['dhs390_caregiver_no']); // a linked caregiver always wins over the intake answer
        }
        // MDHHS-6200 printed name: the representative when someone signs for the client, else the client.
        $d['client_6200_printed_name'] = $d['client_6200_printed_name'] ?? $full;

        return $this->clean($d + $this->agency());
    }

    public function forCaregiver(Employee $e): array
    {
        $first = trim((string) $e->first_name);
        $last = trim((string) $e->last_name);
        $full = trim($first.' '.$last);
        $state = $e->state ?: 'MI';

        $d = [
            'cg_first_name' => $first,
            'cg_last_name' => $last,
            'cg_full_name' => $full,
            'cg_policy_print_name' => $full,
            'cg_dob' => $this->date($e->date_of_birth),
            'cg_ssn' => $this->ssn(fn () => $e->ssn_encrypted),
            'cg_phone' => $e->phone,
            'cg_email' => $e->email,
            'cg_address' => $this->streetOnly($e->address, $e->city, $e->zip_code),
            'cg_city' => $e->city,
            'cg_state' => $state,
            'cg_zip' => $e->zip_code,
            'cg_city_state_zip' => trim(($e->city ? $e->city.', ' : '').$state.' '.$e->zip_code),
            'cg_language' => $e->preferred_language,
            'cg_accommodations' => $this->yn($e->needs_accommodations),
            'cg_ec_name' => $e->emergency_contact_name,
            'cg_ec_relationship' => $e->emergency_contact_relationship,
            'cg_ec_phone' => $e->emergency_contact_phone,
            'cg_is_18' => $this->yn($e->is_18_plus),
            'cg_work_eligible' => $this->yn($e->is_work_eligible),
            'cg_experience' => $this->yn($e->prior_experience),
            'cg_champs_id' => $e->champs_provider_id,
            'cg_milogin_user' => $e->milogin_user_id,
            'cg_hire_date' => $this->date($e->hire_date),
        ];

        $d += $this->services($e->services);

        // W-4 filing status already on file.
        $fs = strtolower((string) $e->w4_filing_status);
        if ($fs !== '') {
            if (str_contains($fs, 'head')) {
                $d['w4_head'] = true;
            } elseif (str_contains($fs, 'jointly') || (str_contains($fs, 'married') && ! str_contains($fs, 'separately'))) {
                $d['w4_married'] = true;
            } elseif (str_contains($fs, 'single') || str_contains($fs, 'separately')) {
                $d['w4_single'] = true;
            }
        }

        // Forms details captured at Add Caregiver (I-9, MSA-204, W-4, work history, bank, waiver).
        $d['cg_bg_consent'] = $this->yn($e->has_background_check);
        $d += \App\Support\CaregiverApplication::prefill($e->application_details ?? [], $e->insurance_coverage);

        // The client this caregiver works with (active assignment first).
        $assignment = CaregiverAssignment::query()
            ->where('employee_id', $e->id)->where('status', 'Active')
            ->orderByDesc('assigned_since')->orderByDesc('id')->first();
        $client = $assignment ? Client::find($assignment->client_id) : $e->clients()->first();
        $rel = $assignment?->relationship ?: $e->relationship_to_client;
        $d['cg_relationship'] = $rel;
        $d['cg_lives_with_client'] = $this->yn($e->lives_with_client || $e->live_in || $assignment?->live_in);
        if ($client) {
            $d['client_full_name'] = trim($client->first_name.' '.$client->last_name);
            $d['client_first_name'] = $client->first_name;
            $d['client_last_name'] = $client->last_name;
            $d['client_medicaid_id'] = $client->member_id;
            $d['client_address'] = $this->streetOnly($client->address, $client->city, $client->zip);
            $d['client_city'] = $client->city;
            $d['client_state'] = $client->state ?: 'MI';
            $d['client_zip'] = $client->zip;
            $program = $client->program_label;
            if ($program === 'DHS') {
                $d['bphasa_prog_home_help'] = true;
            } elseif ($program === 'MICH') {
                $d['bphasa_prog_mi_choice'] = true;
            }
        }

        return $this->clean($d + $this->agency());
    }

    // ── helpers ──────────────────────────────────────────────────────────────

    private function services($raw): array
    {
        $list = is_array($raw) ? $raw : (json_decode((string) $raw, true) ?: []);
        $out = [];
        $other = [];
        foreach ($list as $s) {
            $s = trim((string) $s);
            $l = strtolower($s);
            $hit = false;
            foreach (self::SERVICE_KEYS as $needle => $key) {
                if ($l !== '' && str_contains($l, $needle)) {
                    $out[$key] = true;
                    $hit = true;
                    break;
                }
            }
            if (! $hit && $s !== '') {
                $other[] = $s;
            }
        }
        if ($other) {
            $out['svc_other_text'] = implode(', ', $other);
        }

        return $out;
    }

    /** [area code, local number] from a US phone, e.g. "(313) 555-0161" → ["313", "555-0161"]. */
    private function phoneParts(?string $phone): array
    {
        $digits = preg_replace('/\D/', '', (string) $phone);
        if (strlen($digits) === 11 && $digits[0] === '1') {
            $digits = substr($digits, 1);
        }
        if (strlen($digits) !== 10) {
            return [null, $phone ?: null];
        }

        return [substr($digits, 0, 3), substr($digits, 3, 3).'-'.substr($digits, 6)];
    }

    private function yn($v): ?string
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (is_bool($v) || is_int($v)) {
            return $v ? 'yes' : 'no';
        }
        $s = strtolower(trim((string) $v));
        if (in_array($s, ['1', 'yes', 'y', 'true'], true)) {
            return 'yes';
        }
        if (in_array($s, ['0', 'no', 'n', 'false'], true)) {
            return 'no';
        }

        return null;
    }

    private function date($v): ?string
    {
        if (! $v) {
            return null;
        }
        try {
            return \Carbon\Carbon::parse($v)->format('m/d/Y');
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function ssn(callable $read): ?string
    {
        try {
            $digits = preg_replace('/\D/', '', (string) $read());
        } catch (\Throwable $e) {
            return null;
        }

        return strlen($digits) === 9
            ? substr($digits, 0, 3).'-'.substr($digits, 3, 2).'-'.substr($digits, 5)
            : null;
    }

    private function joinAddress(?string $street, ?string $city, ?string $state, ?string $zip): string
    {
        return trim(implode(', ', array_filter([
            trim((string) $street), trim((string) $city), trim(trim((string) $state).' '.trim((string) $zip)),
        ])));
    }

    /** Some charts keep the whole address in the street field; keep just the street part. */
    private function streetOnly(?string $street, ?string $city, ?string $zip): ?string
    {
        $street = trim((string) $street);
        if ($street === '') {
            return null;
        }
        $l = strtolower($street);
        foreach (array_filter([trim((string) $city), trim((string) $zip)]) as $needle) {
            $pos = strpos($l, ', '.strtolower($needle));
            if ($pos === false) {
                $pos = strpos($l, ' '.strtolower($needle));
            }
            if ($pos !== false && $pos > 3) {
                return rtrim(substr($street, 0, $pos), ' ,');
            }
        }

        return $street;
    }

    private function clean(array $d): array
    {
        return array_filter($d, fn ($v) => $v !== null && $v !== '');
    }
}
