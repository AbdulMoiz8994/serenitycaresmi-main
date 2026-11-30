<?php

namespace App\Support;

/**
 * Caregiver "Forms details" captured at Add Caregiver (and editable on the Personal tab).
 * Stored encrypted as JSON in employees.application_details. These are the answers the
 * caregiver packet asks for that the rest of the chart doesn't hold: I-9 name/status/ID
 * documents, MSA-204 disclosures, SSHC application work history, W-4 steps 2–4, bank
 * name/routing for the Direct Deposit form, and the insurance-waiver reason. Sep 2026.
 */
class CaregiverApplication
{
    public const I9_STATUS = [
        'citizen' => 'A citizen of the United States',
        'national' => 'A noncitizen national of the United States',
        'lpr' => 'A lawful permanent resident',
        'alien' => 'A noncitizen authorized to work',
    ];

    public const WAIVER = [
        'own' => 'Has their own individual coverage',
        'group' => 'Covered under another group plan',
        'not_offered' => 'Was not offered coverage',
        'not_enroll' => 'Choosing not to enroll',
    ];

    public const WAIVER_TYPES = ['Medical', 'Dental', 'Vision', 'Accident'];

    public const GROUP_VIA = ['Spouse', 'Parent', 'Other'];

    private const TEXT = [
        'middle_initial' => 1, 'other_last_names' => 80, 'apt' => 20, 'home_phone' => 30,
        'accommodations_text' => 300, 'convicted_text' => 500, 'excluded_text' => 500,
        'a_number' => 20, 'i94_number' => 20, 'passport' => 80,
        'a_title' => 80, 'a_issuer' => 80, 'a_number_doc' => 40,
        'b_title' => 80, 'b_issuer' => 80, 'b_number' => 40,
        'c_title' => 80, 'c_issuer' => 80, 'c_number' => 40,
        'emp1_name' => 120, 'emp1_position' => 80, 'emp1_start' => 20, 'emp1_end' => 20, 'emp1_supervisor' => 120, 'emp1_reason' => 200,
        'emp2_name' => 120, 'emp2_position' => 80, 'emp2_start' => 20, 'emp2_end' => 20, 'emp2_supervisor' => 120, 'emp2_reason' => 200,
        'experience_text' => 1000,
        'w4_other_income' => 20, 'w4_deductions' => 20, 'w4_extra' => 20,
        'bank_name' => 120, 'routing' => 20,
        'waiver_group_text' => 120, 'waiver_not_enroll_text' => 300,
    ];

    private const DATES = ['work_auth_exp', 'a_exp', 'b_exp', 'c_exp'];

    public static function clean(?array $in): array
    {
        $in = $in ?? [];
        $out = [];

        foreach (self::TEXT as $k => $max) {
            $v = trim((string) ($in[$k] ?? ''));
            if ($v !== '') {
                $out[$k] = mb_substr($v, 0, $max);
            }
        }
        if (isset($out['middle_initial'])) {
            $out['middle_initial'] = mb_strtoupper($out['middle_initial']);
        }
        if (isset($out['routing'])) {
            $out['routing'] = substr((string) preg_replace('/\D/', '', $out['routing']), 0, 9) ?: null;
        }
        foreach (self::DATES as $k) {
            if (! empty($in[$k])) {
                try {
                    $out[$k] = \Carbon\Carbon::parse($in[$k])->toDateString();
                } catch (\Throwable $e) {
                }
            }
        }
        foreach (['convicted', 'excluded'] as $k) {
            if (in_array($in[$k] ?? null, ['Yes', 'No'], true)) {
                $out[$k] = $in[$k];
            }
        }
        if (isset(self::I9_STATUS[$in['i9_status'] ?? ''])) {
            $out['i9_status'] = $in['i9_status'];
        }
        if (in_array($in['i9_docs'] ?? null, ['A', 'BC'], true)) {
            $out['i9_docs'] = $in['i9_docs'];
        }
        foreach (['w4_children', 'w4_other_dependents'] as $k) {
            if (is_numeric($in[$k] ?? null) && (int) $in[$k] > 0) {
                $out[$k] = min(20, (int) $in[$k]);
            }
        }
        if (! empty($in['w4_multiple_jobs'])) {
            $out['w4_multiple_jobs'] = true;
        }
        if (isset(self::WAIVER[$in['waiver_reason'] ?? ''])) {
            $out['waiver_reason'] = $in['waiver_reason'];
        }
        $types = array_values(array_intersect(self::WAIVER_TYPES, (array) ($in['waiver_own_types'] ?? [])));
        if ($types) {
            $out['waiver_own_types'] = $types;
        }
        if (in_array($in['waiver_group_via'] ?? null, self::GROUP_VIA, true)) {
            $out['waiver_group_via'] = $in['waiver_group_via'];
        }

        return array_filter($out, fn ($v) => $v !== null && $v !== '');
    }

    /** Prefill keys for the caregiver packet. $coverage = employees.insurance_coverage. */
    public static function prefill(?array $a, ?string $coverage = null): array
    {
        $a = $a ?? [];
        $d = [];
        $fmt = function ($v) {
            try {
                return $v ? \Carbon\Carbon::parse($v)->format('m/d/Y') : null;
            } catch (\Throwable $e) {
                return null;
            }
        };
        $money = fn ($v) => $v === null ? null : number_format((float) preg_replace('/[^\d.]/', '', (string) $v), 0, '.', ',');
        $copy = [
            'middle_initial' => 'cg_middle_initial',
            'other_last_names' => 'i9_other_last_names',
            'apt' => 'i9_apt',
            'home_phone' => 'msa204_home_phone',
            'accommodations_text' => 'cg_accommodations_text',
            'convicted_text' => 'cg_convicted_text',
            'experience_text' => 'cg_experience_text',
            'bank_name' => 'dd_bank_name',
            'routing' => 'dd_routing',
        ];
        foreach ($copy as $from => $to) {
            if (! empty($a[$from])) {
                $d[$to] = $a[$from];
            }
        }
        foreach (['emp1', 'emp2'] as $p) {
            foreach (['name', 'position', 'start', 'end', 'supervisor', 'reason'] as $f) {
                if (! empty($a[$p.'_'.$f])) {
                    $d[$p.'_'.$f] = $a[$p.'_'.$f];
                }
            }
        }

        // Convictions: SSHC application radio + MSA-204 Section 4 Q1. Exclusions: MSA-204 Q2.
        if (! empty($a['convicted'])) {
            $yes = $a['convicted'] === 'Yes';
            $d['cg_convicted'] = $yes ? 'yes' : 'no';
            $d[$yes ? 'msa204_q1_yes' : 'msa204_q1_no'] = true;
            if ($yes && ! empty($a['convicted_text'])) {
                $d['msa204_q1_explain'] = $a['convicted_text'];
            }
        }
        if (! empty($a['excluded'])) {
            $yes = $a['excluded'] === 'Yes';
            $d[$yes ? 'msa204_q2_yes' : 'msa204_q2_no'] = true;
            if ($yes && ! empty($a['excluded_text'])) {
                $d['msa204_q2_explain'] = $a['excluded_text'];
            }
        }

        // I-9 Section 1 status.
        switch ($a['i9_status'] ?? null) {
            case 'citizen':
                $d['i9_status_citizen'] = true;
                break;
            case 'national':
                $d['i9_status_national'] = true;
                break;
            case 'lpr':
                $d['i9_status_lpr'] = true;
                if (! empty($a['a_number'])) {
                    $d['i9_lpr_number'] = $a['a_number'];
                }
                break;
            case 'alien':
                $d['i9_status_alien'] = true;
                if (! empty($a['work_auth_exp'])) {
                    $d['i9_alien_exp'] = $fmt($a['work_auth_exp']);
                }
                if (! empty($a['a_number'])) {
                    $d['i9_uscis_number'] = $a['a_number'];
                }
                if (! empty($a['i94_number'])) {
                    $d['i9_i94_number'] = $a['i94_number'];
                }
                if (! empty($a['passport'])) {
                    $d['i9_passport'] = $a['passport'];
                }
                break;
        }

        // I-9 Section 2 documents the office looked at.
        if (($a['i9_docs'] ?? null) === 'A') {
            foreach (['title', 'issuer'] as $f) {
                if (! empty($a['a_'.$f])) {
                    $d['i9_a1_'.$f] = $a['a_'.$f];
                }
            }
            if (! empty($a['a_number_doc'])) {
                $d['i9_a1_number'] = $a['a_number_doc'];
            }
            if (! empty($a['a_exp'])) {
                $d['i9_a1_exp'] = $fmt($a['a_exp']);
            }
        } elseif (($a['i9_docs'] ?? null) === 'BC') {
            foreach (['b', 'c'] as $l) {
                foreach (['title', 'issuer', 'number'] as $f) {
                    if (! empty($a[$l.'_'.$f])) {
                        $d['i9_'.$l.'_'.$f] = $a[$l.'_'.$f];
                    }
                }
                if (! empty($a[$l.'_exp'])) {
                    $d['i9_'.$l.'_exp'] = $fmt($a[$l.'_exp']);
                }
            }
        }

        // W-4 Steps 2(c), 3 and 4.
        if (! empty($a['w4_multiple_jobs'])) {
            $d['w4_step2c'] = true;
        }
        $kids = (int) ($a['w4_children'] ?? 0) * 2000;
        $others = (int) ($a['w4_other_dependents'] ?? 0) * 500;
        if ($kids) {
            $d['w4_3a'] = number_format($kids);
        }
        if ($others) {
            $d['w4_3b'] = number_format($others);
        }
        if ($kids + $others) {
            $d['w4_3'] = number_format($kids + $others);
        }
        foreach (['w4_other_income' => 'w4_4a', 'w4_deductions' => 'w4_4b', 'w4_extra' => 'w4_4c'] as $from => $to) {
            if (isset($a[$from]) && $a[$from] !== '') {
                $d[$to] = $money($a[$from]);
            }
        }

        // Insurance coverage waiver — only when the caregiver waived / declined the agency plan.
        $waived = $coverage === null || ! str_contains(strtolower($coverage), 'agency plan');
        if ($waived) {
            switch ($a['waiver_reason'] ?? null) {
                case 'own':
                    $d['waiver_own'] = true;
                    if (! empty($a['waiver_own_types'])) {
                        $d['waiver_own_types'] = implode(' / ', $a['waiver_own_types']);
                    }
                    break;
                case 'group':
                    $d['waiver_group'] = true;
                    $via = $a['waiver_group_via'] ?? null;
                    if ($via === 'Spouse') {
                        $d['waiver_spouse'] = true;
                    } elseif ($via === 'Parent') {
                        $d['waiver_parent'] = true;
                    }
                    if (! empty($a['waiver_group_text'])) {
                        $d['waiver_group_through'] = $a['waiver_group_text'];
                    }
                    break;
                case 'not_offered':
                    $d['waiver_not_offered'] = true;
                    break;
                case 'not_enroll':
                    $d['waiver_not_enroll'] = true;
                    if (! empty($a['waiver_not_enroll_text'])) {
                        $d['waiver_reason'] = $a['waiver_not_enroll_text'];
                    }
                    break;
            }
        }

        return $d;
    }

    /** One-line summary for the Personal tab card. */
    public static function summary(?array $a): string
    {
        $a = $a ?? [];
        $status = self::I9_STATUS[$a['i9_status'] ?? ''] ?? null;

        return collect([
            $status ? 'I-9: '.str_replace(['A citizen of the United States', 'A noncitizen national of the United States', 'A lawful permanent resident', 'A noncitizen authorized to work'], ['U.S. citizen', 'Noncitizen national', 'Permanent resident', 'Authorized to work'], $status) : null,
            ! empty($a['emp1_name']) ? 'Work history: '.(! empty($a['emp2_name']) ? '2 employers' : '1 employer') : null,
            ! empty($a['bank_name']) ? 'Bank: '.$a['bank_name'] : null,
            (! empty($a['w4_children']) || ! empty($a['w4_other_dependents'])) ? 'W-4 dependents' : null,
            isset(self::WAIVER[$a['waiver_reason'] ?? '']) ? 'Waiver: '.strtolower(self::WAIVER[$a['waiver_reason']]) : null,
        ])->filter()->implode(' · ');
    }
}
