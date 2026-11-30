<?php

namespace App\Support;

use App\Models\Client;
use App\Models\Employee;

/**
 * Forms library — the agency's fillable PDFs (Velora Forms & Signatures, Sep 2026).
 *
 * Blank fillable PDFs live in storage/app/forms-library/{code}.pdf. Every field name in
 * those PDFs is a prefill key (see App\Services\Forms\FormPrefillService), so one generic
 * filler (public/js/serenitycaresmi-forms.js) fills any form from the chart. Packet order is fixed
 * (Ali, Sep 27 2026). Sending is always a human click.
 */
class FormsLibrary
{
    public const DIR = 'forms-library';

    /** @return array<int, array<string, mixed>> */
    public static function all(): array
    {
        return [
            // ── Client packet ────────────────────────────────────────────────
            ['code' => 'SSHC-CA', 'subject' => 'client', 'title' => 'SSHC Client Application', 'short' => 'Client Application',
                'pages' => 2, 'folder' => 'Intake & Identity', 'programs' => ['DHS', 'MICH'], 'signers' => 'Client',
                'esign' => true, 'keywords' => ['client application', 'sshc-ca'], 'note' => null],
            ['code' => 'DHS-390', 'subject' => 'client', 'title' => 'DHS-390 Adult Services Application', 'short' => 'DHS-390',
                'pages' => 2, 'folder' => 'Eligibility', 'programs' => ['DHS'], 'signers' => 'Client',
                'esign' => true, 'keywords' => ['dhs-390', 'dhs 390'], 'note' => null],
            ['code' => 'MSA-4676', 'subject' => 'client', 'title' => 'MSA-4676 Home Help Services Agreement', 'short' => 'MSA-4676',
                'pages' => 2, 'folder' => 'Eligibility', 'programs' => ['DHS'], 'signers' => 'Client + agency',
                'esign' => true, 'agency_sign' => true, 'keywords' => ['msa-4676', 'msa 4676'],
                'note' => 'Agency signature is added automatically'],
            ['code' => 'MDHHS-6200', 'subject' => 'client', 'title' => 'MDHHS-6200 Medical Needs Certification', 'short' => 'MDHHS-6200',
                'pages' => 3, 'folder' => 'Eligibility', 'programs' => ['DHS'], 'signers' => 'Doctor',
                'esign' => false, 'keywords' => ['6200', 'medical needs'],
                'note' => 'Client takes it to the doctor · we also fax it'],
            ['code' => 'DHS-4771', 'subject' => 'client', 'title' => 'DHS-4771 FICA Withholding Authorization', 'short' => 'DHS-4771 (FICA)',
                'pages' => 2, 'folder' => 'Forms', 'programs' => ['DHS'], 'signers' => 'Client',
                'esign' => true, 'keywords' => ['dhs-4771', '4771', 'fica'],
                'note' => 'Kept on file · sent to the worker only on request'],

            // ── Caregiver packet ─────────────────────────────────────────────
            ['code' => 'SSHC-CG', 'subject' => 'caregiver', 'title' => 'SSHC Caregiver Employment Application', 'short' => 'Employment Application',
                'pages' => 4, 'folder' => 'Application & Onboarding', 'signers' => 'Caregiver',
                'esign' => true, 'keywords' => ['employment application', 'caregiver application', 'sshc-cg'],
                'note' => 'Includes the Policies & Compliance Agreement'],
            ['code' => 'MSA-204', 'subject' => 'caregiver', 'title' => 'MSA-204 Caregiver Enrollment Authorization', 'short' => 'MSA-204',
                'pages' => 4, 'folder' => 'CHAMPS & Enrollment', 'signers' => 'Caregiver',
                'esign' => true, 'keywords' => ['msa-204', 'msa 204'],
                'note' => 'E-sign or sign in person (the state normally asks for handwritten signatures)'],
            ['code' => 'I-9', 'subject' => 'caregiver', 'title' => 'Form I-9 Employment Eligibility Verification', 'short' => 'I-9',
                'pages' => 1, 'folder' => 'Application & Onboarding', 'signers' => 'Caregiver + employer',
                'esign' => true, 'keywords' => ['i-9', 'form i9'],
                'note' => 'E-sign or sign in person · we still review the ID documents'],
            ['code' => 'W-4', 'subject' => 'caregiver', 'title' => 'Form W-4 Employee Withholding Certificate', 'short' => 'W-4',
                'pages' => 2, 'folder' => 'Pay & Payroll', 'signers' => 'Caregiver',
                'esign' => true, 'keywords' => ['w-4', 'form w4'], 'note' => null],
            ['code' => 'Insurance-Waiver', 'subject' => 'caregiver', 'title' => 'Employee Insurance Coverage Waiver', 'short' => 'Insurance Waiver',
                'pages' => 1, 'folder' => 'Application & Onboarding', 'signers' => 'Caregiver',
                'esign' => true, 'keywords' => ['insurance coverage waiver', 'insurance waiver'], 'note' => null],
            ['code' => 'Direct-Deposit', 'subject' => 'caregiver', 'title' => 'Direct Deposit Agreement', 'short' => 'Direct Deposit',
                'pages' => 1, 'folder' => 'Pay & Payroll', 'signers' => 'Caregiver',
                'esign' => true, 'keywords' => ['direct deposit'], 'note' => null],
            ['code' => 'BPHASA-2421', 'subject' => 'caregiver', 'title' => 'BPHASA-2421 Live-In Caregiver Attestation', 'short' => 'BPHASA-2421 (live-in)',
                'pages' => 2, 'folder' => 'Compliance Forms', 'signers' => 'Caregiver',
                'esign' => true, 'live_in_only' => true, 'keywords' => ['bphasa-2421', '2421', 'live-in caregiver attestation'],
                'note' => 'Only for live-in / same-address caregivers'],
        ];
    }

    public static function find(string $code): ?array
    {
        foreach (self::all() as $f) {
            if (strcasecmp($f['code'], $code) === 0) {
                return $f;
            }
        }

        return null;
    }

    /** Absolute path of the blank fillable PDF, or null when it isn't installed. */
    public static function path(string $code): ?string
    {
        $f = self::find($code);
        if (! $f) {
            return null;
        }
        $p = storage_path('app/'.self::DIR.'/'.$f['code'].'.pdf');

        return is_file($p) ? $p : null;
    }

    /** Client forms for this chart's program, in packet order, with on-file status. */
    public static function forClient(Client $client): array
    {
        $program = $client->program_label; // DHS | MICH | —
        $forms = array_values(array_filter(self::all(), function ($f) use ($program) {
            return $f['subject'] === 'client'
                && ($program === '—' || in_array($program, $f['programs'] ?? ['DHS'], true));
        }));

        return self::withStatus($forms, $client->documents);
    }

    /** Caregiver forms in packet order; the live-in attestation is optional unless live-in. */
    public static function forCaregiver(Employee $caregiver): array
    {
        $liveIn = (bool) ($caregiver->lives_with_client || $caregiver->live_in);
        $forms = array_values(array_filter(self::all(), fn ($f) => $f['subject'] === 'caregiver'));
        $forms = array_map(function ($f) use ($liveIn) {
            $f['optional'] = ! empty($f['live_in_only']) && ! $liveIn;

            return $f;
        }, $forms);

        return self::withStatus($forms, $caregiver->documents);
    }

    private static function withStatus(array $forms, $documents): array
    {
        $docs = collect($documents)->whereNull('archived_at')->sortByDesc('created_at')->values();

        return array_map(function ($f) use ($docs) {
            $match = $docs->first(function ($d) use ($f) {
                $hay = strtolower(($d->name ?? '').' '.($d->original_filename ?? '').' '.($d->type ?? ''));
                foreach ($f['keywords'] as $k) {
                    if (str_contains($hay, strtolower($k))) {
                        return true;
                    }
                }

                return false;
            });
            $f['optional'] = $f['optional'] ?? false;
            $f['on_file'] = (bool) $match;
            $f['doc_id'] = $match?->id;
            $f['doc_date'] = $match?->created_at?->format('M j, Y');
            $f['doc_url'] = $match ? route('documents.download', $match->id) : null;
            $f['available'] = self::path($f['code']) !== null;

            return $f;
        }, $forms);
    }
}
