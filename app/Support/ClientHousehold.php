<?php

namespace App\Support;

/**
 * Household & benefits answers captured at Enroll Client (and editable on Demographics).
 * Stored as JSON in clients.household_details. These are the client-side questions on the
 * state forms (DHS-390 living arrangement / benefits, marital status, guardian, TTY, and the
 * MSA-4676 service start date) so the packet pre-fills without retyping.
 */
class ClientHousehold
{
    public const MARITAL = ['Single', 'Married', 'Widowed', 'Divorced', 'Separated'];

    /** DHS-390 Section B "status as a recipient" (Medicaid itself comes from the Medicaid ID). */
    public const BENEFITS = [
        'ma_pending' => 'Medicaid application pending',
        'ssi' => 'Supplemental Security Income (SSI)',
        'mi_choice' => 'MI Choice Waiver',
        'pace' => 'PACE',
        'mihl' => 'MI Health Link',
        'cmh' => 'Community Mental Health (CMH)',
        'food' => 'Food Assistance',
        'fip' => 'Family Independence Program (FIP)',
        'sda' => 'State Disability Assistance (SDA)',
        'va' => 'Veteran Affairs',
    ];

    public static function clean(?array $in): array
    {
        $in = $in ?? [];
        $yn = fn ($v) => in_array($v, ['Yes', 'No'], true) ? $v : null;
        $str = fn ($v, $max = 120) => ($v = trim((string) $v)) === '' ? null : mb_substr($v, 0, $max);
        $int = fn ($v) => is_numeric($v) && (int) $v >= 0 ? (int) $v : null;
        $date = function ($v) {
            try {
                return $v ? \Carbon\Carbon::parse($v)->toDateString() : null;
            } catch (\Throwable $e) {
                return null;
            }
        };
        $benefits = array_values(array_intersect(array_keys(self::BENEFITS), (array) ($in['benefits'] ?? [])));

        $out = [
            'marital_status' => in_array($in['marital_status'] ?? null, self::MARITAL, true) ? $in['marital_status'] : null,
            'spouse_name' => $str($in['spouse_name'] ?? null),
            'spouse_dob' => $date($in['spouse_dob'] ?? null),
            'spouse_disabled' => $yn($in['spouse_disabled'] ?? null),
            'spouse_working' => $yn($in['spouse_working'] ?? null),
            'lives_alone' => ! empty($in['lives_alone']),
            'lives_with_spouse' => ! empty($in['lives_with_spouse']),
            'children_count' => $int($in['children_count'] ?? null),
            'others_count' => $int($in['others_count'] ?? null),
            'in_afc' => ! empty($in['in_afc']),
            'in_hospital' => $yn($in['in_hospital'] ?? null),
            'has_guardian' => $yn($in['has_guardian'] ?? null),
            'guardian_name' => $str($in['guardian_name'] ?? null),
            'tty' => $str($in['tty'] ?? null, 30),
            'benefits' => $benefits,
            'benefits_other' => $str($in['benefits_other'] ?? null),
            'service_start_date' => $date($in['service_start_date'] ?? null),
            'cg_identified' => $yn($in['cg_identified'] ?? null),
            'cg_name' => $str($in['cg_name'] ?? null),
            'cg_relationship' => $str($in['cg_relationship'] ?? null, 60),
            'cg_phone' => $str($in['cg_phone'] ?? null, 30),
            'cg_same_address' => $yn($in['cg_same_address'] ?? null),
            'rep_name' => $str($in['rep_name'] ?? null),
            'rep_relationship' => $str($in['rep_relationship'] ?? null, 60),
        ];

        return array_filter($out, fn ($v) => $v !== null && $v !== false && $v !== []);
    }

    /** Prefill keys for the forms library. */
    public static function prefill(?array $h): array
    {
        $h = $h ?? [];
        $d = [];
        $fmt = fn ($v) => $v ? \Carbon\Carbon::parse($v)->format('m/d/Y') : null;

        if (! empty($h['marital_status'])) {
            $d['client_marital_status'] = $h['marital_status'];
        }
        if (! empty($h['tty'])) {
            $d['client_tty'] = $h['tty'];
        }
        foreach ($h['benefits'] ?? [] as $b) {
            $d['dhs390_'.$b] = true;
        }
        if (! empty($h['benefits_other'])) {
            $d['dhs390_status_other'] = true;
            $d['dhs390_status_other_text'] = $h['benefits_other'];
        }
        if (! empty($h['lives_alone'])) {
            $d['dhs390_alone'] = true;
        }
        if (! empty($h['lives_with_spouse'])) {
            $d['dhs390_with_spouse'] = true;
        }
        foreach (['spouse_disabled', 'spouse_working'] as $k) {
            if (! empty($h[$k])) {
                $d['dhs390_'.$k.'_'.strtolower($h[$k])] = true;
            }
        }
        if (! empty($h['spouse_name'])) {
            $d['dhs390_spouse_name'] = $h['spouse_name'];
        }
        if (! empty($h['spouse_dob'])) {
            $d['dhs390_spouse_dob'] = $fmt($h['spouse_dob']);
        }
        if (! empty($h['children_count'])) {
            $d['dhs390_children'] = true;
            $d['dhs390_children_count'] = (string) $h['children_count'];
        }
        if (! empty($h['others_count'])) {
            $d['dhs390_others'] = true;
            $d['dhs390_others_count'] = (string) $h['others_count'];
        }
        if (! empty($h['in_afc'])) {
            $d['dhs390_afc'] = true;
        }
        if (! empty($h['in_hospital'])) {
            $d['dhs390_hospital_'.strtolower($h['in_hospital'])] = true;
        }
        if (! empty($h['has_guardian'])) {
            $d['dhs390_guardian_'.strtolower($h['has_guardian'])] = true;
        }
        if (! empty($h['guardian_name'])) {
            $d['dhs390_guardian_name'] = $h['guardian_name'];
        }
        if (! empty($h['service_start_date'])) {
            $d['msa4676_start_date'] = $fmt($h['service_start_date']);
        }
        // Caregiver already picked at intake (used until a caregiver is linked on the Caregiver tab).
        if (! empty($h['cg_identified'])) {
            $d['dhs390_caregiver_'.strtolower($h['cg_identified'])] = true;
        }
        if (($h['cg_identified'] ?? null) === 'Yes') {
            foreach (['cg_name' => 'cg_name', 'cg_relationship' => 'cg_relationship', 'cg_phone' => 'cg_phone'] as $from => $to) {
                if (! empty($h[$from])) {
                    $d[$to] = $h[$from];
                }
            }
            if (! empty($h['cg_relationship'])) {
                $d['msa4676_relationship'] = $h['cg_relationship'];
            }
            if (! empty($h['cg_same_address'])) {
                $d['cg_lives_with_client'] = strtolower($h['cg_same_address']);
            }
        }
        // Someone signs for the client (guardian / family): Client Application + MDHHS-6200 printed name.
        if (! empty($h['rep_name'])) {
            $d['client_rep_name'] = $h['rep_name'];
            $d['client_6200_printed_name'] = $h['rep_name'];
        }
        if (! empty($h['rep_relationship'])) {
            $d['client_rep_relationship'] = $h['rep_relationship'];
        }

        return $d;
    }
}
