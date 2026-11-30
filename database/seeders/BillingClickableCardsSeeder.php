<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Make the Billing & Claims KPI summary cards clickable so each one deep-links to
 * its matching status filter (Paid, Awaiting payment, On hold, Rejected; Billed =
 * all). Edits:
 *   - partials/summary-stat.blade.php: add an optional $href prop and render the
 *     card as an <a> (with hover affordance) when set, else a <div>.
 *   - index.blade.php: pass 'href' => route(..., status) into each card include.
 *
 * Anchored + idempotent; backs each file up to .bak-clickable.
 */
class BillingClickableCardsSeeder extends Seeder
{
    public function run(): void
    {
        // ---- partial ----------------------------------------------------
        $partial = [
            "    'valueClass' => 'text-[#0f172a]',\n])"
                => "    'valueClass' => 'text-[#0f172a]',\n    'href' => null,\n])",

            "<div {{ \$attributes->merge(['class' => 'rounded-2xl border border-[#e6eef9] bg-[#f7fbff] px-4 py-3.5']) }}>"
                => "<{{ \$href ? 'a' : 'div' }} @if(\$href) href=\"{{ \$href }}\" @endif {{ \$attributes->merge(['class' => 'block rounded-2xl border border-[#e6eef9] bg-[#f7fbff] px-4 py-3.5'.(\$href ? ' cursor-pointer transition hover:border-[#2563eb] hover:shadow-md' : '')]) }}>",

            "    @endif\n</div>"
                => "    @endif\n</{{ \$href ? 'a' : 'div' }}>",
        ];
        [$pa, $pm] = $this->patch(base_path('resources/views/pages/billing-claims-audit/partials/summary-stat.blade.php'), $partial);
        $this->command?->info("Partial — {$pa} applied, ".count($pm).' missed'.($pm ? ' ['.implode(' | ', $pm).']' : ''));

        // ---- index cards ------------------------------------------------
        $r = "route('billing-claims-audit.index', ['period' => \$period->format('Y-m')";
        $index = [
            "'label' => 'Billed this cycle ('.\$period->format('M').')',"
                => "'label' => 'Billed this cycle ('.\$period->format('M').')',\n            'href' => {$r}]),",

            "'sub' => 'EOB + Sigma posted',"
                => "'sub' => 'EOB + Sigma posted',\n            'href' => {$r}, 'status' => 'paid']),",

            "'sub' => 'sent, awaiting payment',"
                => "'sub' => 'sent, awaiting payment',\n            'href' => {$r}, 'status' => 'awaiting_payment']),",

            "'sub' => 'prior balance / closure',"
                => "'sub' => 'prior balance / closure',\n            'href' => {$r}, 'status' => 'on_hold']),",

            "'sub' => 're-submit needed',"
                => "'sub' => 're-submit needed',\n            'href' => {$r}, 'status' => 'rejected']),",
        ];
        [$ia, $im] = $this->patch(base_path('resources/views/pages/billing-claims-audit/index.blade.php'), $index);
        $this->command?->info("Index — {$ia} applied, ".count($im).' missed'.($im ? ' ['.implode(' | ', $im).']' : ''));
    }

    /**
     * @param  array<string,string>  $map
     * @return array{0:int,1:array<int,string>}
     */
    private function patch(string $file, array $map): array
    {
        if (! is_file($file)) {
            return [0, ['FILE MISSING: '.$file]];
        }
        $src = file_get_contents($file);
        $bak = $file.'.bak-clickable';
        if (! is_file($bak)) {
            file_put_contents($bak, $src);
        }
        $applied = 0;
        $missed = [];
        foreach ($map as $search => $replace) {
            if (strpos($src, $search) !== false) {
                $src = str_replace($search, $replace, $src);
                $applied++;
            } else {
                $missed[] = substr($search, 0, 34);
            }
        }
        file_put_contents($file, $src);

        return [$applied, $missed];
    }
}
