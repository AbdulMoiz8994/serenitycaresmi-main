<?php

namespace App\Support;

use App\Models\Setting;

/**
 * How each payer (insurance company / program) wants an authorization
 * requested: by email, by fax, or through the payer's own portal; who it goes
 * to; which template or form to use; and what to always attach.
 *
 * Admin-managed on Settings → Payer request rules, stored as one list in the
 * 'authorizations.payer_request_rules' setting. A payer with no saved rule
 * falls back to the behaviour the app has always had: an email draft to the
 * case coordinator on the client's chart (ASW for DHS when no coordinator).
 */
class PayerRequestRules
{
    public const SETTING_KEY = 'authorizations.payer_request_rules';

    /** Label used for DHS Home Help clients, who carry no MCO name. */
    public const DHS_PAYER = 'DHS Home Help (MDHHS)';

    public const METHODS = [
        'email' => 'Email',
        'fax' => 'Fax',
        'portal' => 'Payer portal',
    ];

    public const SEND_TO = [
        'coord' => 'Case coordinator on the chart',
        'asw' => 'Adult Services Worker on the chart',
        'payer' => 'Payer directly',
    ];

    public const TEMPLATES = [
        'prior_auth' => 'Prior authorization request email',
        'reassessment' => 'Updated authorization email',
        'time_task' => 'Time & Task sheet request email',
        'payer_form' => "Payer's own request form",
    ];

    /**
     * Saved rules, keyed by lower-cased payer name.
     *
     * @return array<string, array{payer:string, method:string, send_to:string, destination:string, template:string, attach:string, note:string}>
     */
    public static function all(): array
    {
        $saved = Setting::where('key', self::SETTING_KEY)->value('value_payload');
        if (! is_array($saved)) {
            return [];
        }

        $out = [];
        foreach ($saved as $row) {
            if (! is_array($row)) {
                continue;
            }
            $payer = trim((string) ($row['payer'] ?? ''));
            $method = (string) ($row['method'] ?? '');
            if ($payer === '' || ! isset(self::METHODS[$method])) {
                continue;
            }
            $sendTo = (string) ($row['send_to'] ?? 'coord');
            $template = (string) ($row['template'] ?? '');
            $out[mb_strtolower($payer)] = [
                'payer' => $payer,
                'method' => $method,
                'send_to' => isset(self::SEND_TO[$sendTo]) ? $sendTo : 'coord',
                'destination' => trim((string) ($row['destination'] ?? '')),
                'template' => isset(self::TEMPLATES[$template]) ? $template : '',
                'attach' => trim((string) ($row['attach'] ?? '')),
                'note' => trim((string) ($row['note'] ?? '')),
            ];
        }

        return $out;
    }

    /**
     * The rule for one payer, or the default (email to the coordinator on the
     * chart) when none is saved. 'is_default' tells the UI which it is.
     *
     * @param  array<string, array<string, string>>|null  $all  pre-loaded rules (avoids a query per row)
     * @return array{payer:string, method:string, send_to:string, destination:string, template:string, attach:string, note:string, is_default:bool}
     */
    public static function forPayer(?string $payer, string $program, bool $hasAuth, ?array $all = null): array
    {
        $all ??= self::all();
        $payer = trim((string) $payer);
        $rule = $all[mb_strtolower($payer)] ?? null;

        $defaultTemplate = $program === 'DHS'
            ? ($hasAuth ? 'reassessment' : 'time_task')
            : 'prior_auth';

        if (! $rule) {
            return [
                'payer' => $payer,
                'method' => 'email',
                'send_to' => 'coord',
                'destination' => '',
                'template' => $defaultTemplate,
                'attach' => '',
                'note' => '',
                'is_default' => true,
            ];
        }

        if ($rule['template'] === '') {
            $rule['template'] = $rule['method'] === 'email' ? $defaultTemplate : 'payer_form';
        }
        $rule['is_default'] = false;

        return $rule;
    }

    /**
     * Payers to show on the settings page: DHS Home Help, every payer in
     * Directory → Payers / MCOs, and any payer that already has a saved rule.
     *
     * @return list<string>
     */
    public static function payers(): array
    {
        $names = array_merge([self::DHS_PAYER], DirectoryMcoOptions::list());
        foreach (self::all() as $rule) {
            $names[] = $rule['payer'];
        }

        $seen = [];
        $out = [];
        foreach ($names as $n) {
            $k = mb_strtolower(trim((string) $n));
            if ($k === '' || isset($seen[$k])) {
                continue;
            }
            $seen[$k] = true;
            $out[] = trim((string) $n);
        }

        return $out;
    }

    /**
     * Persist the admin-edited list. Rows whose method is blank ("use the
     * default") are dropped, so the payer falls back to email-to-coordinator.
     *
     * @param  array<int, array<string, mixed>>  $rows
     */
    public static function save(array $rows): void
    {
        $clean = [];
        foreach ($rows as $row) {
            $payer = trim((string) ($row['payer'] ?? ''));
            $method = (string) ($row['method'] ?? '');
            if ($payer === '' || ! isset(self::METHODS[$method])) {
                continue;
            }
            $clean[] = [
                'payer' => $payer,
                'method' => $method,
                'send_to' => (string) ($row['send_to'] ?? 'coord'),
                'destination' => trim((string) ($row['destination'] ?? '')),
                'template' => (string) ($row['template'] ?? ''),
                'attach' => trim((string) ($row['attach'] ?? '')),
                'note' => trim((string) ($row['note'] ?? '')),
            ];
        }

        Setting::updateOrCreate(
            ['key' => self::SETTING_KEY],
            ['group' => 'authorizations', 'value_payload' => $clean],
        );
    }
}
