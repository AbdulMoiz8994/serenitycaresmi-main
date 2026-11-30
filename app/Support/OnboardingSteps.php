<?php

namespace App\Support;

use App\Models\Setting;

/**
 * Configurable onboarding / screening step list for the client Intake tab.
 *
 * Steps can be configured globally OR per program (DHS vs MICH) in
 * Admin Settings → Onboarding / Screening Steps. Resolution order for a client
 * is: program-specific list → global list → shipped defaults. Per-client
 * progress (status + timestamp + who) is stored on the client, not here.
 */
class OnboardingSteps
{
    public const SETTING_KEY = 'intake.onboarding_steps';

    /** Programs that can carry their own step list. */
    public const PROGRAMS = ['DHS', 'MICH'];

    /**
     * Request-local cache of readKey() results (including misses).
     * IntakeTracker hits list() once per pending client on the registry.
     *
     * @var array<string, array<int, array{label:string, sub:string}>|null>
     */
    protected static array $readCache = [];

    /**
     * The shipped default step list. Program-specific (DHS vs MICH) so a new
     * chart starts on the right checklist; falls back to a generic list when the
     * program is unknown. Admins can still override any of these per program in
     * Settings → Onboarding / Screening Steps.
     *
     * @return array<int, array{label:string, sub:string}>
     */
    public static function defaults(?string $program = null): array
    {
        $program = self::normalizeProgram($program);

        if ($program === 'DHS') {
            return [
                ['label' => 'Eligibility verified', 'sub' => 'Medicaid-only → DHS; dual Medicare + Medicaid → MICH (HIDE-SNP)'],
                ['label' => 'Application completed', 'sub' => 'SSHC Application, DHS-390, MSA-4676'],
                ['label' => 'Medical Needs form requested & faxed', 'sub' => 'Faxed with cover letter; re-fax every 2 days until received'],
                ['label' => 'Faxed to DHS county office', 'sub' => 'Medical Needs form submitted to the county'],
                ['label' => 'Case coordinator / ASW retrieved', 'sub' => 'Call county 2–3 business days after submission; follow up if pending'],
                ['label' => 'Coordinator saved & intro email sent', 'sub' => 'Saved to Directory; MSA-4676 + Medical Needs attached'],
                ['label' => 'Client notified of assigned worker', 'sub' => 'Text client; ask them to forward any mail'],
                ['label' => 'Awaiting assessment date', 'sub' => '45-business-day clock; follow up ~day 30; add to calendar; remind day before'],
                ['label' => 'Assessment completed', 'sub' => 'Request the Time & Task sheet from the worker'],
                ['label' => 'Approved & activated', 'sub' => 'Time & Task received; welcome call, app setup, welcome folder'],
            ];
        }

        if ($program === 'MICH') {
            return [
                ['label' => 'Eligibility verified', 'sub' => 'Dual eligibility → HIDE-SNP / MICH plan'],
                ['label' => 'Application completed', 'sub' => 'SSHC Application'],
                ['label' => 'Medical Needs form on file', 'sub' => 'Backup request; stop once PA received'],
                ['label' => 'Case coordinator identified', 'sub' => 'Contact insurer for the assigned coordinator'],
                ['label' => 'Health Risk Assessment requested', 'sub' => 'Three-way call with coordinator; request personal-care HRA; schedule it'],
                ['label' => 'Health Risk Assessment date', 'sub' => 'Enter the date of the assessment — it auto-populates the calendar and tasks'],
                ['label' => 'Assessment prep', 'sub' => 'Auto-set to the business day before the assessment; remind & prepare the client'],
                ['label' => 'Prior authorization requested', 'sub' => 'Request / obtain the PA from the plan'],
                ['label' => 'Approved & activated', 'sub' => 'Add PA to system; notify client + caregiver; welcome / setup'],
            ];
        }

        return [
            ['label' => 'Eligibility verified', 'sub' => 'Medicaid / dual eligibility confirmed'],
            ['label' => 'Program determined & client chart created', 'sub' => 'Status set to Pending Application'],
            ['label' => 'Application completed', 'sub' => 'Program application package on file'],
            ['label' => 'Case coordinator identified', 'sub' => 'Coordinator / ASW retrieved and saved'],
            ['label' => 'Assessment scheduled', 'sub' => 'Assessment date on the calendar'],
            ['label' => 'Prior Authorization / Time & Task received', 'sub' => 'Authorization on file'],
            ['label' => 'Caregiver linked & background checks cleared', 'sub' => 'CHAMPS, ICHAT, SAM, OIG all clear'],
            ['label' => 'Approved & activated', 'sub' => 'Services live'],
        ];
    }

    /** Normalise a program string to a supported key, or null for the global list. */
    public static function normalizeProgram(?string $program): ?string
    {
        $program = strtoupper(trim((string) $program));

        return in_array($program, self::PROGRAMS, true) ? $program : null;
    }

    protected static function keyFor(?string $program): string
    {
        $program = self::normalizeProgram($program);

        return $program ? self::SETTING_KEY.'.'.$program : self::SETTING_KEY;
    }

    /**
     * The configured step list for a program (falling back to the global list,
     * then the shipped defaults).
     *
     * @return array<int, array{label:string, sub:string}>
     */
    public static function list(?string $program = null): array
    {
        foreach (array_values(array_unique([self::keyFor($program), self::SETTING_KEY])) as $key) {
            $clean = self::readKey($key);
            if ($clean !== null) {
                return $clean;
            }
        }

        return self::defaults($program);
    }

    /**
     * @return array<int, array{label:string, sub:string}>|null
     */
    protected static function readKey(string $key): ?array
    {
        if (array_key_exists($key, self::$readCache)) {
            return self::$readCache[$key];
        }

        $saved = Setting::where('key', $key)->value('value_payload');

        if (! is_array($saved) || count($saved) === 0) {
            return self::$readCache[$key] = null;
        }

        $clean = [];
        foreach ($saved as $step) {
            $label = is_array($step) ? trim((string) ($step['label'] ?? '')) : trim((string) $step);
            if ($label === '') {
                continue;
            }
            $clean[] = [
                'label' => $label,
                'sub' => is_array($step) ? trim((string) ($step['sub'] ?? '')) : '',
            ];
        }

        return self::$readCache[$key] = count($clean) > 0 ? $clean : null;
    }

    /** Clear the request cache after admin saves (and in tests). */
    public static function flushCache(): void
    {
        self::$readCache = [];
    }

    /**
     * Persist a step list for a program (or globally when $program is null).
     *
     * @param  array<int, array{label?:string, sub?:string}>  $steps
     */
    public static function save(array $steps, ?string $program = null): void
    {
        $clean = [];
        foreach ($steps as $step) {
            $label = trim((string) ($step['label'] ?? ''));
            if ($label === '') {
                continue;
            }
            $clean[] = [
                'label' => $label,
                'sub' => trim((string) ($step['sub'] ?? '')),
            ];
        }

        self::flushCache();

        Setting::updateOrCreate(
            ['key' => self::keyFor($program)],
            ['group' => 'intake', 'value_payload' => $clean],
        );
    }
}
