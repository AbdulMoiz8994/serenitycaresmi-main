<?php

namespace App\Services\Screening;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * OIG LEIE (List of Excluded Individuals/Entities) screening. No API key — OIG
 * publishes a monthly CSV of all exclusions. This fetches that file (cached for
 * the month) and matches a caregiver by last + first name.
 *
 * Off by default (services.oig_leie.enabled) because the file is large; enable
 * it to have the monthly batch screen against it. isEnabled() is the guard.
 */
class OigLeieService
{
    public function isEnabled(): bool
    {
        return (bool) config('services.oig_leie.enabled', false)
            && ! empty(config('services.oig_leie.file_url'));
    }

    /**
     * Screen a person against the LEIE monthly file.
     *
     * @return array{ok:bool, excluded:?bool, matches:int, message:string}
     */
    public function screen(string $firstName, string $lastName): array
    {
        if (! $this->isEnabled()) {
            return ['ok' => false, 'excluded' => null, 'matches' => 0, 'message' => 'OIG LEIE screening is off.'];
        }

        $index = $this->nameIndex();
        if ($index === null) {
            return ['ok' => false, 'excluded' => null, 'matches' => 0, 'message' => 'Could not load the OIG LEIE file.'];
        }

        $key = $this->key($lastName, $firstName);
        $matches = $index[$key] ?? 0;

        return [
            'ok' => true,
            'excluded' => $matches > 0,
            'matches' => $matches,
            'message' => $matches > 0 ? "OIG LEIE: {$matches} possible exclusion match(es) — verify same person." : 'OIG LEIE: no exclusions found.',
        ];
    }

    /**
     * Build (and cache for the month) a lastname|firstname → count index from the
     * LEIE CSV. Cached so the ~monthly file is fetched at most once per month.
     *
     * @return array<string,int>|null
     */
    protected function nameIndex(): ?array
    {
        $cacheKey = 'oig_leie_index_'.now()->format('Y_m');

        return Cache::remember($cacheKey, now()->addDays(31), function () {
            try {
                $response = Http::timeout((int) config('services.oig_leie.timeout', 120))
                    ->get((string) config('services.oig_leie.file_url'));
            } catch (\Throwable $e) {
                return null;
            }

            if (! $response->successful()) {
                return null;
            }

            $index = [];
            $lines = preg_split('/\r\n|\r|\n/', $response->body());
            $header = null;
            $lastIdx = 0;
            $firstIdx = 1;

            foreach ($lines as $n => $line) {
                if ($line === '') {
                    continue;
                }
                $cols = str_getcsv($line);
                if ($header === null) {
                    $header = array_map(fn ($h) => strtoupper(trim($h)), $cols);
                    $lastIdx = array_search('LASTNAME', $header, true);
                    $firstIdx = array_search('FIRSTNAME', $header, true);
                    if ($lastIdx === false) { $lastIdx = 0; }
                    if ($firstIdx === false) { $firstIdx = 1; }

                    continue;
                }
                $ln = $cols[$lastIdx] ?? '';
                $fn = $cols[$firstIdx] ?? '';
                if ($ln === '') {
                    continue;
                }
                $k = $this->key($ln, $fn);
                $index[$k] = ($index[$k] ?? 0) + 1;
            }

            return $index;
        });
    }

    protected function key(string $last, string $first): string
    {
        $norm = fn ($v) => preg_replace('/[^a-z]/', '', strtolower(trim($v)));

        return $norm($last).'|'.$norm($first);
    }
}
