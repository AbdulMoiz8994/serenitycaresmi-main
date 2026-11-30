<?php

namespace App\Support;

use App\Models\Client;
use App\Models\Setting;

/**
 * Editable email used to ask a DHS case coordinator for an updated authorization
 * ahead of the 6-month reassessment. The subject/body are admin-editable and
 * persist in Settings (edited inline from the request window, "save as default").
 * Placeholders are filled per client when the window opens.
 *
 * Deliberately NOT named "updated Time & Task sheet" in the default copy — it
 * reads as a general request for the updated authorization / reassessment.
 */
class ReassessmentEmailTemplate
{
    public const SETTING_KEY = 'authorization.reassessment_email';

    public static function defaultSubject(): string
    {
        return 'Updated authorization request — {client_name}';
    }

    public static function defaultBody(): string
    {
        return "Hello {coordinator_name},\n\n"
            ."The current authorization for {client_name} is coming up for its 6-month review"
            ." (on file through {reassess_date}). Could you please send the updated authorization so we can keep"
            ." services in place without interruption?\n\n"
            ."Please let us know if you need anything further from us to complete the review.\n\n"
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
    public static function renderFor(Client $client, ?string $subject = null, ?string $body = null): array
    {
        $subject = $subject !== null && trim($subject) !== '' ? $subject : self::subjectTemplate();
        $body = $body !== null && trim($body) !== '' ? $body : self::bodyTemplate();

        $coordinator = $client->caseCoordinator() ?? $client->aswContact();
        $agency = app(\App\Services\AgencyIdentityService::class)->primaryOrganization();
        $reassess = $client->currentAuthorization()?->end_date;

        $map = [
            '{client_name}' => trim(($client->first_name ?? '').' '.($client->last_name ?? '')),
            '{coordinator_name}' => $coordinator?->name ?: 'Coordinator',
            '{reassess_date}' => $reassess ? \Carbon\Carbon::parse($reassess)->format('F j, Y') : 'the upcoming review date',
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
