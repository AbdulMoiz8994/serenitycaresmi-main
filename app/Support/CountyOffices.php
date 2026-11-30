<?php

namespace App\Support;

use App\Models\Client;
use App\Models\Contact;

/**
 * DHS county office fax lookup (Directory → DHS — County Offices).
 * One Directory entry per county: type "DHS County Office", county set, fax set.
 * Used to pre-fill the county packet fax on the chart and in the Intake Tracker.
 */
class CountyOffices
{
    private static ?\Illuminate\Support\Collection $cache = null;

    public static function norm(?string $county): string
    {
        $c = strtolower(trim((string) $county));
        $c = preg_replace('/\s+county$/', '', $c);

        return trim((string) $c);
    }

    public static function forCounty(?string $county): ?Contact
    {
        $key = self::norm($county);
        if ($key === '') {
            return null;
        }
        self::$cache ??= Contact::query()
            ->where('type', Contact::TYPE_DHS_COUNTY_OFFICE)
            ->where(fn ($q) => $q->whereNull('is_active')->orWhere('is_active', true))
            ->get();

        return self::$cache->first(fn (Contact $c) => self::norm($c->county) === $key
            || self::norm($c->name) === $key
            || str_contains(strtolower((string) $c->name), $key.' county'));
    }

    public static function forClient(Client $client): ?Contact
    {
        return self::forCounty($client->county);
    }

    public static function faxFor(Client $client): ?string
    {
        return self::forClient($client)?->fax ?: null;
    }
}
