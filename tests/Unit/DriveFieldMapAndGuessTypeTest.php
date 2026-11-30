<?php

namespace Tests\Unit;

use App\Services\DocumentMigration\DriveDocumentFieldExtractor;
use App\Services\DocumentMigration\DriveFieldMap;
use App\Services\Inbox\ChartFilingService;
use ReflectionMethod;
use Tests\TestCase;

class DriveFieldMapAndGuessTypeTest extends TestCase
{
    public function test_registry_covers_video_document_types(): void
    {
        foreach ([
            'Client Application (signed)',
            'Insurance Card',
            'ID',
            'MDHHS-6200 Medical Needs',
            'Prior Authorization Request',
            'Time & Task Sheet',
            'Live-In Attestation',
            'Referral Form',
            'Caregiver Application (signed)',
            'CHAMPS Enrollment (MSA-204)',
            'I-9',
            'W-4',
            'Insurance Waiver',
            'Direct Deposit Form',
        ] as $type) {
            $this->assertTrue(DriveFieldMap::isExtractable($type), $type);
            $def = DriveFieldMap::definition($type);
            $this->assertNotEmpty($def['keys']);
            $this->assertNotEmpty($def['paths']);
        }
    }

    public function test_guess_type_live_in_and_referral(): void
    {
        $svc = app(ChartFilingService::class);
        $this->assertSame('Live-In Attestation', $svc->guessType('Amal Abbas Live in Caregiver Attestation Form.pdf'));
        $this->assertSame('Referral Form', $svc->guessType('Amal Abbas Referral form.pdf'));
        $this->assertSame('Client Application (signed)', $svc->guessType('Amal Abbas Client Application .pdf'));
        $this->assertSame('Direct Deposit Form', $svc->guessType('Zaher Bazzi Direct Deposit .pdf'));
        $this->assertSame('Insurance Card', $svc->guessType('Amal Abbas ID  Medcaid .pdf'));
        $this->assertSame('MDHHS-6200 Medical Needs', $svc->guessType('Amal Abbas Updated Medical Needs Form.pdf'));
        $this->assertSame('Time & Task Sheet', $svc->guessType('Amal Abbas Time and Task Sheet.pdf'));
        $this->assertSame('Caregiver Application (signed)', $svc->guessType('Caregiver Application Form.pdf'));
        $this->assertSame('Caregiver Application (signed)', $svc->guessType('Caregiver/Employment Application.pdf'));
    }

    public function test_time_and_task_maps_to_authorization_not_medical_conditions(): void
    {
        foreach (['Prior Authorization Request', 'Time & Task Sheet'] as $type) {
            $paths = DriveFieldMap::definition($type)['paths'];
            $this->assertSame('authorization.program', $paths['program'], $type);
            $this->assertSame('authorization.monthly_hours', $paths['authorized_hours'], $type);
            $this->assertSame('authorization.billing_code', $paths['billing_code'], $type);
            $this->assertSame('authorization.start_date', $paths['start_date'], $type);
            $this->assertSame('authorization.end_date', $paths['end_date'], $type);
            $this->assertSame('authorization.service_description', $paths['service_description'], $type);
            foreach ($paths as $path) {
                $this->assertStringNotContainsString('medical_conditions', $path);
                $this->assertStringNotContainsString('hra_date_received', $path);
            }
            $this->assertSame('client.reassessment_date', $paths['reassessment_date'], $type);
        }
        $this->assertSame('employee.phone', DriveFieldMap::definition('Caregiver Application (signed)')['paths']['cell_phone']);
        $this->assertSame('employee.application_details.home_phone', DriveFieldMap::definition('Caregiver Application (signed)')['paths']['home_phone']);
    }

    public function test_caregiver_application_maps_county_and_emergency_contacts(): void
    {
        $def = DriveFieldMap::definition('Caregiver Application (signed)');
        $this->assertContains('county', $def['keys']);
        $this->assertSame('employee.county', $def['paths']['county']);
        $this->assertSame('employee.preferred_language', $def['paths']['preferred_language']);
        $this->assertSame('employee.emergency_contact_name', $def['paths']['emergency_name']);
        $this->assertSame('employee.emergency_contact_phone', $def['paths']['emergency_phone']);
        $this->assertSame('client.county', DriveFieldMap::definition('ID')['paths']['county']);
    }

    public function test_gender_normalized_from_common_form_labels(): void
    {
        $extractor = app(DriveDocumentFieldExtractor::class);
        $method = new ReflectionMethod(DriveDocumentFieldExtractor::class, 'normalizeGender');
        $method->setAccessible(true);

        $this->assertSame('Female', $method->invoke($extractor, 'Sex: F'));
        $this->assertSame('Male', $method->invoke($extractor, 'M'));
        $this->assertSame('Female', $method->invoke($extractor, 'FEMALE'));
        $this->assertSame('Other', $method->invoke($extractor, 'Prefer not to say'));
        $this->assertNull($method->invoke($extractor, 'unknown'));
    }

    public function test_digit_only_medicare_is_remapped_to_member_id(): void
    {
        $extractor = app(DriveDocumentFieldExtractor::class);
        $method = new ReflectionMethod(DriveDocumentFieldExtractor::class, 'normalizeFields');
        $method->setAccessible(true);

        $out = $method->invoke($extractor, [
            'medicare_id' => '1068172130',
            'first_name' => 'Ada',
        ], ['member_id', 'medicare_id', 'first_name']);

        $this->assertSame('1068172130', $out['member_id'] ?? null);
        $this->assertArrayNotHasKey('medicare_id', $out);
    }

    public function test_extracts_embedded_jpeg_from_flate_dct_pdf(): void
    {
        $jpeg = base64_decode('/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRofHh0aHBwgJC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPC4zNDL/2wBDAQkJCQwLDBgNDRgyIRwhMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjL/wAARCAABAAEDASIAAhEBAxEB/8QAFQABAQAAAAAAAAAAAAAAAAAAAAn/xAAUEAEAAAAAAAAAAAAAAAAAAAAA/8QAFQEBAQAAAAAAAAAAAAAAAAAAAAX/xAAUEQEAAAAAAAAAAAAAAAAAAAAA/9oADAMBAAIQAxAAAAGfAP/EABQQAQAAAAAAAAAAAAAAAAAAAAD/2gAIAQEAAQUCf//EABQRAQAAAAAAAAAAAAAAAAAAAAD/2gAIAQMBAT8Bf//EABQRAQAAAAAAAAAAAAAAAAAAAAD/2gAIAQIBAT8Bf//Z');
        $this->assertNotFalse($jpeg);
        $flate = gzcompress($jpeg);
        $this->assertNotFalse($flate);

        $pdf = "%PDF-1.4\n"
            ."1 0 obj<< /Type /Catalog /Pages 2 0 R >>endobj\n"
            ."2 0 obj<< /Type /Pages /Kids [3 0 R] /Count 1 >>endobj\n"
            ."3 0 obj<< /Type /Page /Parent 2 0 R /MediaBox [0 0 10 10] /Resources 4 0 R >>endobj\n"
            ."4 0 obj<< /Type /XObject /Subtype /Image /Width 1 /Height 1 /BitsPerComponent 8 "
            ."/ColorSpace /DeviceRGB /Filter [/FlateDecode/DCTDecode] /Length ".strlen($flate)." >>\n"
            ."stream\n".$flate."\nendstream\nendobj\n"
            ."xref\n0 5\ntrailer<< /Root 1 0 R >>\nstartxref\n0\n%%EOF\n";

        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'dm-embed-'.uniqid('', true).'.pdf';
        file_put_contents($path, $pdf);

        try {
            $images = app(DriveDocumentFieldExtractor::class)->extractPdfEmbeddedImages($path);
            $this->assertCount(1, $images);
            $this->assertTrue(str_starts_with($images[0], "\xFF\xD8\xFF"));
        } finally {
            @unlink($path);
        }
    }
}
