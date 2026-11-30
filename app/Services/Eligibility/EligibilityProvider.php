<?php

namespace App\Services\Eligibility;

/**
 * Which service runs eligibility checks: Claim.MD when its AccountKey is saved, otherwise Stedi when connected.
 * Both expose isConfigured(), verify() and applyToClient() with the same result shape.
 */
class EligibilityProvider
{
    public static function resolve(): ClaimMdEligibilityService|StediEligibilityService|null
    {
        $claimMd = app(ClaimMdEligibilityService::class);

        if ($claimMd->isConfigured()) {
            return $claimMd;
        }

        $stedi = app(StediEligibilityService::class);

        return $stedi->isConfigured() ? $stedi : null;
    }

    public static function label(ClaimMdEligibilityService|StediEligibilityService|null $provider): string
    {
        return match (true) {
            $provider instanceof ClaimMdEligibilityService => 'Claim.MD',
            $provider instanceof StediEligibilityService => 'Stedi',
            default => 'not connected',
        };
    }

    /** Results that mean nothing was actually checked, so nothing is saved to the chart. */
    public static function wasChecked(array $result): bool
    {
        return ! in_array($result['status'] ?? '', [
            StediEligibilityService::STATUS_NOT_CONNECTED,
            ClaimMdEligibilityService::STATUS_NO_PAYER,
        ], true);
    }
}
