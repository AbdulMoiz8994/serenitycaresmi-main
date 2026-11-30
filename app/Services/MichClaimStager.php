<?php

namespace App\Services;

use App\Models\BillingClaimAudit;
use App\Models\Client;
use App\Support\BillingRates;
use Carbon\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Phase 4 — stages a MICH claim as a DRAFT BillingClaimAudit record with the
 * generated CMS-1500 sheet and 837P file attached, so it lands in the existing
 * Billing & Claims Audit module with its full Draft → Submitted → Paid/Denied
 * lifecycle. Nothing is transmitted: a human (or, for the five clearinghouse
 * plans, later an automated step) reviews and submits. Humana routes through the
 * DAAA portal and is always keyed manually.
 */
class MichClaimStager
{
    public const DISK = 'local';

    public function __construct(
        protected MichClaimBuilder $builder,
        protected Mich837PGenerator $edi,
        protected BillingCalculator $billing,
    ) {}

    public function stageForClient(Client $client, ?Carbon $month = null, ?int $userId = null): BillingClaimAudit
    {
        $month = $month ? $month->copy()->startOfMonth() : Carbon::now()->startOfMonth();
        $periodStart = $month->copy()->startOfMonth();
        $periodEnd = $month->copy()->endOfMonth();

        $data = $this->builder->buildForClient($client, $month);
        $bill = $this->billing->forClient($client, $month);

        $mco = $client->mco_name ?: '';
        $rate = BillingRates::unitRateForMco($mco);
        $channel = BillingRates::channelForMco($mco);
        $units = array_sum(array_map(fn ($c) => (int) ($c['units'] ?? 0), $data['claims']));
                $hours = array_sum(array_map(fn ($c) => (float) ($c['hours'] ?? 0), $data['claims']));
        // Per-half rounding can drift a hundredth from the month's verified hours
        // (2.18 + 21.79 vs 23.96). Show the same figure payroll pays; a real gap
        // (more than rounding) is left visible.
        $formHours = \App\Models\ComplianceForm::withoutGlobalScopes()->where('client_id', $client->id)
            ->where('period', $periodStart->format('Y-m'))->value('delivered_hours');
        if ($formHours !== null && abs((float) $formHours - $hours) < 0.1) {
            $hours = round((float) $formHours, 2);
        }
        $amount = is_numeric($bill['total'] ?? null) ? (float) $bill['total'] : 0.0;

        // Render + store the two documents.
        $dir = 'claims/'.$client->organization_id.'/'.$client->id.'/'.$month->format('Y-m');
        $pdf = $this->builder->render($data);
        $pdfPath = $dir.'/'.Str::uuid()->toString().'.pdf';
        Storage::disk(self::DISK)->put($pdfPath, $pdf);

        $ediText = $channel === 'manual_portal' ? null : $this->edi->build($data);
        $documents = [[
            'path' => $pdfPath,
            'name' => $this->builder->filename($client, $month),
            'type' => 'CMS-1500',
        ]];
        if ($ediText !== null) {
            $ediPath = $dir.'/'.Str::uuid()->toString().'.txt';
            Storage::disk(self::DISK)->put($ediPath, $ediText);
            $documents[] = [
                'path' => $ediPath,
                'name' => $this->edi->filename($client, $month),
                'type' => '837P',
            ];
        }

        $channelLabel = $channel === 'manual_portal'
            ? 'DAAA portal (manual)'
            : '837P — clearinghouse';

        $claimNumber = sprintf('837P-%s-%s', $month->format('Y-m'), Str::upper(Str::random(4)));
        $employee = $client->primary_caregiver ?? $client->employees->first();

        $lifecycle = [[
            'event' => 'prepared',
            'label' => 'Claim prepared (draft) — CMS-1500 + 837P attached',
            'at' => Carbon::now()->toIso8601String(),
            'by' => $userId,
        ]];

        $attributes = [
            'employee_id' => $employee?->id,
            'care_detail_id' => optional($client->currentAuthorization())->id,
            'claim_number' => $claimNumber,
            'program_type' => BillingClaimAudit::PROGRAM_MICH,
            'coverage_type' => $client->coverageType?->name,
            'period_start' => $periodStart->toDateString(),
            'period_end' => $periodEnd->toDateString(),
            'total_hours' => $hours,
            'verified_hours' => $hours,
            'service_code' => MichClaimBuilder::PROCEDURE_CODE,
            'service_description' => 'Personal care services (T1019)',
            'units' => $units,
            'unit_minutes' => 15,
            'hourly_rate' => $rate !== null ? ($rate * 4) : null,
            'total_amount' => $amount,
            'expected_amount' => $amount,
            'submission_channel' => $channelLabel,
            'billing_route' => $channel === 'manual_portal' ? 'daaa_portal' : 'clearinghouse_837p',
            'channel_subtext' => 'MCO',
            'payer_type' => 'MCO',
            'payer_name' => $mco ?: '—',
            'health_plan_name' => $mco ?: null,
            'medicaid_id' => $client->member_id,
            'plan_member_id' => $client->health_plan_id ?: $client->member_id,
            'authorization_number' => $data['authorization']['number'] ?: null,
            'audit_status' => 'not_reviewed',
            'claim_status' => BillingClaimAudit::STATUS_ON_HOLD,
            'billing_status' => BillingClaimAudit::BILLING_DRAFT,
            'payment_status' => BillingClaimAudit::PAYMENT_PENDING,
            'status_detail' => $data['meta']['missing_rate']
                ? 'Draft — held (no per-unit rate on file for '.($mco ?: 'this MCO').')'
                : 'Draft — prepared, not submitted',
            'hold_reason' => $data['meta']['missing_rate'] ? 'missing_rate' : null,
            'pdf_path' => $pdfPath,
            'documents' => $documents,
            'lifecycle_events' => $lifecycle,
            'last_action' => 'Claim prepared (draft)',
            'updated_by' => $userId,
        ];

        // Coverage lock-in: once a month's claim has been sent (or beyond), the
        // payer / program / member / rate it was billed under stay frozen even if
        // the client's insurance or program later changes. Re-staging a locked
        // month keeps the original coverage; only its documents refresh.
        $existing = BillingClaimAudit::withoutGlobalScopes()->where([
            'organization_id' => $client->organization_id,
            'client_id' => $client->id,
            'billing_period' => $periodStart->toDateString(),
            'program_type' => BillingClaimAudit::PROGRAM_MICH,
        ])->first();

        $lockedStatuses = [
            BillingClaimAudit::BILLING_SENT, BillingClaimAudit::BILLING_SUBMITTED,
            BillingClaimAudit::BILLING_PENDING_PAYMENT, BillingClaimAudit::BILLING_PAID,
            BillingClaimAudit::BILLING_PARTIALLY_PAID, BillingClaimAudit::BILLING_DENIED,
            BillingClaimAudit::BILLING_UNDERPAID, BillingClaimAudit::BILLING_VOIDED,
        ];
        if ($existing && in_array($existing->billing_status, $lockedStatuses, true)) {
            foreach (['coverage_type', 'payer_type', 'payer_name', 'health_plan_name',
                'medicaid_id', 'plan_member_id', 'submission_channel', 'billing_route',
                'hourly_rate'] as $lockedField) {
                $attributes[$lockedField] = $existing->{$lockedField};
            }
        }

        $record = BillingClaimAudit::withoutGlobalScopes()->updateOrCreate(
            [
                'organization_id' => $client->organization_id,
                'client_id' => $client->id,
                'billing_period' => $periodStart->toDateString(),
                'program_type' => BillingClaimAudit::PROGRAM_MICH,
            ],
            $attributes,
        );

        if (! $record->created_by) {
            $record->created_by = $userId;
            $record->save();
        }

        return $record;
    }
}