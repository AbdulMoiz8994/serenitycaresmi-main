<?php

namespace App\Support;

use App\Models\Setting;

/**
 * The default care-task checklist a caregiver confirms at clock-out when the
 * shift has no client-specific tasks. Configured in Admin Settings → Care Task
 * Checklist and synced to the iPad clock-out flow. Each shift keeps its own
 * completion log (visit_tasks); this is only the fallback template.
 */
class CareTaskChecklist
{
    public const SETTING_KEY = 'compliance.care_task_checklist';

    /**
     * Shipped defaults — the standard non-skilled home-care tasks.
     *
     * @return array<int, array{label:string, category:string}>
     */
    public static function defaults(): array
    {
        return [
            ['label' => 'Bathing / personal hygiene', 'category' => 'Personal Care'],
            ['label' => 'Dressing', 'category' => 'Personal Care'],
            ['label' => 'Grooming', 'category' => 'Personal Care'],
            ['label' => 'Toileting / incontinence care', 'category' => 'Personal Care'],
            ['label' => 'Mobility / transfer assistance', 'category' => 'Personal Care'],
            ['label' => 'Medication reminder', 'category' => 'Personal Care'],
            ['label' => 'Meal preparation', 'category' => 'Homemaking'],
            ['label' => 'Light housekeeping', 'category' => 'Homemaking'],
            ['label' => 'Laundry', 'category' => 'Homemaking'],
            ['label' => 'Shopping / errands', 'category' => 'Homemaking'],
        ];
    }

    /**
     * The configured checklist (falling back to the shipped defaults).
     *
     * @return array<int, array{label:string, category:string}>
     */
    public static function list(): array
    {
        $saved = Setting::where('key', self::SETTING_KEY)->value('value_payload');

        if (! is_array($saved) || count($saved) === 0) {
            return self::defaults();
        }

        $clean = [];
        foreach ($saved as $task) {
            $label = is_array($task) ? trim((string) ($task['label'] ?? '')) : trim((string) $task);
            if ($label === '') {
                continue;
            }
            $clean[] = [
                'label' => $label,
                'category' => is_array($task) ? trim((string) ($task['category'] ?? '')) : '',
            ];
        }

        return count($clean) > 0 ? $clean : self::defaults();
    }

    /**
     * Persist the checklist.
     *
     * @param  array<int, array{label?:string, category?:string}>  $tasks
     */
    public static function save(array $tasks): void
    {
        $clean = [];
        foreach ($tasks as $task) {
            $label = trim((string) ($task['label'] ?? ''));
            if ($label === '') {
                continue;
            }
            $clean[] = [
                'label' => $label,
                'category' => trim((string) ($task['category'] ?? '')),
            ];
        }

        Setting::updateOrCreate(
            ['key' => self::SETTING_KEY],
            ['group' => 'compliance', 'value_payload' => $clean],
        );
    }
}
