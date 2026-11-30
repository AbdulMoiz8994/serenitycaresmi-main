<?php

namespace Tests\Unit;

use App\Services\DocumentMigration\DocumentMigrationClassifier;
use Tests\TestCase;

class DocumentMigrationClassifierTest extends TestCase
{
    /**
     * Filenames taken from the client Drive walkthrough (Patient Folder / Amal Abbas).
     *
     * @return array<string, array{0: string, 1: string, 2: string, 3: bool}>
     */
    public static function clientDriveFilenames(): array
    {
        return [
            'medical_needs' => ['Amal Abbas Medical Needs.pdf', 'Patient Folder/Amal Abbas/Amal Abbas Medical Needs.pdf', 'eligibility', true],
            'time_and_task' => ['Amal Abbas Time and Task Sheet.pdf', 'Patient Folder/Amal Abbas/Amal Abbas Time and Task Sheet.pdf', 'authorizations', true],
            'id' => ['Amal Abbas ID.pdf', 'Patient Folder/Amal Abbas/Amal Abbas ID.pdf', 'intake', true],
            'live_in' => ['Amal Abbas live-in.pdf', 'Patient Folder/Amal Abbas/Amal Abbas live-in.pdf', 'compliance', true],
            'attestation' => ['Amal Abbas Caregiver Attestation Form.pdf', 'Patient Folder/Amal Abbas/Amal Abbas Caregiver Attestation Form.pdf', 'compliance', true],
            'insurance_path' => ['scan.pdf', 'Patient Folder/Amal Abbas/Molina Insurance Card.pdf', 'intake', true],
        ];
    }

    /**
     * @dataProvider clientDriveFilenames
     */
    public function test_client_drive_filenames_from_video_are_certain(string $filename, string $path, string $folder, bool $certain): void
    {
        $result = app(DocumentMigrationClassifier::class)->classify($filename, $path, 'client');

        $this->assertSame($folder, $result['folder'], $filename.' folder');
        $this->assertSame($certain, $result['certain'], $filename.' certain');
        $this->assertNotSame('Correspondence', $result['type'], $filename.' type');
    }

    public function test_caregiver_application_and_pay_stub_from_video(): void
    {
        $classifier = app(DocumentMigrationClassifier::class);

        $app = $classifier->classify(
            'Caregiver Employment Application.pdf',
            'Caregiver Folder/Zaher Bazzi/Caregiver Employment Application.pdf',
            'caregiver'
        );
        $this->assertTrue($app['certain']);
        $this->assertSame('onboarding', $app['folder']);

        $stub = $classifier->classify(
            'BAZZI ZA Paystub.pdf',
            'Caregiver Folder/Zaher Bazzi/BAZZI ZA Paystub.pdf',
            'caregiver'
        );
        $this->assertTrue($stub['certain']);
        $this->assertSame('pay', $stub['folder']);
        $this->assertSame('Pay stub', $stub['type']);
        $this->assertSame('Pay & Payroll', $stub['destination']);
    }

    public function test_monthly_checklist_and_invoice_paths_from_patient_folder(): void
    {
        $classifier = app(DocumentMigrationClassifier::class);

        $checklist = $classifier->classify(
            'October Checklist.pdf',
            'Patient Folder/Amal Abbas/Monthly Checklists/October Checklist.pdf',
            'client'
        );
        $this->assertTrue($checklist['certain']);
        $this->assertSame('compliance', $checklist['folder']);

        $invoice = $classifier->classify(
            'Invoice 1904.pdf',
            'Patient Folder/Amal Abbas/Invoices/Invoice 1904.pdf',
            'client'
        );
        $this->assertTrue($invoice['certain']);
        $this->assertSame('billing', $invoice['folder']);
    }

    /**
     * Abbreviations and misspellings seen in the client's Patient Folder tree.
     *
     * @return array<string, array{0: string, 1: string, 2: string, 3: string, 4: string}>
     */
    public static function realDriveNames(): array
    {
        $c = 'Patient Folder/Jane Doe/';
        $g = 'Patient Folder/Jane Doe/Caregiver/';

        return [
            'client_app' => ['Jane Doe Client App.pdf', $c, 'client', 'Client Application (signed)', 'intake'],
            'client_app_in_cg_folder' => ['Jane Doe Client Application.pdf', $g, 'client', 'Client Application (signed)', 'intake'],
            'auth_breakdown' => ['Jane_Doe_Auth_Breakdown.pdf', $c, 'client', 'MCO Authorization', 'authorizations'],
            'pa_dates' => ['Jane Doe 1-1-2026 - 02-28-2026 PA.pdf', $c, 'client', 'MCO Authorization', 'authorizations'],
            'dhs390_nospace' => ['Jane Doe DHS390.pdf', $c, 'client', 'DHS-390', 'eligibility'],
            'medical_need_singular' => ['Jane Doe Medical Need Form.pdf', $c, 'client', 'MDHHS-6200 Medical Needs', 'eligibility'],
            'ssn' => ['Jane Doe Ssn.pdf', $c, 'client', 'ID', 'intake'],
            'id_medicaid' => ['Jane Doe ID Medicaid .pdf', $c, 'client', 'Insurance Card', 'intake'],
            'fica' => ['Jane Doe FICA Form .pdf', $c, 'client', 'DHS-4771 FICA Form', 'forms'],
            'denial' => ['Jane Doe Denial letter .pdf', $c, 'client', 'Notice of Action', 'authorizations'],
            'monthly_compliance' => ['Jane Doe Monthly Compliance July 2026.pdf', $c, 'client', 'Signed Form', 'compliance'],
            'hhs_agreement' => ['Jane Doe HHS Agreement.pdf', $c, 'client', 'Signed Form', 'forms'],
            'cg_app_abbrev' => ['Ali Aboudaya Caregiver App .pdf', $g, 'caregiver', 'Caregiver Application (signed)', 'onboarding'],
            'msa_204' => ['Sanaa Atat  MSA 204 .pdf', $g, 'caregiver', 'CHAMPS Enrollment (MSA-204)', 'champs'],
            'enrollment_authorization' => ['Caregiver Enrollment Authorization- Maha Kaawar.pdf', $g, 'caregiver', 'CHAMPS Enrollment (MSA-204)', 'champs'],
            'ins_waiver' => ['Sharnae Key INS Waiver .pdf', $g, 'caregiver', 'Insurance Waiver', 'onboarding'],
            'waiver_misspelt' => ['Charles Hawkin Insurance Waivor Form.pdf', $g, 'caregiver', 'Insurance Waiver', 'onboarding'],
            'cg_live_in' => ['Kershawna Davis Live in caregiver Form.pdf', $g, 'caregiver', 'Live-In Attestation', 'compliance'],
            'cg_proof_of_address' => ['Kousser Yamani PROOF OF ADDRESS BILL .pdf', $g, 'caregiver', 'Proof of Address', 'intake'],
            'cg_ss_card' => ['Kija Scott SS.jpeg', $g, 'caregiver', 'ID', 'intake'],
            'cg_direct_deposit_typo' => ['Angela Williams Direct Depsoit.pdf', $g, 'caregiver', 'Direct Deposit Form', 'onboarding'],
        ];
    }

    /**
     * @dataProvider realDriveNames
     */
    public function test_real_drive_abbreviations_are_certain(string $file, string $dir, string $as, string $type, string $folder): void
    {
        $result = app(DocumentMigrationClassifier::class)->classify($file, $dir.$file, $as);

        $this->assertSame($type, $result['type'], $file.' type');
        $this->assertSame($folder, $result['folder'], $file.' folder');
        $this->assertTrue($result['certain'], $file.' certain');
    }

    public function test_mi_choice_waiver_is_not_a_caregiver_insurance_waiver(): void
    {
        $result = app(DocumentMigrationClassifier::class)->classify(
            'Jane Doe MI Choice Waiver Form.pdf',
            'Patient Folder/Jane Doe/Jane Doe MI Choice Waiver Form.pdf',
            'client'
        );

        $this->assertNotSame('Insurance Waiver', $result['type']);
    }

    public function test_bare_id_and_mihealth_filenames_are_certain_intake(): void
    {
        $classifier = app(DocumentMigrationClassifier::class);

        $id = $classifier->classify('ID.PNG', 'Patient Folder/Sabah Ahmad/ID.PNG', 'client');
        $this->assertSame('ID', $id['type']);
        $this->assertSame('intake', $id['folder']);
        $this->assertTrue($id['certain']);

        $ssn = $classifier->classify('SSN.HEIC', 'Caregiver Folder/Siham Tanana/SSN.HEIC', 'caregiver');
        $this->assertSame('ID', $ssn['type']);
        $this->assertSame('intake', $ssn['folder']);
        $this->assertTrue($ssn['certain']);

        $card = $classifier->classify('Saliha Al-Merhat mihealth.pdf', 'Patient Folder/Saliha/Saliha Al-Merhat mihealth.pdf', 'client');
        $this->assertSame('Insurance Card', $card['type']);
        $this->assertSame('intake', $card['folder']);
        $this->assertTrue($card['certain']);
    }

    /**
     * Real Patient Folder names from Google Drive Desktop walk (Oct 2026).
     */
    public function test_real_patient_folder_id_and_hr_edge_cases(): void
    {
        $classifier = app(DocumentMigrationClassifier::class);

        $photo = $classifier->classify(
            'PHOTO-2026-01-21-19-06-04.jpg',
            'Patient Folder/Kassem Tanana/PHOTO-2026-01-21-19-06-04.jpg',
            'client'
        );
        $this->assertSame('ID', $photo['type']);
        $this->assertSame('intake', $photo['folder']);
        $this->assertTrue($photo['certain']);

        $med = $classifier->classify(
            'Amal Abbas ID  Medcaid .pdf',
            'Patient Folder/Amal Abbas/Amal Abbas ID  Medcaid .pdf',
            'client'
        );
        $this->assertSame('Insurance Card', $med['type']);
        $this->assertSame('intake', $med['folder']);
        $this->assertTrue($med['certain']);

        $i9 = $classifier->classify(
            'Sam Alemari 19_001.pdf',
            'Patient Folder/Batol Al-Zirgan/Caregiver Application/Sam Alemari 19_001.pdf',
            'caregiver'
        );
        $this->assertSame('I-9', $i9['type']);
        $this->assertSame('onboarding', $i9['folder']);
        $this->assertTrue($i9['certain']);

        $dd = $classifier->classify(
            'Sam Alemari Driect Deposit.pdf',
            'Patient Folder/Batol Al-Zirgan/Caregiver Application/Sam Alemari Driect Deposit.pdf',
            'caregiver'
        );
        $this->assertSame('Direct Deposit Form', $dd['type']);
        $this->assertSame('onboarding', $dd['folder']);
        $this->assertTrue($dd['certain']);

        $bareMed = $classifier->classify(
            'Medicaid Medicare .pdf',
            'Patient Folder/Example/Medicaid Medicare .pdf',
            'client'
        );
        $this->assertSame('Insurance Card', $bareMed['type']);
        $this->assertSame('intake', $bareMed['folder']);
        $this->assertTrue($bareMed['certain']);
    }
}
