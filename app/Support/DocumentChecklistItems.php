<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Str;

/**
 * The client document checklist — a simple list of documents staff tick off as
 * they're collected. Configured in Admin Settings → Document Checklist. Each
 * client stores which items are checked (clients.document_checklist); this is
 * only the list of items to show.
 */
class DocumentChecklistItems
{
    public const SETTING_KEY = 'documents.checklist';

    /**
     * Shipped defaults.
     *
     * @return array<int, array{key:string, label:string}>
     */
    public static function defaults(): array
    {
        // Medical Needs Form keeps the old 'physician-order-medical' key so
        // clients' ticked state carries over; skilled-nursing Plan of Care
        // was removed (Ali, Sep 26 2026).
        return array_map(function (string $label) {
            $key = match ($label) {
                'Medical Needs Form' => 'physician-order-medical',
                'Time & Task Sheet' => 'time-and-task-sheet',
                default => Str::slug($label),
            };

            return ['key' => $key, 'label' => $label];
        }, [
            'Enrollment / Application',
            'Medical Needs Form',
            'Insurance / MCO Card',
            'Prior Authorization Letter',
            'Time & Task Sheet',
            'ID',
            'SSN',
        ]);
    }

    /**
     * The configured checklist (falling back to the shipped defaults).
     *
     * @return array<int, array{key:string, label:string}>
     */
    public static function list(): array
    {
        $saved = Setting::where('key', self::SETTING_KEY)->value('value_payload');

        if (! is_array($saved) || count($saved) === 0) {
            return self::defaults();
        }

        $clean = [];
        foreach ($saved as $item) {
            $label = is_array($item) ? trim((string) ($item['label'] ?? '')) : trim((string) $item);
            if ($label === '') {
                continue;
            }
            $key = is_array($item) && ! empty($item['key']) ? (string) $item['key'] : Str::slug($label);
            $clean[] = ['key' => $key, 'label' => $label];
        }

        if (count($clean) === 0) {
            return self::defaults();
        }

        // Ensure Time & Task Sheet exists as its own row (split from Prior Auth — Oct 2026).
        // Normalize slug variants (Str::slug turns "&" into a hyphen → time-task-sheet).
        foreach ($clean as &$item) {
            if (in_array($item['key'], ['time-task-sheet', 'time-and-task'], true)
                || (str_contains(strtolower($item['label']), 'time') && str_contains(strtolower($item['label']), 'task'))) {
                $item['key'] = 'time-and-task-sheet';
                if (trim($item['label']) === '' || strtolower($item['label']) === 'time task sheet') {
                    $item['label'] = 'Time & Task Sheet';
                }
            }
        }
        unset($item);

        if (! collect($clean)->contains(fn ($i) => $i['key'] === 'time-and-task-sheet')) {
            $insertAt = collect($clean)->search(fn ($i) => $i['key'] === 'prior-authorization-letter');
            $row = ['key' => 'time-and-task-sheet', 'label' => 'Time & Task Sheet'];
            if ($insertAt === false) {
                $clean[] = $row;
            } else {
                array_splice($clean, $insertAt + 1, 0, [$row]);
            }
        }

        return $clean;
    }

    /**
     * Persist the checklist.
     *
     * @param  array<int, array{label?:string, key?:string}>  $items
     */
    public static function save(array $items): void
    {
        $clean = [];
        $seen = [];
        foreach ($items as $item) {
            $label = trim((string) ($item['label'] ?? ''));
            if ($label === '') {
                continue;
            }
            $key = ! empty($item['key']) ? (string) $item['key'] : Str::slug($label);
            // Keep keys unique so per-client checked state stays stable.
            $base = $key;
            $n = 2;
            while (in_array($key, $seen, true)) {
                $key = $base.'-'.$n++;
            }
            $seen[] = $key;
            $clean[] = ['key' => $key, 'label' => $label];
        }

        Setting::updateOrCreate(
            ['key' => self::SETTING_KEY],
            ['group' => 'documents', 'value_payload' => $clean],
        );
    }

    /**
     * Best-effort match of an uploaded document to a checklist item key, so filing
     * a document auto-ticks its checklist row. Matches on the document's name, type,
     * and folder/category against each item's label words (plus a few synonyms for
     * the common forms). Returns null when nothing matches confidently.
     */
    public static function keyForDocument(?string $name, ?string $type, ?string $category): ?string
    {
        $nameHay = ' '.strtolower(trim(($name ?? '').' '.($type ?? ''))).' ';
        $fullHay = ' '.strtolower(trim(($name ?? '').' '.($type ?? '').' '.($category ?? ''))).' ';
        if (trim($fullHay) === '') {
            return null;
        }

        // Synonyms keyed by a stem that appears in the default item keys/labels.
        // Avoid bare "intake" — that matches the folder label and steals ID uploads.
        $synonyms = [
            'time-and-task' => [
                'time and task', 'time & task', 'task sheet', 'time and taks', 'time task',
            ],
            'prior-authorization' => [
                'prior auth', 'authorization', 'pa letter', ' pa ', 'auth letter',
                'dhs-1210', 'dhs 1210',
            ],
            'insurance' => ['insurance', 'mco', 'medicaid card', 'coverage card', 'member card', 'health card', 'mi health'],
            'physician' => ['physician', 'doctor', 'md order', 'medical order', 'medical needs', 'msa-4676', 'msa 4676', '4676'],
            'plan-of-care' => ['plan of care', 'assessment', 'care plan', ' poc '],
            'enrollment' => ['enrollment', 'application', 'enroll', 'dhs-390', 'dhs 390', 'client application'],
            'id' => ['photo id', ' id ', 'identification', 'driver', 'license', 'state id', 'client id'],
            'ssn' => ['ssn', 'social security', 'ss card'],
        ];

        // Pass 1: name/type only (specific). Pass 2: include folder/category.
        foreach ([$nameHay, $fullHay] as $hay) {
            if (trim($hay) === '') {
                continue;
            }
            $match = self::matchHaystack($hay, $synonyms);
            if ($match !== null) {
                return $match;
            }
        }

        return null;
    }

    /**
     * @param  array<string, list<string>>  $synonyms
     */
    private static function matchHaystack(string $hay, array $synonyms): ?string
    {
        foreach (self::list() as $item) {
            $key = strtolower($item['key']);
            $label = strtolower($item['label']);

            $tokens = array_values(array_filter(
                preg_split('/[^a-z0-9]+/', $label),
                fn ($t) => strlen($t) >= 3 && ! in_array($t, ['and', 'the', 'for', 'with', 'plan', 'form'], true)
            ));
            if ($tokens && collect($tokens)->every(fn ($t) => str_contains($hay, $t))) {
                return $item['key'];
            }

            foreach ($synonyms as $stem => $phrases) {
                $stemWords = str_replace('-', ' ', $stem);
                if (str_contains($key, $stem) || str_contains($label, $stemWords)) {
                    foreach ($phrases as $p) {
                        if (str_contains($hay, $p)) {
                            return $item['key'];
                        }
                    }
                }
            }
        }

        return null;
    }
}
