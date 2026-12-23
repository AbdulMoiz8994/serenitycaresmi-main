<?php

namespace App\Services\HHA;

use App\Models\Employee;
use App\Models\Schedule;
use Carbon\Carbon;

/**
 * Runs HHAeXchange Third-Party EVV API Interface Phase 1 test scenarios.
 */
class HHAPhase1TestService
{
    public function __construct(
        protected HHAExchangeClient $client,
        protected HHASyncService $sync,
    ) {}

    /**
     * @return array{success: bool, scenario: string, message: string, details: array<string, mixed>}
     */
    public function run(string $scenario, array $options = []): array
    {
        $scenario = strtoupper(trim($scenario));

        // In-memory only for this PHP process. Never writes the credential vault,
        // never touches other integrations, and restores attestation afterward so
        // hourly hha:sync-evv stays gated while vault attestation is pending.
        return $this->withPhase1Runtime(function () use ($scenario, $options) {
            try {
                $this->assertNotProduction();

                return $this->dispatchScenario($scenario, $options);
            } catch (HHAPhase1RefusedException $e) {
                // Refused before any HHAX call: nothing was sent.
                return [
                    'success' => false,
                    'scenario' => $scenario,
                    'message' => 'Refused, nothing was sent to HHAeXchange: '.$e->getMessage(),
                    'details' => ['refused' => true],
                ];
            }
        });
    }

    /**
     * Phase 1 is a sandbox exercise. Never run it against the live HHAeXchange cloud.
     */
    protected function assertNotProduction(): void
    {
        $host = strtolower((string) parse_url((string) config('hha.api_url'), PHP_URL_HOST));

        if ($host === 'cloud.hhaexchange.com' || config('hha.environment') === 'production') {
            throw new HHAPhase1RefusedException(
                'HHAeXchange is configured for production ('.($host ?: 'production').'). Phase 1 tests only run against the implementation (sandbox) environment.'
            );
        }
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array{success: bool, scenario: string, message: string, details: array<string, mixed>}
     */
    protected function dispatchScenario(string $scenario, array $options): array
    {
        return match ($scenario) {
            '1-001' => $this->testAuthenticate(),
            '2-001' => $this->testCreateCaregiver($options),
            '3-001' => $this->testUpdateCaregiver($options),
            '4-001' => $this->testBatchVisits($options),
            '4-002' => $this->testTransactionStatus($options, '4-001'),
            '5-001' => $this->testSingleVisit($options),
            '5-002' => $this->testTransactionStatus($options, '5-001'),
            '6-001' => $this->testMissedVisit($options),
            '7-001' => $this->testEditVisit($options),
            '8-001' => $this->testDeleteVisit($options),
            '9-001' => $this->testMissingRequiredField($options),
            '10-001' => $this->testInvalidHireDate($options),
            default => [
                'success' => false,
                'scenario' => $scenario,
                'message' => 'Unknown scenario. Use 1-001 through 10-001.',
                'details' => [],
            ],
        };
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    protected function withPhase1Runtime(callable $callback): mixed
    {
        $previousAttestation = config('hha.attestation_status');
        config(['hha.attestation_status' => 'approved']);

        try {
            return $callback();
        } finally {
            config(['hha.attestation_status' => $previousAttestation]);
        }
    }

    /**
     * @return list<string>
     */
    public function supportedScenarios(): array
    {
        return [
            '1-001', '2-001', '3-001', '4-001', '4-002',
            '5-001', '5-002', '6-001', '7-001', '8-001',
            '9-001', '10-001',
        ];
    }

    /**
     * @return array{success: bool, scenario: string, message: string, details: array<string, mixed>}
     */
    protected function testAuthenticate(): array
    {
        $this->client->forgetCachedToken();

        try {
            $token = $this->client->accessToken();

            return [
                'success' => $token !== '',
                'scenario' => '1-001',
                'message' => $token !== ''
                    ? 'Authenticate passed — access token acquired (HTTP 200).'
                    : 'Authenticate failed — empty access token.',
                'details' => [
                    'token_url' => $this->client->tokenUrl(),
                    'scope' => config('hha.scope'),
                    'token_preview' => $token !== '' ? substr($token, 0, 12).'…' : null,
                ],
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'scenario' => '1-001',
                'message' => 'Authenticate failed: '.$e->getMessage(),
                'details' => ['token_url' => $this->client->tokenUrl()],
            ];
        }
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array{success: bool, scenario: string, message: string, details: array<string, mixed>}
     */
    protected function testCreateCaregiver(array $options): array
    {
        $employee = $this->resolveEmployee($options);
        $payload = $this->sync->buildCaregiverPayload($employee, [
            'type' => 'Both',
            'hireDate' => '2020-10-01',
        ]);
        $this->assertCaregiverAddressComplete($payload, $employee);

        $result = $this->client->syncCaregiver($payload);

        return [
            'success' => $result['success'] && (int) ($result['http_status'] ?? 0) === 200,
            'scenario' => '2-001',
            'message' => $result['success']
                ? 'Create Caregiver passed — HTTP '.($result['http_status'] ?? '200').', transaction '.$result['transaction_id']
                : 'Create Caregiver failed: '.($result['message'] ?? 'unknown'),
            'details' => [
                'transaction_id' => $result['transaction_id'],
                'http_status' => $result['http_status'],
                'payload' => $payload,
                'raw' => $result['raw'],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array{success: bool, scenario: string, message: string, details: array<string, mixed>}
     */
    protected function testUpdateCaregiver(array $options): array
    {
        $employee = $this->resolveEmployee($options);
        $payload = $this->sync->buildCaregiverPayload($employee, [
            'type' => 'Both',
            'hireDate' => '2020-10-07',
        ]);
        $this->assertCaregiverAddressComplete($payload, $employee);

        $result = $this->client->syncCaregiver($payload);

        return [
            'success' => $result['success'] && (int) ($result['http_status'] ?? 0) === 200,
            'scenario' => '3-001',
            'message' => $result['success']
                ? 'Update Caregiver passed — hireDate 2020-10-07, transaction '.$result['transaction_id']
                : 'Update Caregiver failed: '.($result['message'] ?? 'unknown'),
            'details' => [
                'transaction_id' => $result['transaction_id'],
                'http_status' => $result['http_status'],
                'payload' => $payload,
                'raw' => $result['raw'],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array{success: bool, scenario: string, message: string, details: array<string, mixed>}
     */
    protected function testBatchVisits(array $options): array
    {
        $schedule = $this->resolveSchedule($options);
        $visits = [];

        for ($i = 1; $i <= 5; $i++) {
            $visits[] = $this->sync->buildVisitPayload($schedule, [
                'externalVisitId' => (string) $schedule->id.'-batch-'.$i,
                'scheduleStartTime' => Carbon::parse('2020-10-0'.$i.'T09:00:00')->format('Y-m-d\TH:i:s.00'),
                'scheduleEndTime' => Carbon::parse('2020-10-0'.$i.'T10:00:00')->format('Y-m-d\TH:i:s.00'),
                'visitStartDateTime' => Carbon::parse('2020-10-0'.$i.'T09:00:00')->format('Y-m-d\TH:i:s.00'),
                'visitEndDateTime' => Carbon::parse('2020-10-0'.$i.'T10:00:00')->format('Y-m-d\TH:i:s.00'),
                'evv' => [
                    'clockIn' => [
                        'callDateTime' => Carbon::parse('2020-10-0'.$i.'T09:00:00')->format('Y-m-d\TH:i:s.00'),
                        'callType' => 'Mobile',
                        'callLatitude' => 42.3314,
                        'callLongitude' => -83.0458,
                    ],
                    'clockOut' => [
                        'callDateTime' => Carbon::parse('2020-10-0'.$i.'T10:00:00')->format('Y-m-d\TH:i:s.00'),
                        'callType' => 'Mobile',
                        'callLatitude' => 42.3314,
                        'callLongitude' => -83.0458,
                    ],
                ],
            ]);
        }

        $payload = $this->sync->buildVisitBatchPayload($visits);
        $result = $this->client->exportVisit($payload);

        return [
            'success' => $result['success'] && (int) ($result['http_status'] ?? 0) === 202,
            'scenario' => '4-001',
            'message' => $result['success']
                ? 'Create Visits in Batch passed — HTTP '.($result['http_status'] ?? '202').', transaction '.$result['transaction_id']
                : 'Batch visits failed: '.($result['message'] ?? 'unknown'),
            'details' => [
                'transaction_id' => $result['transaction_id'],
                'http_status' => $result['http_status'],
                'visit_count' => 5,
                'raw' => $result['raw'],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array{success: bool, scenario: string, message: string, details: array<string, mixed>}
     */
    protected function testSingleVisit(array $options): array
    {
        $schedule = $this->resolveSchedule($options);
        $payload = $this->sync->buildVisitBatchPayload([
            $this->sync->buildVisitPayload($schedule, [
                'externalVisitId' => (string) $schedule->id.'-single',
            ]),
        ]);
        $result = $this->client->exportVisit($payload);

        return [
            'success' => $result['success'] && (int) ($result['http_status'] ?? 0) === 202,
            'scenario' => '5-001',
            'message' => $result['success']
                ? 'Create Single Visit passed — transaction '.$result['transaction_id']
                : 'Single visit failed: '.($result['message'] ?? 'unknown'),
            'details' => [
                'transaction_id' => $result['transaction_id'],
                'http_status' => $result['http_status'],
                'raw' => $result['raw'],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array{success: bool, scenario: string, message: string, details: array<string, mixed>}
     */
    protected function testTransactionStatus(array $options, string $sourceScenario): array
    {
        $transactionId = (string) ($options['transaction_id'] ?? '');

        if ($transactionId === '') {
            return [
                'success' => false,
                'scenario' => $sourceScenario === '4-001' ? '4-002' : '5-002',
                'message' => 'Provide --transaction-id= from '.$sourceScenario.'.',
                'details' => [],
            ];
        }

        $result = $this->client->getTransaction($transactionId);
        $scenario = $sourceScenario === '4-001' ? '4-002' : '5-002';

        return [
            'success' => $result['success'] && filled($result['evvmsid'] ?? null) && (int) ($result['http_status'] ?? 0) === 200,
            'scenario' => $scenario,
            'message' => $result['success']
                ? 'Transaction status passed — EVVMSID '.($result['evvmsid'] ?? 'pending')
                : 'Transaction status failed: '.($result['message'] ?? 'unknown'),
            'details' => [
                'transaction_id' => $transactionId,
                'evvmsid' => $result['evvmsid'],
                'http_status' => $result['http_status'],
                'raw' => $result['raw'],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array{success: bool, scenario: string, message: string, details: array<string, mixed>}
     */
    protected function testMissedVisit(array $options): array
    {
        $schedule = $this->resolveSchedule($options, requireClockTimes: false);
        $reason = (string) ($options['reason_code'] ?? '1');
        $action = (string) ($options['action_code'] ?? '1');
        $visit = $this->sync->buildMissedVisitPayload($schedule, $reason, $action, [
            'externalVisitId' => (string) $schedule->id.'-missed',
        ]);
        $result = $this->client->exportVisit($this->sync->buildVisitBatchPayload([$visit]));

        return [
            'success' => $result['success'] && (int) ($result['http_status'] ?? 0) === 202,
            'scenario' => '6-001',
            'message' => $result['success']
                ? 'Missed Visit passed — transaction '.$result['transaction_id']
                : 'Missed visit failed: '.($result['message'] ?? 'unknown'),
            'details' => [
                'transaction_id' => $result['transaction_id'],
                'http_status' => $result['http_status'],
                'reason_code' => $reason,
                'action_code' => $action,
                'raw' => $result['raw'],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array{success: bool, scenario: string, message: string, details: array<string, mixed>}
     */
    protected function testEditVisit(array $options): array
    {
        $evvmsid = (string) ($options['evvmsid'] ?? '');
        if ($evvmsid === '') {
            return [
                'success' => false,
                'scenario' => '7-001',
                'message' => 'Provide --evvmsid= from Test 5-002.',
                'details' => [],
            ];
        }

        $schedule = $this->resolveSchedule($options);
        $payload = $this->sync->buildVisitPayload($schedule, [
            'edited' => true,
            'reasonCode' => (string) ($options['reason_code'] ?? '1'),
            'actionCode' => (string) ($options['action_code'] ?? '1'),
        ]);
        $result = $this->client->updateVisit($evvmsid, $payload);

        return [
            'success' => $result['success'] && in_array((int) ($result['http_status'] ?? 0), [200, 202], true),
            'scenario' => '7-001',
            'message' => $result['success']
                ? 'Edit Confirmed Visit passed — transaction '.$result['transaction_id']
                : 'Edit visit failed: '.($result['message'] ?? 'unknown'),
            'details' => [
                'evvmsid' => $evvmsid,
                'transaction_id' => $result['transaction_id'],
                'http_status' => $result['http_status'],
                'raw' => $result['raw'],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array{success: bool, scenario: string, message: string, details: array<string, mixed>}
     */
    protected function testDeleteVisit(array $options): array
    {
        $evvmsid = (string) ($options['evvmsid'] ?? '');
        if ($evvmsid === '') {
            return [
                'success' => false,
                'scenario' => '8-001',
                'message' => 'Provide --evvmsid= from Test 5-002.',
                'details' => [],
            ];
        }

        $result = $this->client->deleteVisit($evvmsid);

        return [
            'success' => $result['success'] && in_array((int) ($result['http_status'] ?? 0), [200, 202], true),
            'scenario' => '8-001',
            'message' => $result['success']
                ? 'Delete Visit passed — transaction '.$result['transaction_id']
                : 'Delete visit failed: '.($result['message'] ?? 'unknown'),
            'details' => [
                'evvmsid' => $evvmsid,
                'transaction_id' => $result['transaction_id'],
                'http_status' => $result['http_status'],
                'raw' => $result['raw'],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array{success: bool, scenario: string, message: string, details: array<string, mixed>}
     */
    protected function testMissingRequiredField(array $options): array
    {
        $employee = $this->resolveEmployee($options);
        $payload = $this->sync->buildCaregiverPayload($employee, [
            'type' => 'Both',
            'hireDate' => '2020-10-01',
        ]);
        unset($payload['providerTaxId']);

        $result = $this->client->postCaregiverRaw($payload);
        $status = (int) ($result['http_status'] ?? 0);

        return [
            'success' => $status === 400,
            'scenario' => '9-001',
            'message' => $status === 400
                ? 'Missing Required Field passed — HTTP 400, transaction '.($result['transaction_id'] ?? 'n/a')
                : 'Expected HTTP 400, got '.$status.': '.($result['message'] ?? ''),
            'details' => [
                'http_status' => $status,
                'transaction_id' => $result['transaction_id'],
                'raw' => $result['raw'],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array{success: bool, scenario: string, message: string, details: array<string, mixed>}
     */
    protected function testInvalidHireDate(array $options): array
    {
        $employee = $this->resolveEmployee($options);
        $payload = $this->sync->buildCaregiverPayload($employee, [
            'type' => 'Both',
            'hireDate' => '01-10-2020', // DD-MM-YYYY invalid per Test 10-001
        ]);

        $result = $this->client->postCaregiverRaw($payload);
        $status = (int) ($result['http_status'] ?? 0);

        return [
            'success' => $status === 400,
            'scenario' => '10-001',
            'message' => $status === 400
                ? 'Invalid Type Attribute passed — HTTP 400, transaction '.($result['transaction_id'] ?? 'n/a')
                : 'Expected HTTP 400, got '.$status.': '.($result['message'] ?? ''),
            'details' => [
                'http_status' => $status,
                'transaction_id' => $result['transaction_id'],
                'raw' => $result['raw'],
            ],
        ];
    }

    /**
     * HHAX requires a full address on caregiver create/update. The payload takes it from the
     * employee's own columns / address line; this refuses instead of inventing one.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function assertCaregiverAddressComplete(array $payload, Employee $employee): void
    {
        $address = (array) ($payload['address'] ?? []);
        $missing = array_values(array_filter(
            ['addressLine1', 'city', 'state', 'zipcode'],
            fn (string $key) => ! filled($address[$key] ?? null),
        ));

        if ($missing !== []) {
            throw new HHAPhase1RefusedException(
                'Caregiver #'.$employee->id.' has no '.implode(', ', $missing).' (HHAX requires a full address and this tool never makes one up). Run php artisan hha:phase1-prepare and use the dummy caregiver.'
            );
        }
    }

    /**
     * The caregiver for a scenario. Never guesses: the id must be given, must exist, and must be the
     * HHAX QA dummy unless --allow-real-data was passed.
     *
     * @param  array<string, mixed>  $options
     */
    protected function resolveEmployee(array $options): Employee
    {
        if (empty($options['employee_id'])) {
            throw new HHAPhase1RefusedException(
                'No --employee-id given. Phase 1 will not pick a real caregiver for you. Run php artisan hha:phase1-prepare, then pass the dummy caregiver id it prints.'
            );
        }

        $employee = Employee::withoutGlobalScopes()->with('organization')->find($options['employee_id']);
        if (! $employee) {
            throw new HHAPhase1RefusedException('Employee #'.$options['employee_id'].' was not found.');
        }

        if (! HHAPhase1DummyData::isDummyEmployee($employee)) {
            if (empty($options['allow_real_data'])) {
                throw new HHAPhase1RefusedException(
                    'Employee #'.$employee->id.' is not an HHAX QA dummy caregiver. Real caregiver data must not go to the HHAX test system. Use the id printed by php artisan hha:phase1-prepare, or pass --allow-real-data if the owner approved sending this person.'
                );
            }
        }

        if (! $employee->date_of_birth) {
            throw new HHAPhase1RefusedException('Employee #'.$employee->id.' has no date of birth; this tool will not send a made-up one.');
        }

        return $employee;
    }

    /**
     * The visit for a scenario. Never guesses: the id must be given, must exist, and the visit, its
     * caregiver and its client must all be HHAX QA dummies unless --allow-real-data was passed.
     *
     * @param  array<string, mixed>  $options
     */
    protected function resolveSchedule(array $options, bool $requireClockTimes = true): Schedule
    {
        if (empty($options['schedule_id'])) {
            throw new HHAPhase1RefusedException(
                'No --schedule-id given. Phase 1 will not pick a real visit for you. Run php artisan hha:phase1-prepare, then pass a dummy visit id it prints.'
            );
        }

        $schedule = Schedule::withoutGlobalScopes()
            ->with(['client', 'employee', 'organization'])
            ->find($options['schedule_id']);

        if (! $schedule) {
            throw new HHAPhase1RefusedException('Visit #'.$options['schedule_id'].' was not found.');
        }

        if (! HHAPhase1DummyData::isDummySchedule($schedule) && empty($options['allow_real_data'])) {
            throw new HHAPhase1RefusedException(
                'Visit #'.$schedule->id.' is not an HHAX QA dummy visit. Real caregiver/client data must not go to the HHAX test system. Use an id printed by php artisan hha:phase1-prepare, or pass --allow-real-data if the owner approved sending it.'
            );
        }

        if (! filled($schedule->client?->member_id)) {
            throw new HHAPhase1RefusedException('Visit #'.$schedule->id.' has a client with no member id; this tool will not send a substitute.');
        }

        if (! $schedule->employee) {
            throw new HHAPhase1RefusedException('Visit #'.$schedule->id.' has no caregiver.');
        }

        if ($requireClockTimes && ($schedule->actual_clock_in === null || $schedule->actual_clock_out === null)) {
            throw new HHAPhase1RefusedException('Visit #'.$schedule->id.' has no clock-in/clock-out times.');
        }

        return $schedule;
    }
}
