<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Compliance & Documents — safe-subset patch (stage 1).
 *
 * Controller: a logged wellness call now substitutes for the monthly form
 * (received = form OR call, counted into the KPI), the outstanding total is a
 * single Missing/Pending number (Late is retired), and the per-client tracker
 * gains id (for deep-linking), via_call, and days_missing.
 *
 * View (low-risk label changes only): header line, the Pending card becomes
 * "Missing / Pending", the Late card is removed, and the per-client Form badge
 * reads "Missing" instead of the Late/Pending split. The picker, progress bar
 * redesign and the days-missing table column are deliberately left for stage 2.
 *
 * Backs up both files to *.bak-compliance before writing, and only applies each
 * replacement when its exact anchor is present (idempotent + reversible).
 */
class CompliancePatchSeeder extends Seeder
{
    public function run(): void
    {
        $controller = base_path('app/Http/Controllers/ComplianceController.php');
        $view = base_path('resources/views/pages/compliance/index.blade.php');

        $log = [];

        // ---- Controller ----------------------------------------------------
        $log[] = $this->patch($controller, [
            // A1 — received counts a wellness call as a substitute for the form.
            '$received = $submitted->has($client->id);' =>
                "\$hasForm = \$submitted->has(\$client->id);\n".
                "                \$hasCall = \$wellnessByClient->has(\$client->id);\n".
                "                \$received = \$hasForm || \$hasCall;\n".
                "                \$viaCall = \$hasCall && ! \$hasForm;",

            // A2 — tracker gains id / via_call / days_missing.
            "'program_display' => \$client->program_display," =>
                "'program_display' => \$client->program_display,\n".
                "                'id' => \$client->id,\n".
                "                'via_call' => \$viaCall,\n".
                "                'days_missing' => \$daysMissing[\$client->id] ?? 0,",

            // A3 — compute per-client missing days + expose to the closure.
            '$tracker = $clients->map(function (Client $client) use ($submitted, $pastCutoff, $wellnessByClient) {' =>
                "\$daysMissing = \\App\\Models\\ComplianceForm::query()\n".
                "            ->where('period', \$period->format('Y-m'))\n".
                "            ->get()\n".
                "            ->groupBy('client_id')\n".
                "            ->map(function (\$forms) {\n".
                "                \$d = is_array(\$forms->first()->days) ? \$forms->first()->days : [];\n".
                "                return collect(\$d)->filter(fn (\$x) => (\$x['state'] ?? 'worked') !== 'worked')->count();\n".
                "            })->all();\n\n".
                "        \$tracker = \$clients->map(function (Client \$client) use (\$submitted, \$pastCutoff, \$wellnessByClient, \$daysMissing) {",

            // B — KPI received now derives from the tracker (form OR call).
            "\$received = \$formStats['received'];" =>
                "\$received = \$tracker->where('received', true)->count();",

            // C — single Missing/Pending bucket; Late retired; live percent.
            "'pending' => max(0, \$total - \$received - \$late)," =>
                "'pending' => max(0, \$total - \$received),",
            "'late' => \$late," =>
                "'late' => 0,",
            "'received_pct' => \$formStats['received_pct']," =>
                "'received_pct' => (int) round(\$received / max(1, \$total) * 100),",
        ]);

        // ---- View (label-only) --------------------------------------------
        $log[] = $this->patch($view, [
            // Header line — drop "· N late", relabel pending.
            "{{ \$monthlyKpis['pending'] }} pending · {{ \$monthlyKpis['late'] }} late" =>
                "{{ \$monthlyKpis['pending'] }} missing / pending",

            // Pending card -> Missing / Pending.
            "['Pending', \$monthlyKpis['pending'], 'awaiting form', 'amber', 'pending']," =>
                "['Missing / Pending', \$monthlyKpis['pending'], 'roll to next billing batch', 'amber', 'pending'],",

            // Remove the Late card entirely.
            "['Late', \$monthlyKpis['late'], 'roll to next batch', 'red', 'late']," => '',

            // Per-client Form badge: Received / Missing (no Late/Pending split).
            "x-text=\"r.received ? 'Received' : (r.late ? 'Late' : 'Pending')\"" =>
                "x-text=\"r.received ? (r.via_call ? 'Received (call)' : 'Received') : 'Missing'\"",
        ]);

        $this->command?->info('CompliancePatch — '.implode(' | ', $log));
    }

    /**
     * Back up once, then apply each search=>replace when its anchor is present.
     */
    protected function patch(string $file, array $map): string
    {
        if (! is_file($file)) {
            return basename($file).': MISSING';
        }
        $src = file_get_contents($file);

        $bak = $file.'.bak-compliance';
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
                $missed[] = substr($search, 0, 24);
            }
        }

        file_put_contents($file, $src);

        $r = basename($file).": {$applied}/".count($map).' applied';
        if ($missed) {
            $r .= ' (missed: '.implode(', ', $missed).')';
        }

        return $r;
    }
}
