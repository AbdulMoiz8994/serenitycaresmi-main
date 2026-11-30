<?php

namespace App\Support;

use App\Models\Setting;

/**
 * Admin-configurable default employment values applied when a new caregiver
 * profile is created (Pay schedule, Pay type, Hourly rate). Editable in
 * Admin Settings → Caregiver employment defaults. Existing profiles keep their
 * own values; these only seed a fresh profile and can always be changed.
 */
class CaregiverEmploymentDefaults
{
    public const SETTING_KEY = 'caregiver.employment_defaults';

    /** Shipped defaults if an admin hasn't set their own. */
    public static function shipped(): array
    {
        return [
            'pay_schedule' => 'Monthly',
            'pay_type'     => 'W-2 · hourly',
            'hourly_wage'  => 17.50,
        ];
    }

    /** Effective defaults = saved values merged over the shipped ones. */
    public static function all(): array
    {
        $saved = Setting::where('key', self::SETTING_KEY)->value('value_payload');
        $saved = is_array($saved) ? array_filter($saved, fn ($v) => $v !== null && $v !== '') : [];

        return array_merge(self::shipped(), $saved);
    }

    public static function paySchedule(): string
    {
        return (string) self::all()['pay_schedule'];
    }

    public static function payType(): string
    {
        return (string) self::all()['pay_type'];
    }

    public static function hourlyWage(): float
    {
        return (float) self::all()['hourly_wage'];
    }

    public static function save(array $data): void
    {
        Setting::updateOrCreate(
            ['key' => self::SETTING_KEY],
            [
                'value_payload' => array_merge(self::shipped(), array_filter($data, fn ($v) => $v !== null && $v !== '')),
                'group'         => 'caregiver',
            ],
        );
    }
}
