<?php

namespace App\Services\HHA;

use App\Models\Employee;
use App\Models\Organization;
use App\Models\Schedule;
use App\Services\VisitReportService;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Pushes local EVV visits and caregiver records to HHAeXchange when connected.
 */
class HHASyncService
{
    public function __construct(
        protected HHAExchangeClient $client,
        protected VisitReportService $visitReports,
    ) {}

    /**
     * @return array{synced: int, skipped: int, failed: int, pending?: int}
     */
    public function syncPendingVisits(?int $organizationId = null, int $limit = 50): array
    {
        $counts = ['synced' => 0, 'skipped' => 0, 'failed' => 0, 'pending' => 0];

        if (! $this->client->isConnected()) {
            return $counts;
        }

        $schedules = Schedule::withoutGlobalScopes()
            ->with(['client', 'employee', 'organization'])
            ->when($organizationId, fn ($q) => $q->where('organization_id', $organizationId))
            ->where(function ($query) {
                $query->where(function ($completed) {
                    $completed->where('status', Schedule::STATUS_COMPLETED)
                        ->whereNotNull('actual_clock_in')->whereNotNull('actual_clock_out');
                })->orWhereNotNull('metadata->hha_export->transaction_id')
                    ->orWhere('metadata->hha_export->status', 'synced');
            })
            ->lazyById(200)
            ->filter(fn (Schedule $schedule) => $this->shouldSyncVisit($schedule))
            ->take($limit);

        foreach ($schedules as $schedule) {
            $result = $this->syncVisit($schedule);

            if ($result === 'synced') {
                $counts['synced']++;
            } elseif ($result === 'pending') {
                $counts['pending']++;
            } elseif ($result === 'failed') {
                $counts['failed']++;
            } else {
                $counts['skipped']++;
            }
        }

        return $counts;
    }

    /**
     * @return array{synced: int, skipped: int, failed: int}
     */
    public function syncCaregivers(?int $organizationId = null, int $limit = 50): array
    {
        $counts = ['synced' => 0, 'skipped' => 0, 'failed' => 0];

        if (! $this->client->isConnected()) {
            return $counts;
        }

        $employees = Employee::withoutGlobalScopes()
            ->with('organization')
            ->when($organizationId, fn ($q) => $q->where('organization_id', $organizationId))
            ->where('position', 'Caregiver')
            ->where(function ($q) {
                $q->whereNull('evv_exempt')->orWhere('evv_exempt', false);
            })
            ->orderBy('id')
            ->limit($limit * 2)
            ->get()
            ->filter(fn (Employee $employee) => ! $this->caregiverAlreadySynced($employee))
            ->take($limit);

        foreach ($employees as $employee) {
            $result = $this->syncCaregiver($employee);

            if ($result === 'synced') {
                $counts['synced']++;
            } elseif ($result === 'failed') {
                $counts['failed']++;
            } else {
                $counts['skipped']++;
            }
        }

        return $counts;
    }

    /** @return 'synced'|'skipped'|'failed'|'pending' */
    public function syncVisit(Schedule $schedule): string
    {
        if (! $this->client->isConnected()) {
            return 'skipped';
        }

        // Clock-out and the scheduler may export the same visit concurrently.
        // Refresh inside a shared lock so the second caller polls the saved
        // transaction instead of posting a second visit.
        // Each of caregiver/export/poll may retry one 401 and refresh OAuth
        // (including its Basic-auth fallback): up to 12 HTTP timeouts.
        $ttl = max(180, (int) config('hha.timeout', 30) * 12 + 60);

        return Cache::lock('hha.visit.'.$schedule->id, $ttl)->get(function () use ($schedule) {
            $schedule->refresh();
            if (! $this->shouldSyncVisit($schedule)) {
                return 'skipped';
            }

            $export = $schedule->metadata['hha_export'] ?? [];
            if (filled($export['transaction_id'] ?? null)) {
                return $this->pollVisitTransaction($schedule, $export);
            }

            // A legacy 'synced' record with no transaction/confirmation cannot
            // safely be posted again: its remote outcome needs human review.
            if (($export['status'] ?? null) === 'synced') {
                Log::warning('HHAeXchange legacy accepted visit missing transaction ID; set to needs_review', [
                    'schedule_id' => $schedule->id,
                ]);

                return $this->saveVisitExport($schedule, array_merge($export, [
                    'status' => 'needs_review',
                    'message' => 'Legacy accepted visit has no transaction ID or EVVMSID; reconcile with HHAX before resubmitting.',
                ]));
            }

            $schedule->loadMissing(['client', 'employee', 'organization']);
            if ($schedule->employee) {
                $caregiver = $this->syncCaregiver($schedule->employee);
                if ($caregiver === 'failed') {
                    return 'failed';
                }
            }

            // Save intent BEFORE the network request. A crash/timeout after
            // HHAX accepted the POST must never cause an automatic duplicate.
            $export = [
                'status' => 'needs_review',
                'message' => 'Visit submission outcome is unknown; reconcile with HHAX before resubmitting.',
                'submitted_at' => now()->toIso8601String(),
                'poll_attempts' => 0,
            ];
            $this->saveVisitExport($schedule, $export);

            try {
                $result = $this->client->exportVisit($this->buildVisitBatchPayload([
                    $this->buildVisitPayload($schedule),
                ]));
            } catch (\Throwable $e) {
                Log::warning('HHAeXchange visit export network request failed', [
                    'schedule_id' => $schedule->id,
                    'error' => $e->getMessage(),
                ]);

                return 'failed';
            }

            $accepted = $result['success'] && filled($result['transaction_id'] ?? null);
            if (! $accepted) {
                Log::warning('HHAeXchange visit export not accepted or missing transaction ID; set to needs_review', [
                    'schedule_id' => $schedule->id,
                    'message' => $result['message'] ?? null,
                ]);
            }

            $export = array_merge($export, [
                'status' => $accepted ? 'pending' : 'needs_review',
                'external_id' => $result['external_id'] ?? null,
                'transaction_id' => $result['transaction_id'] ?? null,
                'evvmsid' => null,
                'message' => $accepted ? null : ($result['message'] ?: 'HHAX did not return a transaction ID; review before resubmitting.'),
                'http_status' => $result['http_status'] ?? null,
            ]);
            $this->saveVisitExport($schedule, $export);

            return $accepted ? $this->pollVisitTransaction($schedule, $export) : 'failed';
        }) ?: 'skipped';
    }

    /** @return 'synced'|'failed'|'pending' */
    protected function pollVisitTransaction(Schedule $schedule, array $export): string
    {
        $attempts = (int) ($export['poll_attempts'] ?? 0) + 1;
        $export['poll_attempts'] = $attempts;
        $export['last_polled_at'] = now()->toIso8601String();
        unset($export['synced_at']);
        $export['evvmsid'] = null;

        try {
            $result = $this->client->getTransaction((string) $export['transaction_id']);
            $confirmed = $result['success'] && filled($result['evvmsid'] ?? null);
            $export['status'] = $confirmed ? 'synced' : (($result['status'] ?? '') === 'rejected' ? 'rejected' : 'pending');
            $export['message'] = $result['message'] ?? null;
            $export['http_status'] = $result['http_status'] ?? null;
            if ($confirmed) {
                $export['evvmsid'] = $result['evvmsid'];
                $export['synced_at'] = now()->toIso8601String();
                Log::info('HHAeXchange visit reconciled as synced', [
                    'schedule_id' => $schedule->id,
                    'transaction_id' => $export['transaction_id'],
                    'evvmsid' => $export['evvmsid'],
                ]);
            } elseif ($export['status'] === 'rejected') {
                Log::warning('HHAeXchange visit reconciled as rejected', [
                    'schedule_id' => $schedule->id,
                    'transaction_id' => $export['transaction_id'],
                    'message' => $export['message'],
                ]);
            }
        } catch (\Throwable $e) {
            $export['status'] = 'pending';
            $export['message'] = 'Transaction status is temporarily unavailable; the saved transaction will be polled again.';
            Log::warning('HHAeXchange visit poll failed temporarily', [
                'schedule_id' => $schedule->id,
                'transaction_id' => $export['transaction_id'],
                'error' => $e->getMessage(),
            ]);
        }

        if ($export['status'] === 'pending') {
            if ($attempts >= 24) {
                $export['status'] = 'needs_review';
                $export['message'] = 'Transaction remains unconfirmed after 24 status checks; reconcile with HHAX. No duplicate visit was submitted.';
                Log::warning('HHAeXchange visit unconfirmed after 24 attempts; marked needs_review', [
                    'schedule_id' => $schedule->id,
                    'transaction_id' => $export['transaction_id'],
                ]);
            } else {
                $export['next_poll_at'] = now()->addMinute()->toIso8601String();
            }
        } else {
            unset($export['next_poll_at']);
        }

        return $this->saveVisitExport($schedule, $export);
    }

    protected function saveVisitExport(Schedule $schedule, array $export): string
    {
        $metadata = $schedule->metadata ?? [];
        $metadata['hha_export'] = $export;
        $schedule->forceFill(['metadata' => $metadata])->saveQuietly();

        return match ($export['status']) {
            'synced' => 'synced',
            'pending' => 'pending',
            default => 'failed',
        };
    }

    /** @return 'synced'|'skipped'|'failed' */
    public function syncCaregiver(Employee $employee, ?array $overrides = null): string
    {
        if (! $this->client->isConnected() || $employee->evv_exempt) {
            return 'skipped';
        }

        if ($overrides === null && $this->caregiverAlreadySynced($employee)) {
            return 'skipped';
        }

        $employee->loadMissing('organization');
        $payload = $this->buildCaregiverPayload($employee, $overrides ?? []);
        try {
            $result = $this->client->syncCaregiver($payload);
        } catch (\Throwable) {
            $result = [
                'success' => false,
                'external_id' => null,
                'transaction_id' => null,
                'message' => 'Caregiver sync is temporarily unavailable; a later sync can retry this upsert.',
                'http_status' => null,
            ];
        }

        $metadata = $employee->metadata ?? [];
        if (! is_array($metadata)) {
            $metadata = [];
        }

        $metadata['hha_caregiver'] = [
            'status' => $result['success'] ? 'synced' : 'failed',
            'external_id' => $result['external_id'],
            'transaction_id' => $result['transaction_id'] ?? null,
            'message' => $result['message'],
            'http_status' => $result['http_status'] ?? null,
            'synced_at' => now()->toIso8601String(),
        ];

        $employee->forceFill(['metadata' => $metadata])->saveQuietly();

        return $result['success'] ? 'synced' : 'failed';
    }

    /**
     * @param  list<array<string, mixed>>  $visits
     * @return array{visits: list<array<string, mixed>>}
     */
    public function buildVisitBatchPayload(array $visits): array
    {
        return ['visits' => array_values($visits)];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public function buildVisitPayload(Schedule $schedule, array $overrides = []): array
    {
        $client = $schedule->client;
        $employee = $schedule->employee;
        $organization = $schedule->organization;
        $defaults = config('hha.defaults', []);
        $timezone = (string) ($defaults['timezone'] ?? 'US/Eastern');
        $callType = (string) ($defaults['call_type'] ?? 'Mobile');

        $clockIn = $schedule->actual_clock_in;
        $clockOut = $schedule->actual_clock_out;
        $scheduledStart = $schedule->start_time
            ? $this->combineDateTime($schedule->date, $schedule->start_time)
            : $clockIn;
        $scheduledEnd = $schedule->end_time
            ? $this->combineDateTime($schedule->date, $schedule->end_time)
            : $clockOut;

        $memberId = $client?->member_id ?: (string) ($client?->id ?? '');
        $caregiverExternalId = $employee?->champs_provider_id ?: (string) ($employee?->id ?? $schedule->employee_id);
        $address = $this->serviceAddressForClient($client);

        $payload = [
            'providerTaxId' => $this->providerTaxId($organization),
            'office' => [
                'qualifier' => 'NPI',
                'identifier' => $this->officeNpi($organization),
            ],
            'member' => array_filter([
                'qualifier' => 'MedicaidID',
                'identifier' => (string) $memberId,
                'admissionId' => data_get($client?->metadata ?? [], 'admission_id'),
            ], fn ($value) => filled($value)),
            'caregiver' => [
                'qualifier' => 'ExternalID',
                'identifier' => (string) $caregiverExternalId,
            ],
            'payerId' => (string) (config('hha.payer_id') ?: ''),
            'externalVisitId' => (string) $schedule->id,
            'procedureCode' => $this->procedureCodeForVisit($schedule, $client),
            'timezone' => $timezone,
            'scheduleStartTime' => $this->formatApiDateTime($scheduledStart),
            'scheduleEndTime' => $this->formatApiDateTime($scheduledEnd),
            'visitStartDateTime' => $this->formatApiDateTime($clockIn),
            'visitEndDateTime' => $this->formatApiDateTime($clockOut),
            'timesheetRequired' => true,
            'timesheetApproved' => true,
            'evv' => [
                'clockIn' => array_filter([
                    'callDateTime' => $this->formatApiDateTime($clockIn),
                    'callType' => $callType,
                    'callLatitude' => $schedule->clock_in_latitude !== null ? (float) $schedule->clock_in_latitude : null,
                    'callLongitude' => $schedule->clock_in_longitude !== null ? (float) $schedule->clock_in_longitude : null,
                    'serviceAddress' => $address ?: null,
                ], fn ($value) => $value !== null && $value !== ''),
                'clockOut' => array_filter([
                    'callDateTime' => $this->formatApiDateTime($clockOut),
                    'callType' => $callType,
                    'callLatitude' => $schedule->clock_out_latitude !== null ? (float) $schedule->clock_out_latitude : null,
                    'callLongitude' => $schedule->clock_out_longitude !== null ? (float) $schedule->clock_out_longitude : null,
                    'serviceAddress' => $address ?: null,
                ], fn ($value) => $value !== null && $value !== ''),
            ],
            'missedVisit' => [
                'missed' => false,
                'reasonCode' => '',
                'actionCode' => '',
                'notes' => '',
            ],
        ];

        return array_replace_recursive($payload, $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public function buildCaregiverPayload(Employee $employee, array $overrides = []): array
    {
        $employee->loadMissing('organization');
        $defaults = config('hha.defaults', []);
        $gender = $this->normalizeGender($employee->gender);

        $payload = [
            'providerTaxId' => $this->providerTaxId($employee->organization),
            'qualifier' => 'ExternalID',
            'externalID' => (string) ($employee->champs_provider_id ?: $employee->id),
            'ssn' => (string) ($defaults['ssn'] ?? '999999999'),
            'dateOfBirth' => $employee->date_of_birth?->format('Y-m-d') ?: '1980-01-01',
            'lastName' => (string) $employee->last_name,
            'firstName' => (string) $employee->first_name,
            'gender' => $gender,
            'email' => $employee->email ?: null,
            'phoneNumber' => $this->digitsOnly($employee->phone, 10),
            'type' => (string) ($defaults['caregiver_type'] ?? 'Both'),
            'professionalLicenseNumber' => (string) (
                $employee->champs_provider_id
                ?: ($defaults['professional_license_number'] ?? '999999999999')
            ),
            'hireDate' => $employee->hire_date?->format('Y-m-d')
                ?: (string) ($defaults['hire_date'] ?? '1900-01-02'),
        ];

        // HHAeXchange requires state + ZIP (102023/102024). The chart keeps them in their own
        // columns, so those win; the single address line only fills what they leave out.
        $address = array_filter([
            'city' => trim((string) $employee->city),
            'state' => strtoupper(substr(trim((string) $employee->state), 0, 2)),
            'zipcode' => preg_replace('/\D/', '', (string) $employee->zip_code),
        ], fn ($value) => $value !== '') + $this->parseAddress($employee->address ?? null);
        if ($address !== []) {
            $payload['address'] = $address;
        }

        return array_replace_recursive(array_filter($payload, fn ($value) => $value !== null && $value !== ''), $overrides);
    }

    /**
     * Build a missed-visit payload for Phase 1 Test 6-001.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public function buildMissedVisitPayload(Schedule $schedule, string $reasonCode, string $actionCode, array $overrides = []): array
    {
        $visit = $this->buildVisitPayload($schedule, $overrides);
        $visit['missedVisit'] = [
            'missed' => true,
            'reasonCode' => $reasonCode,
            'actionCode' => $actionCode,
            'notes' => $overrides['missedVisit']['notes'] ?? 'Phase 1 missed visit test',
        ];
        $visit['evv'] = [
            'clockIn' => null,
            'clockOut' => null,
        ];

        return $visit;
    }

    protected function shouldSyncVisit(Schedule $schedule): bool
    {
        $export = $schedule->metadata['hha_export'] ?? [];
        $status = $export['status'] ?? null;
        if (in_array($status, ['rejected', 'needs_review'], true)
            || ($status === 'synced' && filled($export['evvmsid'] ?? null))) {
            return false;
        }

        if (filled($export['next_poll_at'] ?? null)
            && \Carbon\Carbon::parse($export['next_poll_at'])->isFuture()) {
            return false;
        }

        // Reconcile an existing submission even if the local visit later changes.
        if (filled($export['transaction_id'] ?? null) || $status === 'synced') {
            return true;
        }

        return $schedule->evv_status && $this->visitReports->hasCleanTimeData($schedule)
            && $schedule->actual_clock_in !== null && $schedule->actual_clock_out !== null;
    }

    protected function caregiverAlreadySynced(Employee $employee): bool
    {
        $metadata = $employee->metadata ?? [];

        return is_array($metadata) && (($metadata['hha_caregiver']['status'] ?? null) === 'synced');
    }

    protected function providerTaxId(?Organization $organization): string
    {
        $fromConfig = preg_replace('/\D/', '', (string) config('hha.provider_tax_id', '')) ?: '';
        if ($fromConfig !== '') {
            return $fromConfig;
        }

        return preg_replace('/\D/', '', (string) ($organization?->tax_id_ein ?? '')) ?: '';
    }

    protected function officeNpi(?Organization $organization): string
    {
        $fromConfig = (string) (config('hha.office_npi') ?: '');
        if ($fromConfig !== '') {
            return $fromConfig;
        }

        return (string) ($organization?->agency_npi ?? '');
    }

    protected function normalizeGender(?string $gender): string
    {
        $value = strtolower(trim((string) $gender));

        return match (true) {
            in_array($value, ['m', 'male'], true) => 'Male',
            in_array($value, ['f', 'female'], true) => 'Female',
            default => (string) (config('hha.defaults.gender') ?: 'Other'),
        };
    }

    protected function digitsOnly(?string $value, ?int $length = null): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $digits = preg_replace('/\D/', '', $value) ?: '';

        if ($digits === '') {
            return null;
        }

        if ($length !== null && strlen($digits) > $length) {
            return substr($digits, -$length);
        }

        return $digits;
    }

    protected function procedureCodeForVisit(Schedule $schedule, $client): string
    {
        $fromSchedule = data_get($schedule->metadata ?? [], 'procedure_code');
        if (filled($fromSchedule)) {
            return (string) $fromSchedule;
        }

        $fromClient = data_get($client?->metadata ?? [], 'procedure_code');
        if (filled($fromClient)) {
            return (string) $fromClient;
        }

        $payerId = (string) (config('hha.payer_id') ?: '');
        $byPayer = config('hha.defaults.procedure_code_by_payer', []);
        if ($payerId !== '' && is_array($byPayer) && filled($byPayer[$payerId] ?? null)) {
            return (string) $byPayer[$payerId];
        }

        return (string) (config('hha.defaults.procedure_code') ?: 'T1019');
    }

    /**
     * Prefer structured client city/state/zip columns, fall back to free-text parse.
     *
     * @return array<string, string>
     */
    public function serviceAddressForClient(?\App\Models\Client $client): array
    {
        if (! $client) {
            return [];
        }

        $parsed = $this->parseAddress($client->address);

        if (filled($client->city)) {
            $parsed['city'] = trim((string) $client->city);
        }
        if (filled($client->state)) {
            $parsed['state'] = strtoupper(substr(trim((string) $client->state), 0, 2));
        }
        if (filled($client->zip)) {
            $zip = preg_replace('/\D/', '', (string) $client->zip) ?: trim((string) $client->zip);
            if ($zip !== '') {
                $parsed['zipcode'] = $zip;
            }
        }

        if (! filled($parsed['addressLine1'] ?? null) && filled($client->address)) {
            $parsed['addressLine1'] = trim((string) $client->address);
        }

        return array_filter($parsed, fn ($value) => filled($value));
    }

    /**
     * Parse free-text addresses into HHAX caregiver/visit address fields.
     * Supports: "Street, City, ST ZIP", "Street, City ST ZIP", "Street, City ST".
     *
     * @return array<string, string>
     */
    public function parseAddress(?string $address): array
    {
        if (! filled($address)) {
            return [];
        }

        $parts = array_values(array_filter(array_map('trim', explode(',', (string) $address))));

        if ($parts === []) {
            return ['addressLine1' => (string) $address];
        }

        $result = ['addressLine1' => $parts[0]];

        if (! isset($parts[1])) {
            return $result;
        }

        if (isset($parts[2])) {
            $result['city'] = $parts[1];
            $this->applyStateZipToken($result, $parts[2]);

            return $result;
        }

        // "City ST" or "City ST ZIP" in the second comma segment (common local seed format).
        if (preg_match('/^(.*?)[\s,]+([A-Za-z]{2})(?:\s+(\d{5}(?:-\d{4})?))?$/', $parts[1], $match)) {
            $city = trim($match[1]);
            if ($city !== '') {
                $result['city'] = $city;
            }
            $result['state'] = strtoupper($match[2]);
            if (! empty($match[3])) {
                $result['zipcode'] = preg_replace('/\D/', '', $match[3]) ?: $match[3];
            }

            return $result;
        }

        $result['city'] = $parts[1];

        return $result;
    }

    /**
     * @param  array<string, string>  $result
     */
    protected function applyStateZipToken(array &$result, string $token): void
    {
        $stateZip = preg_split('/\s+/', trim($token)) ?: [];
        if (! empty($stateZip[0])) {
            $result['state'] = strtoupper(substr($stateZip[0], 0, 2));
        }
        if (! empty($stateZip[1])) {
            $result['zipcode'] = preg_replace('/\D/', '', $stateZip[1]) ?: $stateZip[1];
        }
    }

    protected function combineDateTime(mixed $date, mixed $time): ?CarbonInterface
    {
        if (! $date || ! $time) {
            return null;
        }

        try {
            $datePart = $date instanceof CarbonInterface ? $date->format('Y-m-d') : (string) $date;
            $timePart = $time instanceof CarbonInterface ? $time->format('H:i:s') : (string) $time;

            return \Carbon\Carbon::parse($datePart.' '.$timePart);
        } catch (\Throwable) {
            return null;
        }
    }

    protected function formatApiDateTime(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            $carbon = $value instanceof CarbonInterface
                ? $value
                : \Carbon\Carbon::parse($value);

            return $carbon->format('Y-m-d\TH:i:s.00');
        } catch (\Throwable) {
            return null;
        }
    }
}
