<?php

namespace App\Http\Controllers;

use App\Models\Permission;
use App\Models\Role;

class SettingsController extends Controller
{
    public function index()
    {
        // Sep 30 2026: one Settings page with a left menu — open the first section.
        return redirect()->route('settings.global', ['tab' => 'agency-profile']);
    }

    public function roles()
    {
        // Staff types and their checkboxes live on the Staff tab now.
        return redirect()->route('staff.index', ['tab' => 'staff']);
    }

    public function apiKeys()
    {
        if (auth()->user()->isSuperAdmin()) {
            return redirect()->route('settings.global', ['tab' => 'credential-vault']);
        }

        return redirect()
            ->route('settings.index')
            ->with('warning', 'Integration credentials are managed in Global Settings by platform administrators.');
    }

    public function onboardingSteps(\Illuminate\Http\Request $request)
    {
        $program = \App\Support\OnboardingSteps::normalizeProgram($request->query('program'));

        return view('pages.settings.onboarding-steps', [
            'title' => 'Onboarding / Screening Steps',
            'program' => $program ?? 'default',
            'programs' => [
                'default' => 'Default (all programs)',
                'DHS' => 'DHS · Home Help',
                'MICH' => 'MICH · Waiver',
            ],
            'steps' => \App\Support\OnboardingSteps::list($program),
        ]);
    }

    public function updateOnboardingSteps(\Illuminate\Http\Request $request)
    {
        $validated = $request->validate([
            'program' => ['nullable', 'string', 'max:10'],
            'steps' => ['nullable', 'array', 'max:40'],
            'steps.*.label' => ['nullable', 'string', 'max:150'],
            'steps.*.sub' => ['nullable', 'string', 'max:250'],
        ]);

        $program = \App\Support\OnboardingSteps::normalizeProgram($validated['program'] ?? null);

        \App\Support\OnboardingSteps::save($validated['steps'] ?? [], $program);

        return redirect()
            ->route('settings.onboarding-steps', $program ? ['program' => $program] : [])
            ->with('success', 'Onboarding / screening steps saved'.($program ? ' for '.$program.'.' : '.'));
    }

    public function insurers()
    {
        return view('pages.settings.insurers', [
            'title' => 'Insurance Companies & Steps',
            'rows' => \App\Support\InsurerAddonSteps::all(),
            'insurers' => array_values(\App\Support\DirectoryMcoOptions::list()),
            'michSteps' => collect(\App\Support\OnboardingSteps::defaults('MICH'))->pluck('label')->all(),
        ]);
    }

    public function updateInsurers(\Illuminate\Http\Request $request)
    {
        $validated = $request->validate([
            'rows' => ['nullable', 'array', 'max:100'],
            'rows.*.insurer' => ['nullable', 'string', 'max:150'],
            'rows.*.after' => ['nullable', 'string', 'max:150'],
            'rows.*.label' => ['nullable', 'string', 'max:150'],
            'rows.*.sub' => ['nullable', 'string', 'max:250'],
        ]);

        \App\Support\InsurerAddonSteps::save($validated['rows'] ?? []);

        return redirect()
            ->route('settings.insurers')
            ->with('success', 'Insurance-specific steps saved.');
    }

    public function payerRequestRules()
    {
        $rules = \App\Support\PayerRequestRules::all();
        $payers = \App\Support\PayerRequestRules::payers();
        $known = array_map('mb_strtolower', $payers);

        // Active-client count per payer, and any payer in use that isn't in
        // the Directory yet (so every payer a client actually has can get a rule).
        $counts = [];
        foreach (\App\Models\Client::with(['coverageType', 'statusRecord'])->get() as $c) {
            $status = $c->statusRecord?->name ?? $c->status ?? 'Active';
            if (\App\Support\ClientRegistryStatus::normalize($status) !== 'active') {
                continue;
            }
            $payer = trim((string) $c->mco_name);
            if ($payer === '' && $c->program_label === 'DHS') {
                $payer = \App\Support\PayerRequestRules::DHS_PAYER;
            }
            if ($payer === '') {
                continue;
            }
            $k = mb_strtolower($payer);
            $counts[$k] = ($counts[$k] ?? 0) + 1;
            if (! in_array($k, $known, true)) {
                $payers[] = $payer;
                $known[] = $k;
            }
        }

        return view('pages.settings.payer-request-rules', [
            'title' => 'Payer request rules',
            'payers' => $payers,
            'rules' => $rules,
            'counts' => $counts,
        ]);
    }

    public function updatePayerRequestRules(\Illuminate\Http\Request $request)
    {
        $validated = $request->validate([
            'rows' => ['nullable', 'array', 'max:200'],
            'rows.*.payer' => ['required', 'string', 'max:150'],
            'rows.*.method' => ['nullable', 'in:email,fax,portal'],
            'rows.*.send_to' => ['nullable', 'in:coord,asw,payer'],
            'rows.*.destination' => ['nullable', 'string', 'max:200'],
            'rows.*.template' => ['nullable', 'in:prior_auth,reassessment,time_task,payer_form'],
            'rows.*.attach' => ['nullable', 'string', 'max:300'],
            'rows.*.note' => ['nullable', 'string', 'max:300'],
        ]);

        // A fax or portal rule that goes straight to the payer needs somewhere to go.
        foreach ($validated['rows'] ?? [] as $row) {
            $m = $row['method'] ?? '';
            if (($m === 'fax' || $m === 'portal' || ($m === 'email' && ($row['send_to'] ?? '') === 'payer'))
                && ($row['send_to'] ?? 'coord') === 'payer' && trim((string) ($row['destination'] ?? '')) === '') {
                return back()->withInput()->withErrors([
                    'rows' => ($row['payer'] ?? 'A payer').': add the '.($m === 'fax' ? 'fax number' : ($m === 'portal' ? 'portal name or link' : 'email address')).' or send it to the coordinator instead.',
                ]);
            }
        }

        \App\Support\PayerRequestRules::save($validated['rows'] ?? []);

        return redirect()
            ->route('settings.payer-request-rules')
            ->with('success', 'Payer request rules saved. New requests use them right away.');
    }

    public function employmentDefaults()
    {
        return view('pages.settings.employment-defaults', [
            'title'    => 'Caregiver employment defaults',
            'defaults' => \App\Support\CaregiverEmploymentDefaults::all(),
            'cadence' => app(\App\Services\GlobalSettingsService::class)->forGroup('programs'),
            'batchDays' => config('global_settings.batch_build_days', []),
            'payDays' => config('global_settings.pay_days', []),
        ]);
    }

    public function updateEmploymentDefaults(\Illuminate\Http\Request $request)
    {
        $validated = $request->validate([
            'pay_schedule' => ['required', 'string', 'in:Weekly,Bi-weekly,Semi-monthly,Monthly'],
            'pay_type'     => ['required', 'string', 'max:60'],
            'hourly_wage'  => ['required', 'numeric', 'min:0', 'max:1000'],
                        'valora_start_month' => ['nullable', 'date_format:Y-m'],
        ]);

        \App\Support\CaregiverEmploymentDefaults::save(\Illuminate\Support\Arr::only($validated, ['pay_schedule', 'pay_type', 'hourly_wage']));
        app(\App\Services\GlobalSettingsService::class)->update([
                        'programs.valora_start_month' => $validated['valora_start_month'] ?? null,
        ]);

        return redirect()
            ->route('settings.employment-defaults')
            ->with('success', 'Caregiver employment defaults saved.');
    }

    public function reassessmentEmail()
    {
        return view('pages.settings.reassessment-email', [
            'title' => 'Reassessment request email',
            'subject' => \App\Support\ReassessmentEmailTemplate::subjectTemplate(),
            'body' => \App\Support\ReassessmentEmailTemplate::bodyTemplate(),
        ]);
    }

    public function updateReassessmentEmail(\Illuminate\Http\Request $request)
    {
        $validated = $request->validate([
            'subject' => ['required', 'string', 'max:250'],
            'body' => ['required', 'string', 'max:5000'],
        ]);

        \App\Support\ReassessmentEmailTemplate::save($validated['subject'], $validated['body']);

        return redirect()
            ->route('settings.reassessment-email')
            ->with('success', 'Reassessment request email template saved.');
    }

    public function timeTaskRequestEmail()
    {
        return view('pages.settings.time-task-request-email', [
            'title' => 'Time & Task sheet request email',
            'subject' => \App\Support\TimeTaskRequestEmailTemplate::subjectTemplate(),
            'body' => \App\Support\TimeTaskRequestEmailTemplate::bodyTemplate(),
        ]);
    }

    public function updateTimeTaskRequestEmail(\Illuminate\Http\Request $request)
    {
        $validated = $request->validate([
            'subject' => ['required', 'string', 'max:250'],
            'body' => ['required', 'string', 'max:5000'],
        ]);

        \App\Support\TimeTaskRequestEmailTemplate::save($validated['subject'], $validated['body']);

        return redirect()
            ->route('settings.time-task-request-email')
            ->with('success', 'Time & Task sheet request email template saved.');
    }

    public function priorAuthRequestEmail()
    {
        return view('pages.settings.prior-auth-request-email', [
            'title' => 'Prior Authorization request email',
            'subject' => \App\Support\PriorAuthorizationRequestEmailTemplate::subjectTemplate(),
            'body' => \App\Support\PriorAuthorizationRequestEmailTemplate::bodyTemplate(),
        ]);
    }

    public function updatePriorAuthRequestEmail(\Illuminate\Http\Request $request)
    {
        $validated = $request->validate([
            'subject' => ['required', 'string', 'max:250'],
            'body' => ['required', 'string', 'max:5000'],
        ]);

        \App\Support\PriorAuthorizationRequestEmailTemplate::save($validated['subject'], $validated['body']);

        return redirect()
            ->route('settings.prior-auth-request-email')
            ->with('success', 'Prior Authorization request email template saved.');
    }

    public function liveInExemptionEmail()
    {
        return view('pages.settings.live-in-exemption-email', [
            'title' => 'Live-in exemption email',
            'subject' => \App\Support\LiveInExemptionEmailTemplate::subjectTemplate(),
            'body' => \App\Support\LiveInExemptionEmailTemplate::bodyTemplate(),
        ]);
    }

    public function updateLiveInExemptionEmail(\Illuminate\Http\Request $request)
    {
        $validated = $request->validate([
            'subject' => ['required', 'string', 'max:250'],
            'body' => ['required', 'string', 'max:5000'],
        ]);

        \App\Support\LiveInExemptionEmailTemplate::save($validated['subject'], $validated['body']);

        return redirect()
            ->route('settings.live-in-exemption-email')
            ->with('success', 'Live-in exemption email template saved.');
    }

    public function faxCoverSheet()
    {
        return view('pages.settings.fax-cover-sheet', [
            'title' => 'Fax cover sheet',
            'message' => \App\Support\FaxCoverSheet::message(),
            'confidentiality' => \App\Support\FaxCoverSheet::confidentiality(),
            'from' => \App\Support\FaxCoverSheet::from(),
        ]);
    }

    public function updateFaxCoverSheet(\Illuminate\Http\Request $request)
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:2000'],
            'confidentiality' => ['required', 'string', 'max:2000'],
        ]);

        \App\Support\FaxCoverSheet::save($validated['message'], $validated['confidentiality']);

        return redirect()
            ->route('settings.fax-cover-sheet')
            ->with('success', 'Fax cover sheet saved.');
    }

    public function diagnosisCodes()
    {
        return view('pages.settings.diagnosis-codes', [
            'title' => 'Diagnosis Codes (ICD-10)',
            'codes' => \App\Support\DiagnosisCodes::list(),
        ]);
    }

    public function updateDiagnosisCodes(\Illuminate\Http\Request $request)
    {
        $validated = $request->validate([
            'codes' => ['nullable', 'array', 'max:300'],
            'codes.*.code' => ['nullable', 'string', 'max:15'],
            'codes.*.description' => ['nullable', 'string', 'max:200'],
        ]);

        \App\Support\DiagnosisCodes::save($validated['codes'] ?? []);

        return redirect()
            ->route('settings.diagnosis-codes')
            ->with('success', 'Diagnosis codes saved.');
    }

    /**
     * Admin screen for billing rates: the DHS Home Help hourly rate and the
     * per-MCO 15-minute unit rates that MICH / ICO claims are priced at.
     */
    public function billingRates()
    {
        return view('pages.settings.billing-rates', [
            'title' => 'Billing Rates',
            'dhsHourly' => \App\Support\BillingRates::dhsHourlyRate(),
            'michRates' => \App\Support\BillingRates::michUnitRates(),
            'michHourly' => app(\App\Services\GlobalSettingsService::class)->michHourlyRate(),
            'programRules' => (function () { try { return app(\App\Services\GlobalSettingsPresenterService::class)->forIndex(null, [])['programRules'] ?? []; } catch (\Throwable) { return []; } })(),
        ]);
    }

    public function updateBillingRates(\Illuminate\Http\Request $request)
    {
        $validated = $request->validate([
            'dhs_hourly' => ['required', 'numeric', 'min:0', 'max:1000'],
            'mich_hourly' => ['required', 'numeric', 'min:1', 'max:500'],
            'mich_rates' => ['nullable', 'array', 'max:60'],
            'mich_rates.*.mco' => ['nullable', 'string', 'max:100'],
            'mich_rates.*.rate' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'mich_rates.*.payer_id' => ['nullable', 'string', 'max:30'],
            'mich_rates.*.modifier' => ['nullable', 'string', 'max:10'],
            'mich_rates.*.channel' => ['nullable', 'string', 'max:20'],
        ]);

        \App\Support\BillingRates::saveDhsHourly((float) $validated['dhs_hourly']);
        app(\App\Services\GlobalSettingsService::class)->update(['programs.mich_hourly_rate' => (float) $validated['mich_hourly']]);
        \App\Support\BillingRates::saveMichRates($validated['mich_rates'] ?? []);

        return redirect()
            ->route('settings.billing-rates')
            ->with('success', 'Billing rates saved.');
    }

    /**
     * Admin screen to manage the default care-task checklist — the tasks a
     * caregiver confirms at clock-out when a shift has no client-specific tasks.
     */
    public function careTasks()
    {
        return view('pages.settings.care-tasks', [
            'title' => 'Care Task Checklist',
            'tasks' => \App\Support\CareTaskChecklist::list(),
        ]);
    }

    public function updateCareTasks(\Illuminate\Http\Request $request)
    {
        $validated = $request->validate([
            'tasks' => ['nullable', 'array', 'max:60'],
            'tasks.*.label' => ['nullable', 'string', 'max:150'],
            'tasks.*.category' => ['nullable', 'string', 'max:60'],
        ]);

        \App\Support\CareTaskChecklist::save($validated['tasks'] ?? []);

        return redirect()
            ->route('settings.care-tasks')
            ->with('success', 'Care task checklist saved.');
    }

    /**
     * Admin screen to manage the client document checklist — the documents staff
     * tick off on each client's Documents tab.
     */
    public function documentChecklist()
    {
        return view('pages.settings.document-checklist', [
            'title' => 'Document Checklist',
            'items' => \App\Support\DocumentChecklistItems::list(),
        ]);
    }

    public function updateDocumentChecklist(\Illuminate\Http\Request $request)
    {
        $validated = $request->validate([
            'items' => ['nullable', 'array', 'max:60'],
            'items.*.label' => ['nullable', 'string', 'max:150'],
            'items.*.key' => ['nullable', 'string', 'max:120'],
        ]);

        \App\Support\DocumentChecklistItems::save($validated['items'] ?? []);

        return redirect()
            ->route('settings.document-checklist')
            ->with('success', 'Document checklist saved.');
    }

    /**
     * Admin screen to manage the list of client statuses (item A5). These drive
     * the Change Status dropdown on a client's profile — adding one here makes it
     * selectable there. Colour is a tone keyword (gray / blue / green / amber /
     * red) used for the badge + dot everywhere the status is shown.
     */
    public function clientStatuses()
    {
        $statuses = \App\Models\Status::where('entity_type', 'Client')
            ->withCount('clients')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return view('pages.settings.client-statuses', [
            'title' => 'Client Statuses',
            'statuses' => $statuses,
            'tones' => \App\Http\Controllers\SettingsController::STATUS_TONES,
        ]);
    }

    /**
     * Tone keywords offered in the UI — kept in sync with the x-ui.pill variants
     * and the client status-tone accessor.
     */
    public const STATUS_TONES = ['gray', 'blue', 'green', 'amber', 'red'];

    public function updateClientStatuses(\Illuminate\Http\Request $request)
    {
        $validated = $request->validate([
            'statuses' => ['nullable', 'array', 'max:60'],
            'statuses.*.id' => ['nullable', 'integer'],
            'statuses.*.name' => ['required', 'string', 'max:60'],
            'statuses.*.color' => ['nullable', 'string', 'in:'.implode(',', self::STATUS_TONES)],
        ]);

        $rows = $validated['statuses'] ?? [];

        // Existing client statuses, keyed by id, with usage counts so we never
        // delete a status a client still points at (that would orphan the client).
        $existing = \App\Models\Status::where('entity_type', 'Client')
            ->withCount('clients')
            ->get()
            ->keyBy('id');

        $keptIds = [];
        $position = 0;
        $duplicateGuard = [];

        foreach ($rows as $row) {
            $name = trim($row['name'] ?? '');
            if ($name === '') {
                continue;
            }

            // Guard against two rows resolving to the same status name.
            $key = mb_strtolower($name);
            if (isset($duplicateGuard[$key])) {
                continue;
            }
            $duplicateGuard[$key] = true;

            $position++;
            $color = $row['color'] ?? 'gray';
            $id = $row['id'] ?? null;

            if ($id && $existing->has($id)) {
                $status = $existing->get($id);
                $status->update([
                    'name' => $name,
                    'color' => $color,
                    'sort_order' => $position,
                ]);
                $keptIds[] = $status->id;
            } else {
                $status = \App\Models\Status::firstOrNew([
                    'entity_type' => 'Client',
                    'name' => $name,
                ]);
                $status->color = $color;
                $status->sort_order = $position;
                $status->save();
                $keptIds[] = $status->id;
            }
        }

        // Anything no longer in the submitted list: delete only if unused.
        $blocked = [];
        foreach ($existing as $id => $status) {
            if (in_array($id, $keptIds, true)) {
                continue;
            }
            if ($status->clients_count > 0) {
                $blocked[] = $status->name.' ('.$status->clients_count.')';

                continue;
            }
            $status->delete();
        }

        $message = 'Client statuses saved.';
        if (! empty($blocked)) {
            $message .= ' Kept in-use status'.(count($blocked) > 1 ? 'es' : '').': '
                .implode(', ', $blocked).' — reassign those clients first to remove.';
        }

        return redirect()
            ->route('settings.client-statuses')
            ->with(empty($blocked) ? 'success' : 'warning', $message);
    }
}