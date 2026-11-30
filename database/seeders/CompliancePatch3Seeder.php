<?php

namespace Database\Seeders;

use App\Models\ComplianceForm;
use Illuminate\Database\Seeder;

/**
 * Compliance stage 2b — data fix.
 *
 * OK162 flagged the first two Aug forms by id (client 1 and 3), but those
 * clients are NOT in the compliance tracker (its client set starts at id 4),
 * so the "X days missing" annotation never rendered on any visible row.
 *
 * This seeder flags excused days on Aug forms for clients that ARE displayed
 * and already show as "Received" on page 1 — so the annotation is visible
 * immediately. Counts are deterministic and varied (3 / 5 / 2 days) including a
 * "5 days missing" example like the brief. Payroll-safe: only the compliance
 * day `state` flags change; delivered_hours and every other field are untouched,
 * saved quietly (no events/observers). Idempotent — it SETS exact counts, so
 * re-running yields the same result.
 */
class CompliancePatch3Seeder extends Seeder
{
    public function run(): void
    {
        // Visible, "received" clients on page 1: Mary Williams(4), James Davis(6),
        // Linda Wilson(8). Fallbacks in case a target form has no days array.
        $targets = [
            4 => 3,
            6 => 5,
            8 => 2,
        ];
        $fallbacks = [9, 10, 11, 12, 14, 15];

        $period = '2026-08';
        $log = [];
        $used = [];

        // Clean the OK162 flags on clients 1 & 3 (not in the tracker, so their
        // "missing days" were invisible) — reset every day to worked.
        foreach ([1, 3] as $hiddenId) {
            $hidden = $this->formWithDays($period, $hiddenId);
            if ($hidden) {
                $days = $hidden->days;
                foreach ($days as $k => $d) {
                    if (is_array($d)) {
                        $days[$k]['state'] = 'worked';
                    }
                }
                $hidden->days = $days;
                $hidden->saveQuietly();
                $log[] = "reset client {$hiddenId}";
            }
        }

        foreach ($targets as $clientId => $count) {
            $form = $this->formWithDays($period, $clientId);

            // If this client's Aug form has no day array, substitute a fallback.
            while (! $form && ! empty($fallbacks)) {
                $clientId = array_shift($fallbacks);
                if (in_array($clientId, $used, true)) {
                    continue;
                }
                $form = $this->formWithDays($period, $clientId);
            }
            if (! $form) {
                $log[] = "skip {$count} (no form w/ days)";

                continue;
            }
            $used[] = $clientId;

            $days = $form->days;
            $flagged = 0;
            foreach ($days as $k => $d) {
                if (! is_array($d)) {
                    continue;
                }
                // First $count days -> excused; the rest reset to worked so the
                // count is exact and repeatable.
                $days[$k]['state'] = ($flagged < $count) ? 'excused' : 'worked';
                if ($flagged < $count) {
                    $flagged++;
                }
            }
            $form->days = $days;
            $form->saveQuietly();
            $log[] = "client {$clientId}: {$flagged} days";
        }

        $this->command?->info('CompliancePatch3 — '.implode(' · ', $log ?: ['nothing to do']));
    }

    protected function formWithDays(string $period, int $clientId): ?ComplianceForm
    {
        $form = ComplianceForm::query()
            ->where('period', $period)
            ->where('client_id', $clientId)
            ->first();

        if ($form && is_array($form->days) && count($form->days) > 0) {
            return $form;
        }

        return null;
    }
}
