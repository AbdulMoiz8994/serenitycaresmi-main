<?php

namespace App\Support;

use App\Models\Client;

/**
 * Per-client onboarding / screening progress, keyed by STEP LABEL.
 *
 * Why: progress used to be stored by position ($steps[3] = ...). Whenever the
 * step list changed (admin edits, old list -> DHS/MICH lists, a client switching
 * program, insurer add-on steps being inserted), every saved status slid onto a
 * different step. Keying by label makes a saved status stick to its step.
 *
 * Stored shape (clients.onboarding_steps, "v2"):
 *   ['v' => 2,
 *    'steps'  => ['Eligibility verified' => ['status'=>..,'date'=>..,'changed_by'=>..,'changed_at'=>..,'note'=>..], ...],
 *    'legacy' => [['label'=>'PA / billing code on file','status'=>'complete','date'=>..,'changed_by'=>..], ...]]
 *
 * Old position-based data ("v1") is still READ correctly: each old entry is
 * matched back to its real step by the description it was saved with. Entries
 * whose step no longer exists on the client's list are kept under `legacy`
 * (shown read-only as "Earlier progress") so nothing is ever lost.
 */
class OnboardingProgress
{
    /** Old descriptions (from the first shipped step list) → the step they meant. */
    protected const LEGACY_NOTES = [
        'all forms reviewed page-by-page' => ['Application completed'],
        'case coordinator assigned' => ['Case coordinator / ASW retrieved', 'Case coordinator identified'],
        'services live' => ['Approved & activated'],
    ];

    /** Old descriptions for steps that are no longer onboarding steps → readable label. */
    protected const LEGACY_LABELS = [
        'pa / billing code on file' => 'PA / billing code on file',
        'champs, ichat, sam, oig all clear' => 'Background checks clear (CHAMPS, ICHAT, SAM, OIG)',
        'exemption approved' => 'Caregiver exemption approved',
    ];

    /** Same step under a different name on another program's list. */
    protected const EQUIVALENT = [
        'Case coordinator identified' => ['Case coordinator / ASW retrieved'],
        'Case coordinator / ASW retrieved' => ['Case coordinator identified'],
        'Prior Authorization / Time & Task received' => ['Prior authorization requested', 'Assessment completed'],
        'Medical Needs form requested & faxed' => ['Medical Needs form on file'],
        'Medical Needs form on file' => ['Medical Needs form requested & faxed'],
    ];

    public static function isV2($saved): bool
    {
        return is_array($saved) && (int) ($saved['v'] ?? 0) === 2;
    }

    /**
     * @param  array<int, array{label:string, sub?:string}>  $defs  the client's current step list
     * @return array{steps: array<string, array>, legacy: array<int, array>}
     */
    public static function load(Client $client, ?array $defs = null): array
    {
        $defs = $defs ?? InsurerAddonSteps::checklistForClient($client);
        $saved = $client->onboarding_steps ?? [];

        if (self::isV2($saved)) {
            return [
                'steps' => is_array($saved['steps'] ?? null) ? $saved['steps'] : [],
                'legacy' => is_array($saved['legacy'] ?? null) ? array_values($saved['legacy']) : [],
            ];
        }

        return self::fromV1(is_array($saved) ? $saved : [], $defs, $client);
    }

    /** Store progress in the v2 shape. */
    public static function pack(array $progress): array
    {
        return [
            'v' => 2,
            'steps' => $progress['steps'] ?? [],
            'legacy' => array_values($progress['legacy'] ?? []),
        ];
    }

    /**
     * Resolve old position-based entries to their real step labels.
     */
    protected static function fromV1(array $saved, array $defs, Client $client): array
    {
        $current = [];
        foreach ($defs as $d) {
            $current[strtolower(trim((string) ($d['label'] ?? '')))] = $d['label'];
        }
        $bySub = [];
        foreach ($defs as $d) {
            $s = self::norm($d['sub'] ?? '');
            if ($s !== '' && ! isset($bySub[$s])) {
                $bySub[$s] = $d['label'];
            }
        }
        // Every other list the entry could have been saved under.
        $otherSubs = [];
        $lists = [
            OnboardingSteps::defaults('DHS'), OnboardingSteps::defaults('MICH'), OnboardingSteps::defaults(null),
            OnboardingSteps::list('DHS'), OnboardingSteps::list('MICH'), OnboardingSteps::list(null),
        ];
        foreach ($lists as $list) {
            foreach ($list as $d) {
                $s = self::norm($d['sub'] ?? '');
                if ($s !== '' && ! isset($otherSubs[$s])) {
                    $otherSubs[$s] = $d['label'];
                }
            }
        }

        $steps = [];
        $legacy = [];
        foreach ($saved as $i => $e) {
            if (! is_array($e) || ! isset($e['status'])) {
                continue;
            }
            $note = self::norm($e['note'] ?? '');
            $label = null;
            $legacyLabel = null;
            $rank = 1;
            // Slightly reworded old descriptions: match on the opening words.
            if ($note !== '' && ! isset($bySub[$note]) && ! isset($otherSubs[$note]) && ! isset(self::LEGACY_NOTES[$note]) && ! isset(self::LEGACY_LABELS[$note])) {
                foreach ([$bySub, $otherSubs] as $map) {
                    foreach ($map as $sub => $lab) {
                        if (strlen($note) >= 18 && strncmp($sub, $note, 18) === 0) {
                            $note = $sub;
                            break 2;
                        }
                    }
                }
            }

            if ($note !== '' && isset($bySub[$note])) {
                $label = $bySub[$note];
                $rank = 2;
            } elseif ($note !== '' && isset(self::LEGACY_NOTES[$note])) {
                foreach (self::LEGACY_NOTES[$note] as $cand) {
                    if (isset($current[strtolower($cand)])) {
                        $label = $current[strtolower($cand)];
                        break;
                    }
                }
                $legacyLabel = $label ? null : self::LEGACY_NOTES[$note][0];
            } elseif ($note !== '' && isset($otherSubs[$note])) {
                $cand = $otherSubs[$note];
                if (isset($current[strtolower($cand)])) {
                    $label = $current[strtolower($cand)];
                } else {
                    foreach (self::EQUIVALENT[$cand] ?? [] as $eq) {
                        if (isset($current[strtolower($eq)])) {
                            $label = $current[strtolower($eq)];
                            break;
                        }
                    }
                }
                $legacyLabel = $label ? null : $cand;
            } elseif ($note !== '' && isset(self::LEGACY_LABELS[$note])) {
                $legacyLabel = self::LEGACY_LABELS[$note];
            } elseif ($note === '' && isset($defs[$i]['label'])) {
                // No description saved at all — best available evidence is its position.
                $label = $defs[$i]['label'];
            } elseif (str_starts_with($note, 'enter the assessment date')) {
                // Earlier wording of the MICH "Health Risk Assessment date" step.
                $label = $current['health risk assessment date'] ?? null;
                $legacyLabel = $label ? null : 'Health Risk Assessment date';
            } else {
                $legacyLabel = 'Earlier step '.((int) $i + 1).': '.mb_substr(trim((string) ($e['note'] ?? '')), 0, 60);
            }

            $entry = [
                'status' => $e['status'],
                'date' => $e['date'] ?? null,
                'changed_by' => $e['changed_by'] ?? null,
                'changed_at' => $e['changed_at'] ?? null,
            ];

            if ($label !== null) {
                $entry['_rank'] = $rank;
                if (isset($steps[$label])) {
                    // Two old entries point at the same step — keep the one saved under the
                    // current list (then the newer one); archive the other.
                    $old = $steps[$label];
                    $keepNew = $rank !== ($old['_rank'] ?? 1)
                        ? $rank > ($old['_rank'] ?? 1)
                        : strcmp((string) ($entry['changed_at'] ?? ''), (string) ($old['changed_at'] ?? '')) > 0;
                    $loser = $keepNew ? $steps[$label] : $entry;
                    unset($loser['_rank']);
                    $legacy[] = array_merge(['label' => $label.' (older entry)'], $loser);
                    if ($keepNew) {
                        $steps[$label] = $entry;
                    }
                } else {
                    $steps[$label] = $entry;
                }
            } else {
                $legacy[] = array_merge(['label' => $legacyLabel], $entry);
            }
        }

        foreach ($steps as $k => $v) {
            unset($steps[$k]['_rank']);
        }

        return ['steps' => $steps, 'legacy' => $legacy];
    }

    protected static function norm($s): string
    {
        $s = strtolower(trim((string) $s));
        $s = str_replace(['&amp;', "\u{2013}", "\u{2014}"], ['&', '-', '-'], $s);

        return preg_replace('/\s+/', ' ', $s);
    }
}