<?php

namespace App\Support;

use App\Models\Setting;

/**
 * The company fax cover sheet. The From block is pulled from the agency's own
 * identity (Settings → Agency profile), so it's never duplicated; the editable
 * bits — the default message and the confidentiality notice — persist here and
 * are admin-editable at Settings → Fax cover sheet. Per-fax fields (To / Attn /
 * recipient fax / Re / pages) are supplied when a fax is staged.
 */
class FaxCoverSheet
{
    public const SETTING_KEY = 'communications.fax_cover_sheet';

    public static function defaultMessage(): string
    {
        return 'Please see the attached document(s). If any pages are missing or unclear, contact our office and we will resend right away. Thank you.';
    }

    public static function defaultConfidentiality(): string
    {
        return 'CONFIDENTIALITY NOTICE: This facsimile contains protected health information intended only for the individual or entity named above. If you are not the intended recipient, any disclosure, copying, or distribution is prohibited. If you received this in error, please notify us immediately by telephone and destroy all copies.';
    }

    public static function message(): string
    {
        $saved = Setting::where('key', self::SETTING_KEY)->value('value_payload');

        return trim((string) ($saved['message'] ?? '')) ?: self::defaultMessage();
    }

    public static function confidentiality(): string
    {
        $saved = Setting::where('key', self::SETTING_KEY)->value('value_payload');

        return trim((string) ($saved['confidentiality'] ?? '')) ?: self::defaultConfidentiality();
    }

    /** The agency (From) block, from the agency's own identity. */
    public static function from(): array
    {
        $org = app(\App\Services\AgencyIdentityService::class)->primaryOrganization();

        $addressParts = array_filter([
            $org?->legal_address_street,
            trim(implode(', ', array_filter([$org?->legal_address_city, trim(($org?->legal_address_state ?? '').' '.($org?->legal_address_zip ?? ''))]))),
        ]);

        return [
            'name' => $org?->legal_business_name ?: ($org?->name ?: 'Supportive Solutions Home Care'),
            'address' => trim(implode("\n", $addressParts)),
            'phone' => $org?->main_phone ?: '',
            'fax' => $org?->efax_number ?: '',
        ];
    }

    /**
     * Everything the cover-sheet view needs for one fax.
     *
     * @param  array{to?:string,attn?:string,recipient_fax?:string,re?:string,pages?:int|string,message?:string}  $fields
     */
    public static function renderData(array $fields = []): array
    {
        return [
            'from' => self::from(),
            'to' => $fields['to'] ?? '',
            'attn' => $fields['attn'] ?? '',
            'recipient_fax' => $fields['recipient_fax'] ?? '',
            're' => $fields['re'] ?? '',
            'pages' => $fields['pages'] ?? '',
            'message' => ($fields['message'] ?? '') !== '' ? $fields['message'] : self::message(),
            'confidentiality' => self::confidentiality(),
        ];
    }

    public static function save(string $message, string $confidentiality): void
    {
        Setting::updateOrCreate(
            ['key' => self::SETTING_KEY],
            ['group' => 'communications', 'value_payload' => [
                'message' => trim($message),
                'confidentiality' => trim($confidentiality),
            ]],
        );
    }
}
