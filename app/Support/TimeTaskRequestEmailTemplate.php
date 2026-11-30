<?php

namespace App\Support;

use App\Models\Client;
use App\Models\Setting;

/**
 * Editable email used to request an updated Time & Task sheet (DHS) / updated
 * authorization units (MICH) from the worker on file — the Adult Services Worker
 * for DHS, the Case Coordinator for MICH. Subject/body are admin-editable and
 * persist in Settings; placeholders fill per client when the window opens.
 *
 * Mirrors ReassessmentEmailTemplate. Staged as a draft only — nothing sends
 * until email (Gmail) delivery is configured.
 */
class TimeTaskRequestEmailTemplate
{
    public const SETTING_KEY = 'authorization.time_task_request_email';

    public static function defaultSubject(): string
    {
        return 'Updated Time & Task sheet request — {client_name}';
    }

    public static function defaultBody(): string
    {
        return "Hello {recipient_name},\n\n"
            ."Could you please send us an updated Time & Task sheet for {client_name}? "
            ."We want to keep our records and services current with the latest authorized tasks and hours.\n\n"
            ."If there have been any changes to the authorized services, please include those as well. "
            ."Let us know if you need anything from us to complete it.\n\n"
            ."Thank you,\n{agency_name}";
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
     * @return array{subject:string, body:string}
     */
    public static function renderFor(Client $client, ?string $recipientName = null, ?string $recipientRole = null, ?string $subject = null, ?string $body = null): array
    {
        $subject = $subject !== null && trim($subject) !== '' ? $subject : self::subjectTemplate();
        $body = $body !== null && trim($body) !== '' ? $body : self::bodyTemplate();

        $agency = app(\App\Services\AgencyIdentityService::class)->primaryOrganization();

        $map = [
            '{client_name}' => trim(($client->first_name ?? '').' '.($client->last_name ?? '')),
            '{recipient_name}' => $recipientName ?: ($recipientRole ?: 'there'),
            '{recipient_role}' => $recipientRole ?: 'Worker',
            '{agency_name}' => $agency?->name ?: 'Supportive Solutions Home Care',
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
