<?php

namespace Tests\Unit;

use App\Support\DocumentMigrationNameMatch;
use PHPUnit\Framework\TestCase;

class DocumentMigrationNameMatchTest extends TestCase
{
    public function test_hyphen_and_spacing_variants_match(): void
    {
        $this->assertTrue(DocumentMigrationNameMatch::haystackMatchesPerson(
            'Saliha Al-Merhat ID.pdf',
            'Saliha',
            'Almherat'
        ));
        $this->assertTrue(DocumentMigrationNameMatch::haystackMatchesPerson(
            'Saliha Almherat Client Application.pdf',
            'Saliha',
            'Al-Merhat'
        ));
    }

    public function test_name_order_and_comma_variants(): void
    {
        $this->assertTrue(DocumentMigrationNameMatch::haystackMatchesPerson(
            'AHMAD, SABAH Prior Auth.pdf',
            'Sabah',
            'Ahmad'
        ));
        $this->assertTrue(DocumentMigrationNameMatch::haystackMatchesPerson(
            'Ahmad Sabah June 2025.pdf',
            'Sabah',
            'Ahmad'
        ));
    }

    public function test_initial_plus_last_and_double_letter_last(): void
    {
        $this->assertTrue(DocumentMigrationNameMatch::haystackMatchesPerson(
            'S Ahmad Time and Task.pdf',
            'Sabah',
            'Ahmad'
        ));
        $this->assertTrue(DocumentMigrationNameMatch::haystackMatchesPerson(
            'Amal Abbass March 2024.pdf',
            'Amal',
            'Abbas'
        ));
    }

    public function test_generic_identity_filenames(): void
    {
        $this->assertTrue(DocumentMigrationNameMatch::isGenericIdentityFilename('ID.PNG'));
        $this->assertTrue(DocumentMigrationNameMatch::isGenericIdentityFilename('SSN.HEIC'));
        $this->assertTrue(DocumentMigrationNameMatch::isGenericIdentityFilename('SSN .HEIC'));
        $this->assertTrue(DocumentMigrationNameMatch::isGenericIdentityFilename('Adobe Scan Sep 30, 2024.pdf'));
        $this->assertTrue(DocumentMigrationNameMatch::isGenericIdentityFilename('PHOTO-2026-01-21-19-06-04.jpg'));
        $this->assertTrue(DocumentMigrationNameMatch::isGenericIdentityFilename('Medicaid Medicare .pdf'));
        $this->assertTrue(DocumentMigrationNameMatch::isGenericIdentityFilename('Caregiver ID & Social.pdf'));
        $this->assertFalse(DocumentMigrationNameMatch::isGenericIdentityFilename('Caregiver Application.pdf'));
    }

    public function test_batol_alzirgan_and_aboudaya_variants(): void
    {
        $this->assertTrue(DocumentMigrationNameMatch::haystackMatchesPerson(
            'Batoul Alzigran June Invoice.pdf',
            'Batol',
            'Al-Zirgan'
        ));
        $this->assertTrue(DocumentMigrationNameMatch::haystackMatchesPerson(
            'Batol Alzirghan Live in caregiver attestation.pdf',
            'Batol',
            'Al-Zirgan'
        ));
        $this->assertTrue(DocumentMigrationNameMatch::haystackMatchesPerson(
            'Roslan Aboudaya HHS Agreement.pdf',
            'Roslan',
            'Abou-daya'
        ));
    }

    public function test_unrelated_name_does_not_match(): void
    {
        $this->assertFalse(DocumentMigrationNameMatch::haystackMatchesPerson(
            'Zaher Bazzi Direct Deposit.pdf',
            'Sabah',
            'Ahmad'
        ));
    }

    public function test_short_first_name_does_not_match_inside_other_full_name(): void
    {
        // "amal" must not match inside glued "mariamalmkhelfi", and Khalil ≉ Khalida.
        $this->assertFalse(DocumentMigrationNameMatch::haystackMatchesPerson(
            'Mariam Almkhelfi Caregiver I9 W4_001.pdf Khalida Almkhelfi/Caregiver/Mariam Almkhelfi Caregiver I9 W4_001.pdf',
            'Amal',
            'Khalil'
        ));
        $this->assertFalse(DocumentMigrationNameMatch::haystackMatchesPerson(
            'Proof of Address Mariam Almkhelfi.jpeg',
            'Amal',
            'Khalil'
        ));
        $this->assertTrue(DocumentMigrationNameMatch::haystackMatchesPerson(
            'Amal Khalil Caregiver app .pdf',
            'Amal',
            'Khalil'
        ));
    }
}
