<?php

namespace App\Services;

use App\Models\Client;
use App\Support\InsurerAddonSteps;
use App\Support\OnboardingActions;
use Carbon\Carbon;

/**
 * Auto-advances onboarding / screening steps when their real-world condition is
 * met (eligibility verified, PA on file, background checks clear, client active,
 * etc.). Runs on the client chart the same way status automation does.
 *
 * Guardrails: it only ever moves a step forward to "complete", never backward,
 * and it never overrides a step a human has touched — a step whose changed_by is
 * a real person is left alone. Automatic completions are stamped
 * "System (automatic)".
 */
class OnboardingAutomation
{
    private const SYSTEM = 'System (automatic)';

    /**
     * @return bool whether anything changed
     */
    public function evaluate(Client $client): bool
    {
        $stepDefs = InsurerAddonSteps::checklistForClient($client);
        // Progress is keyed by step label (see OnboardingProgress) so a changed
        // step list can never shift completions onto the wrong rows.
        $progress = \App\Support\OnboardingProgress::load($client, $stepDefs);
        $changed = false;

        foreach ($stepDefs as $i => $def) {
            $label = $def['label'] ?? '';
            if ($label === '') {
                continue;
            }
            $satisfied = OnboardingActions::isSatisfied($label, $client);
            if ($satisfied !== true) {
                continue; // no auto-condition, or not yet met
            }

            $current = $progress['steps'][$label] ?? null;
            $status = $current['status'] ?? ($i < 2 ? 'complete' : 'pending');
            $changedBy = $current['changed_by'] ?? null;

            // Already complete or marked N/A, or a human set it — leave it alone.
            if ($status === 'complete' || $status === 'n_a') {
                continue;
            }
            if ($changedBy !== null && $changedBy !== self::SYSTEM) {
                continue;
            }

            $progress['steps'][$label] = array_merge(is_array($current) ? $current : [], [
                'status' => 'complete',
                'date' => Carbon::now()->format('M j, Y'),
                'changed_by' => self::SYSTEM,
                'changed_at' => Carbon::now()->toDateTimeString(),
            ]);
            $changed = true;
        }

        if ($changed) {
            $client->forceFill(['onboarding_steps' => \App\Support\OnboardingProgress::pack($progress)])->save();
        }

        return $changed;
    }
}