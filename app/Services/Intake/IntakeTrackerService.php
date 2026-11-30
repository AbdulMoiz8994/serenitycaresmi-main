<?php

namespace App\Services\Intake;

use App\Models\Client;
use App\Support\ClientRegistryStatus;
use App\Support\InsurerAddonSteps;
use App\Support\OnboardingActions;
use App\Support\OnboardingProgress;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Clients → Pending → Intake Tracker (Sep 2026).
 *
 * Read-only view model over data the chart already keeps:
 *  - the client's onboarding step list + progress (same resolution as the
 *    chart's Intake tab: first two steps default to complete),
 *  - staged faxes / emails (client_requests: MedicalNeeds, CountyFax, Auth),
 *  - documents on file (packet check by name),
 *  - contacts (PCP, ASW, case coordinator),
 *  - client notes (the latest one shows on the row),
 *  - assessment date (DHS: intake_assessment_date, MICH: hra_date_received).
 * Nothing here writes; actions post to the existing chart endpoints.
 */
class IntakeTrackerService
{
    public const STAGES = ['Paperwork', 'Medical Needs', 'Submitted', 'Assessment', 'Authorization'];

    /** @param iterable<Client>|null $clients registry clients (already location-scoped) */
    public function rows(?iterable $clients = null): Collection
    {
        $clients = $clients ? collect($clients) : Client::query()->get();

        $pending = $clients->filter(fn (Client $c) => ClientRegistryStatus::normalize($c->statusRecord?->name ?? $c->status ?? '') === 'pending')->values();
        if ($pending->isEmpty()) {
            return collect();
        }

        $pending = new \Illuminate\Database\Eloquent\Collection($pending->all());
        $pending->loadMissing(['contacts', 'documents', 'requests', 'notes', 'caregiverAssignments.employee', 'coverageType']);

        return $pending->map(fn (Client $c) => $this->row($c))
            ->sortBy([['on_us', 'desc'], ['days', 'desc']])
            ->values();
    }

    /**
     * Lightweight map for the Clients registry "Days pending" column.
     * Avoids the full intake tracker (docs + onboarding + notes) on every list load —
     * the Pending board already fetches that via /intake-board/data.
     *
     * @param  iterable<Client>|null  $clients
     * @return array<int, array{d: ?int, f: string}>
     */
    public function pendingDaysMap(?iterable $clients = null): array
    {
        $clients = $clients ? collect($clients) : Client::query()->get();

        $pending = $clients->filter(
            fn (Client $c) => ClientRegistryStatus::normalize($c->statusRecord?->name ?? $c->status ?? '') === 'pending'
        )->values();

        if ($pending->isEmpty()) {
            return [];
        }

        $pending = new \Illuminate\Database\Eloquent\Collection($pending->all());
        $pending->loadMissing(['requests']);

        $now = Carbon::today();
        $map = [];

        foreach ($pending as $c) {
            $program = $c->program_label === 'DHS' ? 'DHS' : ($c->program_label === 'MICH' ? 'MICH' : '—');

            if ($program === 'DHS') {
                $countyFirst = $c->requests->first(
                    fn ($r) => strcasecmp((string) $r->template, 'CountyFax') === 0
                );
                $pendStart = $countyFirst?->created_at ? Carbon::parse($countyFirst->created_at) : null;
                $pendFrom = $pendStart
                    ? 'since sent to DHS '.$pendStart->format('M j')
                    : 'not sent to DHS yet';
            } else {
                $pendStart = $c->intake_date
                    ? Carbon::parse($c->intake_date)
                    : Carbon::parse($c->created_at ?? now());
                $pendFrom = ($program === 'MICH' ? 'since application ' : 'since intake ').$pendStart->format('M j');
            }

            $map[$c->id] = [
                'd' => $pendStart
                    ? (int) max(0, $pendStart->copy()->startOfDay()->diffInDays($now))
                    : null,
                'f' => $pendFrom,
            ];
        }

        return $map;
    }

    public function row(Client $c): array
    {
        $program = $c->program_label === 'DHS' ? 'DHS' : ($c->program_label === 'MICH' ? 'MICH' : '—');
        $defs = InsurerAddonSteps::checklistForClient($c);
        $progress = OnboardingProgress::load($c, $defs);
        $now = Carbon::today();

        $steps = [];
        foreach ($defs as $i => $d) {
            $saved = $progress['steps'][$d['label'] ?? ''] ?? null;
            $steps[] = [
                'i' => $i,
                'label' => $d['label'] ?? '',
                'sub' => $d['sub'] ?? '',
                'status' => $saved['status'] ?? ($i < 2 ? 'complete' : 'pending'),
                'when' => $this->when($saved),
                'by' => $saved['changed_by'] ?? null,
                'stage' => $this->stageOf($d['label'] ?? ''),
            ];
        }
        $curIdx = collect($steps)->search(fn ($s) => ! in_array($s['status'], ['complete', 'n_a'], true));
        $allDone = $curIdx === false;
        if ($allDone) {
            $curIdx = max(0, count($steps) - 1);
        }
        $cur = $steps[$curIdx] ?? ['i' => 0, 'label' => '—', 'sub' => '', 'status' => 'pending', 'when' => null, 'stage' => 0];

        // Days at the current step: when it was started, else when the step before it finished, else chart created.
        $since = $cur['status'] === 'in_progress' && $cur['when'] ? $cur['when'] : null;
        if (! $since) {
            foreach (array_reverse(array_slice($steps, 0, $curIdx)) as $s) {
                if ($s['when']) {
                    $since = $s['when'];
                    break;
                }
            }
        }
        $since = $since ?: Carbon::parse($c->created_at ?? now());
        $days = (int) max(0, $since->copy()->startOfDay()->diffInDays($now));

        // Facts the chart already has.
        $pcp = $c->pcpContact();
        $asw = $c->aswContact();
        $coord = $c->caseCoordinator();
        $reqs = $c->requests->sortBy('created_at')->values();
        $mnReqs = $reqs->filter(fn ($r) => strcasecmp((string) $r->template, 'MedicalNeeds') === 0)->values();
        $countyReq = $reqs->filter(fn ($r) => strcasecmp((string) $r->template, 'CountyFax') === 0)->last();
        $countyFirst = $reqs->first(fn ($r) => strcasecmp((string) $r->template, 'CountyFax') === 0);
        $authReq = $reqs->filter(fn ($r) => strcasecmp((string) $r->template, 'Auth') === 0)->last();
        $mnDoc = $this->findDoc($c, ['medical needs', '6200']);
        $auth = method_exists($c, 'currentAuthorization') ? $c->currentAuthorization() : null;
        // Same field the chart's Intake tab edits for both programs (MICH HRA date / DHS awaiting-assessment date).
        $assessDate = $c->hra_date_received;
        $assessDate = $assessDate ? Carbon::parse($assessDate)->startOfDay() : null;
        $cg = $c->active_assignment?->employee;
        $office = \App\Support\CountyOffices::forClient($c);
        $packet = $this->packet($c, $program);
        $missing = array_keys(array_filter($packet, fn ($ok) => ! $ok));
        $note = $c->notes->first();

        // 45-business-day DHS clock from the county submission.
        $clockStart = $countyFirst?->created_at;
        if (! $clockStart) {
            foreach ($steps as $s) {
                if (str_contains(strtolower($s['label']), 'county') && $s['status'] === 'complete' && $s['when']) {
                    $clockStart = $s['when'];
                }
            }
        }
        $clock = ($program === 'DHS' && $clockStart) ? $this->businessDays(Carbon::parse($clockStart), $now) : null;

        $mnState = null;
        if ($mnDoc) {
            $mnState = 'received';
        } elseif ($mnReqs->isNotEmpty()) {
            $mnState = 'faxed';
        } else {
            $mnState = 'none';
        }
        $mnStepOpen = collect($steps)->contains(fn ($s) => str_contains(strtolower($s['label']), 'medical needs') && ! in_array($s['status'], ['complete', 'n_a'], true));
        $mnFaxes = $mnReqs->count();
        $refaxDue = $mnStepOpen && ! $mnDoc && $mnFaxes > 0
            && (int) Carbon::parse($mnReqs->last()->created_at)->startOfDay()->diffInDays($now) >= 2;

        // Days pending — DHS: from the day the packet went to DHS. MICH: from the day the
        // application was done / intake scanned in (the day we start calling for the coordinator).
        if ($program === 'DHS') {
            $pendStart = $clockStart ? Carbon::parse($clockStart) : null;
            $pendFrom = $pendStart ? 'since sent to DHS '.$pendStart->format('M j') : 'not sent to DHS yet';
        } else {
            $appStep = collect($steps)->first(fn ($s) => str_contains(strtolower($s['label']), 'application'));
            $firstDoc = $c->documents->sortBy('created_at')->first();
            $cands = collect([
                $appStep['when'] ?? null,
                $c->intake_date ? Carbon::parse($c->intake_date) : null,
                $firstDoc?->created_at ? Carbon::parse($firstDoc->created_at) : null,
            ])->filter();
            $pendStart = $cands->isNotEmpty() ? $cands->min() : Carbon::parse($c->created_at ?? now());
            $pendFrom = ($program === 'MICH' ? 'since application ' : 'since intake ').$pendStart->format('M j');
        }
        $pendDays = $pendStart ? (int) max(0, $pendStart->copy()->startOfDay()->diffInDays($now)) : null;

        $n = $this->next($c, $program, $cur, $allDone, compact('pcp', 'asw', 'coord', 'mnReqs', 'mnDoc', 'countyReq', 'authReq', 'auth', 'assessDate', 'missing', 'now', 'office'));

        $tags = $n['tags'];
        if ($days >= 14) {
            $tags[] = ['Stuck 14+ days', 'red'];
        }
        if ($clock !== null && $clock >= 30 && ! $allDone) {
            $tags[] = ['Day '.$clock.' of 45', $clock >= 40 ? 'red' : 'amb'];
        }

        $name = trim($c->first_name.' '.$c->last_name);
        $weekEnd = $now->copy()->addDays(7);
        $ssnLast4 = $c->ssn_last4;
        if (! $ssnLast4 && ! empty($c->ssn_encrypted)) {
            try {
                $digits = preg_replace('/\D+/', '', (string) $c->ssn_encrypted);
                if (is_string($digits) && strlen($digits) >= 4) {
                    $ssnLast4 = substr($digits, -4);
                }
            } catch (\Throwable) {
                $ssnLast4 = null;
            }
        }

        return [
            'id' => $c->id,
            'name' => $name,
            'ssn_last4' => $ssnLast4 ?: null,
            'initials' => strtoupper(mb_substr($c->first_name ?? '', 0, 1).mb_substr($c->last_name ?? '', 0, 1)),
            'photo' => method_exists($c, 'photoUrl') ? $c->photoUrl() : null,
            'program' => $program,
            'program_display' => $c->program_display,
            'payer' => $c->mco_name,
            'county' => $c->county,
            'caregiver' => $cg ? trim($cg->first_name.' '.$cg->last_name) : null,
            'stage' => $cur['stage'],
            'step_no' => $cur['i'] + 1,
            'step_total' => count($steps),
            'step_label' => $cur['label'],
            'step_index' => $cur['i'],
            'all_done' => $allDone,
            'title' => $n['title'],
            'detail' => $n['detail'],
            'wo' => $n['wo'],
            'on_us' => $n['wo'] === 'us' ? 1 : 0,
            'action' => $n['action'],
            'can_mark' => ! $allDone && ! $this->isActivation($cur['label']),
            'is_activation' => ! $allDone && $this->isActivation($cur['label']),
            'tags' => $tags,
            'days' => $days,
            'since' => $since->format('M j'),
            'clock' => $clock,
            'pend_days' => $pendDays,
            'pend_from' => $pendFrom,
            'refax_due' => $refaxDue,
            'mn_faxes' => $mnFaxes,
            'county_fax' => $office?->fax ?: ($asw?->fax ?: null),
            'county_office' => $office?->name,
            'mn' => $mnStepOpen || $mnState === 'received' ? $mnState : null,
            'mn_sent_county' => (bool) $countyReq || collect($steps)->contains(fn ($s) => str_contains(strtolower($s['label']), 'county') && $s['status'] === 'complete'),
            'assess' => $assessDate?->format('D M j'),
            'assess_iso' => $assessDate?->toDateString(),
            'assess_week' => $assessDate && $assessDate->betweenIncluded($now, $weekEnd),
            'assess_open' => $cur['stage'] === 3 && ! $assessDate,
            'missing' => $missing,
            'packet' => collect($packet)->map(fn ($ok, $k) => ['name' => $k, 'ok' => $ok])->values(),
            'note' => $note ? [
                'body' => mb_strimwidth((string) $note->body, 0, 140, '…'),
                'by' => $note->author_name,
                'at' => optional($note->created_at)->format('M j'),
            ] : null,
            'notes' => $c->notes->take(5)->map(fn ($x) => [
                'body' => (string) $x->body,
                'by' => $x->author_name,
                'at' => optional($x->created_at)->format('M j, g:i A'),
            ])->values(),
            'activity' => $reqs->reverse()->take(5)->map(fn ($r) => [
                'what' => $this->reqLabel($r),
                'at' => optional($r->created_at)->format('M j'),
                'status' => ucfirst((string) $r->status),
            ])->values(),
            'steps' => collect($steps)->map(fn ($s) => [
                'label' => $s['label'], 'sub' => $s['sub'], 'status' => $s['status'],
                'when' => $s['when']?->format('M j'), 'by' => $s['by'], 'stage' => $s['stage'],
            ])->values(),
            'contacts' => array_values(array_filter([
                $pcp ? ['role' => 'Doctor (PCP)', 'name' => $pcp->name, 'line' => trim(($pcp->phone ?: '').($pcp->fax ? ' · fax '.$pcp->fax : ' · no fax on file'))] : ['role' => 'Doctor (PCP)', 'name' => 'Not on file', 'line' => ''],
                $program === 'DHS' ? ($asw ? ['role' => 'ASW', 'name' => $asw->name, 'line' => (string) ($asw->phone ?: $asw->email)] : ['role' => 'ASW', 'name' => 'Not assigned yet', 'line' => '']) : null,
                $program === 'DHS' ? ['role' => 'County office', 'name' => $office?->name ?: 'Not in the Directory yet', 'line' => (string) ($office?->fax ? 'fax '.$office->fax : '')] : null,
                $coord ? ['role' => 'Case coordinator', 'name' => $coord->name, 'line' => (string) ($coord->phone ?: $coord->email)] : null,
            ])),
            'dates' => array_filter([
                'Referral' => $c->referral_received_date ? Carbon::parse($c->referral_received_date)->format('M j, Y') : null,
                'Chart created' => optional($c->created_at)->format('M j, Y'),
                'Pending since' => $pendStart?->format('M j, Y'),
                'Sent to county' => $clockStart ? Carbon::parse($clockStart)->format('M j, Y') : null,
                'Assessment' => $assessDate?->format('D, M j, Y'),
            ]),
            'urls' => [
                'chart' => route('clients.show', ['id' => $c->id, 'tab' => 'intake']),
                'contacts' => route('clients.show', ['id' => $c->id, 'tab' => 'demographics']),
                'docs' => route('clients.show', ['id' => $c->id, 'tab' => 'documents']),
                'directory' => route('directory', ['category' => 'county_offices']),
                'step' => route('clients.onboarding-steps.update', $c->id),
                'note' => route('intake-tracker.note', $c->id),
                'assess' => route('intake-tracker.assessment', $c->id),
                'fax_mn' => route('clients.onboarding.fax-medical-needs', $c->id),
                'fax_county' => route('clients.onboarding.fax-county', $c->id),
                'pa' => route('clients.onboarding.request-pa', $c->id),
                'elig' => route('clients.eligibility.verify', $c->id),
            ],
        ];
    }

    /** What's pending, who we're waiting on, and the one next action — keyed off the step label. */
    private function next(Client $c, string $program, array $cur, bool $allDone, array $f): array
    {
        $l = strtolower($cur['label']);
        $tags = [];
        $pcpName = $f['pcp']?->name ?: "the doctor's office";
        $now = $f['now'];

        if ($allDone) {
            return ['title' => 'All steps done', 'detail' => 'Every onboarding step is complete. Open the chart to activate.', 'wo' => 'us', 'action' => ['type' => 'chart', 'label' => 'Open chart'], 'tags' => $tags];
        }

        if (str_contains($l, 'eligib')) {
            $issue = $c->eligibility_coverage_issue;
            if ($issue) {
                $tags[] = ['Coverage issue', 'red'];
            }
            $detail = $issue ? (is_string($issue) ? $issue : 'Coverage issue flagged on the last check.')
                : ($c->eligibility_checked_at ? 'Last checked '.Carbon::parse($c->eligibility_checked_at)->format('M j').': '.($c->eligibility_status ?: $c->eligibility_result ?: 'no result') : 'Eligibility hasn\'t been checked yet.');

            return ['title' => 'Eligibility not confirmed', 'detail' => $detail, 'wo' => 'us', 'action' => ['type' => 'post', 'url' => 'elig', 'label' => 'Run eligibility'], 'tags' => $tags];
        }

        if (str_contains($l, 'application') || str_contains($l, 'program determined')) {
            $miss = array_values(array_filter($f['missing'], fn ($m) => ! str_contains(strtolower($m), 'medical needs')));
            if ($miss) {
                $tags[] = [count($miss).' document'.(count($miss) > 1 ? 's' : '').' missing', 'red'];

                return ['title' => 'Application incomplete', 'detail' => 'Missing: '.implode(', ', $miss).'.', 'wo' => 'client', 'action' => ['type' => 'docs', 'label' => 'Open documents'], 'tags' => $tags];
            }

            return ['title' => 'Application ready to confirm', 'detail' => 'All application documents are on file. Mark this step done.', 'wo' => 'us', 'action' => ['type' => 'mark', 'label' => 'Mark done'], 'tags' => $tags];
        }

        if (str_contains($l, 'medical needs')) {
            if ($f['mnDoc']) {
                $tags[] = ['Medical Needs received', 'grn'];

                return ['title' => 'Medical Needs form received', 'detail' => 'Filed '.optional($f['mnDoc']->created_at)->format('M j').'. Mark this step done to move on.', 'wo' => 'us', 'action' => ['type' => 'mark', 'label' => 'Mark done'], 'tags' => $tags];
            }
            $n = $f['mnReqs']->count();
            if ($n > 0) {
                $first = $f['mnReqs']->first()->created_at;
                $last = $f['mnReqs']->last()->created_at;
                $detail = 'Faxed to '.$pcpName.' '.Carbon::parse($first)->format('M j')
                    .($n > 1 ? ', re-faxed '.($n - 1).'× (last '.Carbon::parse($last)->format('M j').')' : '')
                    .'. Not back yet.';
                if ($n > 1) {
                    $tags[] = ['Re-faxed '.($n - 1).'×', ''];
                }
                $due = (int) Carbon::parse($last)->startOfDay()->diffInDays($now) >= 2;
                if ($due) {
                    $tags[] = ['Re-fax due', 'amb'];
                }

                return ['title' => 'Medical Needs form · waiting on doctor', 'detail' => $detail, 'wo' => $due ? 'us' : 'doctor', 'action' => ['type' => 'post', 'url' => 'fax_mn', 'label' => 'Re-fax now'], 'tags' => $tags];
            }
            if (! $f['pcp'] || ! $f['pcp']->fax) {
                $tags[] = ['PCP fax missing', 'red'];

                return ['title' => 'Medical Needs form · not requested', 'detail' => $f['pcp'] ? 'No fax number for '.$pcpName.'. Add it to the contact, then fax the form.' : 'No doctor (PCP) on the chart. Add one with a fax number, then fax the form.', 'wo' => 'us', 'action' => ['type' => 'contacts', 'label' => 'Add PCP fax'], 'tags' => $tags];
            }

            return ['title' => 'Medical Needs form · not requested', 'detail' => 'Ready to fax the blank form to '.$pcpName.' ('.$f['pcp']->fax.').', 'wo' => 'us', 'action' => ['type' => 'post', 'url' => 'fax_mn', 'label' => 'Fax Medical Needs form'], 'tags' => $tags];
        }

        if (str_contains($l, 'county')) {
            if ($f['countyReq']) {
                return ['title' => 'County fax staged', 'detail' => 'Staged '.Carbon::parse($f['countyReq']->created_at)->format('M j').' to '.($f['countyReq']->recipient_fax ?: 'the county').'. Mark done once it\'s sent.', 'wo' => 'us', 'action' => ['type' => 'mark', 'label' => 'Mark done'], 'tags' => $tags];
            }
            $mnMissing = in_array('Medical Needs form', $f['missing'], true);

            $to = $f['office']?->fax ? ' Goes to '.$f['office']->name.' ('.$f['office']->fax.').' : ' No '.($c->county ?: 'county').' County office fax in the Directory yet.';

            return ['title' => 'Send packet to county', 'detail' => ($mnMissing ? 'Medical Needs form isn\'t filed yet. The packet can still be staged.' : 'DHS-390, MSA-4676 and the Medical Needs form go to the county office.').$to, 'wo' => 'us', 'action' => ['type' => 'county', 'url' => 'fax_county', 'label' => 'Fax to county'], 'tags' => $tags];
        }

        if (str_contains($l, 'asw') || str_contains($l, 'coordinator identified') || (str_contains($l, 'case coordinator') && ! str_contains($l, 'saved'))) {
            if ($program === 'DHS') {
                return ['title' => 'No ASW assigned yet', 'detail' => 'Call the county 2–3 business days after the packet goes in, and log the call here.', 'wo' => 'county', 'action' => ['type' => 'note', 'label' => 'Log a call'], 'tags' => $tags];
            }

            return ['title' => 'Case coordinator not identified', 'detail' => 'Call '.($c->mco_name ?: 'the plan').' for the assigned coordinator, and log the call here.', 'wo' => 'plan', 'action' => ['type' => 'note', 'label' => 'Log a call'], 'tags' => $tags];
        }

        if (str_contains($l, 'coordinator saved') || str_contains($l, 'intro email')) {
            return ['title' => 'Save coordinator & send intro email', 'detail' => 'Save '.($f['asw']?->name ?: $f['coord']?->name ?: 'the worker').' to the Directory and send the intro email with the MSA-4676 and Medical Needs form.', 'wo' => 'us', 'action' => ['type' => 'mark', 'label' => 'Mark done'], 'tags' => $tags];
        }

        if (str_contains($l, 'notified')) {
            return ['title' => 'Tell the client who their worker is', 'detail' => 'Text the client the worker\'s name and ask them to forward any mail.', 'wo' => 'us', 'action' => ['type' => 'mark', 'label' => 'Mark done'], 'tags' => $tags];
        }

        if (str_contains($l, 'risk assessment requested')) {
            return ['title' => 'Request the Health Risk Assessment', 'detail' => 'Three-way call with '.($f['coord']?->name ?: 'the coordinator').' to request the personal-care HRA.', 'wo' => 'us', 'action' => ['type' => 'mark', 'label' => 'Mark done'], 'tags' => $tags];
        }

        if (str_contains($l, 'prep')) {
            return ['title' => 'Prepare the client', 'detail' => $f['assessDate'] ? 'Assessment '.$f['assessDate']->format('D M j').'. Remind the client and walk through what to expect.' : 'Set the assessment date first.', 'wo' => 'us', 'action' => $f['assessDate'] ? ['type' => 'mark', 'label' => 'Mark done'] : ['type' => 'assess', 'label' => 'Set assessment date'], 'tags' => $tags];
        }

        if (str_contains($l, 'assessment') && ! str_contains($l, 'completed')) {
            $d = $f['assessDate'];
            if (! $d) {
                return ['title' => 'No assessment date yet', 'detail' => $program === 'DHS'
                    ? 'Waiting on '.($f['asw']?->name ?: 'the ASW').' to schedule the home visit. Follow up around day 30.'
                    : 'Waiting on '.($f['coord']?->name ?: 'the coordinator').' to schedule the HRA.', 'wo' => $program === 'DHS' ? 'county' : 'plan', 'action' => ['type' => 'assess', 'label' => 'Set assessment date'], 'tags' => $tags];
            }
            if ($d->lt($now)) {
                return ['title' => 'Assessment was '.$d->format('M j'), 'detail' => 'Mark it done, then request the '.($program === 'DHS' ? 'Time & Task sheet' : 'prior authorization').'.', 'wo' => 'us', 'action' => ['type' => 'mark', 'label' => 'Mark done'], 'tags' => $tags];
            }
            $diff = (int) round($now->diffInDays($d));
            $when = $diff === 0 ? 'today' : ($diff === 1 ? 'tomorrow' : $d->format('D M j'));
            $tags[] = ['Assessment '.$when, $diff <= 7 ? 'amb' : ''];

            return ['title' => 'Assessment '.$when, 'detail' => $diff <= 1 ? 'Remind the client and make sure they\'re ready.' : 'On the calendar. The client reminder goes out the day before.', 'wo' => $diff <= 1 ? 'us' : ($program === 'DHS' ? 'county' : 'plan'), 'action' => ['type' => 'assess', 'label' => 'Change date'], 'tags' => $tags];
        }

        if (str_contains($l, 'assessment completed')) {
            return ['title' => 'Assessment not marked done', 'detail' => 'Once it happens, mark it done and request the Time & Task sheet from '.($f['asw']?->name ?: 'the ASW').'.', 'wo' => 'county', 'action' => ['type' => 'mark', 'label' => 'Mark done'], 'tags' => $tags];
        }

        if (str_contains($l, 'prior auth')) {
            if ($f['authReq']) {
                return ['title' => 'Waiting on prior authorization', 'detail' => 'Requested '.Carbon::parse($f['authReq']->created_at)->format('M j').' from '.($f['coord']?->name ?: 'the coordinator').'.', 'wo' => 'plan', 'action' => ['type' => 'post', 'url' => 'pa', 'label' => 'Request again'], 'tags' => $tags];
            }

            return ['title' => 'Request the prior authorization', 'detail' => 'Email '.($f['coord']?->name ?: 'the coordinator').' for the PA number, units and dates.', 'wo' => 'us', 'action' => ['type' => 'post', 'url' => 'pa', 'label' => 'Request PA'], 'tags' => $tags];
        }

        if ($this->isActivation($l)) {
            if ($f['auth']) {
                return ['title' => 'Ready to activate', 'detail' => ($program === 'DHS' ? 'Time & Task' : 'Prior authorization').' is on file. Welcome call, app setup and welcome folder, then activate.', 'wo' => 'us', 'action' => ['type' => 'activate', 'label' => 'Activate client'], 'tags' => $tags];
            }
            if ($program === 'DHS') {
                $missing = ['Time & Task sheet', 'red'];
                $tags[] = $missing;

                return ['title' => 'Waiting on Time & Task', 'detail' => 'Request the Time & Task sheet from '.($f['asw']?->name ?: 'the ASW').' and add it under Authorization.', 'wo' => 'county', 'action' => ['type' => 'note', 'label' => 'Log a follow-up'], 'tags' => $tags];
            }

            return ['title' => 'Waiting on prior authorization', 'detail' => 'Add the PA under Authorization once the plan sends it.', 'wo' => 'plan', 'action' => ['type' => 'post', 'url' => 'pa', 'label' => 'Request PA'], 'tags' => $tags];
        }

        if (str_contains($l, 'caregiver')) {
            return ['title' => $cur['label'], 'detail' => $cur['sub'] ?: 'Link the caregiver and clear background checks.', 'wo' => 'us', 'action' => ['type' => 'chart', 'label' => 'Open chart'], 'tags' => $tags];
        }

        return ['title' => $cur['label'], 'detail' => $cur['sub'] ?: 'Complete this step on the chart.', 'wo' => 'us', 'action' => ['type' => 'mark', 'label' => 'Mark done'], 'tags' => $tags];
    }

    private function isActivation(string $label): bool
    {
        $l = strtolower($label);

        return str_contains($l, 'activated') || str_contains($l, 'services live');
    }

    /** Label → one of the 5 stages. Keyword based so admin-edited labels keep working. */
    public function stageOf(string $label): int
    {
        $l = strtolower($label);
        if (str_contains($l, 'eligib') || str_contains($l, 'application') || str_contains($l, 'program determined')) {
            return 0;
        }
        if (str_contains($l, 'medical needs')) {
            return 1;
        }
        if (str_contains($l, 'risk assessment requested')) {
            return 2;
        }
        if (str_contains($l, 'assessment') || str_contains($l, 'prep')) {
            return 3;
        }
        if (str_contains($l, 'prior auth') || str_contains($l, 'time & task') || str_contains($l, 'activated') || str_contains($l, 'services live') || str_contains($l, 'caregiver') || str_contains($l, 'authorization')) {
            return 4;
        }

        return 2; // county, coordinator, ASW, intro email, client notified
    }

    private function when($saved): ?Carbon
    {
        if (! is_array($saved)) {
            return null;
        }
        foreach (['changed_at', 'date'] as $k) {
            if (! empty($saved[$k])) {
                try {
                    return Carbon::parse($saved[$k]);
                } catch (\Throwable $e) {
                }
            }
        }

        return null;
    }

    private function findDoc(Client $c, array $needles)
    {
        return $c->documents->first(function ($d) use ($needles) {
            $hay = strtolower(($d->name ?? '').' '.($d->original_filename ?? '').' '.($d->folder ?? ''));
            foreach ($needles as $n) {
                if (str_contains($hay, $n)) {
                    return true;
                }
            }

            return false;
        });
    }

    /** Required client packet (from the onboarding checklist), matched against documents on file by name. */
    public function packet(Client $c, string $program): array
    {
        $has = fn (array $n) => (bool) $this->findDoc($c, $n);
        $id = $has(['state id', 'driver', 'photo id', 'ssn card', 'social security', 'id —', 'id -']);

        if ($program === 'MICH') {
            return [
                'SSHC application' => $has(['client application', 'sshc application', 'enrollment / application']),
                'Copy of ID / SSN' => $id,
                'Medicaid + Medicare cards' => $has(['medicaid', 'medicare', 'insurance', 'mco card']),
                'Medical Needs form' => $has(['medical needs', '6200']),
            ];
        }

        return [
            'SSHC application' => $has(['client application', 'sshc application', 'enrollment / application']),
            'DHS-390' => $has(['dhs-390', 'dhs 390']),
            'MSA-4676' => $has(['4676']),
            'Medical Needs form' => $has(['medical needs', '6200']),
            'Copy of ID / SSN' => $id,
            'Copy of Medicaid card' => $has(['medicaid id card', 'medicaid card', 'mihealth']),
        ];
    }

    private function reqLabel($r): string
    {
        return match (strtolower((string) $r->template)) {
            'medicalneeds' => 'Medical Needs form faxed to doctor'.($r->recipient_fax ? ' ('.$r->recipient_fax.')' : ''),
            'countyfax' => 'Packet faxed to county'.($r->recipient_fax ? ' ('.$r->recipient_fax.')' : ''),
            'auth' => 'Prior authorization requested',
            default => trim((string) ($r->subject ?: $r->template)),
        };
    }

    private function businessDays(Carbon $from, Carbon $to): int
    {
        $d = $from->copy()->startOfDay();
        $n = 0;
        while ($d->lt($to)) {
            $d->addDay();
            if (! $d->isWeekend()) {
                $n++;
            }
        }

        return $n;
    }
}
