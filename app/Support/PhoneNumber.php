<?php

namespace App\Support;

/**
 * US phone numbers as the mobile app sends them. Stored numbers are free text
 * ("(313) 555-0277"), so everything is compared as 11 digits: 1 + area + number.
 */
final class PhoneNumber
{
    /** 11-digit form ("13135550277"), or null when it is not a US number. */
    public static function digits(?string $input): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $input) ?? '';

        if (strlen($digits) === 10) {
            return '1'.$digits;
        }

        if (strlen($digits) === 11 && $digits[0] === '1') {
            return $digits;
        }

        return null;
    }

    public static function e164(string $digits): string
    {
        return '+'.$digits;
    }

    /** "(•••) •••-0277": what the sign-in screen shows after a code is sent. */
    public static function masked(string $digits): string
    {
        return '(•••) •••-'.substr($digits, -4);
    }

    /** "(313) 555-0277": how the number is written on a profile. */
    public static function pretty(string $digits): string
    {
        $ten = substr($digits, -10);

        return sprintf('(%s) %s-%s', substr($ten, 0, 3), substr($ten, 3, 3), substr($ten, 6, 4));
    }
}
