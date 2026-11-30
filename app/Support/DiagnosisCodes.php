<?php

namespace App\Support;

use App\Models\Setting;

/**
 * Admin-managed ICD-10 diagnosis code list for the client's
 * "Primary Care Physician & Medical" section.
 *
 * The picker on the client chart offers these codes in a dropdown while still
 * allowing a staff member (or an AI agent) to type any code manually. Choosing a
 * known code auto-fills its description. The list is edited in
 * Admin Settings → Diagnosis Codes (ICD-10); until it is, the shipped default
 * (the single most common home-care code) is used.
 */
class DiagnosisCodes
{
    public const SETTING_KEY = 'medical.icd10_codes';

    /**
     * @return array<int, array{code:string, description:string}>
     */
    public static function defaults(): array
    {
        return [
            ['code' => 'Z74.1', 'description' => 'Need for assistance with personal care'],
        ];
    }

    /**
     * The configured code list (falling back to the shipped default).
     *
     * @return array<int, array{code:string, description:string}>
     */
    public static function list(): array
    {
        $saved = Setting::where('key', self::SETTING_KEY)->value('value_payload');

        if (! is_array($saved) || count($saved) === 0) {
            return self::defaults();
        }

        $clean = [];
        foreach ($saved as $row) {
            $code = is_array($row) ? trim((string) ($row['code'] ?? '')) : trim((string) $row);
            if ($code === '') {
                continue;
            }
            $clean[] = [
                'code' => $code,
                'description' => is_array($row) ? trim((string) ($row['description'] ?? '')) : '',
            ];
        }

        return count($clean) > 0 ? $clean : self::defaults();
    }

    /**
     * [code => description] map used to auto-fill the description when a known
     * code is picked.
     *
     * @return array<string, string>
     */
    public static function map(): array
    {
        $map = [];
        foreach (self::list() as $row) {
            $map[$row['code']] = $row['description'];
        }

        return $map;
    }

    /**
     * Persist the code list.
     *
     * @param  array<int, array{code?:string, description?:string}>  $codes
     */
    public static function save(array $codes): void
    {
        $clean = [];
        foreach ($codes as $row) {
            $code = trim((string) ($row['code'] ?? ''));
            if ($code === '') {
                continue;
            }
            $clean[] = [
                'code' => $code,
                'description' => trim((string) ($row['description'] ?? '')),
            ];
        }

        Setting::updateOrCreate(
            ['key' => self::SETTING_KEY],
            ['group' => 'medical', 'value_payload' => $clean],
        );
    }
}
