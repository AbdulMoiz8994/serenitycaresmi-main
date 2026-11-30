<?php

use App\Models\BillingClaimAudit;
use App\Services\Payroll\PayrollDeskService;

test('payroll months aggregates bills by month and program while excluding draft deleted and other org bills', function () {
    $org = $this->createOrganization();
    $other = $this->createOrganization();
    $client = $this->createClient($org->id);
    $otherClient = $this->createClient($other->id);
    foreach ([
        ['billing_period' => '2026-05-01', 'program_type' => 'MICH', 'total_amount' => 150.25],
        ['billing_period' => '2026-05-15', 'program_type' => 'MICH', 'total_amount' => 49.75],
        ['billing_period' => '2026-05-01', 'program_type' => 'ICO', 'total_amount' => 100],
        ['billing_period' => '2026-05-01', 'program_type' => 'DHS', 'total_amount' => 400],
        ['billing_period' => '2026-04-01', 'program_type' => 'DHS', 'total_amount' => 200],
        ['billing_period' => '2026-05-01', 'program_type' => 'DHS', 'total_amount' => 999, 'billing_status' => 'draft'],
        ['billing_period' => '2026-05-01', 'program_type' => 'DHS', 'total_amount' => 999, 'deleted_at' => now()],
    ] as $attributes) {
        $record = billingClaimAuditRecord($org->id, $client->id, array_merge(['billing_status' => BillingClaimAudit::BILLING_SUBMITTED], $attributes));
        if (isset($attributes['deleted_at'])) {
            $record->delete();
        }
    }
    billingClaimAuditRecord($other->id, $otherClient->id, [
        'billing_period' => '2026-05-01', 'program_type' => 'DHS', 'total_amount' => 999,
        'billing_status' => BillingClaimAudit::BILLING_SUBMITTED,
    ]);

    $months = app(PayrollDeskService::class)->months($org->id);
    expect(array_column($months, 'pk'))->toBe(['2026-05', '2026-04'])
        ->and($months[0]['billed'])->toEqual(['MICH' => 300.0, 'DHS' => 400.0])
        ->and($months[1]['billed'])->toEqual(['DHS' => 200.0]);
});
