<?php

namespace App\Services\DocumentMigration;

use App\Models\Client;
use App\Models\DocumentMigrationPerson;
use App\Models\Employee;
use App\Services\Ai\OpenAiService;
use App\Services\DocumentStorageService;
use App\Services\Inbox\ChartFilingService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

class DriveFieldExtractOrchestrator
{
    public function __construct(
        protected DriveDocumentFieldExtractor $extractor,
        protected ChartFieldCompareService $compare,
        protected ChartFilingService $chartFiling,
        protected DocumentMigrationClassifier $classifier,
        protected DocumentStorageService $documentStorage,
        protected OpenAiService $openAi,
    ) {}

    /** Skip OpenAI/Claude for this process() pass (regex / auth-parser only). */
    public function setSkipAi(bool $skip): void
    {
        $this->extractor->skipAi = $skip;
    }

    /**
     * Pick one best file per extractable type, extract, compare, persist on person.
     *
     * @param  list<array<string, mixed>>  $files
     * @param  array{entity_type: ?string, entity_id: ?int, method: ?string, confidence: string, reason: ?string}  $match
     */
    public function process(
        DocumentMigrationPerson $person,
        array $match,
        array $files,
        string $driveRoot,
        string $classifyAsEntity
    ): void {
        if (! in_array($match['confidence'] ?? '', ['exact', 'high'], true) || empty($match['entity_id'])) {
            $person->forceFill([
                'field_fills' => [],
                'field_conflicts' => [],
                'field_extract_sources' => [],
                'field_extract_status' => 'none',
            ])->save();

            return;
        }

        $entity = $this->resolveEntity($match);
        if (! $entity) {
            $person->forceFill([
                'field_fills' => [],
                'field_conflicts' => [],
                'field_extract_sources' => [],
                'field_extract_status' => 'none',
            ])->save();

            return;
        }
        if ($entity instanceof Client) {
            $entity->load('contacts');
        }

        $this->openAi->setUsageContext([
            'source' => 'document_migration',
            'purpose' => 'field_extract',
            'migration_run_id' => (int) $person->migration_run_id,
        ]);

        try {
            $this->processMatchedPerson($person, $entity, $files, $driveRoot, $classifyAsEntity);
        } finally {
            $this->openAi->clearUsageContext();
        }
    }

    /**
     * @param  list<array<string, mixed>>  $files
     */
    protected function processMatchedPerson(
        DocumentMigrationPerson $person,
        Model $entity,
        array $files,
        string $driveRoot,
        string $classifyAsEntity
    ): void {
        $filesByType = $this->pickTopFilesPerType($files, $classifyAsEntity);
        $parts = [];
        $sources = [];
        $needsAi = false;
        $quotaBlocked = false;
        $incompleteAuth = false;
        $extractError = false;
        $missingMap = [];
        $lowConfidence = false;
        $anySelected = false;

        foreach ($filesByType as $docType => $typedFiles) {
            $typeParts = [];
            foreach ($typedFiles as $fileRow) {
                $file = $fileRow['file'];
                $fileScore = (int) ($fileRow['score'] ?? 0);
                $anySelected = true;
                $rel = (string) ($file['drive_relative_path'] ?? '');
                $absolute = (string) ($file['absolute_path'] ?? '');
                if ($absolute === '' || ! is_file($absolute)) {
                    // Desktop fallback when absolute_path was not pre-hydrated.
                    $absolute = rtrim($driveRoot, '\\/').DIRECTORY_SEPARATOR.str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $rel);
                }
                if (! is_file($absolute)) {
                    $sources[] = [
                        'document_type' => $docType,
                        'path' => $rel,
                        'method' => 'missing_file',
                        'fields' => 0,
                    ];
                    continue;
                }

                try {
                    $extracted = $this->extractor->extract($absolute, $docType);
                } catch (\Throwable $e) {
                    Log::warning('Drive field extract failed', [
                        'person_id' => $person->id,
                        'type' => $docType,
                        'path' => $rel,
                        'error' => $e->getMessage(),
                    ]);
                    $extractError = true;
                    $sources[] = [
                        'document_type' => $docType,
                        'path' => $rel,
                        'method' => 'error',
                        'fields' => 0,
                        'error' => $e->getMessage(),
                    ];
                    continue;
                }

                $method = (string) ($extracted['method'] ?? 'none');
                if ($method === 'needs_ai') {
                    $needsAi = true;
                }
                if ($method === 'openai_quota') {
                    $quotaBlocked = true;
                }
                if ($method === 'incomplete_authorization') {
                    $incompleteAuth = true;
                }
                if ($method === 'error') {
                    $extractError = true;
                }

                if (($extracted['fields'] ?? []) === []) {
                    $row = [
                        'document_type' => $docType,
                        'path' => $rel,
                        'method' => $method,
                        'fields' => 0,
                    ];
                    if (! empty($extracted['error'])) {
                        $row['error'] = (string) $extracted['error'];
                    }
                    $sources[] = $row;
                    continue;
                }

                $fields = $this->filterGenuineFields($entity, $docType, $extracted['fields'] ?? []);
                if ($fields === []) {
                    $sources[] = [
                        'document_type' => $docType,
                        'path' => $rel,
                        'method' => $method,
                        'fields' => 0,
                        'error' => 'rejected_non_matching_or_fabricated',
                    ];
                    continue;
                }

                $def = DriveFieldMap::definition($docType) ?? [];
                foreach (array_keys($fields) as $key) {
                    if (! isset($def['paths'][$key])) {
                        $missingMap[] = $docType.':'.$key;
                    }
                }

                $part = $this->compare->compare($entity, $docType, $fields, $rel);
                $part = $this->holdUncertainAi($part, $method, $extracted['confidence'] ?? []);
                if ($this->partHasLowConfidence($part)) {
                    $lowConfidence = true;
                }
                $part = $this->stampExtraction($part, $method, (int) $person->migration_run_id);
                $part['_file_score'] = $fileScore;
                $part['_method'] = $method;
                $typeParts[] = $part;
                $sources[] = [
                    'document_type' => $docType,
                    'path' => $rel,
                    'method' => $method,
                    'fields' => count($fields),
                ];
            }

            if ($typeParts !== []) {
                $parts[] = $this->mergeSameTypeParts($typeParts);
            }
        }

        $merged = $this->compare->merge($parts);
        $status = 'none';
        if ($merged['fills'] !== [] || $merged['conflicts'] !== []) {
            $status = 'proposed';
        } elseif ($incompleteAuth || $extractError) {
            $status = 'review';
        } elseif ($quotaBlocked) {
            $status = 'openai_quota';
        } elseif ($needsAi || ($anySelected && ! $this->extractor->aiConfigured() && $sources !== [])) {
            $status = 'needs_ai';
        }

        $reasons = [];
        if ($needsAi) {
            $reasons[] = 'unreadable_document';
        }
        if ($extractError) {
            $reasons[] = 'extraction_failure';
        }
        if ($quotaBlocked) {
            $reasons[] = 'ai_unavailable';
        }
        if ($incompleteAuth) {
            $reasons[] = 'incomplete_authorization';
        }
        if ($missingMap !== []) {
            $reasons[] = 'missing_destination';
        }
        if ($lowConfidence) {
            $reasons[] = 'low_confidence';
        }
        if ($status === 'none' && $reasons !== []) {
            $status = 'review';
        }

        $updates = [
            'field_fills' => $merged['fills'],
            'field_conflicts' => $merged['conflicts'],
            'field_extract_sources' => $sources,
            'field_extract_status' => $status,
        ];
        if ($reasons !== []) {
            $updates['needs_review'] = true;
            $updates['review_reason'] = \App\Models\DocumentMigrationPerson::appendReviewReason(
                $person->review_reason,
                implode('; ', array_unique($reasons))
            );
            if ($person->person_status !== 'review') {
                $updates['person_status'] = 'review';
            }
        }

        // Profile photo from front-of-ID scans (image or PDF), even when OCR fields conflict.
        $this->applyProfilePhotoFromIdFiles($entity, $files, $driveRoot, $sources);
        $updates['field_extract_sources'] = $sources;

        $person->forceFill($updates)->save();
    }

    /**
     * Derive chart avatar from the best front-ID file among this person's Drive files.
     *
     * @param  list<array<string, mixed>>  $files
     * @param  list<array<string, mixed>>  $sources
     */
    protected function applyProfilePhotoFromIdFiles(Model $entity, array $files, string $driveRoot, array &$sources): void
    {
        if (! ($entity instanceof Client || $entity instanceof Employee)) {
            return;
        }
        if (! empty($entity->photo_path)) {
            return;
        }

        foreach ($files as $file) {
            $name = (string) ($file['original_filename'] ?? basename((string) ($file['drive_relative_path'] ?? '')));
            $rel = (string) ($file['drive_relative_path'] ?? '');
            // Include folder path — Drive often nests "…/Client Name ID/Medicaid.pdf".
            if (! $this->documentStorage->isIdDocument(null, $name.' '.$rel, $name)) {
                continue;
            }
            if (preg_match('/\bback\s*id\b/i', $name.' '.$rel)) {
                continue;
            }

            $absolute = (string) ($file['absolute_path'] ?? '');
            if ($absolute === '' || ! is_file($absolute)) {
                $absolute = rtrim($driveRoot, '\\/').DIRECTORY_SEPARATOR
                    .str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $rel);
            }
            if (! is_file($absolute)) {
                continue;
            }

            $photoPath = $this->documentStorage->applyProfilePhoto($entity, $absolute, overwrite: false);
            $sources[] = [
                'document_type' => 'ID',
                'path' => $rel !== '' ? $rel : $name,
                'method' => $photoPath ? 'profile_photo' : 'profile_photo_failed',
                'fields' => $photoPath ? 1 : 0,
            ];
            if ($photoPath) {
                return;
            }
        }
    }

    /**
     * AI values without a high confidence score stay in the conflict list for staff.
     *
     * @param  array{fills: list<array<string, mixed>>, conflicts: list<array<string, mixed>>, skipped: list<array<string, mixed>>}  $part
     * @param  array<string, float|int|string>  $confidence
     * @return array{fills: list<array<string, mixed>>, conflicts: list<array<string, mixed>>, skipped: list<array<string, mixed>>}
     */
    protected function holdUncertainAi(array $part, string $method, array $confidence): array
    {
        if (! in_array($method, ['openai_text', 'openai_vision', 'text_ai', 'vision'], true)) {
            return $part;
        }

        $min = (float) config('document_migration.field_extract_ai_min_confidence', 0.85);
        $kept = [];
        foreach ($part['fills'] as $row) {
            $score = $confidence[$row['key'] ?? ''] ?? null;
            if (is_numeric($score) && (float) $score >= $min) {
                $kept[] = $row;
                continue;
            }
            $row['reason'] = 'low_confidence';
            $part['conflicts'][] = $row;
        }
        $part['fills'] = $kept;

        return $part;
    }

    /**
     * @param  array{fills: list<array<string, mixed>>, conflicts: list<array<string, mixed>>, skipped: list<array<string, mixed>>}  $part
     */
    protected function partHasLowConfidence(array $part): bool
    {
        foreach ($part['conflicts'] as $row) {
            if (($row['reason'] ?? '') === 'low_confidence') {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array{fills: list<array<string, mixed>>, conflicts: list<array<string, mixed>>, skipped: list<array<string, mixed>>}  $part
     * @return array{fills: list<array<string, mixed>>, conflicts: list<array<string, mixed>>, skipped: list<array<string, mixed>>}
     */
    protected function stampExtraction(array $part, string $method, int $runId): array
    {
        foreach (['fills', 'conflicts', 'skipped'] as $bucket) {
            foreach ($part[$bucket] as $i => $row) {
                $part[$bucket][$i]['method'] = $method;
                $part[$bucket][$i]['migration_run_id'] = $runId;
            }
        }

        return $part;
    }

    /**
     * Pick one best file per extractable type (winner only) — used by hydrate shortlists.
     *
     * @param  list<array<string, mixed>>  $files
     * @return array<string, array<string, mixed>>
     */
    public function pickBestPerType(array $files, string $classifyAsEntity): array
    {
        $out = [];
        foreach ($this->pickTopFilesPerType($files, $classifyAsEntity) as $type => $rows) {
            if ($rows !== []) {
                $out[$type] = $rows[0]['file'];
            }
        }

        return $out;
    }

    /**
     * Rank and keep top-K files per extractable type (score gap gated).
     *
     * @param  list<array<string, mixed>>  $files
     * @return array<string, list<array{file: array<string, mixed>, score: int}>>
     */
    public function pickTopFilesPerType(array $files, string $classifyAsEntity): array
    {
        $maxPerType = max(1, (int) config('document_migration.field_extract_max_files_per_type', 2));
        $scoreGap = max(0, (int) config('document_migration.field_extract_multi_file_score_gap', 200000));

        $ranked = [];
        foreach ($files as $file) {
            $name = (string) ($file['original_filename'] ?? basename((string) ($file['drive_relative_path'] ?? '')));
            $rel = (string) ($file['drive_relative_path'] ?? '');
            $classified = $this->classifier->classify($name, $rel, $classifyAsEntity);
            $type = (string) ($classified['type'] ?? $this->chartFiling->guessType($name.' '.$rel));
            $types = [$type];

            // Combined "ID Medicaid" cards: extract insurance + identity fields.
            $hay = mb_strtolower($name.' '.$rel);
            if ((str_contains($hay, 'medicaid') || str_contains($hay, 'medcaid') || str_contains($hay, 'insurance'))
                && (bool) preg_match('/(?:^|[^a-z0-9])id(?:[^a-z0-9]|$)/', $hay)) {
                $types = ['Insurance Card', 'ID'];
            }

            foreach (array_unique($types) as $docType) {
                // Caregiver folders: remap ID → Caregiver ID so fields write to employee.*.
                if ($classifyAsEntity === 'caregiver' && $docType === 'ID') {
                    $docType = 'Caregiver ID';
                }

                if (! DriveFieldMap::isExtractable($docType)) {
                    continue;
                }

                // Only keep types that belong to this entity side (client vs caregiver).
                $def = DriveFieldMap::definition($docType);
                $entitySide = $def['entity'] ?? null;
                if ($classifyAsEntity === 'client' && $entitySide === 'employee') {
                    continue;
                }
                if ($classifyAsEntity === 'caregiver' && $entitySide === 'client') {
                    continue;
                }

                $score = $this->fileScore($file, $docType);
                $ranked[$docType][] = ['file' => $file, 'score' => $score];
            }
        }

        $out = [];
        foreach ($ranked as $type => $rows) {
            usort($rows, fn ($a, $b) => $b['score'] <=> $a['score']);
            // Dedupe by path keeping highest score.
            $seen = [];
            $unique = [];
            foreach ($rows as $row) {
                $path = (string) ($row['file']['drive_relative_path'] ?? '');
                if ($path !== '' && isset($seen[$path])) {
                    continue;
                }
                $seen[$path] = true;
                $unique[] = $row;
            }

            $selected = [];
            foreach ($unique as $i => $row) {
                if ($i === 0) {
                    $selected[] = $row;
                    continue;
                }
                if (count($selected) >= $maxPerType) {
                    break;
                }
                $winnerScore = (int) ($selected[0]['score'] ?? 0);
                if (((int) $row['score']) + $scoreGap < $winnerScore) {
                    break;
                }
                $selected[] = $row;
            }
            $out[$type] = $selected;
        }

        return $out;
    }

    /**
     * Merge extracts of the same document type (multi-file): agree → fill, disagree → conflict;
     * prefer regex/auth over AI; prefer higher file score.
     *
     * @param  list<array{fills: list<array<string, mixed>>, conflicts: list<array<string, mixed>>, skipped: list<array<string, mixed>>, _file_score?: int, _method?: string}>  $typeParts
     * @return array{fills: list<array<string, mixed>>, conflicts: list<array<string, mixed>>, skipped: list<array<string, mixed>>}
     */
    protected function mergeSameTypeParts(array $typeParts): array
    {
        if (count($typeParts) === 1) {
            $only = $typeParts[0];
            unset($only['_file_score'], $only['_method']);

            return $only;
        }

        $methodRank = static function (string $method): int {
            return match ($method) {
                'auth_parser', 'regex' => 4,
                'openai_text', 'text_ai' => 2,
                'openai_vision', 'vision' => 1,
                default => 0,
            };
        };

        $byPath = [];
        foreach ($typeParts as $part) {
            $score = (int) ($part['_file_score'] ?? 0);
            $method = (string) ($part['_method'] ?? '');
            foreach (['fills', 'conflicts', 'skipped'] as $bucket) {
                foreach ($part[$bucket] ?? [] as $row) {
                    $path = (string) ($row['path'] ?? '');
                    if ($path === '') {
                        continue;
                    }
                    $byPath[$path][] = [
                        'row' => $row,
                        'bucket' => $bucket,
                        'score' => $score,
                        'method_rank' => $methodRank($method),
                    ];
                }
            }
        }

        $fills = [];
        $conflicts = [];
        $skipped = [];

        foreach ($byPath as $cands) {
            usort($cands, function ($a, $b) {
                if ($a['method_rank'] !== $b['method_rank']) {
                    return $b['method_rank'] <=> $a['method_rank'];
                }

                return $b['score'] <=> $a['score'];
            });

            $best = $cands[0];
            $bestProposed = (string) ($best['row']['proposed'] ?? '');
            $disagree = false;
            foreach ($cands as $cand) {
                $prop = (string) ($cand['row']['proposed'] ?? '');
                if ($prop !== '' && $bestProposed !== '' && mb_strtolower(trim($prop)) !== mb_strtolower(trim($bestProposed))) {
                    $disagree = true;
                    break;
                }
            }

            if ($disagree) {
                $row = $best['row'];
                $row['reason'] = 'multi_file_conflict';
                $conflicts[] = $row;
                continue;
            }

            if ($best['bucket'] === 'conflicts') {
                $conflicts[] = $best['row'];
            } elseif ($best['bucket'] === 'skipped') {
                $skipped[] = $best['row'];
            } else {
                $fills[] = $best['row'];
            }
        }

        return compact('fills', 'conflicts', 'skipped');
    }

    /**
     * @param  array<string, mixed>  $file
     */
    protected function fileScore(array $file, string $type): int
    {
        $name = mb_strtolower((string) ($file['original_filename'] ?? ''));
        $score = (int) ($file['file_size'] ?? 0);
        if (str_contains($name, 'updated')) {
            $score += 1_000_000;
        }
        if (str_contains($name, 'signed')) {
            $score += 500_000;
        }
        if (str_contains($name, 'attestation')) {
            $score += 400_000;
        }
        // Prefer PDFs
        if (str_ends_with($name, '.pdf')) {
            $score += 100_000;
        }
        // Prefer primary form names for known types
        if ($type === 'Client Application (signed)' && str_contains($name, 'client') && str_contains($name, 'appli')) {
            $score += 200_000;
        }
        if ($type === 'MDHHS-6200 Medical Needs' && str_contains($name, 'updated')) {
            $score += 250_000;
        }
        if ($type === 'Live-In Attestation' && str_contains($name, 'attestation')) {
            $score += 300_000;
        }

        return $score;
    }

    /**
     * Drop values that contradict the matched chart identity or look like form/agency boilerplate.
     *
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    protected function filterGenuineFields(Model $entity, string $documentType, array $fields): array
    {
        if ($fields === []) {
            return [];
        }

        // If the PDF names a different person than the matched chart, keep only non-identity fields
        // (or discard entirely for ID/Insurance Card docs).
        if ($entity instanceof Client) {
            $chartFirst = mb_strtolower(trim((string) $entity->first_name));
            $chartLast = mb_strtolower(trim((string) $entity->last_name));
            $pdfFirst = mb_strtolower(trim((string) ($fields['first_name'] ?? '')));
            $pdfLast = mb_strtolower(trim((string) ($fields['last_name'] ?? '')));
            // Haidar ≈ Haider (and compound last names like "Haider Ahmad").
            $lastMatches = $pdfLast !== '' && $chartLast !== '' && (
                $pdfLast === $chartLast
                || levenshtein($pdfLast, $chartLast) <= 2
                || $this->compoundLastNameClose($pdfLast, $chartLast)
            );
            $firstClose = $pdfFirst !== '' && $chartFirst !== '' && (
                $pdfFirst === $chartFirst
                || levenshtein($pdfFirst, $chartFirst) <= 2
                || str_starts_with($chartFirst, $pdfFirst)
                || str_starts_with($pdfFirst, $chartFirst)
            );
            $nameConflict = $pdfFirst !== '' && $pdfLast !== ''
                && $chartFirst !== '' && $chartLast !== ''
                && ($pdfFirst !== $chartFirst || $pdfLast !== $chartLast);
            // OCR often misreads one letter on Molina cards (ANAL/AMAL, HAIDAR/HAIDER).
            // Keep Member ID when the last name is close and the first name is close.
            $hardNameConflict = $nameConflict && ! ($lastMatches && $firstClose);

            $chartDob = $entity->dob?->format('Y-m-d');
            $pdfDob = isset($fields['dob']) ? (string) $fields['dob'] : '';
            $dobConflict = $chartDob && $pdfDob !== '' && $pdfDob !== $chartDob;

            if (in_array($documentType, ['ID', 'Insurance Card'], true) && ($hardNameConflict || $dobConflict)) {
                // ID/Medicaid cards that don't match this client are not trustworthy for demographics.
                return array_filter(
                    $fields,
                    fn ($v, $k) => $k === 'member_id' && ! $hardNameConflict,
                    ARRAY_FILTER_USE_BOTH
                );
            }

            if ($nameConflict) {
                unset($fields['first_name'], $fields['last_name'], $fields['dob'], $fields['ssn'], $fields['gender']);
            }
            if ($dobConflict) {
                unset($fields['dob']);
            }

            // Agency / office emails on applications are not the client's email.
            if (! empty($fields['email']) && $this->looksLikeAgencyEmail((string) $fields['email'], $entity)) {
                unset($fields['email']);
            }
            if (! empty($fields['emergency_email']) && $this->looksLikeAgencyEmail((string) $fields['emergency_email'], $entity)) {
                unset($fields['emergency_email']);
            }

            // Prefer not to overwrite a confirmed chart address with a contradictory ID address
            // when the ID already failed identity checks above.
        }

        return $fields;
    }

    /** True when compound last names match aside from 1–2 letter OCR slips (Haidar Ahmad ≈ Haider Ahmad). */
    protected function compoundLastNameClose(string $a, string $b): bool
    {
        $aParts = array_values(array_filter(preg_split('/\s+/', $a) ?: []));
        $bParts = array_values(array_filter(preg_split('/\s+/', $b) ?: []));
        if ($aParts === [] || $bParts === [] || count($aParts) !== count($bParts)) {
            return false;
        }
        foreach ($aParts as $i => $part) {
            $other = $bParts[$i] ?? '';
            if ($part === $other) {
                continue;
            }
            if ($part === '' || $other === '' || levenshtein($part, $other) > 2) {
                return false;
            }
        }

        return true;
    }

    protected function looksLikeAgencyEmail(string $email, Client $client): bool
    {
        $email = mb_strtolower(trim($email));
        if ($email === '' || ! str_contains($email, '@')) {
            return true;
        }
        $domain = substr($email, (int) strpos($email, '@') + 1);
        $agencyHints = [
            'supportivesolutions', 'valoracares', 'valora', 'homecare', 'home-care',
            'agency', 'office', 'info@', 'admin@', 'billing@', 'intake@',
        ];
        foreach ($agencyHints as $hint) {
            if (str_contains($email, $hint) || str_contains($domain, $hint)) {
                return true;
            }
        }
        // Generic shared mailboxes
        if (preg_match('/^(info|admin|office|billing|intake|contact|hello)@/', $email)) {
            return true;
        }

        return false;
    }

    /**
     * @param  array{entity_type: ?string, entity_id: ?int}  $match
     */
    protected function resolveEntity(array $match): ?Model
    {
        $type = $match['entity_type'] ?? null;
        $id = $match['entity_id'] ?? null;
        if (! $type || ! $id) {
            return null;
        }
        if ($type === Client::class || str_ends_with((string) $type, '\\Client')) {
            return Client::withoutGlobalScopes()->find($id);
        }
        if ($type === Employee::class || str_ends_with((string) $type, '\\Employee')) {
            return Employee::withoutGlobalScopes()->find($id);
        }

        return null;
    }
}
