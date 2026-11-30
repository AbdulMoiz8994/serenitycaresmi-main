<?php

namespace App\Console\Commands;

use App\Models\Client;
use App\Services\Eligibility\StediEligibilityService;
use Illuminate\Console\Command;

/**
 * Monthly automatic coverage re-check for active patients. Runs a Stedi
 * eligibility check (with Insurance Discovery fallback) for every active client
 * and flags anyone whose coverage no longer confirms. Idempotent and guarded —
 * a no-op until the Stedi key is connected, so a missed/repeated run is safe.
 */
class EligibilityMonthlyRecheckCommand extends Command
{
    protected $signature = 'eligibility:monthly-recheck {--client= : Limit to a single client id}';

    protected $description = 'Re-verify active patients\' insurance eligibility through Stedi and flag coverage issues.';

    public function handle(StediEligibilityService $stedi): int
    {
        if (! $stedi->isConfigured()) {
            $this->warn('Stedi is not connected — skipping monthly eligibility re-check.');

            return self::SUCCESS;
        }

        $query = Client::withoutGlobalScopes()
            ->whereRaw('LOWER(COALESCE(status, "")) = ?', ['active']);

        if ($id = $this->option('client')) {
            $query->where('id', (int) $id);
        }

        $checked = 0;
        $flagged = 0;

        $query->chunkById(100, function ($clients) use ($stedi, &$checked, &$flagged) {
            foreach ($clients as $client) {
                try {
                    $result = $stedi->verify($client);
                    $stedi->applyToClient($client, $result);
                    $checked++;
                    if ($result['coverage_issue']) {
                        $flagged++;
                        $this->line("  ⚠ Coverage issue: #{$client->id} {$client->first_name} {$client->last_name} — {$result['status']}");
                    }
                } catch (\Throwable $e) {
                    $this->error("  ✗ #{$client->id}: ".$e->getMessage());
                }
            }
        });

        $this->info("Eligibility re-check complete — {$checked} checked, {$flagged} coverage issue(s) flagged.");

        return self::SUCCESS;
    }
}
