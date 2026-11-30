<?php

namespace App\Console\Commands;

use App\Services\Billing\ClaimMdClient;
use Illuminate\Console\Command;

/**
 * Look up payer IDs in Claim.MD's payer list with the AccountKey already saved in the Credential Vault, so the right ID
 * can be found without logging in to the Claim.MD website. Read-only: nothing is sent or changed anywhere.
 *
 *   php artisan claimmd:payers molina humana "aetna better"
 */
class ClaimMdPayersCommand extends Command
{
    protected $signature = 'claimmd:payers {search* : One or more fragments of a payer name (case-insensitive)} {--limit=15 : Most matches shown per search}';

    protected $description = 'Find payer IDs in Claim.MD\'s payer list (read-only; uses the saved AccountKey).';

    public function handle(ClaimMdClient $claimMd): int
    {
        if (! $claimMd->isConfigured()) {
            $this->error('Claim.MD is not connected — add the AccountKey in Settings → Credential Vault.');

            return self::FAILURE;
        }

        $result = $claimMd->payerList();

        if (! $result['ok']) {
            $this->error('Claim.MD did not return the payer list: '.$result['message']);

            return self::FAILURE;
        }

        if (is_array($result['raw']) && isset($result['raw']['error'])) {
            $this->error('Claim.MD said: '.(is_scalar($result['raw']['error']) ? $result['raw']['error'] : json_encode($result['raw']['error'])));

            return self::FAILURE;
        }

        $rows = self::payerRows($result['raw']);

        if ($rows === []) {
            $this->error('Claim.MD answered, but no payer list could be read from the reply.');
            $this->line('Reply starts: '.mb_substr(is_string($result['raw']) ? $result['raw'] : (json_encode($result['raw']) ?: ''), 0, 300));

            return self::FAILURE;
        }

        $this->info(count($rows).' payers in the list. Fields on each: '.implode(', ', array_slice(array_keys($rows[0]), 0, 20)));

        foreach ((array) $this->argument('search') as $term) {
            $matches = array_values(array_filter($rows, fn (array $row) => stripos(self::label($row), (string) $term) !== false));
            $this->newLine();
            $this->line('"'.$term.'": '.count($matches).' match(es)'.(count($matches) > (int) $this->option('limit') ? ' (showing '.(int) $this->option('limit').')' : ''));

            foreach (array_slice($matches, 0, max(1, (int) $this->option('limit'))) as $row) {
                $this->line('  - '.self::describe($row));
            }
        }

        return self::SUCCESS;
    }

    /**
     * The list of payers inside whatever shape Claim.MD answers with: a bare list, or the first list of records nested
     * under a key such as "payer" / "payers".
     *
     * @return array<int, array<string, mixed>>
     */
    public static function payerRows(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        if (array_is_list($raw)) {
            $records = array_values(array_filter($raw, 'is_array'));

            return $records !== [] && ! array_is_list($records[0]) ? $records : [];
        }

        foreach ($raw as $value) {
            $found = self::payerRows($value);
            if ($found !== []) {
                return $found;
            }
        }

        return [];
    }

    /** The searchable text of a payer: its name and ID fields. */
    private static function label(array $row): string
    {
        return implode(' ', array_filter(array_map(
            fn ($k) => is_scalar($row[$k] ?? null) ? (string) $row[$k] : '',
            array_filter(array_keys($row), fn ($k) => preg_match('/name|payer/i', (string) $k)),
        )));
    }

    /** "key=value" for every non-empty scalar field, so unknown field names show up as they are. */
    private static function describe(array $row): string
    {
        $parts = [];
        foreach ($row as $key => $value) {
            if (is_scalar($value) && trim((string) $value) !== '') {
                $parts[] = $key.'='.mb_substr((string) $value, 0, 60);
            }
        }

        return implode(' · ', $parts);
    }
}
