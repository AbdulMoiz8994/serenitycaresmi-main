<?php

namespace App\Support;

use Carbon\Carbon;

class DocumentMigrationNormalizer
{
    public static function name(?string $first, ?string $last): string
    {
        $full = trim(preg_replace('/\s+/', ' ', trim((string) $first).' '.trim((string) $last)) ?? '');

        return self::fold($full);
    }

    public static function fullName(?string $name): string
    {
        return self::fold((string) $name);
    }

    public static function fold(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $value = preg_replace('/[^a-z0-9\s]/', ' ', $value) ?? $value;
        $value = preg_replace('/\s+/', ' ', $value) ?? $value;

        return trim($value);
    }

    public static function phone(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';
        if ($digits === '') {
            return null;
        }
        if (strlen($digits) > 10) {
            $digits = substr($digits, -10);
        }

        return strlen($digits) >= 7 ? $digits : null;
    }

    public static function email(?string $email): ?string
    {
        $email = strtolower(trim((string) $email));
        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }

        return $email;
    }

    public static function dob(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance($value)->format('Y-m-d');
        }
        if (is_numeric($value)) {
            try {
                return Carbon::instance(\PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float) $value))->format('Y-m-d');
            } catch (\Throwable) {
                // fall through
            }
        }
        try {
            return Carbon::parse((string) $value)->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }

    public static function id(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '' || strcasecmp($value, 'n/a') === 0 || $value === '0') {
            return null;
        }

        return preg_replace('/\s+/', '', $value) ?: null;
    }

    public static function folderNameKey(string $folderName): string
    {
        return self::fold($folderName);
    }
}
