<?php

namespace App\Services\DocumentMigration;

use App\Services\ClientDocumentsExportService;
use App\Services\Inbox\ChartFilingService;
use App\Support\DocumentMigrationNameMatch;

class DocumentMigrationClassifier
{
    public function __construct(
        protected ChartFilingService $chartFiling
    ) {}

    /**
     * @return array{type: string, folder: ?string, destination: ?string, certain: bool}
     */
    public function classify(string $filename, string $relativePath, string $entityType): array
    {
        $hay = $filename.' '.$relativePath;
        $type = $this->chartFiling->guessType($hay);

        // Files under a client's Caregiver/ subfolder that look like applications belong
        // on the caregiver chart even when the filename omits the word "caregiver".
        // Match appli/employment on the filename only — path often is "Caregiver Application/"
        // and would wrongly remap I-9 / W-4 / ID files sitting in that folder.
        if ($entityType === 'caregiver'
            && ($type === 'Client Application (signed)' || $type === 'Correspondence' || $type === 'Signed Form')
            && (bool) preg_match('/(?:^|[\\/])caregiver/i', $relativePath.' '.$filename)
            && (bool) preg_match('/appli|employment|onboard|packet/i', $filename)) {
            $type = 'Caregiver Application (signed)';
        }

        $meta = ChartFilingService::TYPES[$type] ?? null;
        $category = $meta[0] ?? null;

        $folder = $this->folderFor($type, $category, $hay, $entityType);
        $certain = $type !== 'Correspondence' && $folder !== null && $folder !== 'general';

        // Bare / phone-scan identity filenames (ID.PNG, SSN.HEIC, PHOTO-….jpg, Medicaid Medicare)
        // are certain when typed as ID/insurance.
        $baseName = pathinfo($filename, PATHINFO_FILENAME);
        if (! $certain && $folder === 'intake'
            && in_array($type, ['ID', 'Insurance Card', 'Driver License', 'Proof of Address'], true)
            && (
                (bool) preg_match('/^(id|ids|ssn|ss|medicaid|medcaid|mihealth|medicare|license|licence|dl)([\s._\-]|$)/i', $baseName)
                || DocumentMigrationNameMatch::isGenericIdentityFilename($filename)
            )) {
            $certain = true;
        }

        // Explicit path segments can make general/correspondence certain when folder is clear
        if (! $certain && $folder && $folder !== 'general' && $this->pathImpliesFolder($hay, $folder)) {
            $certain = true;
        }

        if ($type === 'Correspondence' && ! $this->pathImpliesFolder($hay, $folder ?? '')) {
            return [
                'type' => $type,
                'folder' => null,
                'destination' => null,
                'certain' => false,
            ];
        }

        $destination = $folder
            ? ($entityType === 'caregiver'
                ? $this->caregiverLabel($folder)
                : (ClientDocumentsExportService::FOLDER_LABELS[$folder] ?? $category ?? $folder))
            : $category;

        return [
            'type' => $type,
            'folder' => $folder,
            'destination' => $destination,
            'certain' => $certain && $folder !== null,
        ];
    }

    protected function folderFor(string $type, ?string $category, string $hay, string $entityType): ?string
    {
        $t = mb_strtolower($hay.' '.$type.' '.($category ?? ''));

        if ($entityType === 'caregiver') {
            return match (true) {
                $type === 'Pay stub' || str_contains($t, 'pay stub') || str_contains($t, 'paystub') || str_contains($t, 'payroll')
                    || str_contains($t, 'paycheck') => 'pay',
                str_contains($t, 'background') || str_contains($t, 'ichat') || str_contains($t, 'fingerprint') => 'background',
                $type === 'Live-In Attestation' || str_contains($t, 'live-in') || str_contains($t, 'live in')
                    || str_contains($t, 'livein') || str_contains($t, 'attestation')
                    || str_contains($t, 'compliance') || str_contains($t, 'tb ') || str_contains($t, 'tuber') => 'compliance',
                $type === 'CHAMPS Enrollment (MSA-204)' || str_contains($t, 'champs') || str_contains($t, 'msa-204')
                    || str_contains($t, 'msa 204') => 'champs',
                in_array($type, ['W-4', 'I-9', 'Direct Deposit Form', 'Caregiver Application (signed)'], true)
                    || str_contains($t, 'w-4') || str_contains($t, 'w4') || str_contains($t, 'i-9') || str_contains($t, 'i9')
                    || str_contains($t, 'direct deposit') || str_contains($t, 'application') || str_contains($t, 'onboarding')
                    || $type === 'Insurance Waiver' => 'onboarding',
                str_contains($t, 'license') || str_contains($t, 'identification') || str_contains($t, 'intake')
                    || $type === 'ID' || $type === 'Proof of Address' => 'intake',
                $type === 'Signed Form' || $type === 'Referral Form' => 'onboarding',
                default => null,
            };
        }

        return match (true) {
            in_array($type, ['ID', 'Insurance Card', 'Proof of Address', 'Driver License'], true) => 'intake',
            $type === 'DHS-4771 FICA Form' || $type === 'Referral Form' => 'forms',
            $type === 'Live-In Attestation' => 'compliance',
            str_contains($t, 'time and task') || str_contains($t, 'time & task') || str_contains($t, 'task sheet')
                || str_contains($t, 'authoriz') || str_contains($t, 'prior_auth') || str_contains($t, 'prior auth')
                || str_contains($t, 'notice of action') => 'authorizations',
            str_contains($t, 'eligib') || str_contains($t, 'medicaid') || str_contains($t, 'dhs-390') || str_contains($t, 'dhs 390')
                || str_contains($t, '4676') || str_contains($t, 'medical needs') || str_contains($t, '6200') => 'eligibility',
            str_contains($t, 'eob') || str_contains($t, 'remit') || str_contains($t, 'invoice') || str_contains($t, '1904')
                || str_contains($t, 'billing') || str_contains($t, '/invoices') || str_contains($t, '\\invoices') => 'billing',
            str_contains($t, 'live-in') || str_contains($t, 'live in') || str_contains($t, 'compliance')
                || str_contains($t, 'checklist') || str_contains($t, 'monthly check') => 'compliance',
            str_contains($t, 'attestation') || (str_contains($t, 'form') && ! str_contains($t, 'medical needs')) => 'forms',
            str_contains($t, 'insurance') || str_contains($t, 'molina') || str_contains($t, 'license')
                || str_contains($t, 'identification') || str_contains($t, 'intake') || $type === 'ID'
                || str_contains($t, 'mihealth') || str_contains($t, 'mi health')
                || (bool) preg_match('/(?:^|[\s._\-])id(?:[\s._\-\/]|$)/', $t)
                || str_contains($t, 'application') || str_contains($t, 'ssn') => 'intake',
            default => null,
        };
    }

    protected function pathImpliesFolder(string $hay, string $folder): bool
    {
        if ($folder === '') {
            return false;
        }
        $hay = mb_strtolower($hay);

        return str_contains($hay, '/'.$folder) || str_contains($hay, '\\'.$folder) || str_contains($hay, $folder);
    }

    protected function caregiverLabel(string $folder): string
    {
        return match ($folder) {
            'intake' => 'Intake & Identity',
            'onboarding' => 'Application & Onboarding',
            'background' => 'Background Check',
            'champs' => 'CHAMPS',
            'compliance' => 'Compliance',
            'pay' => 'Pay & Payroll',
            default => 'General',
        };
    }
}
