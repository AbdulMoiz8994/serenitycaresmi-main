<?php

namespace App\Services\DocumentMigration;

use App\Support\DocumentMigrationNormalizer;
use PhpOffice\PhpSpreadsheet\IOFactory;

class DocumentMigrationExcelParser
{
    /**
     * List workbook sheets with inferred role metadata for the inspect UI.
     *
     * @return list<array{name: string, role: ?string, rows: int, default_checked: bool, selectable: bool, label: string}>
     */
    public function listSheets(string $absolutePath): array
    {
        if (! is_file($absolutePath)) {
            throw new \InvalidArgumentException('Excel file not found.');
        }

        $reader = IOFactory::createReaderForFile($absolutePath);
        $reader->setReadDataOnly(true);
        $spreadsheet = $reader->load($absolutePath);

        $out = [];
        foreach ($spreadsheet->getWorksheetIterator() as $sheet) {
            $name = (string) $sheet->getTitle();
            $role = $this->classifySheetRole($name);
            // Count only rows with real identity — Excel template formula rows inflate getHighestDataRow().
            $rows = $role !== null
                ? count($this->sheetAssociative($spreadsheet, $name))
                : max(0, (int) $sheet->getHighestDataRow() - 1);
            $selectable = $role !== null;
            $out[] = [
                'name' => $name,
                'role' => $role,
                'rows' => $rows,
                'default_checked' => $role === 'clients_active',
                'selectable' => $selectable,
                'label' => $this->roleLabel($role, $name),
            ];
        }

        $spreadsheet->disconnectWorksheets();
        unset($spreadsheet);

        return $out;
    }

    public function classifySheetRole(string $name): ?string
    {
        $configured = config('document_migration.people_sheets', []);
        foreach ($configured as $role => $configuredName) {
            if (strcasecmp($name, (string) $configuredName) === 0) {
                return (string) $role;
            }
        }

        $fold = strtolower(preg_replace('/[^a-z0-9]+/i', ' ', $name) ?? '');
        $fold = trim(preg_replace('/\s+/', ' ', $fold) ?? '');

        if (str_contains($fold, 'assignment')) {
            return 'assignments';
        }
        if (str_contains($fold, 'pending') && str_contains($fold, 'intake')) {
            return 'pending_intake';
        }
        if (str_contains($fold, 'caregiver') && str_contains($fold, 'status')) {
            return 'caregiver_status';
        }
        if (str_contains($fold, 'client') && str_contains($fold, 'status')) {
            return 'client_status';
        }
        if ((str_contains($fold, 'client') && str_contains($fold, 'active'))
            || $fold === 'clients active'
            || $fold === 'client active') {
            return 'clients_active';
        }
        if (str_contains($fold, 'caregiver') || str_contains($fold, 'employee')) {
            return 'caregivers';
        }

        return null;
    }

    public function roleLabel(?string $role, string $sheetName): string
    {
        return match ($role) {
            'clients_active' => 'Clients — Active',
            'client_status' => 'Clients — Status',
            'pending_intake' => 'Pending intake',
            'caregivers' => 'Caregivers',
            'caregiver_status' => 'Caregivers — Status',
            'assignments' => 'Assignments',
            default => $sheetName.' (unsupported)',
        };
    }

    /**
     * @param  list<string>|null  $selectedSheetNames  null = all supported sheets present
     * @return array{
     *   clients: list<array<string, mixed>>,
     *   caregivers: list<array<string, mixed>>,
     *   assignments: list<array<string, mixed>>
     * }
     */
    public function parse(string $absolutePath, ?array $selectedSheetNames = null, string $statusMode = 'active'): array
    {
        if (! is_file($absolutePath)) {
            throw new \InvalidArgumentException('Excel file not found.');
        }

        $statusMode = $this->normalizeStatusMode($statusMode);

        $reader = IOFactory::createReaderForFile($absolutePath);
        $reader->setReadDataOnly(true);
        $spreadsheet = $reader->load($absolutePath);

        $sheetMeta = [];
        foreach ($spreadsheet->getWorksheetIterator() as $sheet) {
            $name = (string) $sheet->getTitle();
            $role = $this->classifySheetRole($name);
            if ($role === null) {
                continue;
            }
            $sheetMeta[$name] = $role;
        }

        if ($selectedSheetNames === null) {
            $selectedSheetNames = array_keys($sheetMeta);
        } else {
            $selectedSheetNames = array_values(array_filter(
                $selectedSheetNames,
                fn ($n) => is_string($n) && isset($sheetMeta[$n])
            ));
        }

        $selectedRoles = [];
        foreach ($selectedSheetNames as $name) {
            $selectedRoles[$sheetMeta[$name]] = $name;
        }

        $clients = [];
        $caregivers = [];
        $assignments = [];

        $wantClients = isset($selectedRoles['clients_active'])
            || isset($selectedRoles['client_status'])
            || isset($selectedRoles['pending_intake']);
        $wantCaregivers = isset($selectedRoles['caregivers'])
            || isset($selectedRoles['caregiver_status']);
        $wantAssignments = isset($selectedRoles['assignments']);

        if ($wantClients) {
            $active = isset($selectedRoles['clients_active'])
                ? $this->sheetAssociative($spreadsheet, $selectedRoles['clients_active'])
                : [];
            $status = isset($selectedRoles['client_status'])
                ? $this->sheetAssociative($spreadsheet, $selectedRoles['client_status'])
                : [];
            $pending = isset($selectedRoles['pending_intake'])
                ? $this->sheetAssociative($spreadsheet, $selectedRoles['pending_intake'])
                : [];

            // Active-only: never pull pending intake sheet (avoids accidental Pending rows).
            if ($statusMode === 'active') {
                $pending = [];
            }

            // Pending intake rows often lack a status column — stamp them Pending.
            foreach ($pending as &$pendingRow) {
                if (trim((string) ($pendingRow['status'] ?? $pendingRow['client_status'] ?? '')) === '') {
                    $pendingRow['status'] = 'Pending';
                }
            }
            unset($pendingRow);

            foreach ($this->mergeClients($active, $status, $pending) as $row) {
                if ($this->passesStatusFilter($row['excel_status'] ?? null, $statusMode, 'client')) {
                    $clients[] = $row;
                }
            }
        }

        if ($wantCaregivers) {
            $cg = isset($selectedRoles['caregivers'])
                ? $this->sheetAssociative($spreadsheet, $selectedRoles['caregivers'])
                : [];
            $cgStatus = isset($selectedRoles['caregiver_status'])
                ? $this->sheetAssociative($spreadsheet, $selectedRoles['caregiver_status'])
                : [];

            foreach ($this->mergeCaregivers($cg, $cgStatus) as $row) {
                if ($this->passesStatusFilter($row['excel_status'] ?? null, $statusMode, 'caregiver')) {
                    $caregivers[] = $row;
                }
            }
        }

        if ($wantAssignments) {
            $assignmentRows = $this->sheetAssociative($spreadsheet, $selectedRoles['assignments']);
            foreach ($this->expandAssignments($assignmentRows, $statusMode) as $person) {
                if (($person['entity_type'] ?? '') === 'caregiver') {
                    $caregivers[] = $person;
                } else {
                    $clients[] = $person;
                }
            }
            $assignments = $this->assignmentPairs($assignmentRows, $statusMode);
        }

        $spreadsheet->disconnectWorksheets();
        unset($spreadsheet);

        $clients = $this->dedupePeople($clients);
        $caregivers = $this->dedupePeople($caregivers);

        return [
            'clients' => $clients,
            'caregivers' => $caregivers,
            'assignments' => $this->enrichAssignmentPairs($assignments, $clients, $caregivers),
        ];
    }

    /**
     * Fill blank names on assignment pairs from the Clients / Caregivers sheets.
     *
     * @param  list<array<string, mixed>>  $assignments
     * @param  list<array<string, mixed>>  $clients
     * @param  list<array<string, mixed>>  $caregivers
     * @return list<array<string, mixed>>
     */
    protected function enrichAssignmentPairs(array $assignments, array $clients, array $caregivers): array
    {
        $clientsByKey = [];
        foreach ($clients as $c) {
            $key = trim((string) ($c['excel_key'] ?? ''));
            if ($key !== '') {
                $clientsByKey[strtolower($key)] = $c;
            }
        }
        $caregiversByKey = [];
        foreach ($caregivers as $c) {
            $key = trim((string) ($c['excel_key'] ?? ''));
            if ($key !== '') {
                $caregiversByKey[strtolower($key)] = $c;
            }
        }

        foreach ($assignments as &$pair) {
            $ck = strtolower(trim((string) ($pair['client_key'] ?? '')));
            if ($ck !== '' && isset($clientsByKey[$ck])) {
                $c = $clientsByKey[$ck];
                if (($pair['client_first_name'] ?? '') === '') {
                    $pair['client_first_name'] = $c['first_name'] ?? '';
                }
                if (($pair['client_last_name'] ?? '') === '') {
                    $pair['client_last_name'] = $c['last_name'] ?? '';
                }
                if (($pair['client_normalized'] ?? '') === '') {
                    $pair['client_normalized'] = $c['normalized_name']
                        ?? DocumentMigrationNormalizer::name($pair['client_first_name'], $pair['client_last_name']);
                }
            }

            $gk = strtolower(trim((string) ($pair['caregiver_key'] ?? '')));
            if ($gk !== '' && isset($caregiversByKey[$gk])) {
                $g = $caregiversByKey[$gk];
                if (($pair['caregiver_first_name'] ?? '') === '') {
                    $pair['caregiver_first_name'] = $g['first_name'] ?? '';
                }
                if (($pair['caregiver_last_name'] ?? '') === '') {
                    $pair['caregiver_last_name'] = $g['last_name'] ?? '';
                }
                if (($pair['caregiver_normalized'] ?? '') === '') {
                    $pair['caregiver_normalized'] = $g['normalized_name']
                        ?? DocumentMigrationNormalizer::name($pair['caregiver_first_name'], $pair['caregiver_last_name']);
                }
            }
        }
        unset($pair);

        return $assignments;
    }

    /**
     * @return list<string>
     */
    public static function allowedStatusModes(): array
    {
        return ['active', 'pending', 'on_hold', 'denied', 'discharged', 'deceased', 'active_pending', 'all'];
    }

    public function normalizeStatusMode(string $statusMode): string
    {
        $mode = strtolower(trim($statusMode));

        return in_array($mode, self::allowedStatusModes(), true) ? $mode : 'active';
    }

    /**
     * Map Excel / Smartsheet status text to a client-list bucket.
     */
    public function categorizeStatus(?string $status): string
    {
        $s = strtolower(trim((string) $status));
        if ($s === '') {
            return 'unknown';
        }
        if (str_contains($s, 'deceased') || str_contains($s, 'death') || preg_match('/\bdod\b/', $s)) {
            return 'deceased';
        }
        if (str_contains($s, 'discharge') || preg_match('/\bdc\b/', $s) || str_contains($s, 'terminat') || str_contains($s, 'ended') || str_contains($s, 'inactive')) {
            return 'discharged';
        }
        if (str_contains($s, 'denied') || str_contains($s, 'reject')) {
            return 'denied';
        }
        if (str_contains($s, 'hold')) {
            return 'on_hold';
        }
        if (str_contains($s, 'pending') || str_contains($s, 'intake') || str_contains($s, 'awaiting')) {
            return 'pending';
        }
        if (str_contains($s, 'active') || str_contains($s, 'approved')) {
            return 'active';
        }

        return 'other';
    }

    protected function passesStatusFilter(?string $status, string $statusMode, string $_kind = 'client'): bool
    {
        $statusMode = $this->normalizeStatusMode($statusMode);
        $cat = $this->categorizeStatus($status);

        // Blank status (typical Clients_Active / Caregivers rows) counts as active cohort.
        if ($cat === 'unknown') {
            return in_array($statusMode, ['active', 'active_pending', 'all'], true);
        }

        return match ($statusMode) {
            'active' => $cat === 'active',
            'pending' => $cat === 'pending',
            'on_hold' => $cat === 'on_hold',
            'denied' => $cat === 'denied',
            'discharged' => $cat === 'discharged',
            'deceased' => $cat === 'deceased',
            'active_pending' => in_array($cat, ['active', 'pending'], true),
            'all' => true,
            default => $cat === 'active',
        };
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    protected function expandAssignments(array $rows, string $statusMode): array
    {
        $people = [];
        foreach ($this->normalizedAssignmentRows($rows, $statusMode) as $pair) {
            if (($pair['client_key'] ?? '') !== '' || ($pair['client_first_name'] ?? '') !== '' || ($pair['client_last_name'] ?? '') !== '') {
                $people[] = $this->normalizeClientRow(
                    ($pair['client_key'] ?? '') !== ''
                        ? $pair['client_key']
                        : 'asn-client-'.md5(($pair['client_first_name'] ?? '').'|'.($pair['client_last_name'] ?? '').'|'.($pair['_row'] ?? '')),
                    array_merge($pair['raw'] ?? [], [
                        'first_name' => $pair['client_first_name'] ?? '',
                        'last_name' => $pair['client_last_name'] ?? '',
                        'status' => $pair['status'] ?? 'Active',
                        'client_key' => $pair['client_key'] ?? '',
                    ])
                );
            }

            if (($pair['caregiver_key'] ?? '') !== '' || ($pair['caregiver_first_name'] ?? '') !== '' || ($pair['caregiver_last_name'] ?? '') !== '') {
                $people[] = $this->normalizeCaregiverRow(
                    ($pair['caregiver_key'] ?? '') !== ''
                        ? $pair['caregiver_key']
                        : 'asn-cg-'.md5(($pair['caregiver_first_name'] ?? '').'|'.($pair['caregiver_last_name'] ?? '').'|'.($pair['_row'] ?? '')),
                    array_merge($pair['raw'] ?? [], [
                        'first_name' => $pair['caregiver_first_name'] ?? '',
                        'last_name' => $pair['caregiver_last_name'] ?? '',
                        'status' => $pair['status'] ?? 'Active',
                        'caregiver_key' => $pair['caregiver_key'] ?? '',
                        'champs_provider_id' => ($pair['raw']['champs_provider_id'] ?? null),
                    ])
                );
            }
        }

        return $people;
    }

    /**
     * Client↔caregiver pairs from the Assignments sheet (used to create Valora assignments).
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    protected function assignmentPairs(array $rows, string $statusMode): array
    {
        $pairs = [];
        foreach ($this->normalizedAssignmentRows($rows, $statusMode) as $pair) {
            unset($pair['raw']);
            if (
                (($pair['client_key'] ?? '') === '' && ($pair['client_normalized'] ?? '') === '')
                || (($pair['caregiver_key'] ?? '') === '' && ($pair['caregiver_normalized'] ?? '') === '')
            ) {
                continue;
            }
            $pairs[] = $pair;
        }

        return $pairs;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    protected function normalizedAssignmentRows(array $rows, string $statusMode): array
    {
        $out = [];
        foreach ($rows as $row) {
            $status = trim((string) ($row['status'] ?? $row['assignment_status'] ?? ''));
            if (! $this->passesStatusFilter($status !== '' ? $status : 'Active', $statusMode, 'client')) {
                continue;
            }

            $clientKey = trim((string) ($row['client_key'] ?? $row['client id'] ?? $row['client_id'] ?? ''));
            $cgKey = trim((string) ($row['caregiver_key'] ?? $row['caregiver id'] ?? $row['caregiver_id'] ?? ''));

            $clientFirst = trim((string) ($row['client_first_name'] ?? $row['client first name'] ?? ''));
            $clientLast = trim((string) ($row['client_last_name'] ?? $row['client last name'] ?? ''));
            if ($clientFirst === '' && $clientLast === '' && ! empty($row['client_name'] ?? $row['client'] ?? null)) {
                [$clientFirst, $clientLast] = $this->splitName((string) ($row['client_name'] ?? $row['client']));
            }

            $cgFirst = trim((string) ($row['caregiver_first_name'] ?? $row['caregiver first name'] ?? ''));
            $cgLast = trim((string) ($row['caregiver_last_name'] ?? $row['caregiver last name'] ?? ''));
            if ($cgFirst === '' && $cgLast === '' && ! empty($row['caregiver_name'] ?? $row['caregiver'] ?? null)) {
                [$cgFirst, $cgLast] = $this->splitName((string) ($row['caregiver_name'] ?? $row['caregiver']));
            }

            $out[] = [
                'client_key' => $clientKey,
                'caregiver_key' => $cgKey,
                'client_first_name' => $clientFirst,
                'client_last_name' => $clientLast,
                'caregiver_first_name' => $cgFirst,
                'caregiver_last_name' => $cgLast,
                'client_normalized' => DocumentMigrationNormalizer::name($clientFirst, $clientLast),
                'caregiver_normalized' => DocumentMigrationNormalizer::name($cgFirst, $cgLast),
                'status' => $status !== '' ? $status : 'Active',
                'relationship' => trim((string) ($row['relationship'] ?? $row['relation'] ?? '')) ?: null,
                'assigned_since' => trim((string) ($row['assigned_since'] ?? $row['start_date'] ?? $row['effective_date'] ?? '')) ?: null,
                '_row' => $row['_row'] ?? null,
                'raw' => $row,
            ];
        }

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $people
     * @return list<array<string, mixed>>
     */
    protected function dedupePeople(array $people): array
    {
        $byKey = [];
        foreach ($people as $person) {
            $key = ($person['entity_type'] ?? '').'|'.($person['excel_key'] ?? '');
            if ($key === '|') {
                $key = md5(json_encode($person) ?: uniqid('', true));
            }
            if (! isset($byKey[$key]) || $this->personIdentityScore($person) >= $this->personIdentityScore($byKey[$key])) {
                $byKey[$key] = isset($byKey[$key])
                    ? $this->mergePersonRows($byKey[$key], $person)
                    : $person;
            } else {
                $byKey[$key] = $this->mergePersonRows($person, $byKey[$key]);
            }
        }

        return array_values($byKey);
    }

    /**
     * @param  array<string, mixed>  $person
     */
    protected function personIdentityScore(array $person): int
    {
        $score = 0;
        foreach (['first_name', 'last_name', 'dob', 'medicaid_id', 'phone_normalized', 'email_normalized', 'champs_provider_id'] as $field) {
            if (trim((string) ($person[$field] ?? '')) !== '') {
                $score += $field === 'first_name' || $field === 'last_name' ? 3 : 1;
            }
        }

        return $score;
    }

    /**
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $overlay
     * @return array<string, mixed>
     */
    protected function mergePersonRows(array $base, array $overlay): array
    {
        foreach ($overlay as $key => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            if (! array_key_exists($key, $base) || $base[$key] === null || $base[$key] === '') {
                $base[$key] = $value;
            }
        }

        return $base;
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function sheetAssociative($spreadsheet, string $name): array
    {
        $sheet = $spreadsheet->getSheetByName($name);
        if (! $sheet) {
            return [];
        }

        $rows = $sheet->toArray(null, false, false, false);
        if ($rows === [] || $rows === null) {
            return [];
        }

        $headers = array_map(fn ($h) => strtolower(trim((string) $h)), array_shift($rows) ?? []);
        $out = [];
        foreach ($rows as $i => $row) {
            if (! is_array($row)) {
                continue;
            }
            $assoc = [];
            foreach ($headers as $idx => $header) {
                if ($header === '') {
                    continue;
                }
                $assoc[$header] = $this->cellValue($row[$idx] ?? null);
            }

            // Skip example seed rows and blank template rows that only contain formulas.
            $key = (string) ($assoc['client_key'] ?? $assoc['caregiver_key'] ?? '');
            if (str_starts_with(strtoupper($key), 'EX-')) {
                continue;
            }
            if (! $this->rowHasPersonIdentity($assoc)) {
                continue;
            }

            $assoc['_sheet'] = $name;
            $assoc['_row'] = $i + 2; // header is row 1
            $out[] = $assoc;
        }

        return $out;
    }

    /**
     * Normalize a spreadsheet cell. Formula text ("=IF(...)") is treated as empty so
     * pre-filled Smartsheet template rows are not counted as people.
     */
    protected function cellValue(mixed $value): mixed
    {
        if ($value === null) {
            return null;
        }
        if (is_string($value)) {
            $trim = trim($value);
            if ($trim === '' || str_starts_with($trim, '=')) {
                return null;
            }

            return $trim;
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    protected function rowHasPersonIdentity(array $row): bool
    {
        foreach (['client_key', 'caregiver_key', 'medicaid_id', 'medicare_id', 'champs_provider_id'] as $field) {
            if (trim((string) ($row[$field] ?? '')) !== '') {
                return true;
            }
        }

        $first = trim((string) ($row['first_name'] ?? ''));
        $last = trim((string) ($row['last_name'] ?? ''));
        if ($first !== '' || $last !== '') {
            return true;
        }

        foreach (['client_name', 'caregiver_name', 'client', 'caregiver', 'name_as_in_smartsheet'] as $field) {
            if (trim((string) ($row[$field] ?? '')) !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<array<string, mixed>>  $active
     * @param  list<array<string, mixed>>  $status
     * @param  list<array<string, mixed>>  $pending
     * @return list<array<string, mixed>>
     */
    protected function mergeClients(array $active, array $status, array $pending): array
    {
        $byKey = [];

        // Active first, then Status / Pending so Client_Status (and stamped Pending) win over blank/Active rows.
        foreach (array_merge($active, $status, $pending) as $row) {
            $key = trim((string) ($row['client_key'] ?? ''));
            if ($key === '') {
                $key = 'anon-'.md5(($row['first_name'] ?? '').'|'.($row['last_name'] ?? '').'|'.($row['dob'] ?? '').'|'.($row['_row'] ?? ''));
            }
            $existing = $byKey[$key] ?? [];
            $merged = array_merge($existing, array_filter($row, fn ($v) => $v !== null && $v !== ''));
            // Prefer explicit status field when present
            $statusValue = $row['status'] ?? $row['client_status'] ?? $existing['status'] ?? $existing['client_status'] ?? null;
            if ($statusValue !== null && $statusValue !== '') {
                $merged['status'] = $statusValue;
            }
            $byKey[$key] = $merged;
        }

        $people = [];
        foreach ($byKey as $excelKey => $row) {
            $people[] = $this->normalizeClientRow($excelKey, $row);
        }

        return $people;
    }

    /**
     * @param  list<array<string, mixed>>  $caregivers
     * @param  list<array<string, mixed>>  $status
     * @return list<array<string, mixed>>
     */
    protected function mergeCaregivers(array $caregivers, array $status): array
    {
        $byKey = [];
        foreach (array_merge($status, $caregivers) as $row) {
            $key = trim((string) ($row['caregiver_key'] ?? ''));
            if ($key === '') {
                $key = 'anon-'.md5(($row['first_name'] ?? '').'|'.($row['last_name'] ?? '').'|'.($row['_row'] ?? ''));
            }
            $existing = $byKey[$key] ?? [];
            $merged = array_merge($existing, array_filter($row, fn ($v) => $v !== null && $v !== ''));
            $statusValue = $row['status'] ?? $existing['status'] ?? null;
            if ($statusValue !== null && $statusValue !== '') {
                $merged['status'] = $statusValue;
            }
            $byKey[$key] = $merged;
        }

        $people = [];
        foreach ($byKey as $excelKey => $row) {
            $people[] = $this->normalizeCaregiverRow($excelKey, $row);
        }

        return $people;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function normalizeClientRow(string $excelKey, array $row): array
    {
        $first = trim((string) ($row['first_name'] ?? ''));
        $last = trim((string) ($row['last_name'] ?? ''));
        if ($first === '' && $last === '' && ! empty($row['client_name'])) {
            [$first, $last] = $this->splitName((string) $row['client_name']);
        }

        return [
            'entity_type' => 'client',
            'excel_key' => $excelKey,
            'source_sheet' => $row['_sheet'] ?? null,
            'source_excel_row' => $row['_row'] ?? null,
            'first_name' => $first,
            'last_name' => $last,
            'normalized_name' => DocumentMigrationNormalizer::name($first, $last),
            'dob' => DocumentMigrationNormalizer::dob($row['dob'] ?? null),
            'phone_normalized' => DocumentMigrationNormalizer::phone($row['phone'] ?? null),
            'email_normalized' => DocumentMigrationNormalizer::email($row['email'] ?? null),
            'medicaid_id' => DocumentMigrationNormalizer::id($row['medicaid_id'] ?? null),
            'medicare_id' => DocumentMigrationNormalizer::id($row['medicare_id'] ?? null),
            'champs_provider_id' => null,
            'excel_status' => trim((string) ($row['status'] ?? $row['client_status'] ?? '')) ?: null,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function normalizeCaregiverRow(string $excelKey, array $row): array
    {
        $first = trim((string) ($row['first_name'] ?? ''));
        $last = trim((string) ($row['last_name'] ?? ''));
        if ($first === '' && $last === '' && ! empty($row['name_as_in_smartsheet'])) {
            $name = explode('|', (string) $row['name_as_in_smartsheet'])[0];
            [$first, $last] = $this->splitName($name);
        }

        return [
            'entity_type' => 'caregiver',
            'excel_key' => $excelKey,
            'source_sheet' => $row['_sheet'] ?? null,
            'source_excel_row' => $row['_row'] ?? null,
            'first_name' => $first,
            'last_name' => $last,
            'normalized_name' => DocumentMigrationNormalizer::name($first, $last),
            'dob' => DocumentMigrationNormalizer::dob($row['dob'] ?? null),
            'phone_normalized' => DocumentMigrationNormalizer::phone($row['phone'] ?? null),
            'email_normalized' => DocumentMigrationNormalizer::email($row['email'] ?? null),
            'medicaid_id' => null,
            'medicare_id' => null,
            'champs_provider_id' => DocumentMigrationNormalizer::id($row['champs_provider_id'] ?? null),
            'excel_status' => trim((string) ($row['status'] ?? '')) ?: null,
        ];
    }

    /**
     * @return array{0: string, 1: string}
     */
    protected function splitName(string $name): array
    {
        $name = trim(preg_replace('/\s+/', ' ', $name) ?? '');
        if ($name === '') {
            return ['', ''];
        }
        if (str_contains($name, ',')) {
            [$last, $first] = array_map('trim', explode(',', $name, 2));

            return [$first, $last];
        }
        $parts = explode(' ', $name);
        if (count($parts) === 1) {
            return [$parts[0], ''];
        }
        $last = array_pop($parts);

        return [implode(' ', $parts), $last];
    }
}
