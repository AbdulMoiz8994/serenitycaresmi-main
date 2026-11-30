<?php

namespace App\Services\Inbox;

use App\Models\Client;
use App\Models\Document;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Saves a file to a client or caregiver chart (Documents) — Ali, Sep 28 2026:
 * every file is named the same way: "Last, First – Document type – Date or period.ext",
 * lands in the right chart category, and the same file is never saved twice.
 */
class ChartFilingService
{
    /** Chart categories as used on the Documents tabs today. */
    public const CLIENT_CATEGORIES = ['Authorizations', 'Medical', 'Client File', 'Intake & Identity', 'Billing', 'Care', 'Compliance', 'Forms', 'Legal', 'Communications'];

    public const CAREGIVER_CATEGORIES = ['Caregiver File', 'Intake & Identity', 'HR', 'Background Check', 'Compliance', 'Medical', 'Payroll', 'Communications'];

    /** Document type → [default category, documents.type key, checklist key (clients only)] */
    public const TYPES = [
        'MCO Authorization' => ['Authorizations', 'prior_auth', null],
        'Notice of Action' => ['Authorizations', 'prior_auth', null],
        'Prior Authorization Request' => ['Authorizations', 'prior_auth', null],
        'Time & Task Sheet' => ['Authorizations', 'time_and_task', 'time-and-task-sheet'],
        'MDHHS-6200 Medical Needs' => ['Medical', 'medical_needs', 'mdhhs_6200'],
        'DHS-390' => ['Client File', 'dhs_390', 'dhs_390'],
        'MSA-4676' => ['Client File', 'msa_4676', 'msa_4676'],
        'Client Application (signed)' => ['Client File', 'client_application', 'client_application'],
        'Home Help Invoice (MSA-1904)' => ['Billing', 'MSA-1904', null],
        'EOB / Remittance' => ['Billing', 'eob', null],
        'Insurance Card' => ['Intake & Identity', 'insurance', null],
        'ID' => ['Intake & Identity', 'ID', null],
        'Plan of Care' => ['Care', 'plan_of_care', null],
        'Caregiver Application (signed)' => ['Caregiver File', 'caregiver_application', null],
        'Driver License' => ['Caregiver File', 'identification', null],
        'TB Test' => ['Medical', 'Certification', null],
        'W-4' => ['Caregiver File', 'w4', null],
        'I-9' => ['Caregiver File', 'i9', null],
        'Direct Deposit Form' => ['Caregiver File', 'direct_deposit', null],
        'CHAMPS Enrollment (MSA-204)' => ['Caregiver File', 'champs_enrollment', null],
        'Insurance Waiver' => ['Caregiver File', 'insurance_waiver', null],
        'Proof of Address' => ['Intake & Identity', 'proof_of_address', null],
        'DHS-4771 FICA Form' => ['Client File', 'fica_form', null],
        'Background Check Result' => ['Background Check', 'background_check', null],
        // Must match Caregiver Pay tab filter (`type === 'Pay stub'`).
        'Pay stub' => ['Pay & Payroll', 'pay_stub', null],
        'Live-In Attestation' => ['Compliance', 'live_in_attestation', null],
        'Referral Form' => ['Forms', 'referral', null],
        'Signed Form' => ['Forms', 'form', null],
        'Fax' => ['Communications', 'fax', null],
        'Voicemail' => ['Communications', 'voicemail', null],
        'Correspondence' => ['Communications', 'correspondence', null],
    ];

    public function resolvePerson(?string $type, $id): Client|Employee|null
    {
        if (! $id) {
            return null;
        }

        return match ($type) {
            'client', Client::class => Client::withoutGlobalScopes()->find((int) $id),
            'caregiver', 'employee', Employee::class => Employee::withoutGlobalScopes()->find((int) $id),
            default => null,
        };
    }

    public function personName(Client|Employee $p): array
    {
        return [trim((string) $p->first_name), trim((string) $p->last_name)];
    }

    /** "Reyes, Maria – MCO Authorization – Aetna 2026-10-01 to 2027-03-31.pdf" */
    public function fileName(Client|Employee|array $person, string $docType, ?string $period, string $ext): string
    {
        [$first, $last] = is_array($person) ? $person : $this->personName($person);
        $who = trim($last) !== '' ? trim($last).', '.trim($first) : trim($first);
        $parts = array_filter([$who, trim($docType), trim((string) $period)], fn ($x) => $x !== '');
        $name = implode(' – ', $parts);
        $name = preg_replace('/[\\\\\/:*?"<>|]+/', '-', $name);
        $ext = strtolower(trim($ext, '. ')) ?: 'pdf';

        return Str::limit($name, 200, '').'.'.$ext;
    }

    /** Same bytes already on this chart? Returns the existing Document. */
    public function findDuplicate(Client|Employee $p, string $bytes): ?Document
    {
        $sha = hash('sha256', $bytes);
        $size = strlen($bytes);
        $docs = Document::withoutGlobalScopes()->where('documentable_type', $p::class)->where('documentable_id', $p->id)
            ->where(fn ($q) => $q->where('file_size', $size)->orWhereNull('file_size'))->limit(200)->get();
        foreach ($docs as $d) {
            try {
                $disk = $d->disk ?: 'local';
                if ($d->path && Storage::disk($disk)->exists($d->path) && hash('sha256', Storage::disk($disk)->get($d->path)) === $sha) {
                    return $d;
                }
            } catch (\Throwable) {
            }
        }

        return null;
    }

    /**
     * @return array{document: Document, duplicate: bool, name: string, checklist: ?string}
     */
    public function file(Client|Employee $p, string $bytes, string $docType, ?string $period, string $category, string $origName, ?string $mime, ?User $by, bool $tickChecklist = true): array
    {
        if ($dup = $this->findDuplicate($p, $bytes)) {
            return ['document' => $dup, 'duplicate' => true, 'name' => $dup->name, 'checklist' => null];
        }
        $ext = pathinfo($origName, PATHINFO_EXTENSION) ?: $this->extFromMime($mime);
        $name = $this->fileName($p, $docType, $period, $ext);
        $folder = $p instanceof Client ? 'clients' : 'employees';
        $path = 'documents/'.$folder.'/'.$p->id.'/'.Str::uuid().'.'.strtolower($ext ?: 'pdf');
        Storage::disk('local')->put($path, $bytes);
        $meta = self::TYPES[$docType] ?? [null, Str::slug($docType, '_'), null];
        $doc = Document::withoutGlobalScopes()->create([
            'organization_id' => $p->organization_id,
            'documentable_type' => $p::class,
            'documentable_id' => $p->id,
            'name' => $name,
            'path' => $path,
            'disk' => 'local',
            'mime_type' => $mime ?: 'application/pdf',
            'file_size' => strlen($bytes),
            'original_filename' => $origName,
            'type' => $meta[1],
            'category' => $category,
            'uploaded_by' => $by?->id,
        ]);
        $ticked = null; // The Required-documents checklist detects documents from these standard names.
        return ['document' => $doc, 'duplicate' => false, 'name' => $name, 'checklist' => $ticked];
    }

    protected function extFromMime(?string $mime): string
    {
        return match (true) {
            str_contains((string) $mime, 'pdf') => 'pdf',
            str_contains((string) $mime, 'png') => 'png',
            str_contains((string) $mime, 'jpeg'), str_contains((string) $mime, 'jpg') => 'jpg',
            str_contains((string) $mime, 'tiff') => 'tif',
            str_contains((string) $mime, 'audio') => 'mp3',
            default => 'pdf',
        };
    }

    /** Simple guess from a file / subject / sender — agents send a better one via the API. */
    public function guessType(string $text): string
    {
        $t = str_replace('_', ' ', mb_strtolower($text));
        $token = fn (string $re) => preg_match('/(?:^|[^a-z0-9])(?:'.$re.')(?:[^a-z0-9]|$)/', $t) === 1;

        return match (true) {
            str_contains($t, '6200') || (bool) preg_match('/med(?:ical)?\s+needs?/', $t) => 'MDHHS-6200 Medical Needs',
            str_contains($t, 'time and task') || str_contains($t, 'time & task') || str_contains($t, 'task sheet')
                || str_contains($t, 'time and taks') || str_contains($t, 'time task') || (bool) preg_match('/t\s*&\s*t/', $t) || str_contains($t, 'dhs timet') => 'Time & Task Sheet',
            str_contains($t, 'notice of action') || $token('noa') || str_contains($t, 'approval') || str_contains($t, 'aprroval') || str_contains($t, 'denial') => 'Notice of Action',
            // Before "authoriz": "Caregiver Enrollment Authorization" is the CHAMPS MSA-204.
            (bool) preg_match('/msa[\s\-]*204/', $t) || str_contains($t, 'champs')
                || (str_contains($t, 'enrollment') && (str_contains($t, 'caregiver') || str_contains($t, 'provider'))) => 'CHAMPS Enrollment (MSA-204)',
            ((bool) preg_match('/wai?vi?[eo]r|waver/', $t) && ! str_contains($t, 'choice')
                && ($token('ins|insurance|employee|coverage|form') || str_contains($t, 'caregiver')))
                || str_contains($t, 'coverage form') || (bool) preg_match('/employ(?:ee|ment)\s+insurance/', $t) => 'Insurance Waiver',
            str_contains($t, 'prior auth') || str_contains($t, 'preauth') || str_contains($t, 'authoriz') || str_contains($t, 'authriz') || $token('auth|pa')
                || (str_contains($t, 'breakdown') && ! $token('pay')) => 'MCO Authorization',
            str_contains($t, '1904') || str_contains($t, 'invoice') || $token('inv') => 'Home Help Invoice (MSA-1904)',
            str_contains($t, 'remit') || str_contains($t, 'eob') => 'EOB / Remittance',
            (bool) preg_match('/dhs[\s\-]*390/', $t) => 'DHS-390',
            str_contains($t, '4676') => 'MSA-4676',
            str_contains($t, '4771') || $token('fica') => 'DHS-4771 FICA Form',
            // HR forms before "application" — folder names like "Caregiver Application/" otherwise win.
            str_contains($t, 'w-4') || str_contains($t, 'w4') => 'W-4',
            str_contains($t, 'i-9') || str_contains($t, 'i9') || $token('1-9')
                // Real Drive: "Sam Alemari 19_001.pdf" (I-9 mistyped as 19)
                || (bool) preg_match('/(?:^|[^a-z0-9])19[_\-\.\s]*0*0?1(?:[^a-z0-9]|$)/', $t) => 'I-9',
            str_contains($t, 'direct dep') || str_contains($t, 'direct deo')
                || str_contains($t, 'driect dep') || str_contains($t, 'direct deposit') => 'Direct Deposit Form',
            // Employment applications (often inside Patient Folder/{Client}/Caregiver/) are caregiver forms.
            (str_contains($t, 'employment') && str_contains($t, 'appli'))
                || (str_contains($t, 'packet') && str_contains($t, 'caregiver'))
                || ((str_contains($t, 'appli') || $token('app')) && str_contains($t, 'caregiver') && ! $token('client'))
                    => 'Caregiver Application (signed)',
            str_contains($t, 'appli') || $token('app') => 'Client Application (signed)',
            str_contains($t, 'license') || str_contains($t, 'licence') || str_contains($t, 'liscen') || (str_contains($t, 'driver') && str_contains($t, 'licen')) => 'Driver License',
            str_contains($t, 'proof of address') || str_contains($t, 'address bill') || str_contains($t, 'utility bill') => 'Proof of Address',
            // Referral / live-in before generic "form" / id tokens (filenames like "Referral form.pdf").
            str_contains($t, 'referral') => 'Referral Form',
            str_contains($t, 'live-in') || str_contains($t, 'live in') || str_contains($t, 'livein')
                || (str_contains($t, 'attestation') && (str_contains($t, 'live') || str_contains($t, 'caregiver'))) => 'Live-In Attestation',
            str_contains($t, 'insurance') || str_contains($t, 'insurace') || str_contains($t, 'molina') || str_contains($t, 'mco card')
                || str_contains($t, 'medicaid card') || str_contains($t, 'health card') || str_contains($t, 'united health')
                || str_contains($t, 'mihealth') || str_contains($t, 'mi health')
                || ($token('medicaid|medcaid|mediaciad|medicare') && ! str_contains($t, 'letter') && ! str_contains($t, 'eligib')) => 'Insurance Card',
            // Bare "ID.PNG" / "ID.pdf", "Amal Abbas ID.pdf", SSN / SS card photos,
            // WhatsApp-style "PHOTO-2026-….jpg" phone snaps of ID/Medicaid cards.
            $token('id|ids|ssn|ss|soc|social') || str_contains($t, 'identification') || str_contains($t, 'social security')
                || (bool) preg_match('/(?:^|[\s._\-\/])id(?:[\s._\-\/]|$)|\bid\.?(?:png|jpe?g|heic|pdf|webp)?$/i', $t)
                || ((bool) preg_match('/(?:^|[^a-z0-9])(?:photo|img|image|picture|screenshot)[\s\-_]*\d/', $t)
                    && (bool) preg_match('/\.(jpe?g|png|heic|webp|gif)\b/', $t)) => 'ID',
            str_contains($t, ' tb ') || str_contains($t, 'tuberc') => 'TB Test',
            str_contains($t, 'stub') || str_contains($t, 'paycheck') || str_contains($t, 'paystub') => 'Pay stub',
            str_contains($t, 'checklist') || str_contains($t, 'monthly check') || str_contains($t, 'compliance') => 'Signed Form',
            str_contains($t, 'background') || str_contains($t, 'ichat') => 'Background Check Result',
            str_contains($t, 'voicemail') || $token('voice') => 'Voicemail',
            str_contains($t, 'fax') => 'Fax',
            str_contains($t, 'agreement') || str_contains($t, 'verification of services')
                || str_contains($t, 'consent') || str_contains($t, 'attestation') || $token('form') => 'Signed Form',
            default => 'Correspondence',
        };
    }
}
