<?php

namespace App\Services\DocumentMigration;

use App\Services\Ai\ClaudeService;
use App\Services\Ai\OpenAiService;
use App\Services\AuthorizationParserService;
use App\Support\DocumentMigrationNormalizer;
use App\Support\HeicJpegConverter;
use Illuminate\Support\Facades\Log;

class DriveDocumentFieldExtractor
{
    /** When true, skip OpenAI/Claude and use auth parser + regex only. */
    public bool $skipAi = false;

    public function __construct(
        protected AuthorizationParserService $authParser,
        protected ClaudeService $claude,
        protected OpenAiService $openAi,
    ) {}

    public function aiConfigured(): bool
    {
        if ($this->skipAi) {
            return false;
        }

        return $this->openAi->isConfigured() || $this->claude->isConfigured();
    }

    /**
     * @return array{fields: array<string, mixed>, method: string, document_type: string}
     */
    public function extract(string $absolutePath, string $documentType): array
    {
        $def = DriveFieldMap::definition($documentType);
        if (! $def || ! is_file($absolutePath)) {
            return ['fields' => [], 'method' => 'none', 'document_type' => $documentType];
        }

        $keys = $def['keys'];

        if (in_array($documentType, ['Prior Authorization Request', 'Time & Task Sheet', 'MCO Authorization'], true)) {
            $parsed = $this->parseAuthorization($absolutePath);
            if (($parsed['incomplete'] ?? false) === true) {
                return [
                    'fields' => [],
                    'confidence' => [],
                    'method' => 'incomplete_authorization',
                    'document_type' => $documentType,
                    'error' => (string) ($parsed['error'] ?? 'Authorization could not be applied automatically'),
                ];
            }
            $mapped = $parsed['fields'] ?? [];
            if ($mapped !== []) {
                return [
                    'fields' => $this->normalizeFields($mapped, $keys),
                    'confidence' => [],
                    'method' => 'auth_parser',
                    'document_type' => $documentType,
                ];
            }
            // Scanned Time & Task sheets fall through to GPT/Claude vision below.
        }

        $text = $this->authParser->extractText($absolutePath);
        $textLen = strlen(trim($text));
        $fields = [];
        $method = 'none';

        $useAi = ! $this->skipAi;
        $regexFirst = (bool) config('document_migration.field_extract_regex_first', true);

        // Cheap path first: regex on extractable text before burning OpenAI/Claude.
        if ($regexFirst && $fields === [] && $textLen >= 40) {
            $fields = $this->regexHints($text, $keys);
            if ($fields !== []) {
                $method = 'regex';
            }
        }

        // Prefer GPT when configured (agency already has OpenAI keys).
        if ($useAi && $fields === [] && $textLen >= 80 && $this->openAi->isConfigured() && ! $this->openAi->isQuotaExhausted()) {
            $raw = $this->openAiExtractFromText($text, $documentType, $keys);
            if (! $this->isEmptyAiPayload($raw)) {
                $fields = $raw;
                $method = 'openai_text';
            }
        }

        if ($useAi && $fields === [] && $this->openAi->isConfigured() && ! $this->openAi->isQuotaExhausted()) {
            $raw = $this->openAiExtractFromDocument($absolutePath, $documentType, $keys);
            if (! $this->isEmptyAiPayload($raw)) {
                $fields = $raw;
                $method = 'openai_vision';
            }
        }

        if ($useAi && $fields === [] && $this->openAi->isConfigured() && $this->openAi->isQuotaExhausted()) {
            $method = 'openai_quota';
        }

        if ($useAi && $fields === [] && $method !== 'openai_quota' && $textLen >= 80 && $this->claude->isConfigured()) {
            $fields = $this->claudeExtractFromText($text, $documentType, $keys);
            $method = $fields === [] ? 'none' : 'text_ai';
        }

        if ($useAi && $fields === [] && $method !== 'openai_quota' && $this->claude->isConfigured()) {
            $fields = $this->claudeExtractFromDocument($absolutePath, $documentType, $keys);
            $method = $fields === [] ? 'none' : 'vision';
        }

        // Fallback regex when regex-first was off or text was too short earlier.
        if ($fields === [] && $textLen >= 40 && $method !== 'openai_quota') {
            $fields = $this->regexHints($text, $keys);
            $method = $fields === [] ? 'none' : 'regex';
        }

        if ($fields === [] && $method === 'none' && $textLen < 40 && ! $this->aiConfigured()) {
            $method = $this->skipAi ? 'none' : 'needs_ai';
        }

        [$fields, $confidence] = $this->peelConfidence($fields);
        $out = [
            'fields' => $this->normalizeFields($fields, $keys),
            'confidence' => $confidence,
            'method' => $method,
            'document_type' => $documentType,
        ];
        if ($method === 'openai_quota' && $this->openAi->lastError()) {
            $out['error'] = $this->openAi->lastError();
        }

        return $out;
    }

    /**
     * DHS Time & Task vs MICH prior auth. Program comes from which parser
     * actually recognized the sheet — never from the billing code.
     *
     * @return array{fields: array<string, mixed>, incomplete?: bool, error?: string}
     */
    protected function parseAuthorization(string $absolutePath): array
    {
        $dhs = $this->authParser->parse($absolutePath, 'DHS');
        if (! empty($dhs['sheets']) && (int) ($dhs['sheet_count'] ?? 0) > 1) {
            return [
                'incomplete' => true,
                'fields' => [],
                'error' => 'Multiple Time & Task sheets in one file — staff must choose one',
            ];
        }

        $dhsFields = $this->mapAuthFields($dhs, 'DHS');
        $dhsStrong = isset($dhsFields['monthly_hours']) || isset($dhsFields['task_schedule']);

        // Strong DHS hit — skip MICH parse (avoids double OCR/parse on clear Time & Task sheets).
        if ($dhsStrong) {
            return ['fields' => $dhsFields];
        }

        $mich = $this->authParser->parse($absolutePath, 'MICH');
        $michFields = $this->mapAuthFields($mich, 'MICH');
        $michStrong = isset($michFields['billing_code']) || isset($michFields['authorization_number']) || isset($michFields['total_units']);

        if ($michStrong) {
            // Weak DHS leftovers + strong MICH: prefer MICH (not ambiguous).
            return ['fields' => $michFields];
        }
        if ($dhsFields !== []) {
            return ['fields' => $dhsFields];
        }

        return ['fields' => $michFields];
    }

    /**
     * Copy parser keys onto the authorization domain. Units are not folded into hours.
     *
     * @param  array<string, mixed>  $auth
     * @return array<string, mixed>
     */
    protected function mapAuthFields(array $auth, string $program): array
    {
        if ($auth === [] || isset($auth['sheets'])) {
            return [];
        }

        $out = [];
        foreach ([
            'start_date', 'end_date', 'billing_code', 'billing_modifier', 'service_description',
            'authorization_number', 'frequency', 'diagnosis_code', 'diagnosis_description',
            'total_units', 'units_per_period', 'monthly_hours', 'task_schedule', 'authorized_by',
        ] as $key) {
            if (isset($auth[$key]) && $auth[$key] !== '' && $auth[$key] !== null) {
                $out[$key] = $auth[$key];
            }
        }

        if ($out === []) {
            return [];
        }

        $out['program'] = $program;
        if ($program === 'DHS' && isset($out['monthly_hours'])) {
            $out['authorized_hours'] = $out['monthly_hours'];
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array{0: array<string, mixed>, 1: array<string, float>}
     */
    protected function peelConfidence(array $fields): array
    {
        $confidence = [];
        $raw = $fields['_field_confidence'] ?? null;
        if (is_array($raw)) {
            foreach ($raw as $key => $value) {
                if (is_numeric($value)) {
                    $confidence[(string) $key] = (float) $value;
                }
            }
        }
        foreach ($fields as $key => $value) {
            if (is_string($key) && str_ends_with($key, '_field_confidence') && is_numeric($value)) {
                $confidence[substr($key, 0, -strlen('_field_confidence'))] = (float) $value;
                unset($fields[$key]);
            }
        }
        unset($fields['_field_confidence'], $fields['confidence']);

        // Digit-by-digit Member ID transcription (more reliable on Molina cards).
        if (isset($fields['member_id_digits']) && is_array($fields['member_id_digits'])) {
            $joined = implode('', array_map(
                static fn ($d) => preg_replace('/\D/', '', (string) $d) ?? '',
                $fields['member_id_digits']
            ));
            if (strlen($joined) >= 9 && strlen($joined) <= 11) {
                $fields['member_id'] = $joined;
            }
            unset($fields['member_id_digits']);
        }

        return [$fields, $confidence];
    }

    /**
     * @param  list<string>  $keys
     */
    protected function extractionSystemPrompt(string $documentType, array $keys): string
    {
        $keyList = implode(', ', array_merge($keys, ['member_id_digits']));

        $base = 'You are a careful OCR/data-entry clerk for a Michigan home-care agency. '
            .'Document type: '.$documentType.'. '
            .'Return ONLY a JSON object using these keys when clearly printed/handwritten on the document: '.$keyList.'. '
            .'CRITICAL RULES — genuine data only: '
            .'1) Copy values exactly as shown on the document. Do NOT invent, guess, autocomplete, or invent placeholders. '
            .'2) If a field is blank, unreadable, cut off, or uncertain, return null for that key. '
            .'3) Never fabricate member_id/Medicaid numbers, phones, addresses, dates, names, or medical data. '
            .'4) Reject placeholder-looking IDs (e.g. 100000000000, 0000000000, 1234567890, SAMPLE, TEST, N/A). '
            .'5) gender/sex: extract when clearly marked — Male/Female/Other, M/F, Sex: F, or a checked gender box. '
            .'Return exactly Male, Female, or Other. Do not guess from the first name. Dates as printed (MM/DD/YYYY). '
            .'6) For Time & Task / auth sheets include program (DHS or MICH), start_date, end_date, reassessment_date, '
            .'monthly_hours, authorized_hours, billing_code, authorization_number, service_description only when clearly visible. '
            .'Include "_field_confidence" as an object mapping each returned key to a number from 0 to 1. '
            .'Use a value below '.(string) config('document_migration.field_extract_ai_min_confidence', 0.85)
            .' when any character is uncertain. '
            .'7) For Live-In attestation set lives_with_caregiver true/false only from the attestation answers. '
            .'8) county means Michigan county (Wayne, Oakland, Macomb, …) — never the nation/country. '
            .'If a label says Country but the printed value is a Michigan county, put it in county. '
            .'Return county as the short name without the word "County". '
            .'9) Also extract city, state (2-letter), zip, and street address whenever printed. '
            .'10) member_id is the Michigan Medicaid / Molina / beneficiary Member ID (usually 10 digits). '
            .'medicare_id is ONLY a Medicare MBI that contains letters. Never put a pure numeric Medicaid ID in medicare_id. '
            .'When member_id is present, also return member_id_digits as an array of each digit character in order. ';

        if ($documentType === 'Insurance Card') {
            $base .= 'This image may be a Molina/Medicaid card (possibly beside a driver license). '
                .'Focus on the insurance card: Member Name and Member ID. Transcribe Member ID digit-by-digit. ';
        }
        if ($documentType === 'ID') {
            $base .= 'This image may be a Michigan driver license (possibly beside an insurance card). '
                .'Focus on the license: name, DOB, sex, and address. Do not invent street names like Main/Elm. ';
        }

        return $base.'JSON only.';
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, mixed>
     */
    protected function openAiExtractFromText(string $text, string $documentType, array $keys): array
    {
        try {
            $system = $this->extractionSystemPrompt($documentType, $keys);
            $json = $this->openAi->json([
                ['role' => 'system', 'content' => $system],
                ['role' => 'user', 'content' => "Document text:\n\n".mb_substr($text, 0, 24000)."\n\nExtract fields. JSON only."],
            ], ['max_tokens' => 900]);

            return is_array($json) ? $json : [];
        } catch (\Throwable $e) {
            Log::warning('Drive field extract openai_text failed', ['type' => $documentType, 'error' => $e->getMessage()]);

            return [];
        }
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, mixed>
     */
    protected function openAiExtractFromDocument(string $absolutePath, string $documentType, array $keys): array
    {
        try {
            if (filesize($absolutePath) > 20 * 1024 * 1024) {
                return [];
            }
            $mime = @mime_content_type($absolutePath) ?: 'application/pdf';
            $ext = strtolower(pathinfo($absolutePath, PATHINFO_EXTENSION));
            $isPdf = str_contains($mime, 'pdf') || $ext === 'pdf';
            $system = $this->extractionSystemPrompt($documentType, $keys);

            // Scanned Sharp/phone PDFs often fail as Chat Completions "file" inputs.
            // Pull embedded page images and OCR those instead (Molina + DL photos).
            if ($isPdf) {
                $maxVision = max(1, (int) config('document_migration.field_extract_max_vision_attempts', 2));
                $images = array_slice($this->visionImagesForDocument($absolutePath, $documentType), 0, $maxVision);
                $insuranceCandidates = [];
                $attempts = 0;
                foreach ($images as $image) {
                    if ($attempts >= $maxVision) {
                        break;
                    }
                    $attempts++;
                    $json = $this->openAi->json([
                        ['role' => 'system', 'content' => $system],
                        ['role' => 'user', 'content' => [
                            [
                                'type' => 'image_url',
                                'image_url' => [
                                    'url' => 'data:'.$image['mime'].';base64,'.$image['data'],
                                    'detail' => 'high',
                                ],
                            ],
                            ['type' => 'text', 'text' => $this->visionUserHint($documentType)],
                        ]],
                    ], ['max_tokens' => 900, 'model' => config('services.openai.model', 'gpt-4o')]);

                    if (! is_array($json) || $this->isEmptyAiPayload($json)) {
                        continue;
                    }
                    if ($documentType !== 'Insurance Card') {
                        return $json;
                    }
                    $insuranceCandidates[] = $json;
                    // One solid insurance payload is enough — don't burn more crops.
                    if (count($insuranceCandidates) >= 1) {
                        break;
                    }
                }
                if ($insuranceCandidates !== []) {
                    return $this->pickBestInsurancePayload($insuranceCandidates);
                }

                // Last resort: raw PDF file upload once (counts toward vision budget).
                if ($attempts < $maxVision) {
                    $data = base64_encode((string) file_get_contents($absolutePath));
                    $json = $this->openAi->json([
                        ['role' => 'system', 'content' => $system],
                        ['role' => 'user', 'content' => [
                            [
                                'type' => 'file',
                                'file' => [
                                    'filename' => basename($absolutePath),
                                    'file_data' => 'data:application/pdf;base64,'.$data,
                                ],
                            ],
                            ['type' => 'text', 'text' => $this->visionUserHint($documentType)],
                        ]],
                    ], ['max_tokens' => 900, 'model' => config('services.openai.model', 'gpt-4o')]);

                    return is_array($json) && ! $this->isEmptyAiPayload($json) ? $json : [];
                }

                return [];
            }

            $media = str_contains($mime, 'png') ? 'image/png'
                : (str_contains($mime, 'webp') ? 'image/webp' : 'image/jpeg');
            $raw = (string) file_get_contents($absolutePath);
            // HEIC ID cards (common on Drive) must be JPEG before OpenAI vision.
            if (HeicJpegConverter::isHeic($absolutePath, $mime)) {
                $converted = HeicJpegConverter::toJpeg($absolutePath);
                if (! is_string($converted) || $converted === '') {
                    return [];
                }
                $raw = $converted;
                $media = 'image/jpeg';
            }
            $data = base64_encode($raw);
            $json = $this->openAi->json([
                ['role' => 'system', 'content' => $system],
                ['role' => 'user', 'content' => [
                    [
                        'type' => 'image_url',
                        'image_url' => [
                            'url' => 'data:'.$media.';base64,'.$data,
                            'detail' => 'high',
                        ],
                    ],
                    ['type' => 'text', 'text' => $this->visionUserHint($documentType)],
                ]],
            ], ['max_tokens' => 900, 'model' => config('services.openai.model', 'gpt-4o')]);

            return is_array($json) && ! $this->isEmptyAiPayload($json) ? $json : [];
        } catch (\Throwable $e) {
            Log::warning('Drive field extract openai_vision failed', ['type' => $documentType, 'error' => $e->getMessage()]);

            return [];
        }
    }

    protected function visionUserHint(string $documentType): string
    {
        return match ($documentType) {
            'Insurance Card' => 'OCR the Molina/Medicaid insurance card. Transcribe Member ID digit-by-digit into member_id_digits, then member_id. JSON only.',
            'ID' => 'OCR the Michigan driver license / photo ID. Extract name, DOB, sex, and address exactly as printed. JSON only.',
            'Prior Authorization Request', 'MCO Authorization' => 'OCR this authorization / Time & Task sheet. Extract program, dates, hours, billing codes. JSON only.',
            default => 'Extract the fields from this scanned/home-care form. JSON only.',
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function isEmptyAiPayload(array $payload): bool
    {
        foreach ($payload as $key => $value) {
            if ($key === '_field_confidence' || $key === 'confidence' || str_ends_with((string) $key, '_field_confidence')) {
                continue;
            }
            if ($value === null || $value === '' || $value === [] || (is_string($value) && strcasecmp(trim($value), 'null') === 0)) {
                continue;
            }

            return false;
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function memberIdDigitLength(array $payload): int
    {
        return strlen($this->resolveMemberIdFromPayload($payload) ?? '');
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function resolveMemberIdFromPayload(array $payload): ?string
    {
        if (isset($payload['member_id_digits']) && is_array($payload['member_id_digits'])) {
            $joined = implode('', array_map(
                static fn ($d) => preg_replace('/\D/', '', (string) $d) ?? '',
                $payload['member_id_digits']
            ));
            if (strlen($joined) >= 9 && strlen($joined) <= 11) {
                return $joined;
            }
        }
        $digits = preg_replace('/\D/', '', (string) ($payload['member_id'] ?? '')) ?? '';

        return (strlen($digits) >= 9 && strlen($digits) <= 11) ? $digits : null;
    }

    /**
     * Prefer a Member ID that multiple crops agree on (10-digit Molina IDs win ties).
     *
     * @param  list<array<string, mixed>>  $candidates
     * @return array<string, mixed>
     */
    protected function pickBestInsurancePayload(array $candidates): array
    {
        $votes = [];
        foreach ($candidates as $candidate) {
            $id = $this->resolveMemberIdFromPayload($candidate);
            if ($id === null) {
                continue;
            }
            $votes[$id] = ($votes[$id] ?? 0) + 1;
        }
        if ($votes === []) {
            return $candidates[0];
        }

        $winner = null;
        $bestScore = -1;
        foreach ($votes as $id => $count) {
            $score = ($count * 10) + (strlen($id) === 10 ? 5 : 0);
            if ($score > $bestScore) {
                $bestScore = $score;
                $winner = $id;
            }
        }

        foreach ($candidates as $candidate) {
            if ($this->resolveMemberIdFromPayload($candidate) !== $winner) {
                continue;
            }
            $candidate['member_id'] = $winner;
            $candidate['member_id_digits'] = str_split((string) $winner);
            if (! isset($candidate['_field_confidence']) || ! is_array($candidate['_field_confidence'])) {
                $candidate['_field_confidence'] = [];
            }
            $candidate['_field_confidence']['member_id'] = max(
                (float) ($candidate['_field_confidence']['member_id'] ?? 0),
                ($votes[$winner] ?? 1) >= 2 ? 0.95 : 0.85
            );

            return $candidate;
        }

        return $candidates[0];
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, mixed>
     */
    protected function claudeExtractFromText(string $text, string $documentType, array $keys): array
    {
        try {
            $system = $this->extractionSystemPrompt($documentType, $keys);
            $json = $this->claude->json([
                ['role' => 'user', 'content' => "Document text:\n\n".mb_substr($text, 0, 24000)."\n\nExtract fields. JSON only."],
            ], ['system' => $system, 'max_tokens' => 900]);

            return is_array($json) ? $json : [];
        } catch (\Throwable $e) {
            Log::warning('Drive field extract text_ai failed', ['type' => $documentType, 'error' => $e->getMessage()]);

            return [];
        }
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, mixed>
     */
    protected function claudeExtractFromDocument(string $absolutePath, string $documentType, array $keys): array
    {
        try {
            if (filesize($absolutePath) > 9 * 1024 * 1024) {
                return [];
            }
            $mime = @mime_content_type($absolutePath) ?: 'application/pdf';
            $data = base64_encode((string) file_get_contents($absolutePath));
            $block = str_contains($mime, 'pdf')
                ? ['type' => 'document', 'source' => ['type' => 'base64', 'media_type' => 'application/pdf', 'data' => $data]]
                : ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $mime, 'data' => $data]];
            $system = $this->extractionSystemPrompt($documentType, $keys);
            $json = $this->claude->json([
                ['role' => 'user', 'content' => [$block, ['type' => 'text', 'text' => 'Extract the fields. JSON only.']]],
            ], ['system' => $system, 'max_tokens' => 900]);

            return is_array($json) ? $json : [];
        } catch (\Throwable $e) {
            Log::warning('Drive field extract vision failed', ['type' => $documentType, 'error' => $e->getMessage()]);

            return [];
        }
    }

    /**
     * Lightweight label:value hints when AI is unavailable.
     *
     * @param  list<string>  $keys
     * @return array<string, mixed>
     */
    protected function regexHints(string $text, array $keys): array
    {
        $t = preg_replace('/[ \t]+/', ' ', $text) ?? $text;
        $out = [];
        $patterns = [
            'phone' => '/(?:phone|tel|cell|mobile|home\s*phone)[:\s#]*([\(]?\d{3}[\)\-\.\s]*\d{3}[\-\.\s]?\d{4})/i',
            'cell_phone' => '/(?:cell|mobile)[:\s#]*([\(]?\d{3}[\)\-\.\s]*\d{3}[\-\.\s]?\d{4})/i',
            'email' => '/([a-z0-9._%+\-]+@[a-z0-9.\-]+\.[a-z]{2,})/i',
            'dob' => '/(?:dob|date of birth|birth\s*date)[:\s]*(\d{1,2}[\/\-]\d{1,2}[\/\-]\d{2,4})/i',
            'ssn' => '/(?:ssn|social security)[:\s#]*(\d{3}[\-\s]?\d{2}[\-\s]?\d{4})/i',
            'member_id' => '/(?:medicaid(?:\s*id)?|member\s*id|subscriber|recipient\s*id)[:\s#]*([A-Z0-9\-]{5,20})/i',
            'medicare_id' => '/(?:medicare(?:\s*id)?)[:\s#]*([A-Z0-9\-]{6,15})/i',
            'champs_provider_id' => '/(?:champs|provider\s*id|npi)[:\s#]*([A-Z0-9\-]{5,20})/i',
            'zip' => '/(?:zip(?:\s*code)?|postal)[:\s]*(\d{5})(?:-\d{4})?\b/i',
            'city' => '/(?:city|town)[:\s]+([A-Za-z .\'\-]{2,40})/i',
            'state' => '/(?:state)[:\s]+([A-Za-z]{2})\b/i',
            'county' => '/(?:county|country)[:\s]+([A-Za-z .\'\-]{2,40})/i',
            'address' => '/(?:address|street|residence)[:\s]+([^\n\r]{5,80})/i',
            'gender' => '/(?:gender|sex|sex\s*\/\s*gender)[:\s]*([A-Za-z][A-Za-z \/\-]{0,20})/i',
            'first_name' => '/(?:first\s*name|given\s*name)[:\s]+([A-Za-z\'\-]{2,40})/i',
            'last_name' => '/(?:last\s*name|surname|family\s*name)[:\s]+([A-Za-z\'\-]{2,40})/i',
            'preferred_language' => '/(?:preferred\s*language|language)[:\s]+([A-Za-z ]{2,30})/i',
            'emergency_name' => '/(?:emergency\s*contact|in\s*case\s*of\s*emergency)[:\s]+([A-Za-z .\'\-]{2,60})/i',
            'emergency_relationship' => '/(?:emergency[^\n]{0,30}relationship|relationship\s*to\s*(?:client|patient))[:\s]+([A-Za-z ]{2,40})/i',
            'emergency_phone' => '/(?:emergency(?:\s*contact)?(?:\s*phone)?|emergency\s*#)[:\s#]*([\(]?\d{3}[\)\-\.\s]*\d{3}[\-\.\s]?\d{4})/i',
            'referral_received_date' => '/(?:referral\s*received|date\s*received)[:\s]*(\d{1,2}[\/\-]\d{1,2}[\/\-]\d{2,4})/i',
            'pcp_name' => '/(?:primary\s*care(?:\s*physician|\s*provider)?|pcp|physician)[:\s]+([A-Za-z .\'\-,]{2,60})/i',
            'pcp_phone' => '/(?:pcp\s*phone|physician\s*phone|doctor\s*phone)[:\s#]*([\(]?\d{3}[\)\-\.\s]*\d{3}[\-\.\s]?\d{4})/i',
            'medical_conditions' => '/(?:medical\s*conditions?|diagnos(?:is|es)|health\s*conditions?)[:\s]+([^\n\r]{3,200})/i',
            'referral_source' => '/(?:referral\s*source|referred\s*from|source)[:\s]+([^\n\r]{2,80})/i',
            'referred_by' => '/(?:referred\s*by|referring\s*(?:worker|agency|person))[:\s]+([^\n\r]{2,80})/i',
            'bank_name' => '/(?:bank\s*name|financial\s*institution)[:\s]+([^\n\r]{2,60})/i',
            'routing' => '/(?:routing(?:\s*number)?)[:\s#]*(\d{9})\b/i',
            'w4_filing_status' => '/(?:filing\s*status)[:\s]+([A-Za-z ]{3,40})/i',
            'insurance_coverage' => '/(?:insurance\s*coverage|coverage\s*election)[:\s]+([^\n\r]{2,80})/i',
        ];
        foreach ($patterns as $key => $re) {
            if (! in_array($key, $keys, true)) {
                continue;
            }
            if (preg_match($re, $t, $m)) {
                $out[$key] = trim($m[1]);
            }
        }

        if (in_array('lives_with_caregiver', $keys, true) || in_array('live_in', $keys, true) || in_array('lives_with_client', $keys, true)) {
            $yes = (bool) preg_match('/(?:live[\s\-]?in|lives?\s+with\s+(?:the\s+)?(?:caregiver|client|patient))[^.\n]{0,40}\b(yes|y)\b/i', $t)
                || (bool) preg_match('/\b(yes|y)\b[^.\n]{0,40}(?:live[\s\-]?in|lives?\s+with)/i', $t)
                || (bool) preg_match('/I (?:do )?live with (?:the |my )?(?:client|caregiver|patient)/i', $t);
            $no = (bool) preg_match('/I do not live with/i', $t)
                || (bool) preg_match('/(?:live[\s\-]?in|lives?\s+with\s+(?:the\s+)?(?:caregiver|client|patient))[^.\n]{0,40}\b(no|n)\b/i', $t);
            if ($yes xor $no) {
                $flag = $yes;
                if (in_array('lives_with_caregiver', $keys, true)) {
                    $out['lives_with_caregiver'] = $flag;
                }
                if (in_array('live_in', $keys, true)) {
                    $out['live_in'] = $flag;
                }
                if (in_array('lives_with_client', $keys, true)) {
                    $out['lives_with_client'] = $flag;
                }
            }
        }

        if (in_array('live_in_relationship', $keys, true)
            && preg_match('/(?:relationship\s+to\s+(?:the\s+)?client|caregiver\s+relationship)[:\s]+([A-Za-z][A-Za-z ]{2,40})/i', $t, $rel)) {
            $out['live_in_relationship'] = trim($rel[1]);
        }

        if (in_array('gender', $keys, true) && empty($out['gender'])) {
            // Checkbox / marked-option layouts common on applications and ID cards.
            if (preg_match('/(?:☑|☒|\[x\]|\(x\)|●|■)\s*(female|male|other)\b/i', $t, $m)
                || preg_match('/\b(female|male|other)\s*(?:☑|☒|\[x\]|\(x\)|●|■)/i', $t, $m)
                || preg_match('/\b(?:sex|gender)\b[^.\n]{0,40}\b(female|male|other|f|m)\b/i', $t, $m)) {
                $out['gender'] = $m[1];
            }
        }

        if (in_array('i9_completed', $keys, true) && preg_match('/\b(?:i[\-\s]?9).*(?:complete|signed)|form\s*i[\-\s]?9\b/i', $t)) {
            $out['i9_completed'] = true;
            if (in_array('i9_status', $keys, true)) {
                $out['i9_status'] = 'completed';
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $fields
     * @param  list<string>  $keys
     * @return array<string, mixed>
     */
    protected function normalizeFields(array $fields, array $keys): array
    {
        $out = [];
        foreach ($keys as $key) {
            if (! array_key_exists($key, $fields)) {
                continue;
            }
            $raw = $fields[$key];
            if ($raw === null || $raw === '' || (is_string($raw) && strcasecmp(trim($raw), 'null') === 0)) {
                continue;
            }

            $value = match ($key) {
                'dob', 'intake_date', 'signature_date', 'referral_received_date',
                'start_date', 'end_date', 'reassessment_date', 'application_signed_at',
                'exemption_approved_at', 'exemption_expires_at' => DocumentMigrationNormalizer::dob(is_string($raw) || is_numeric($raw) ? $raw : null),
                'phone', 'cell_phone', 'emergency_phone', 'pcp_phone' => DocumentMigrationNormalizer::phone(is_string($raw) ? $raw : (string) $raw),
                'email', 'emergency_email' => DocumentMigrationNormalizer::email(is_string($raw) ? $raw : (string) $raw),
                'ssn' => $this->normalizeSsn(is_string($raw) ? $raw : (string) $raw),
                'member_id' => $this->normalizeMemberId(is_string($raw) ? $raw : (string) $raw),
                'medicare_id' => $this->normalizeMedicareId(is_string($raw) ? $raw : (string) $raw),
                'champs_provider_id', 'employee_number' => DocumentMigrationNormalizer::id(is_string($raw) ? $raw : (string) $raw),
                'zip' => preg_replace('/\D/', '', (string) $raw) ?: null,
                'state' => strtoupper(substr(preg_replace('/[^A-Za-z]/', '', (string) $raw) ?? '', 0, 2)) ?: null,
                'county' => $this->normalizeCounty(is_string($raw) ? $raw : (string) $raw),
                'requires_translator', 'lives_with_caregiver', 'live_in', 'lives_with_client',
                'is_work_eligible', 'i9_completed', 'w4_multiple_jobs', 'has_medicaid' => $this->normalizeBool($raw),
                'gender' => $this->normalizeGender(is_string($raw) ? $raw : (string) $raw),
                'services_requested', 'care_requirements' => $this->normalizeServices($raw),
                'middle_initial' => mb_strtoupper(mb_substr(trim((string) $raw), 0, 1)),
                'direct_deposit_last4' => substr(preg_replace('/\D/', '', (string) $raw) ?? '', -4) ?: null,
                'routing' => substr(preg_replace('/\D/', '', (string) $raw) ?? '', 0, 9) ?: null,
                default => is_string($raw) ? trim($raw) : $raw,
            };

            if ($value === null || $value === '' || $value === []) {
                continue;
            }

            // Reject implausible form/auth dates (common OCR failures like 2001).
            if (in_array($key, ['intake_date', 'signature_date', 'referral_received_date', 'start_date', 'end_date', 'reassessment_date'], true)
                && is_string($value)
                && ! $this->isPlausibleCareDate($value)) {
                continue;
            }

            $out[$key] = $value;
        }

        // Forms often label Michigan county as "Country" — accept that alias.
        if (in_array('county', $keys, true) && empty($out['county']) && ! empty($fields['country'])) {
            $fromCountry = $this->normalizeCounty(is_string($fields['country']) ? $fields['country'] : (string) $fields['country']);
            if ($fromCountry) {
                $out['county'] = $fromCountry;
            }
        }

        if (in_array('cell_phone', $keys, true) && in_array('phone', $keys, true)
            && ! empty($out['cell_phone']) && ! empty($out['phone'])
            && (string) $out['cell_phone'] !== (string) $out['phone']
            && in_array('home_phone', $keys, true) && empty($out['home_phone'])) {
            // Chart phone is the cell. A different printed phone is the home number.
            $out['home_phone'] = $out['phone'];
            $out['phone'] = $out['cell_phone'];
        }

        $this->enrichAddressParts($out, $keys);
        $this->remapMedicaidMisfiledAsMedicare($out, $keys, $fields);

        return $out;
    }

    /**
     * Pure numeric "Medicare" values are almost always Medicaid Member IDs.
     *
     * @param  array<string, mixed>  $out
     * @param  list<string>  $keys
     * @param  array<string, mixed>  $rawFields
     */
    protected function remapMedicaidMisfiledAsMedicare(array &$out, array $keys, array $rawFields = []): void
    {
        $candidate = $out['medicare_id'] ?? $rawFields['medicare_id'] ?? null;
        if ($candidate === null || $candidate === '') {
            return;
        }
        $digits = preg_replace('/\D/', '', (string) $candidate) ?? '';
        $raw = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $candidate));
        // Real Medicare MBIs always include letters. Digit-only ⇒ Medicaid.
        if ($digits === '' || $digits !== $raw || strlen($digits) < 9 || strlen($digits) > 11) {
            return;
        }

        if (empty($out['member_id']) && in_array('member_id', $keys, true)) {
            $normalized = $this->normalizeMemberId($digits);
            if ($normalized !== null) {
                $out['member_id'] = $normalized;
            }
        }
        unset($out['medicare_id']);
    }

    protected function normalizeMedicareId(string $raw): ?string
    {
        $id = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $raw));
        if ($id === '' || strlen($id) < 6 || strlen($id) > 15) {
            return null;
        }
        if (preg_match('/^(TEST|SAMPLE|UNKNOWN|N\/A)/', $id)) {
            return null;
        }
        // Digit-only values are Medicaid Member IDs, not Medicare MBIs.
        if (preg_match('/^\d{9,11}$/', $id)) {
            return null;
        }

        return $id;
    }

    /**
     * Michigan county short name (Wayne), never the nation.
     */
    protected function normalizeCounty(string $raw): ?string
    {
        $s = trim(preg_replace('/\s+/', ' ', $raw) ?? '');
        if ($s === '') {
            return null;
        }
        // Reject nation / continent values that sometimes OCR into a "Country" box.
        if (preg_match('/^(usa|u\.?s\.?a?\.?|united states|america|canada|mexico)$/i', $s)) {
            return null;
        }
        $s = preg_replace('/\s+county$/i', '', $s) ?? $s;
        $s = trim($s);
        if ($s === '' || strlen($s) < 3 || strlen($s) > 40) {
            return null;
        }
        if (! preg_match('/^[A-Za-z][A-Za-z .\'\-]*$/', $s)) {
            return null;
        }

        return mb_convert_case($s, MB_CASE_TITLE, 'UTF-8');
    }

    /**
     * Fill missing city/state/zip/county from a combined address line or city hints.
     *
     * @param  array<string, mixed>  $out
     * @param  list<string>  $keys
     */
    protected function enrichAddressParts(array &$out, array $keys): void
    {
        $address = trim((string) ($out['address'] ?? ''));
        if ($address !== '' && preg_match('/^(.*?),?\s*([A-Za-z .\'\-]+),\s*([A-Za-z]{2})\s+(\d{5})(?:-\d{4})?\s*$/', $address, $m)) {
            $street = trim($m[1], " \t,");
            if ($street !== '' && in_array('address', $keys, true)) {
                $out['address'] = $street;
            }
            if (empty($out['city']) && in_array('city', $keys, true)) {
                $out['city'] = trim($m[2]);
            }
            if (empty($out['state']) && in_array('state', $keys, true)) {
                $out['state'] = strtoupper($m[3]);
            }
            if (empty($out['zip']) && in_array('zip', $keys, true)) {
                $out['zip'] = $m[4];
            }
        }

        // County is stored only when the source prints it. Do not infer it from city or ZIP.
    }

    protected function normalizeMemberId(string $raw): ?string
    {
        $id = DocumentMigrationNormalizer::id($raw);
        if ($id === null || $id === '') {
            return null;
        }
        $upper = strtoupper($id);
        if (preg_match('/\b(TEST|SAMPLE|DEMO|N\/A|NA|NONE|UNKNOWN|PLACEHOLDER|XXX+)\b/', $upper)) {
            return null;
        }
        $digits = preg_replace('/\D/', '', $id) ?? '';
        if ($digits === '') {
            return null;
        }
        // Fake / placeholder patterns seen from OCR hallucination.
        if (preg_match('/^(\d)\1{5,}$/', $digits)
            || preg_match('/^10{5,}$/', $digits)
            || in_array($digits, ['100000000000', '1234567890', '0123456789', '1111111111', '0000000000'], true)
            || preg_match('/^123456/', $digits)) {
            return null;
        }
        // MI beneficiary IDs are typically 10 digits; allow 9–11 after cleanup.
        if (strlen($digits) < 9 || strlen($digits) > 11) {
            return null;
        }

        return $digits;
    }

    /**
     * @return list<string>|null
     */
    protected function normalizeServices(mixed $raw): ?array
    {
        if (is_array($raw)) {
            $items = array_values(array_filter(array_map(fn ($v) => trim((string) $v), $raw), fn ($v) => $v !== ''));

            return $items === [] ? null : $items;
        }
        $s = trim((string) $raw);
        if ($s === '') {
            return null;
        }
        if (str_contains($s, ',') || str_contains($s, ';')) {
            $parts = preg_split('/[,;]+/', $s) ?: [];
            $items = array_values(array_filter(array_map('trim', $parts), fn ($v) => $v !== ''));

            return $items === [] ? null : $items;
        }

        return [$s];
    }

    protected function isPlausibleCareDate(string $isoDate): bool
    {
        try {
            $dt = new \DateTimeImmutable($isoDate);
        } catch (\Throwable) {
            return false;
        }
        $min = new \DateTimeImmutable('2015-01-01');
        $max = (new \DateTimeImmutable('today'))->modify('+1 year');

        return $dt >= $min && $dt <= $max;
    }

    protected function normalizeSsn(string $raw): ?string
    {
        $digits = preg_replace('/\D/', '', $raw) ?? '';

        return strlen($digits) === 9 ? $digits : null;
    }

    protected function normalizeBool(mixed $raw): ?bool
    {
        if (is_bool($raw)) {
            return $raw;
        }
        $s = strtolower(trim((string) $raw));

        return match (true) {
            in_array($s, ['1', 'true', 'yes', 'y', 'on'], true) => true,
            in_array($s, ['0', 'false', 'no', 'n', 'off'], true) => false,
            default => null,
        };
    }

    protected function normalizeGender(string $raw): ?string
    {
        $s = strtolower(trim($raw));
        $s = preg_replace('/^(sex|gender)\s*[:\-]?\s*/', '', $s) ?? $s;
        $s = trim($s, " \t:-/");

        return match (true) {
            $s === '' => null,
            (bool) preg_match('/\bfemale\b|\bwoman\b|\bgirl\b/', $s) => 'Female',
            (bool) preg_match('/\bmale\b|\bman\b|\bboy\b/', $s) => 'Male',
            (bool) preg_match('/^(f)\b/', $s) => 'Female',
            (bool) preg_match('/^(m)\b/', $s) => 'Male',
            (bool) preg_match('/\b(other|non[\s\-]?binary|prefer not)\b/', $s) => 'Other',
            default => null,
        };
    }

    /**
     * Build JPEG/PNG payloads for vision OCR from a scanned PDF.
     *
     * @return list<array{mime: string, data: string}>
     */
    protected function visionImagesForDocument(string $absolutePath, string $documentType): array
    {
        $embedded = $this->extractPdfEmbeddedImages($absolutePath);
        if ($embedded === []) {
            return [];
        }

        $maxImages = max(1, (int) config('document_migration.field_extract_max_vision_attempts', 2));
        $out = [];
        foreach ($embedded as $jpegBytes) {
            $variants = $this->imageVariantsForType($jpegBytes, $documentType);
            foreach ($variants as $variant) {
                $resized = $this->resizeJpegBytes($variant, 1400);
                if ($resized === null) {
                    continue;
                }
                $out[] = [
                    'mime' => 'image/jpeg',
                    'data' => base64_encode($resized),
                ];
                if (count($out) >= $maxImages) {
                    return $out;
                }
            }
        }

        return $out;
    }

    /**
     * @return list<string> raw JPEG byte strings
     */
    protected function imageVariantsForType(string $jpegBytes, string $documentType): array
    {
        $variants = [];
        if (in_array($documentType, ['Insurance Card', 'ID'], true)) {
            $leftTight = $this->cropJpegRelative($jpegBytes, 0.04, 0.12, 0.48, 0.76);
            $left = $this->cropJpegRelative($jpegBytes, 0.02, 0.08, 0.52, 0.84);
            $right = $this->cropJpegRelative($jpegBytes, 0.45, 0.08, 0.53, 0.84);
            if ($documentType === 'Insurance Card') {
                foreach ([$leftTight, $left, $jpegBytes] as $variant) {
                    if ($variant !== null) {
                        $variants[] = $variant;
                    }
                }
            } else {
                foreach ([$right, $jpegBytes, $leftTight] as $variant) {
                    if ($variant !== null) {
                        $variants[] = $variant;
                    }
                }
            }
        } else {
            $variants[] = $jpegBytes;
        }

        return $variants;
    }

    /**
     * Extract embedded JPEG images from simple scanned PDFs (Sharp / phone scans).
     *
     * @return list<string> JPEG binary strings
     */
    public function extractPdfEmbeddedImages(string $absolutePath): array
    {
        $raw = @file_get_contents($absolutePath);
        if (! is_string($raw) || $raw === '' || ! str_contains($raw, '/Subtype /Image')) {
            return [];
        }

        $images = [];
        if (! preg_match_all(
            '/<<((?:[^>]|>(?!>))*)\/Subtype\s*\/Image((?:[^>]|>(?!>))*)>>\s*stream\r?\n(.*?)endstream/s',
            $raw,
            $matches,
            PREG_SET_ORDER
        )) {
            return [];
        }

        foreach ($matches as $match) {
            $dict = $match[1].$match[2];
            $stream = rtrim($match[3], "\r\n");
            if ($stream === '') {
                continue;
            }

            $filters = [];
            if (preg_match('/\/Filter\s*(\[[^\]]+\]|\/[A-Za-z0-9]+)/', $dict, $fm)) {
                if (str_starts_with($fm[1], '[')) {
                    preg_match_all('/\/([A-Za-z0-9]+)/', $fm[1], $names);
                    $filters = $names[1];
                } else {
                    $filters = [ltrim($fm[1], '/')];
                }
            }

            $decoded = $stream;
            // PDF filters are applied in reverse for decoding.
            foreach (array_reverse($filters) as $filter) {
                if ($filter === 'FlateDecode') {
                    $try = @gzuncompress($decoded);
                    if ($try === false) {
                        $try = @gzinflate($decoded);
                    }
                    if ($try === false) {
                        $try = @gzinflate(substr($decoded, 2));
                    }
                    if ($try === false) {
                        $decoded = '';
                        break;
                    }
                    $decoded = $try;
                } elseif ($filter === 'DCTDecode') {
                    // Result should already be JPEG bytes after prior filters.
                    continue;
                } else {
                    // Unsupported filter chain for this lightweight extractor.
                    $decoded = '';
                    break;
                }
            }

            if ($decoded !== '' && str_starts_with($decoded, "\xFF\xD8\xFF")) {
                $images[] = $decoded;
                continue;
            }

            // Raw RGB / Gray raster → JPEG via GD.
            if ($decoded === '' || ! function_exists('imagecreatetruecolor')) {
                continue;
            }
            if (! preg_match('/\/Width\s+(\d+)/', $dict, $w)
                || ! preg_match('/\/Height\s+(\d+)/', $dict, $h)) {
                continue;
            }
            $width = (int) $w[1];
            $height = (int) $h[1];
            $gray = (bool) preg_match('/\/ColorSpace\s*\/DeviceGray/', $dict);
            $channels = $gray ? 1 : 3;
            $expected = $width * $height * $channels;
            if ($width < 32 || $height < 32 || strlen($decoded) < $expected) {
                continue;
            }
            $img = @imagecreatetruecolor($width, $height);
            if ($img === false) {
                continue;
            }
            $i = 0;
            for ($y = 0; $y < $height; $y++) {
                for ($x = 0; $x < $width; $x++) {
                    if ($gray) {
                        $v = ord($decoded[$i++] ?? "\0");
                        $color = imagecolorallocate($img, $v, $v, $v);
                    } else {
                        $r = ord($decoded[$i++] ?? "\0");
                        $g = ord($decoded[$i++] ?? "\0");
                        $b = ord($decoded[$i++] ?? "\0");
                        $color = imagecolorallocate($img, $r, $g, $b);
                    }
                    imagesetpixel($img, $x, $y, $color);
                }
            }
            ob_start();
            imagejpeg($img, null, 85);
            imagedestroy($img);
            $jpeg = ob_get_clean();
            if (is_string($jpeg) && str_starts_with($jpeg, "\xFF\xD8\xFF")) {
                $images[] = $jpeg;
            }
        }

        return $images;
    }

    protected function cropJpegRelative(string $jpegBytes, float $xPct, float $yPct, float $wPct, float $hPct): ?string
    {
        if (! function_exists('imagecreatefromstring')) {
            return null;
        }
        $img = @imagecreatefromstring($jpegBytes);
        if ($img === false) {
            return null;
        }
        $w = imagesx($img);
        $h = imagesy($img);
        $x = max(0, (int) round($w * $xPct));
        $y = max(0, (int) round($h * $yPct));
        $cw = max(1, (int) round($w * $wPct));
        $ch = max(1, (int) round($h * $hPct));
        if ($x + $cw > $w) {
            $cw = $w - $x;
        }
        if ($y + $ch > $h) {
            $ch = $h - $y;
        }
        $crop = imagecrop($img, ['x' => $x, 'y' => $y, 'width' => $cw, 'height' => $ch]);
        imagedestroy($img);
        if ($crop === false) {
            return null;
        }
        ob_start();
        imagejpeg($crop, null, 90);
        imagedestroy($crop);
        $out = ob_get_clean();

        return is_string($out) && str_starts_with($out, "\xFF\xD8\xFF") ? $out : null;
    }

    protected function resizeJpegBytes(string $jpegBytes, int $maxEdge): ?string
    {
        if (! function_exists('imagecreatefromstring')) {
            return $jpegBytes;
        }
        $img = @imagecreatefromstring($jpegBytes);
        if ($img === false) {
            return null;
        }
        $w = imagesx($img);
        $h = imagesy($img);
        $scale = min(1.0, $maxEdge / max($w, $h));
        if ($scale >= 0.999) {
            ob_start();
            imagejpeg($img, null, 85);
            imagedestroy($img);
            $out = ob_get_clean();

            return is_string($out) ? $out : null;
        }
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $dst = imagecreatetruecolor($nw, $nh);
        imagecopyresampled($dst, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($img);
        ob_start();
        imagejpeg($dst, null, 85);
        imagedestroy($dst);
        $out = ob_get_clean();

        return is_string($out) && str_starts_with($out, "\xFF\xD8\xFF") ? $out : null;
    }
}
