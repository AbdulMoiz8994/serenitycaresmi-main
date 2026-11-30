<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * QA fix: link the client name into the patient chart (clients.show) from both
 * the Billing & Claims list and the claim detail page, so billing is navigable
 * back into the patient's record.
 *
 * Anchored + idempotent; backs each file up to .bak-chartlink.
 */
class BillingChartLinkSeeder extends Seeder
{
    public function run(): void
    {
        // ---- list: wrap the client-name span in a chart link ----
        $listAnchor = <<<'HTML'
<span class="text-[13px] font-semibold text-[#0f172a]">{{ $claim->client?->first_name }} {{ $claim->client?->last_name }}</span>
HTML;
        $listReplace = <<<'HTML'
<a href="{{ $claim->client_id ? route('clients.show', $claim->client_id) : '#' }}" class="text-[13px] font-semibold text-[#0f172a] hover:text-[#2563eb] hover:underline">{{ $claim->client?->first_name }} {{ $claim->client?->last_name }}</a>
HTML;

        $la = $this->patch(base_path('resources/views/pages/billing-claims-audit/index.blade.php'), [$listAnchor => $listReplace]);
        $this->command?->info("List — {$la} applied");

        // ---- detail: wrap the client name in a chart link ----
        $showAnchor = <<<'HTML'
{{ $claim->client?->first_name }} {{ $claim->client?->last_name }}
HTML;
        $showReplace = <<<'HTML'
<a href="{{ $claim->client_id ? route('clients.show', $claim->client_id) : '#' }}" class="hover:underline hover:text-[#2563eb]">{{ $claim->client?->first_name }} {{ $claim->client?->last_name }}</a>
HTML;

        $sa = $this->patch(base_path('resources/views/pages/billing-claims-audit/show.blade.php'), [$showAnchor => $showReplace]);
        $this->command?->info("Detail — {$sa} applied");
    }

    /**
     * @param  array<string,string>  $map
     */
    private function patch(string $file, array $map): int
    {
        if (! is_file($file)) {
            $this->command?->warn('MISSING: '.$file);

            return 0;
        }
        $src = file_get_contents($file);
        $bak = $file.'.bak-chartlink';
        if (! is_file($bak)) {
            file_put_contents($bak, $src);
        }
        $applied = 0;
        foreach ($map as $search => $replace) {
            if (strpos($src, $search) !== false) {
                $src = str_replace($search, $replace, $src);
                $applied++;
            } else {
                $this->command?->warn('  anchor MISSED: '.substr($search, 0, 40));
            }
        }
        file_put_contents($file, $src);

        return $applied;
    }
}
