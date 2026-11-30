<?php

use App\Services\Compliance\CompliancePageService;

test('compliance page service parses year-month periods and falls back to this month', function () {
    $service = app(CompliancePageService::class);

    $parsed = $service->parsePeriod('2026-03');
    expect($parsed->format('Y-m-d'))->toBe('2026-03-01');

    expect($service->parsePeriod('not-a-month')->format('Y-m'))->toBe(now()->format('Y-m'))
        ->and($service->parsePeriod(null)->format('Y-m'))->toBe(now()->format('Y-m'));
});
