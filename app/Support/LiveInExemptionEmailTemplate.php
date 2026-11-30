<?php

namespace App\Support;

use App\Models\Client;
use App\Models\Setting;

/**
 * Editable email used to send a completed Live-In Caregiver Exemption form to
 * the worker on file — the Adult Services Worker (DHS) or the Case Coordinator
 * (MICH). Subject/body are admin-editable and persist in Settings; placeholders
 * are filled per client when the send is previewed. Mirrors ReassessmentEmailTemplate.
 */
class LiveInExemptionEmailTemplate
{
    public const SETTING_KEY = 'authorization.live_in_exemption_email';

    public static function defaultSubject(): string
    {
        return 'Live-In Caregiver Exemption — {client_name}';
    }

    public static function defaultBody(): string
    {
        return "Hello {recipient_name},\n\n"
            ."Please find attached the completed Live-In Caregiver Exemption form for {client_name},"
            ." whose live-in caregiver is {caregiver_name}. This confirms the caregiver resides in the"
            ." same household as the beneficiary and requests the live-in EVV exemption.\n\n"
            ."Please review and confirm approval at your convenience, and let us know if you need anything"
            ." further from us to complete it.\n\n"
            ."Thank you,\n{sender_name}\n{agency_name}";
    }

    /** The stored (or default) subject template, before placeholder substitution. */
    public static function subjectTemplate(): string
    {
        $saved = Setting::where('key', self::SETTING_KEY)->value('value_payload');

        return trim((string) ($saved['subject'] ?? '')) ?: self::defaultSubject();
    }

    /** The stored (or default) body template, before placeholder substitution. */
    public static function bodyTemplate(): string
    {
        $saved = Setting::where('key', self::SETTING_KEY)->value('value_payload');

        return trim((string) ($saved['body'] ?? '')) ?: self::defaultBody();
    }

    /**
     * Fill placeholders for a specific client. Returns ['subject' => .., 'body' => ..].
     *
     * @param  \App\Models\Contact|\App\Models\User|null  $worker
     * @return array{subject:string, body:string}
     */
    public static function renderFor(Client $client, string $program, string $recipientRole, $worker = null, ?string $senderName = null, ?string $subject = null, ?string $body = null): array
    {
        $subject = ($subject !== null && trim($subject) !== '') ? $subject : self::subjectTemplate();
        $body = ($body !== null && trim($body) !== '') ? $body : self::bodyTemplate();

        $agency = app(\App\Services\AgencyIdentityService::class)->primaryOrganization();
        $caregiver = $client->primary_caregiver;

        $map = [
            '{recipient_name}' => $worker?->name ?: $recipientRole,
            '{recipient_role}' => $recipientRole,
            '{client_name}' => trim(($client->first_name ?? '').' '.($client->last_name ?? '')),
            '{caregiver_name}' => $caregiver ? trim($caregiver->first_name.' '.$caregiver->last_name) : 'the caregiver',
            '{agency_name}' => $agency?->name ?: 'Supportive Solutions Home Care',
            '{sender_name}' => $senderName ?: (auth()->user()?->name ?? ''),
        ];

        return [
            'subject' => strtr($subject, $map),
            'body' => strtr($body, $map),
        ];
    }

    /** Persist an edited subject/body as the new default template. */
    public static function save(string $subject, string $body): void
    {
        Setting::updateOrCreate(
            ['key' => self::SETTING_KEY],
            ['group' => 'authorization', 'value_payload' => [
                'subject' => trim($subject),
                'body' => trim($body),
            ]],
        );
    }
}
