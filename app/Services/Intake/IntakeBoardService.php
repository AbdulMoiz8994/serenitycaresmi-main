<?php

namespace App\Services\Intake;

use App\Models\Client;
use App\Models\ClientNote;
use App\Models\ClientRequest;
use App\Models\Contact;
use App\Models\IntakeBoardState;
use App\Support\ClientRegistryStatus;
use App\Support\InsurerAddonSteps;
use App\Support\OnboardingProgress;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Clients → Pending → Intake board (Oct 2026, Ali).
 *
 * One card per pending client with ONE obvious next action. The board keeps
 * its own small state (intake_board_states) and, every time a step finishes,
 * ticks the matching steps on the chart's Intake checklist so the chart, the
 * calendar and activation stay in step with the board.
 *
 * Steps (Ali, Oct 3 2026):
 *   DHS (6):  Paperwork · Medical Needs · Sent to DHS · Adult Services worker · Home visit · Time & Task
 *   MICH/ICO (4): Paperwork · Case coordinator · HRA visit · Prior authorization
 *   DAAA (6): Paperwork · Insurance worker · Plan HRA · Sent to DAAA · DAAA assessment · DAAA approval
 * Only DHS has a Medical Needs step. ASW: ask the county 3–5 business days
 * after the packet is faxed. Intro email to the ASW carries the caregiver's
 * and the agency's CHAMPS provider IDs.
 *
 * Faxes and emails are staged exactly like the chart does (client_requests,
 * draft until eFax / email delivery is connected). Phone calls are logged as
 * a call task in the notes until the AI voice agent is connected.
 */
class IntakeBoardService
{
    public const FLOWS = [
        'DHS' => [['paper', 'Paperwork'], ['mn', 'Medical Needs'], ['sd', 'Sent to DHS'], ['asw', 'Adult Services worker'], ['hv', 'Home visit'], ['tt', 'Time & Task']],
        'MICH' => [['paper', 'Paperwork'], ['cc', 'Case coordinator'], ['hra', 'HRA visit'], ['pa', 'Prior authorization']],
        'DAAA' => [['paper', 'Paperwork'], ['iw', 'Insurance worker'], ['ph', 'Plan HRA'], ['sdaaa', 'Sent to DAAA'], ['da', 'DAAA assessment'], ['dap', 'DAAA approval']],
    ];

    /** Chart checklist keywords each board step completes (keyword match keeps admin-renamed labels working). */
    private const CHART_KEYS = [
        'paper' => ['eligib', 'application', 'program determined'],
        'mn' => ['medical needs'],
        'sd' => ['county'],
        'asw' => ['asw', 'coordinator', 'intro email', 'notified'],
        'hv' => ['awaiting assessment', 'assessment completed', 'assessment scheduled', 'assessment date', 'prep'],
        'tt' => ['time & task', 'prior authorization / time'],
        'cc' => ['coordinator'],
        'hra' => ['risk assessment', 'assessment scheduled', 'assessment date', 'prep'],
        'pa' => ['prior auth'],
        'iw' => ['coordinator'],
        'ph' => ['risk assessment', 'assessment scheduled', 'assessment date', 'prep'],
        'sdaaa' => [],
        'da' => [],
        'dap' => ['prior auth'],
    ];

    public const AGENCY_CHAMPS = '5869111';

    private const AI = 'AI assistant';

    // ───────────────────────── board ─────────────────────────

    /** All pending clients (registry already location-scoped by the caller, or the default query). */
    public function board(?iterable $clients = null): array
    {
        $clients = $clients ? collect($clients) : Client::query()->with('statusRecord')->get();
        $pending = $clients->filter(fn (Client $c) => ClientRegistryStatus::normalize($c->statusRecord?->name ?? $c->status ?? '') === 'pending')->values();
        if ($pending->isEmpty()) {
            return [];
        }

        $models = new \Illuminate\Database\Eloquent\Collection($pending->all());
        $models->loadMissing(['contacts', 'documents', 'requests', 'notes', 'caregiverAssignments.employee', 'coverageType', 'careDetails']);
        $states = IntakeBoardState::whereIn('client_id', $models->pluck('id'))->get()->keyBy('client_id');

        return $models->map(function (Client $c) use ($states) {
            $state = $states[$c->id] ?? $this->initState($c);

            return $this->card($c, $state);
        })->values()->all();
    }

    public function cardFor(Client $c): array
    {
        $c->loadMissing(['contacts', 'documents', 'requests', 'notes', 'caregiverAssignments.employee', 'coverageType', 'careDetails']);

        return $this->card($c, $this->stateFor($c));
    }

    public function stateFor(Client $c): IntakeBoardState
    {
        return IntakeBoardState::where('client_id', $c->id)->first() ?? $this->initState($c);
    }

    public function programOf(Client $c): string
    {
        $p = (string) $c->program_display;

        return in_array($p, ['DHS', 'MICH', 'ICO', 'DAAA'], true) ? $p : '—';
    }

    public function flowKey(Client $c): string
    {
        $p = $this->programOf($c);

        return $p === 'DHS' ? 'DHS' : ($p === 'DAAA' ? 'DAAA' : 'MICH');
    }

    public function flow(Client $c): array
    {
        return array_map(fn ($s) => ['key' => $s[0], 'label' => $s[1]], self::FLOWS[$this->flowKey($c)]);
    }

    private function idx(Client $c, IntakeBoardState $s): int
    {
        foreach ($this->flow($c) as $i => $st) {
            if ($st['key'] === $s->step) {
                return $i;
            }
        }

        return 0;
    }

    public function stepTag(Client $c, IntakeBoardState $s): string
    {
        $f = $this->flow($c);
        $i = $this->idx($c, $s);

        return 'Step '.($i + 1).' · '.$f[$i]['label'];
    }

    /**
     * First time a client shows on the board: start them at the step their
     * chart already shows (so clients mid-intake don't restart at Paperwork).
     */
    public function initState(Client $c): IntakeBoardState
    {
        $c->loadMissing(['contacts', 'documents', 'requests']);
        $fk = $this->flowKey($c);
        $defs = InsurerAddonSteps::checklistForClient($c);
        $prog = OnboardingProgress::load($c, $defs);
        $done = function (string $needle) use ($defs, $prog) {
            foreach ($defs as $d) {
                $l = strtolower($d['label'] ?? '');
                if (str_contains($l, $needle) && (($prog['steps'][$d['label']]['status'] ?? '') === 'complete')) {
                    return true;
                }
            }

            return false;
        };
        $reqs = $c->requests->sortBy('created_at')->values();
        $last = fn (string $t) => $reqs->filter(fn ($r) => strcasecmp((string) $r->template, $t) === 0)->last();
        $mnDoc = $this->findDoc($c, ['medical needs', '6200']);
        $asw = $c->aswContact();
        $coord = $c->caseCoordinator();
        $hra = $c->hra_date_received ? Carbon::parse($c->hra_date_received)->toDateString() : null;
        $elig = (bool) ($c->eligibility_checked_at || $done('eligib'));
        $app = $done('application');

        $flags = ['elig' => $elig];
        $step = 'paper';
        $visit = null;
        $packet = null;

        if ($fk === 'DHS') {
            $county = $last('CountyFax');
            if ($asw) {
                $step = $done('intro email') ? ($done('assessment completed') ? 'tt' : 'hv') : 'asw';
                $visit = $step === 'hv' ? $hra : null;
                $packet = $county?->created_at;
            } elseif ($county || $done('county')) {
                $step = 'sd';
                $packet = $county?->created_at ?? now();
                $flags['packet'] = true;
                if ($done('asw retrieved')) {
                    $step = 'asw';
                }
            } elseif ($mnDoc || $done('medical needs')) {
                $step = 'sd';
            } elseif ($mnReq = $last('MedicalNeeds')) {
                $step = 'mn';
                $flags['req'] = Carbon::parse($mnReq->created_at)->toDateTimeString();
            } elseif ($elig && $app) {
                $step = 'mn';
            }
        } elseif ($fk === 'MICH') {
            if ($coord) {
                if ($auth = $last('Auth')) {
                    $step = 'pa';
                    $flags['req'] = Carbon::parse($auth->created_at)->toDateTimeString();
                } else {
                    $step = 'hra';
                    $visit = $hra;
                    if ($done('risk assessment requested') || $hra) {
                        $flags['req'] = now()->toDateTimeString();
                    }
                }
            } elseif ($elig && $app) {
                $step = 'cc';
            }
        } else { // DAAA
            if ($coord) {
                $step = 'ph';
                $visit = $hra;
            } elseif ($elig && $app) {
                $step = 'iw';
            }
        }

        $since = $c->notes->first()?->created_at ?? $c->updated_at ?? now();

        return new IntakeBoardState([
            'organization_id' => $c->organization_id,
            'client_id' => $c->id,
            'step' => $step,
            'flags' => $flags,
            'history' => [],
            'visit_date' => $visit,
            'packet_sent_at' => $packet,
            'step_started_at' => $since,
            'last_activity_at' => $since,
        ]);
    }

    // ───────────────────────── one card ─────────────────────────

    public function card(Client $c, IntakeBoardState $s): array
    {
        $v = $this->view($c, $s);
        $f = $this->flow($c);
        $i = $this->idx($c, $s);
        $done = (bool) $s->done_at;
        $prog = $this->programOf($c);
        $cg = $c->active_assignment?->employee;
        $pcp = $c->pcpContact();
        $worker = $this->workerOf($c);
        $name = trim($c->first_name.' '.$c->last_name);
        $today = Carbon::today();
        $atStep = $s->step_started_at ? (int) max(0, $s->step_started_at->copy()->startOfDay()->diffInDays($today)) : 0;
        $lastUpd = $this->lastUpd($c, $s);
        $hasDue = $v['due'] !== null;

        $notes = $c->notes->sortBy([['created_at', 'desc'], ['id', 'desc']])->values()->map(fn ($n) => [
            'who' => $n->author_name ?: 'Staff',
            'when' => $this->ago($n->created_at),
            'text' => (string) $n->body,
            'step' => $n->intake_step ?? null,
        ])->all();

        $papers = $this->papers($c, $s, $i);

        // Last-4 only for DHS phone ID (Smartsheet parity) — never full SSN on the board.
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
            'program' => $prog,
            'flow' => $this->flowKey($c),
            'prog_label' => $prog === 'DHS' ? 'DHS · '.($c->county ?: 'county?').' County' : ($prog === 'DAAA' ? 'DAAA · via '.($this->planName($c) ?: 'plan?') : ($prog === '—' ? 'Program not set' : $prog.' · '.($this->planName($c) ?: 'plan?'))),
            'sub' => implode(' · ', array_filter([
                $this->pendingDays($c) !== null ? $this->pendingDays($c).' days pending' : null,
                'Caregiver '.($cg ? trim($cg->first_name.' '.$cg->last_name) : 'not linked'),
                $pcp?->name ?: 'No doctor on file',
            ])),
            'step' => $s->step,
            'step_no' => $done ? count($f) : $i + 1,
            'step_total' => count($f),
            'step_name' => $done ? 'Approved' : $f[$i]['label'],
            'steps' => array_map(fn ($st, $n) => ['label' => $st['label'], 'state' => $done || $n < $i ? 'done' : ($n === $i ? 'now' : 'todo')], $f, array_keys($f)),
            'done' => $done,
            'wait' => $done ? 'done' : $v['wait'],
            'due' => $v['due'],
            'due_label' => $v['due_label'] ?? null,
            'overdue' => $hasDue && $v['due'] <= 0,
            'late' => (bool) ($v['late'] ?? false),
            'stuck' => ! $done && $atStep >= 14,
            'at_step' => $atStep,
            'last_upd' => $lastUpd,
            'packet_biz' => $s->packet_sent_at && in_array($s->step, ['sd', 'asw'], true) && ! ($s->step === 'asw' && $worker) ? $this->bizDays($s->packet_sent_at) : null,
            'why' => $done ? '' : $this->why($s, $v, $atStep),
            'say' => $done ? 'All steps are done.' : $v['say'],
            'ai_title' => ! empty($v['main'][0]['lines']) ? 'What the AI does when you press the button' : '',
            'ai_lines' => $v['main'][0]['lines'] ?? [],
            'main' => array_map(fn ($a) => array_intersect_key($a, array_flip(['id', 'label', 'hint', 'lines', 'email', 'link', 'tone'])), $v['main'] ?? []),
            'more' => array_map(fn ($a) => array_intersect_key($a, array_flip(['id', 'label', 'lines', 'email', 'link'])), $v['more'] ?? []),
            'form' => isset($v['form']) ? array_intersect_key($v['form'], array_flip(['id', 'type', 'label', 'btn', 'what', 'fields'])) : null,
            'show_worker' => (bool) ($v['show_worker'] ?? false) && $worker,
            'worker' => $worker ? ['role' => $this->workerRole($c), 'name' => $worker->name, 'phone' => (string) $worker->phone, 'email' => (string) $worker->email, 'initials' => $this->initials($worker->name)] : null,
            'notes' => $notes,
            'last_upd_text' => $lastUpd === 0 ? 'today' : $lastUpd.' day'.($lastUpd === 1 ? '' : 's').' ago',
            'can_undo' => ! empty($s->history),
            'contacts' => $this->contacts($c),
            'papers' => $papers,
            'email' => $s->step === 'asw' && $worker ? $this->introEmail($c, $worker) : null,
            'urls' => [
                'chart' => route('clients.show', ['id' => $c->id, 'tab' => 'intake']),
                'auth' => route('clients.show', ['id' => $c->id, 'tab' => 'authorization']),
                'docs' => route('clients.show', ['id' => $c->id, 'tab' => 'documents']),
                'contacts' => route('clients.show', ['id' => $c->id, 'tab' => 'demographics']),
            ],
            'flow_steps' => $f,
        ];
    }

    private function why(IntakeBoardState $s, array $v, int $atStep): string
    {
        if (! empty($v['why'])) {
            return $v['why'];
        }
        if ($v['due'] !== null) {
            if ($v['due'] <= 0) {
                return 'No reply from '.$v['who'].'. Follow up now.';
            }

            return 'Waiting for '.$v['who'].'. If there is no reply, this comes back to To do in '.$v['due'].' day'.($v['due'] === 1 ? '' : 's').'.';
        }
        if ($atStep >= 14) {
            return 'Stuck '.$atStep.' days at this step.';
        }

        return '';
    }

    /**
     * What a step looks like right now. Each action carries an id the board
     * posts back; act() rebuilds this same view and only runs an action that
     * is on the card at that moment.
     *
     * @return array{say:string, wait:string, due:?int, who?:string, why?:string, late?:bool, main:array, more?:array, form?:array, show_worker?:bool}
     */
    public function view(Client $c, IntakeBoardState $s): array
    {
        $plan = $this->planName($c) ?: 'the plan';
        $worker = $this->workerOf($c);
        $wName = $worker?->name ?: ($this->flowKey($c) === 'DHS' ? 'the worker' : 'the case worker');
        $pcp = $c->pcpContact();
        $pcpName = $pcp?->name ?: "the doctor's office";
        $county = $c->county ?: 'the';
        $lastUpd = $this->lastUpd($c, $s);
        $reqDays = $s->flag('req') ? (int) Carbon::parse($s->flag('req'))->startOfDay()->diffInDays(Carbon::today()) : null;
        $ago = fn (?int $d) => $d === null ? '' : ($d === 0 ? 'today' : $d.' day'.($d === 1 ? '' : 's').' ago');

        // Request → upload steps (Medical Needs, Time & Task, PA, DAAA approval).
        $reqUpload = function (array $o) use ($s, $reqDays, $ago) {
            $req = (bool) $s->flag('req');
            $due = $req ? $o['period'] - $reqDays : null;
            $upload = ['id' => 'upload', 'type' => 'upload', 'label' => $req ? $o['up_label'] : $o['up_early'], 'btn' => $o['up_btn'], 'doc' => $o['doc'], 'final' => $o['final'] ?? false];
            if (! $req) {
                return ['say' => $o['say_ask'], 'wait' => 'us', 'due' => null, 'main' => [$o['first']], 'form' => $upload];
            }
            $again = $o['again'];

            return ['say' => $o['say_wait']($ago($reqDays)), 'wait' => $due > 0 ? $o['wait'] : 'us', 'due' => $due, 'who' => $o['who'],
                'main' => $due > 0 ? [] : [$again + ['tone' => 'amber']], 'more' => $due > 0 ? [$again] : [], 'form' => $upload];
        };

        // Request → date → happened steps (Home visit, HRA visit, Plan HRA, DAAA assessment).
        $dateStep = function (array $o) use ($s, $lastUpd) {
            $what = $o['what'];
            if (! $s->visit_date) {
                $asked = empty($o['req_id']) || $s->flag('req');
                $form = ['id' => 'date', 'type' => 'date', 'label' => $asked ? $o['date_label'] : 'Already have the date? Enter it', 'what' => $what, 'btn' => 'Save date'];
                if (! $asked) {
                    return ['say' => $o['say_ask'], 'wait' => 'us', 'due' => null, 'main' => [$o['req']], 'form' => $form, 'show_worker' => $o['show_worker'] ?? false];
                }
                $due = 3 - $lastUpd;

                return ['say' => $o['say_wait'], 'wait' => $due > 0 ? $o['wait'] : 'us', 'due' => $due, 'who' => $o['who'], 'form' => $form,
                    'main' => $due > 0 ? [] : [$o['call'] + ['tone' => 'amber']], 'more' => $due > 0 ? [$o['call']] : [], 'show_worker' => $o['show_worker'] ?? false];
            }
            $d = (int) Carbon::today()->diffInDays($s->visit_date->copy()->startOfDay(), false);
            $yes = ['id' => 'happened', 'label' => $o['done_label'], 'run' => fn () => ['note' => $o['done_note'], 'next' => true]];
            $change = ['id' => 'clear_date', 'label' => 'Change the date', 'run' => fn () => ['patch' => ['visit_date' => null], 'note' => 'Cleared the '.$what.' date to enter a new one.']];
            $when = $s->visit_date->format('D, M j');
            if ($d > 0) {
                return ['say' => $o['say_date'].' '.$when.'.', 'wait' => $o['wait'], 'due' => $d, 'due_label' => ucfirst($what).' in '.$d.' day'.($d === 1 ? '' : 's'), 'who' => $o['who'],
                    'why' => 'The '.$what.' is on '.$when.'. This card comes back to To do that day.', 'main' => [], 'more' => [$yes, $change], 'show_worker' => $o['show_worker'] ?? false];
            }

            return ['say' => 'Did the '.$what.' happen on '.$when.'?', 'wait' => 'us', 'due' => null, 'main' => [$yes], 'more' => [$change], 'show_worker' => $o['show_worker'] ?? false];
        };

        // Final step after the paper is uploaded: authorization must be entered on the chart, then approve.
        $finalGate = function (string $paper) use ($c) {
            $auth = $c->currentAuthorization();
            if ($auth) {
                return ['say' => $paper.' is on file and the authorization is entered. Approve the client to make them Active.', 'wait' => 'us', 'due' => null,
                    'main' => [['id' => 'activate', 'label' => 'Approve & activate client', 'hint' => 'Moves the client to Active clients.', 'run' => fn () => ['note' => 'Client approved and activated from the intake board.', 'next' => true, 'activate' => true]]]];
            }

            return ['say' => $paper.' is uploaded. Enter the hours/units and dates under Authorization so billing and payroll can run, then approve here.', 'wait' => 'us', 'due' => null,
                'why' => 'One last thing: the authorization isn\'t entered on the chart yet.',
                'main' => [['id' => 'open_auth', 'label' => 'Enter the authorization', 'link' => 'auth', 'hint' => 'Opens the Authorization tab. Come back here to approve.']]];
        };

        switch ($s->step) {
            case 'paper':
                $dual = $this->flowKey($c) !== 'DHS';
                if (! $s->flag('elig')) {
                    $verified = $c->eligibility_checked_at && ! $c->eligibility_coverage_issue;

                    return ['say' => ($verified ? 'Coverage was checked '.Carbon::parse($c->eligibility_checked_at)->format('M j').'. Confirm it, or run it again.' : ($dual ? 'Check that the client has Medicaid and Medicare.' : 'Check that the client has active Medicaid.')), 'wait' => 'us', 'due' => null,
                        'main' => [['id' => 'elig', 'label' => 'Check eligibility', 'hint' => 'Runs the eligibility check (Stedi).', 'lines' => ['Checking coverage', $dual ? 'Medicaid + Medicare with '.$plan : 'Medicaid active → DHS Home Help'], 'run' => fn () => $this->runEligibility($c)]],
                        'more' => [['id' => 'elig_manual', 'label' => 'Coverage confirmed by hand', 'run' => fn () => ['patch' => ['flags.elig' => true], 'note' => 'Coverage confirmed by hand (checked outside Valora).']]]];
                }

                return ['say' => $this->flowKey($c) === 'DHS' ? 'Did the client sign the application and the DHS forms (DHS-390, MSA-4676)?' : 'Did the client sign the application?', 'wait' => 'us', 'due' => null,
                    'main' => [['id' => 'signed', 'label' => 'Yes, the application is signed', 'run' => fn () => ['note' => 'Application signed.', 'next' => true]]],
                    'more' => [['id' => 'text_esign', 'label' => 'Text the client the forms to sign', 'lines' => ['Logging a text to '.trim($c->first_name.' '.$c->last_name).' with the e-sign link'], 'run' => fn () => ['who' => self::AI, 'note' => 'Text to the client: send the e-sign link for the application. (Texting isn\'t connected yet — send it from the office phone.)']]]];

            case 'mn':
                if (! $s->flag('req') && (! $pcp || ! $pcp->fax)) {
                    return ['say' => $pcp ? 'Add '.$pcp->name.'\'s fax number so the Medical Needs form can be faxed.' : 'Add the client\'s doctor so the Medical Needs form can be faxed.', 'wait' => 'us', 'due' => null, 'main' => [],
                        'form' => ['id' => 'doctor', 'type' => 'fields', 'label' => $pcp ? 'Doctor\'s office fax' : 'Client\'s doctor', 'btn' => 'Save & request Medical Needs form',
                            'fields' => [['k' => 'name', 'ph' => 'Doctor or office name', 'v' => (string) ($pcp?->name ?? '')], ['k' => 'fax', 'ph' => 'Office fax number', 'v' => '']]]];
                }
                $mnLines = ['Staging the fax to '.$pcpName.($pcp?->fax ? ' ('.$pcp->fax.')' : ''), 'Cover sheet + blank Medical Needs form (MDHHS-6200)', 'Call to the office logged for follow-up'];

                return $reqUpload(['period' => 2, 'wait' => 'doctor', 'who' => $pcpName, 'doc' => 'Medical Needs form', 'up_btn' => 'Upload Medical Needs form',
                    'up_label' => 'Doctor sent it back? Upload it', 'up_early' => 'Already have the form? Upload it',
                    'say_ask' => 'Request the Medical Needs form from '.$pcpName.'.',
                    'say_wait' => fn ($a) => 'Waiting on '.$pcpName.' to send back the Medical Needs form. Asked '.$a.'.',
                    'first' => ['id' => 'mn_request', 'label' => 'Request Medical Needs form', 'hint' => 'Faxes the form to the doctor\'s office.', 'lines' => $mnLines, 'run' => fn () => $this->faxMedicalNeeds($c)],
                    'again' => ['id' => 'mn_again', 'label' => 'Request again (re-fax + call)', 'lines' => $mnLines, 'run' => fn () => $this->faxMedicalNeeds($c, true)],
                ]);

            case 'sd':
                if (! $s->packet_sent_at && ! \App\Support\CountyOffices::faxFor($c)) {
                    return ['say' => 'Medical Needs is in. Type the '.$county.' County DHS office fax to send the packet.', 'wait' => 'us', 'due' => null, 'main' => [],
                        'why' => 'Tip: add the county office to the Directory once, and the fax fills in by itself next time.',
                        'form' => ['id' => 'county_fax', 'type' => 'fields', 'label' => $county.' County DHS office fax', 'btn' => 'Send packet to DHS', 'fields' => [['k' => 'fax', 'ph' => 'County office fax number', 'v' => '']]]];
                }
                if (! $s->packet_sent_at) {
                    return ['say' => 'Medical Needs is in. Send the full packet to '.$county.' County DHS.', 'wait' => 'us', 'due' => null,
                        'main' => [['id' => 'packet', 'label' => 'Send packet to DHS', 'hint' => 'Builds the packet and stages the fax to the county.', 'lines' => ['Putting the packet together (cover sheet, DHS-390, MSA-4676, Medical Needs)', 'Staging the fax to '.$county.' County DHS'], 'run' => fn () => $this->faxCounty($c)]]];
                }
                $b = $this->bizDays($s->packet_sent_at);
                $due = 3 - $b;
                $req = ['id' => 'asw_request', 'label' => 'Request Adult Services worker', 'hint' => $b < 3 ? 'Best on business day 3–5. You can still ask now.' : 'Logs the call to the county and moves the card to "awaiting worker".',
                    'lines' => ['Logging the call to '.$county.' County Adult Services', 'Asking for the worker assignment'], 'run' => fn () => ['who' => self::AI, 'note' => 'Called '.$county.' County Adult Services to request the worker assignment (packet at DHS '.$b.' business days).', 'next' => true]];

                return ['say' => 'The packet is at '.$county.' County DHS. Ask for the Adult Services worker on business day 3–5.', 'wait' => $due > 0 ? 'dhs' : 'us', 'due' => $due,
                    'due_label' => $due > 0 ? 'Ask for worker in '.$due.' business day'.($due === 1 ? '' : 's') : null, 'who' => $county.' County DHS', 'late' => $b > 5,
                    'why' => $b > 5 ? 'Late: the packet has been at DHS '.$b.' business days. Ask for the worker today.' : ($b >= 3 ? 'Business day '.$b.': time to ask the county for the Adult Services worker.' : 'DHS needs a few days. This comes back to To do in '.$due.' business day'.($due === 1 ? '' : 's').'.'),
                    'main' => $due > 0 ? [] : [$req + ['tone' => $b > 5 ? 'red' : '']], 'more' => $due > 0 ? [$req] : []];

            case 'asw':
                if (! $worker) {
                    $due = 3 - $lastUpd;
                    $call = ['id' => 'asw_call', 'label' => 'Call the county for the worker', 'lines' => ['Logging a follow-up call to '.$county.' County Adult Services'], 'run' => fn () => ['who' => self::AI, 'note' => 'Followed up with '.$county.' County Adult Services for the worker assignment.']];

                    return ['say' => 'Pending — awaiting Adult Services worker assignment from '.$county.' County.', 'wait' => $due > 0 ? 'dhs' : 'us', 'due' => $due, 'who' => $county.' County',
                        'form' => ['id' => 'worker', 'type' => 'worker', 'label' => 'Worker assigned? Type their name', 'btn' => 'Save worker'],
                        'main' => $due > 0 ? [] : [$call + ['tone' => 'amber']], 'more' => $due > 0 ? [$call] : []];
                }
                $cg = $c->active_assignment?->employee;
                $send = ['id' => 'intro_email', 'label' => 'Review & send intro email', 'email' => true, 'hint' => 'Includes the caregiver\'s and the agency\'s CHAMPS IDs. You see it before it goes out.'];
                if (! $cg) {
                    return ['say' => 'Worker assigned. Link the caregiver on the chart so the intro email can carry their CHAMPS ID.', 'wait' => 'us', 'due' => null, 'show_worker' => true,
                        'why' => 'No caregiver is linked to this client yet.',
                        'main' => [['id' => 'open_chart', 'label' => 'Link the caregiver', 'link' => 'chart', 'hint' => 'Opens the chart. Come back here to send the email.']]];
                }
                if (! $cg->champs_provider_id) {
                    return ['say' => 'Worker assigned. Before the intro email, get '.trim($cg->first_name.' '.$cg->last_name).'\'s CHAMPS provider ID.', 'wait' => 'us', 'due' => null, 'show_worker' => true,
                        'why' => 'The worker needs the caregiver\'s CHAMPS ID. Ask the caregiver or type it in.',
                        'main' => [['id' => 'champs_ask', 'label' => 'Ask '.$cg->first_name.' for their CHAMPS ID', 'lines' => ['Logging a text to '.trim($cg->first_name.' '.$cg->last_name).' asking for their CHAMPS provider ID'], 'run' => fn () => ['who' => self::AI, 'note' => 'Asked '.trim($cg->first_name.' '.$cg->last_name).' for their CHAMPS provider ID. (Texting isn\'t connected yet — send it from the office phone.)']]],
                        'form' => ['id' => 'champs', 'type' => 'champs', 'label' => 'Type the caregiver\'s CHAMPS provider ID', 'btn' => 'Save ID'],
                        'more' => [['id' => 'intro_email', 'label' => 'Preview the intro email', 'email' => true]]];
                }

                return ['say' => 'Worker assigned. Send the intro email with the caregiver\'s and the agency\'s CHAMPS IDs.', 'wait' => 'us', 'due' => null, 'show_worker' => true, 'main' => [$send]];

            case 'hv':
                return $dateStep(['what' => 'home visit', 'wait' => 'dhs', 'who' => $wName, 'show_worker' => true, 'date_label' => 'Home visit date',
                    'say_wait' => ($worker?->name ?: 'The worker').' sets the home visit. Enter the date when you hear it.',
                    'call' => ['id' => 'visit_call', 'label' => 'Call '.$wName.' for a date', 'lines' => ['Logging a call to '.$wName.' for the home visit date'], 'run' => fn () => ['who' => self::AI, 'note' => 'Called '.$wName.' for the home visit date.']],
                    'say_date' => 'Home visit with '.$wName.' is on', 'done_label' => 'Yes, the home visit happened', 'done_note' => 'Home visit done with '.$wName.'.']);

            case 'tt':
                if ($s->flag('doc')) {
                    return $finalGate('The Time & Task sheet');
                }
                $ttLines = ['Staging an email to '.$wName.($worker?->email ? ' ('.$worker->email.')' : '').' for the Time & Task sheet'];

                return $reqUpload(['period' => 3, 'wait' => 'dhs', 'who' => $wName, 'doc' => 'Time & Task sheet', 'up_btn' => 'Upload Time & Task sheet', 'final' => true,
                    'up_label' => 'Got the Time & Task sheet? Upload it', 'up_early' => 'Already have it? Upload it',
                    'say_ask' => 'Ask '.$wName.' for the Time & Task sheet.',
                    'say_wait' => fn ($a) => 'Waiting on the Time & Task sheet from '.$wName.'. Asked '.$a.'.',
                    'first' => ['id' => 'tt_request', 'label' => 'Request Time & Task sheet', 'hint' => 'Emails the worker.', 'lines' => $ttLines, 'run' => fn () => $this->stageEmail($c, 'TimeTask', 'Time & Task sheet — '.trim($c->first_name.' '.$c->last_name), 'Requested the Time & Task sheet from '.$wName.'.')],
                    'again' => ['id' => 'tt_again', 'label' => 'Request again (email + call)', 'lines' => $ttLines, 'run' => fn () => $this->stageEmail($c, 'TimeTask', 'Follow-up: Time & Task sheet — '.trim($c->first_name.' '.$c->last_name), 'Followed up with '.$wName.' for the Time & Task sheet.')],
                ]);

            case 'cc':
                return ['say' => 'Find the client\'s case coordinator at '.$plan.'.', 'wait' => 'us', 'due' => null,
                    'main' => [['id' => 'cc_call', 'label' => 'Call '.$plan.' for the coordinator', 'hint' => 'Logs the call. Type the coordinator below when you have them.', 'lines' => ['Logging a call to '.$plan.' member services for the assigned case coordinator'], 'run' => fn () => ['who' => self::AI, 'note' => 'Called '.$plan.' member services for the case coordinator.']]],
                    'form' => ['id' => 'worker', 'type' => 'worker', 'label' => 'Have the coordinator? Type their name', 'btn' => 'Save coordinator']];

            case 'hra':
                return $dateStep(['what' => 'HRA visit', 'wait' => 'plan', 'who' => $wName, 'show_worker' => true, 'req_id' => 'hra_request', 'date_label' => 'HRA visit date',
                    'say_ask' => 'Ask '.$wName.' for the HRA visit.',
                    'req' => ['id' => 'hra_request', 'label' => 'Request the HRA visit', 'hint' => 'Logs the three-way call with the coordinator.', 'lines' => ['Logging the call to '.$wName.' at '.$plan, 'Requesting the personal-care HRA'], 'run' => fn () => ['who' => self::AI, 'note' => 'Requested the HRA visit from '.$wName.'.', 'patch' => ['flags.req' => now()->toDateTimeString()]]],
                    'say_wait' => $wName.' sets the HRA visit. Enter the date when you hear it.',
                    'call' => ['id' => 'hra_call', 'label' => 'Call '.$wName.' for a date', 'lines' => ['Logging a call to '.$wName.' for the HRA date'], 'run' => fn () => ['who' => self::AI, 'note' => 'Called '.$wName.' for the HRA date.']],
                    'say_date' => 'HRA visit is on', 'done_label' => 'Yes, the HRA visit happened', 'done_note' => 'HRA visit done.']);

            case 'pa':
                if ($s->flag('doc')) {
                    return $finalGate('The PA letter');
                }
                $paLines = ['Staging the PA request to '.$wName.' at '.$plan.' (the way '.$plan.' wants it)'];

                return $reqUpload(['period' => 3, 'wait' => 'plan', 'who' => $plan, 'doc' => 'Prior Authorization letter', 'up_btn' => 'Upload PA letter', 'final' => true,
                    'up_label' => 'Got the PA letter? Upload it', 'up_early' => 'Already have the PA? Upload it',
                    'say_ask' => 'Ask '.$plan.' for the prior authorization (PA).',
                    'say_wait' => fn ($a) => 'Waiting on the PA from '.$plan.'. Sent '.$a.'.',
                    'first' => ['id' => 'pa_request', 'label' => 'Request prior authorization', 'hint' => 'Staged to the coordinator on file.', 'lines' => $paLines, 'run' => fn () => $this->requestPa($c)],
                    'again' => ['id' => 'pa_again', 'label' => 'Follow up on the PA', 'lines' => $paLines, 'run' => fn () => $this->requestPa($c, true)],
                ]);

            case 'iw':
                $form = ['id' => 'worker', 'type' => 'worker', 'label' => 'Worker assigned? Type their name', 'btn' => 'Save worker'];
                if (! $s->flag('req')) {
                    return ['say' => 'Ask '.$plan.' for the client\'s insurance case worker.', 'wait' => 'us', 'due' => null, 'form' => $form,
                        'main' => [['id' => 'iw_request', 'label' => 'Request insurance worker', 'hint' => 'Logs the call to the plan.', 'lines' => ['Logging a call to '.$plan.' member services', 'Asking for the client\'s insurance case worker'], 'run' => fn () => ['who' => self::AI, 'note' => 'Asked '.$plan.' for the insurance case worker.', 'patch' => ['flags.req' => now()->toDateTimeString()]]]]];
                }
                $due = 3 - $lastUpd;
                $call = ['id' => 'iw_call', 'label' => 'Call '.$plan.' again', 'lines' => ['Logging a follow-up call to '.$plan.' member services'], 'run' => fn () => ['who' => self::AI, 'note' => 'Followed up with '.$plan.' for the insurance case worker.']];

                return ['say' => 'Pending — awaiting the insurance case worker from '.$plan.'.', 'wait' => $due > 0 ? 'plan' : 'us', 'due' => $due, 'who' => $plan, 'form' => $form,
                    'main' => $due > 0 ? [] : [$call + ['tone' => 'amber']], 'more' => $due > 0 ? [$call] : []];

            case 'ph':
                return $dateStep(['what' => 'plan HRA', 'wait' => 'plan', 'who' => $wName, 'show_worker' => true, 'req_id' => 'ph_request', 'date_label' => 'Plan HRA date',
                    'say_ask' => 'Schedule the plan\'s HRA with '.$wName.'.',
                    'req' => ['id' => 'ph_request', 'label' => 'Schedule the HRA', 'hint' => 'Logs the call to the insurance worker.', 'lines' => ['Logging a call to '.$wName.' at '.$plan, 'Asking to schedule the plan\'s internal HRA'], 'run' => fn () => ['who' => self::AI, 'note' => 'Asked '.$wName.' to schedule the plan\'s HRA.', 'patch' => ['flags.req' => now()->toDateTimeString()]]],
                    'say_wait' => $wName.' is setting the HRA date. Enter it when you hear it.',
                    'call' => ['id' => 'ph_call', 'label' => 'Call '.$wName.' for a date', 'lines' => ['Logging a call to '.$wName.' for the HRA date'], 'run' => fn () => ['who' => self::AI, 'note' => 'Called '.$wName.' for the HRA date.']],
                    'say_date' => 'Plan HRA is on', 'done_label' => 'Yes, the plan HRA happened', 'done_note' => 'Plan HRA done.']);

            case 'sdaaa':
                return ['say' => 'The plan\'s HRA is done. Make sure '.$plan.' sent the referral to DAAA.', 'wait' => 'us', 'due' => null,
                    'main' => [['id' => 'daaa_referral', 'label' => 'Referral to DAAA confirmed', 'hint' => 'Press once the plan (or DAAA intake) confirms the referral.', 'lines' => ['Logging the check with '.$wName.' at '.$plan, 'Referral to DAAA confirmed'], 'run' => fn () => ['who' => self::AI, 'note' => $plan.' referred the client to DAAA.', 'next' => true]]],
                    'more' => [['id' => 'daaa_ref_call', 'label' => 'Call '.$plan.' about the referral', 'lines' => ['Logging a call to '.$wName.' at '.$plan], 'run' => fn () => ['who' => self::AI, 'note' => 'Called '.$wName.' at '.$plan.' about the DAAA referral.']]]];

            case 'da':
                return $dateStep(['what' => 'DAAA assessment', 'wait' => 'daaa', 'who' => 'DAAA', 'req_id' => 'da_request', 'date_label' => 'DAAA assessment date',
                    'say_ask' => 'Ask DAAA for the assessment day.',
                    'req' => ['id' => 'da_request', 'label' => 'Request DAAA assessment day', 'hint' => 'Logs the call to DAAA.', 'lines' => ['Logging a call to DAAA intake', 'Asking for the assessment date'], 'run' => fn () => ['who' => self::AI, 'note' => 'Asked DAAA for the assessment date.', 'patch' => ['flags.req' => now()->toDateTimeString()]]],
                    'say_wait' => 'DAAA is setting the assessment date. Enter it when you hear it.',
                    'call' => ['id' => 'da_call', 'label' => 'Call DAAA for a date', 'lines' => ['Logging a call to DAAA intake for the date'], 'run' => fn () => ['who' => self::AI, 'note' => 'Called DAAA for the assessment date.']],
                    'say_date' => 'DAAA assessment is on', 'done_label' => 'Yes, DAAA did the assessment', 'done_note' => 'DAAA assessment done.']);

            case 'dap':
                if ($s->flag('doc')) {
                    return $finalGate('The DAAA approval');
                }
                $dLines = ['Logging a call to DAAA for the decision on the assessment'];

                return $reqUpload(['period' => 3, 'wait' => 'daaa', 'who' => 'DAAA', 'doc' => 'DAAA authorization', 'up_btn' => 'Upload DAAA approval', 'final' => true,
                    'up_label' => 'DAAA approved? Upload it', 'up_early' => 'Already have the approval? Upload it',
                    'say_ask' => 'DAAA makes the final decision. Ask them for it.',
                    'say_wait' => fn ($a) => 'Waiting on DAAA\'s decision. Asked '.$a.'.',
                    'first' => ['id' => 'dap_request', 'label' => 'Ask DAAA for the decision', 'hint' => 'Logs the call to DAAA.', 'lines' => $dLines, 'run' => fn () => ['who' => self::AI, 'note' => 'Asked DAAA for the approval decision.', 'patch' => ['flags.req' => now()->toDateTimeString()]]],
                    'again' => ['id' => 'dap_again', 'label' => 'Call DAAA again', 'lines' => $dLines, 'run' => fn () => ['who' => self::AI, 'note' => 'Followed up with DAAA on the approval.', 'patch' => ['flags.req' => now()->toDateTimeString()]]],
                ]);
        }

        return ['say' => 'Unknown step.', 'wait' => 'us', 'due' => null, 'main' => []];
    }

    // ───────────────────────── actions ─────────────────────────

    /**
     * Run one action that is on the client's card right now.
     *
     * @return array{ok:bool, message:string}
     */
    public function act(Client $c, string $id, array $input, ?UploadedFile $file, $user): array
    {
        $c->loadMissing(['contacts', 'documents', 'requests', 'notes', 'caregiverAssignments.employee', 'coverageType', 'careDetails']);
        $s = $this->stateFor($c);
        if ($s->done_at) {
            return ['ok' => false, 'message' => 'This client is already approved.'];
        }
        $v = $this->view($c, $s);
        $who = trim(($user->first_name ?? '').' '.($user->last_name ?? '')) ?: ($user->name ?? 'Staff');

        // Card-wide actions (always available).
        if ($id === 'note') {
            $body = trim((string) ($input['body'] ?? ''));
            if ($body === '') {
                return ['ok' => false, 'message' => 'Type the note first.'];
            }

            return $this->commit($c, $s, ['note' => mb_substr($body, 0, 2000)], $who, $user, 'Note saved.');
        }
        if ($id === 'undo') {
            return $this->undo($c, $s, $who, $user);
        }
        if ($id === 'move') {
            $to = (string) ($input['step'] ?? '');
            $keys = array_column($this->flow($c), 'key');
            if (! in_array($to, $keys, true)) {
                return ['ok' => false, 'message' => 'Pick a step.'];
            }
            if ($to === $s->step) {
                return ['ok' => false, 'message' => 'The client is already on that step.'];
            }
            $label = $this->flow($c)[array_search($to, $keys, true)]['label'];

            return $this->commit($c, $s, ['note' => 'Moved the card to "'.$label.'" by hand.', 'move' => $to], $who, $user, 'Moved to '.$label.'.');
        }
        if ($id === 'edit_worker') {
            return $this->saveWorker($c, $s, $input, $who, $user, false);
        }

        $actions = collect(array_merge($v['main'] ?? [], $v['more'] ?? []))->keyBy('id');
        $form = $v['form'] ?? null;

        if ($form && $id === $form['id']) {
            switch ($form['type']) {
                case 'upload':
                    if (! $file) {
                        return ['ok' => false, 'message' => 'Choose the file first, then press Upload.'];
                    }
                    $doc = app(\App\Services\DocumentStorageService::class)->storeUploadedFile(
                        $file, $c, $form['doc'].' — '.trim($c->first_name.' '.$c->last_name),
                        in_array($s->step, ['tt', 'pa', 'dap'], true) ? 'Authorizations' : 'Intake & Identity', $form['doc']
                    );
                    if ($doc && ($key = \App\Services\ClientDocumentsExportService::folderKeyForLabel(in_array($s->step, ['tt', 'pa', 'dap'], true) ? 'Authorizations' : 'Intake & Identity'))) {
                        $doc->update(['folder' => $key]);
                    }
                    $final = (bool) ($form['final'] ?? false);

                    return $this->commit($c, $s, $final
                        ? ['note' => 'Uploaded '.$file->getClientOriginalName().'. Filed under Documents › Authorizations.', 'patch' => ['flags.doc' => $doc?->id ?: true]]
                        : ['note' => 'Uploaded '.$file->getClientOriginalName().'. Filed under Documents.', 'next' => true], $who, $user,
                        $final ? 'Uploaded. Last step: enter the authorization, then approve.' : 'Uploaded and filed. Next step is ready.');

                case 'date':
                    $d = $input['date'] ?? null;
                    try {
                        $date = $d ? Carbon::parse($d)->startOfDay() : null;
                    } catch (\Throwable $e) {
                        $date = null;
                    }
                    if (! $date || $date->lt(Carbon::today()->subYear()) || $date->gt(Carbon::today()->addYear())) {
                        return ['ok' => false, 'message' => 'Pick a valid date.'];
                    }

                    return $this->commit($c, $s, ['patch' => ['visit_date' => $date->toDateString()], 'note' => ucfirst($form['what']).' date saved: '.$date->format('D, M j').'. Added to the calendar.', 'calendar' => $date->toDateString()], $who, $user, 'Date saved and added to the calendar.');

                case 'worker':
                    return $this->saveWorker($c, $s, $input, $who, $user, true);

                case 'fields':
                    $fax = preg_replace('/\D/', '', (string) ($input['fax'] ?? ''));
                    if (strlen($fax) < 10) {
                        return ['ok' => false, 'message' => 'Type a full fax number (10 digits).'];
                    }
                    $faxFmt = '('.substr($fax, -10, 3).') '.substr($fax, -7, 3).'-'.substr($fax, -4);
                    if ($form['id'] === 'county_fax') {
                        $r = $this->faxCounty($c, $faxFmt);
                    } else {
                        $name = trim((string) ($input['name'] ?? ''));
                        if (mb_strlen($name) < 3) {
                            return ['ok' => false, 'message' => 'Type the doctor or office name.'];
                        }
                        $pcp = $c->pcpContact();
                        if ($pcp) {
                            $pcp->fill(['name' => $name, 'fax' => $faxFmt])->save();
                        } else {
                            $pcp = Contact::create(['name' => $name, 'type' => Contact::TYPE_PCP, 'fax' => $faxFmt, 'is_active' => true]);
                            $c->contacts()->attach($pcp->id, ['role' => 'PCP']);
                        }
                        $c->unsetRelation('contacts');
                        $r = $this->faxMedicalNeeds($c);
                        if (($r['ok'] ?? true) !== false) {
                            $r['note'] = 'Saved the doctor ('.$name.', fax '.$faxFmt.'). '.$r['note'];
                        }
                    }
                    if (($r['ok'] ?? true) === false) {
                        return ['ok' => false, 'message' => $r['message'] ?? 'Could not do that.'];
                    }

                    return $this->commit($c, $s, $r, self::AI, $user, $r['message'] ?? 'Done.');

                case 'champs':
                    $val = preg_replace('/\D/', '', (string) ($input['champs'] ?? ''));
                    if (strlen($val) < 5 || strlen($val) > 10) {
                        return ['ok' => false, 'message' => 'A CHAMPS provider ID is 5–10 numbers.'];
                    }
                    $cg = $c->active_assignment?->employee;
                    if (! $cg) {
                        return ['ok' => false, 'message' => 'No caregiver is linked to this client.'];
                    }
                    $cg->forceFill(['champs_provider_id' => $val])->save();

                    return $this->commit($c, $s, ['note' => 'Saved '.trim($cg->first_name.' '.$cg->last_name).'\'s CHAMPS provider ID: '.$val.'.'], $who, $user, 'Saved. Now send the intro email.');
            }
        }

        if ($id === 'intro_email' && isset($actions['intro_email'])) {
            return $this->sendIntroEmail($c, $s, $who, $user);
        }

        $a = $actions[$id] ?? null;
        if (! $a || empty($a['run'])) {
            return ['ok' => false, 'message' => 'That button isn\'t available anymore. The card was refreshed.'];
        }
        $r = ($a['run'])();
        if (($r['ok'] ?? true) === false) {
            return ['ok' => false, 'message' => $r['message'] ?? 'Could not do that.'];
        }

        return $this->commit($c, $s, $r, ($r['who'] ?? null) ?: $who, $user, $r['message'] ?? ('Done: '.$a['label'].'. Logged in Notes.'));
    }

    /** Apply an action result: snapshot for undo, write the note, move the step, keep the chart in sync. */
    private function commit(Client $c, IntakeBoardState $s, array $r, string $who, $user, string $message): array
    {
        DB::transaction(function () use ($c, $s, $r, $who, $user) {
            $snap = [
                'step' => $s->step, 'flags' => $s->flags ?? [], 'visit_date' => $s->visit_date?->toDateString(),
                'packet_sent_at' => $s->packet_sent_at?->toDateTimeString(), 'step_started_at' => $s->step_started_at?->toDateTimeString(),
                'done_at' => $s->done_at?->toDateTimeString(), 'hra' => $c->hra_date_received ? Carbon::parse($c->hra_date_received)->toDateString() : null,
            ];
            $tag = $this->stepTag($c, $s);
            $moved = false;

            foreach (($r['patch'] ?? []) as $k => $val) {
                if (str_starts_with($k, 'flags.')) {
                    $s->setFlag(substr($k, 6), $val);
                } else {
                    $s->{$k} = $val;
                }
            }

            if (! empty($r['move'])) {
                $this->goTo($c, $s, $r['move']);
                $moved = true;
            } elseif (! empty($r['next'])) {
                $this->syncChart($c, $s->step, $user);
                $f = array_column($this->flow($c), 'key');
                $i = array_search($s->step, $f, true);
                if ($i === false || $i >= count($f) - 1 || ! empty($r['activate'])) {
                    $s->done_at = now();
                    $this->activate($c, $user);
                } else {
                    $this->goTo($c, $s, $f[$i + 1]);
                }
                $moved = true;
            }

            if (! empty($r['calendar'])) {
                // Same field + calendar/task sync the chart's Intake tab uses.
                $c->forceFill(['hra_date_received' => $r['calendar']])->save();
                try {
                    app(\App\Services\HealthRiskAssessmentScheduler::class)->sync($c->fresh());
                } catch (\Throwable $e) {
                    report($e);
                }
            }

            $hist = $s->history ?? [];
            if ($moved || ! empty($r['patch']) || ! empty($r['calendar'])) {
                array_unshift($hist, $snap);
                $s->history = array_slice($hist, 0, 15);
            }
            $s->last_activity_at = now();
            $s->organization_id = $s->organization_id ?? $c->organization_id;
            $s->save();

            if (! empty($r['note'])) {
                $this->note($c, $r['note'], $who, $user, $tag, ($r['who'] ?? null) === self::AI || $who === self::AI);
            }
        });

        return ['ok' => true, 'message' => $message];
    }

    private function goTo(Client $c, IntakeBoardState $s, string $step): void
    {
        $s->step = $step;
        $s->step_started_at = now();
        $s->visit_date = null;
        $f = $s->flags ?? [];
        unset($f['req'], $f['doc']);
        $s->flags = $f;
        // A visit date already on the chart (and still ahead) carries onto the date steps.
        if (in_array($step, ['hv', 'hra', 'ph', 'da'], true) && $c->hra_date_received) {
            $d = Carbon::parse($c->hra_date_received)->startOfDay();
            if ($d->gte(Carbon::today())) {
                $s->visit_date = $d->toDateString();
            }
        }
    }

    private function undo(Client $c, IntakeBoardState $s, string $who, $user): array
    {
        $hist = $s->history ?? [];
        if (! $hist) {
            return ['ok' => false, 'message' => 'Nothing to undo.'];
        }
        $h = array_shift($hist);
        DB::transaction(function () use ($c, $s, $h, $hist, $who, $user) {
            $s->step = $h['step'];
            $s->flags = $h['flags'] ?? [];
            $s->visit_date = $h['visit_date'];
            $s->packet_sent_at = $h['packet_sent_at'];
            $s->step_started_at = $h['step_started_at'];
            $s->done_at = $h['done_at'];
            $s->history = $hist;
            $s->last_activity_at = now();
            $s->save();
            $cur = $c->hra_date_received ? Carbon::parse($c->hra_date_received)->toDateString() : null;
            if (($h['hra'] ?? null) !== $cur) {
                $c->forceFill(['hra_date_received' => $h['hra'] ?? null])->save();
                try {
                    app(\App\Services\HealthRiskAssessmentScheduler::class)->sync($c->fresh());
                } catch (\Throwable $e) {
                    report($e);
                }
            }
            $this->note($c, 'Undid the last step on the intake board. (Faxes or emails already staged stay in the chart\'s request log.)', $who, $user, $this->stepTag($c, $s), false);
        });

        return ['ok' => true, 'message' => 'Last step undone.'];
    }

    private function saveWorker(Client $c, IntakeBoardState $s, array $input, string $who, $user, bool $fromStep): array
    {
        $name = trim((string) ($input['name'] ?? ''));
        $phone = trim((string) ($input['phone'] ?? ''));
        $email = trim((string) ($input['email'] ?? ''));
        if (mb_strlen($name) < 3) {
            return ['ok' => false, 'message' => 'Type the worker\'s name first.'];
        }
        if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'message' => 'That email doesn\'t look right.'];
        }
        $isDhs = $this->flowKey($c) === 'DHS';
        $existing = $this->workerOf($c);
        $role = $isDhs ? 'ASW (Adult Services Worker)' : ($this->flowKey($c) === 'DAAA' ? 'Case Coordinator (insurance worker)' : 'Case Coordinator');

        if ($existing && ! $fromStep) {
            $existing->fill(['name' => $name, 'phone' => $phone ?: null, 'email' => $email ?: null])->save();
            $msg = 'Updated the '.($isDhs ? 'worker' : 'coordinator').': '.$name.'.';
        } else {
            $contact = Contact::create([
                'name' => $name,
                'type' => Contact::TYPE_CASE_COORDINATOR,
                'job_title' => $isDhs ? 'Adult Services Worker' : 'Case Coordinator',
                'phone' => $phone ?: null,
                'email' => $email ?: null,
                'county' => $isDhs ? $c->county : null,
                'clinic_name' => $isDhs ? ($c->county ? $c->county.' County DHS' : 'DHS') : $c->mco_name,
                'is_active' => true,
            ]);
            if ($existing) {
                $c->contacts()->detach($existing->id);
            }
            $c->contacts()->attach($contact->id, ['role' => $role]);
            $c->unsetRelation('contacts');
            $msg = ($isDhs ? 'Adult Services worker assigned: ' : 'Worker assigned: ').$name.($phone ? ' · '.$phone : '').'.';
        }

        $advance = $fromStep && in_array($s->step, ['cc', 'iw'], true);

        return $this->commit($c, $s, ['note' => $msg, 'next' => $advance, 'patch' => ['flags.worker_saved' => now()->toDateTimeString()]], $who, $user,
            $isDhs && $fromStep ? 'Worker saved. Next: send the intro email with the CHAMPS IDs.' : ($advance ? $name.' saved. Next step is ready.' : 'Saved.'));
    }

    private function sendIntroEmail(Client $c, IntakeBoardState $s, string $who, $user): array
    {
        $worker = $this->workerOf($c);
        $cg = $c->active_assignment?->employee;
        if (! $worker || ! $cg || ! $cg->champs_provider_id) {
            return ['ok' => false, 'message' => 'The worker and the caregiver\'s CHAMPS ID are both needed.'];
        }
        $e = $this->introEmail($c, $worker);
        ClientRequest::create([
            'organization_id' => $c->organization_id,
            'client_id' => $c->id,
            'coordinator_id' => $worker->id,
            'template' => 'IntroEmail',
            'method' => 'Email',
            'delivery_method' => 'email',
            'recipient_type' => 'asw',
            'recipient_email' => $worker->email,
            'subject' => $e['subject'],
            'body_snapshot' => $e['text'],
            'status' => ClientRequest::STATUS_DRAFT,
            'sent_by' => $user?->id,
            'notes' => 'Intro email to '.$worker->name.($worker->email ? ' <'.$worker->email.'>' : ' (no email on file)').' with caregiver CHAMPS ID '.$cg->champs_provider_id.' and agency CHAMPS ID '.$this->agencyChamps().'. Staged as a draft — sends once email delivery is connected.',
        ]);

        return $this->commit($c, $s, ['note' => 'Intro email to '.$worker->name.' staged with caregiver CHAMPS ID '.$cg->champs_provider_id.' and agency CHAMPS ID '.$this->agencyChamps().'.', 'next' => true], self::AI, $user,
            'Intro email staged to '.$worker->name.'. Next: home visit.');
    }

    public function introEmail(Client $c, Contact $worker): array
    {
        $cg = $c->active_assignment?->employee;
        $name = trim($c->first_name.' '.$c->last_name);
        $agency = $c->organization?->name ?: 'Supportive Solutions Home Care';
        $first = trim(explode(' ', (string) $worker->name)[0] ?? '');
        $subject = 'New Home Help client: '.$name.' — '.$agency;
        $p1 = $agency.' is the home help provider for '.$name.($c->county ? ' ('.$c->county.' County)' : '').'. We faxed the full packet, including the Medical Needs form. Here are the provider IDs for setup:';
        $p2 = 'Please let us know the home visit date. We can be there with the client and caregiver.';
        $cgName = $cg ? trim($cg->first_name.' '.$cg->last_name) : 'Not linked';
        $cgId = $cg?->champs_provider_id;
        $text = "Hi {$first},\n\n{$p1}\n\nCaregiver: {$cgName} — CHAMPS provider ID ".($cgId ?: 'MISSING')."\nAgency: {$agency} — CHAMPS provider ID ".$this->agencyChamps()."\n\n{$p2}\n\nThank you,\nIntake team · {$agency}";

        return ['to' => $worker->name.($worker->email ? ' <'.$worker->email.'>' : ' (no email on file)'), 'subject' => $subject, 'hi' => 'Hi '.$first.',', 'p1' => $p1, 'p2' => $p2,
            'cg' => $cgName, 'cg_id' => $cgId ?: 'MISSING', 'agency' => $agency, 'agency_id' => $this->agencyChamps(), 'blocked' => ! $cgId || ! $cg, 'no_email' => ! $worker->email, 'text' => $text];
    }

    public function agencyChamps(): string
    {
        try {
            $v = app(\App\Services\GlobalSettingsService::class)->get('agency.champs_provider_id');
            if (is_string($v) && trim($v) !== '') {
                return trim($v);
            }
        } catch (\Throwable $e) {
        }

        return self::AGENCY_CHAMPS;
    }

    // ── staged faxes / emails (same records the chart creates) ──

    private function faxMedicalNeeds(Client $c, bool $again = false): array
    {
        $doctor = $c->pcpContact();
        if (! $doctor || ! $doctor->fax) {
            return ['ok' => false, 'message' => $doctor ? 'No fax number for '.$doctor->name.'. Add it under Contacts & papers → chart contacts first.' : 'No doctor on the chart. Add the doctor with a fax number first.'];
        }
        $name = trim($c->first_name.' '.$c->last_name);
        ClientRequest::create([
            'organization_id' => $c->organization_id,
            'client_id' => $c->id,
            'coordinator_id' => $doctor->id,
            'template' => 'MedicalNeeds',
            'method' => 'Fax',
            'delivery_method' => 'fax',
            'recipient_type' => 'pcp',
            'recipient_fax' => $doctor->fax,
            'subject' => "Adult Services Medical Needs Certification (MDHHS-6200) — {$name}",
            'body_snapshot' => \App\Support\FaxCoverSheet::message(),
            'status' => ClientRequest::STATUS_DRAFT,
            'sent_by' => auth()->id(),
            'notes' => ($again ? 'Re-fax: ' : '').'Cover sheet + blank MDHHS-6200 staged to fax to '.$doctor->name." <{$doctor->fax}> for {$name}. Staged as a draft — nothing transmits until eFax delivery is configured.",
        ]);

        return ['who' => self::AI, 'note' => ($again ? 'Followed up with ' : 'Requested the Medical Needs form from ').$doctor->name.': fax staged to '.$doctor->fax.' and a call to the office logged.',
            'patch' => ['flags.req' => now()->toDateTimeString()], 'message' => ($again ? 'Re-fax staged' : 'Fax staged').' to '.$doctor->name.'. It sends once eFax is connected.'];
    }

    private function faxCounty(Client $c, ?string $typedFax = null): array
    {
        $faxTo = $typedFax ?: \App\Support\CountyOffices::faxFor($c);
        if (! $faxTo) {
            return ['ok' => false, 'message' => 'No '.($c->county ?: '').' County DHS office fax in the Directory. Add it there first.'];
        }
        $name = trim($c->first_name.' '.$c->last_name);
        $find = fn (array $n) => (bool) $this->findDoc($c, $n);
        $packet = ['DHS-390' => $find(['dhs-390', 'dhs 390']), 'MSA-4676' => $find(['msa-4676', 'msa 4676', '4676']), 'Medical Needs form' => $find(['medical needs', '6200'])];
        $missing = array_keys(array_filter($packet, fn ($v) => ! $v));
        ClientRequest::create([
            'organization_id' => $c->organization_id,
            'client_id' => $c->id,
            'coordinator_id' => optional($c->aswContact())->id,
            'template' => 'CountyFax',
            'method' => 'Fax',
            'delivery_method' => 'fax',
            'recipient_type' => 'county',
            'recipient_fax' => $faxTo,
            'subject' => "Home Help documentation — {$name}",
            'body_snapshot' => \App\Support\FaxCoverSheet::message(),
            'status' => ClientRequest::STATUS_DRAFT,
            'sent_by' => auth()->id(),
            'notes' => 'County fax packet staged to MDHHS '.($c->county ? $c->county.' County ' : '')."office <{$faxTo}> for {$name}. "
                .($missing ? 'MISSING: '.implode(', ', $missing).' — scan & file before sending. ' : '').'Staged as a draft — nothing transmits until eFax delivery is configured.',
        ]);

        return ['who' => self::AI, 'note' => 'Packet staged to fax to '.($c->county ?: '').' County DHS ('.$faxTo.').'.($missing ? ' Missing: '.implode(', ', $missing).'.' : ''),
            'patch' => ['packet_sent_at' => now()->toDateTimeString()], 'message' => $missing ? 'Packet staged, but '.implode(', ', $missing).' still need to be filed.' : 'Packet staged to the county. It sends once eFax is connected.'];
    }

    private function requestPa(Client $c, bool $again = false): array
    {
        $coord = $c->caseCoordinator();
        if (! $coord) {
            return ['ok' => false, 'message' => 'No case coordinator on the chart. Add one first.'];
        }
        $name = trim($c->first_name.' '.$c->last_name);
        ClientRequest::create([
            'organization_id' => $c->organization_id,
            'client_id' => $c->id,
            'coordinator_id' => $coord->id,
            'template' => 'Auth',
            'method' => 'Email',
            'recipient_email' => $coord->email,
            'status' => ClientRequest::STATUS_DRAFT,
            'sent_by' => auth()->id(),
            'notes' => ($again ? 'Follow-up: ' : '')."Prior Authorization request for {$name}. Staged to {$coord->name}".($coord->email ? " <{$coord->email}>" : ' (no email on file — use the plan\'s fax/portal)').'. Nothing sends until email delivery is configured.',
        ]);

        return ['who' => self::AI, 'note' => ($again ? 'Followed up on the PA with ' : 'PA request staged to ').$coord->name.' at '.($c->mco_name ?: 'the plan').'.',
            'patch' => ['flags.req' => now()->toDateTimeString()], 'message' => ($again ? 'Follow-up' : 'PA request').' staged to '.$coord->name.'.'];
    }

    private function stageEmail(Client $c, string $template, string $subject, string $note): array
    {
        $w = $this->workerOf($c);
        ClientRequest::create([
            'organization_id' => $c->organization_id,
            'client_id' => $c->id,
            'coordinator_id' => $w?->id,
            'template' => $template,
            'method' => 'Email',
            'delivery_method' => 'email',
            'recipient_email' => $w?->email,
            'subject' => $subject,
            'status' => ClientRequest::STATUS_DRAFT,
            'sent_by' => auth()->id(),
            'notes' => $note.' Staged as a draft — sends once email delivery is connected.',
        ]);

        return ['who' => self::AI, 'note' => $note, 'patch' => ['flags.req' => now()->toDateTimeString()]];
    }

    private function runEligibility(Client $c): array
    {
        $stedi = app(\App\Services\Eligibility\StediEligibilityService::class);
        if (! $stedi->isConfigured()) {
            return ['ok' => false, 'message' => 'The eligibility service (Stedi) isn\'t connected yet. Check coverage in CHAMPS and press "Coverage confirmed by hand".'];
        }
        $res = $stedi->verify($c);
        $stedi->applyToClient($c, $res, auth()->id());
        if (! $res['ok']) {
            return ['ok' => false, 'message' => 'Eligibility check could not complete: '.$res['message']];
        }
        if ($res['coverage_issue']) {
            return ['who' => self::AI, 'note' => 'Eligibility check flagged a coverage issue: '.$res['message'], 'message' => 'Coverage issue flagged — '.$res['message']];
        }

        return ['who' => self::AI, 'note' => 'Eligibility verified: '.$res['message'], 'patch' => ['flags.elig' => true], 'message' => 'Eligibility verified.'];
    }

    // ── chart sync + activation ──

    private function syncChart(Client $c, string $step, $user): void
    {
        $keys = self::CHART_KEYS[$step] ?? [];
        $defs = InsurerAddonSteps::checklistForClient($c);
        $prog = OnboardingProgress::load($c, $defs);
        $changed = false;
        $nonDhs = $this->flowKey($c) !== 'DHS';
        foreach ($defs as $i => $d) {
            $label = (string) ($d['label'] ?? '');
            $l = strtolower($label);
            if (str_contains($l, 'activated') || str_contains($l, 'services live')) {
                continue;
            }
            $hit = false;
            foreach ($keys as $k) {
                if (str_contains($l, $k)) {
                    $hit = true;
                }
            }
            // Medical Needs is DHS only (Ali, Oct 3 2026) — MICH/ICO/DAAA mark it not applicable.
            $na = $nonDhs && $step === 'paper' && str_contains($l, 'medical needs');
            if (! $hit && ! $na) {
                continue;
            }
            $cur = $prog['steps'][$label]['status'] ?? null;
            $to = $na ? 'n_a' : 'complete';
            if ($cur === $to || $cur === 'complete') {
                continue;
            }
            $prog['steps'][$label] = ['status' => $to, 'note' => $prog['steps'][$label]['note'] ?? null, 'date' => now()->toDateString(), 'changed_by' => $user?->name ?? 'Intake board', 'changed_at' => now()->toDateTimeString()];
            $changed = true;
            if (class_exists(\App\Models\OnboardingStepLog::class)) {
                \App\Models\OnboardingStepLog::create([
                    'organization_id' => $c->organization_id, 'client_id' => $c->id, 'step_key' => (string) $i, 'step_label' => $label,
                    'from_status' => $cur, 'to_status' => $to, 'changed_by_name' => ($user?->name ?? 'Staff').' (intake board)', 'changed_by' => $user?->id, 'changed_at' => now(),
                ]);
            }
        }
        if ($changed) {
            $c->update(['onboarding_steps' => OnboardingProgress::pack($prog)]);
        }
    }

    private function activate(Client $c, $user): void
    {
        // Tick every remaining chart step (incl. "Approved & activated").
        $defs = InsurerAddonSteps::checklistForClient($c);
        $prog = OnboardingProgress::load($c, $defs);
        foreach ($defs as $d) {
            $label = (string) ($d['label'] ?? '');
            $cur = $prog['steps'][$label]['status'] ?? null;
            if (! in_array($cur, ['complete', 'n_a'], true)) {
                $prog['steps'][$label] = ['status' => 'complete', 'note' => null, 'date' => now()->toDateString(), 'changed_by' => $user?->name ?? 'Intake board', 'changed_at' => now()->toDateTimeString()];
            }
        }
        $c->update(['onboarding_steps' => OnboardingProgress::pack($prog)]);

        $current = $c->current_status_name;
        if (in_array($current, ['Discharged', 'Deceased', 'Denied', 'Active'], true)) {
            return;
        }
        $status = \App\Models\Status::where('entity_type', 'Client')->where('name', 'Active')->first();
        \App\Models\ClientStatusHistory::create([
            'client_id' => $c->id,
            'from_status' => $current,
            'to_status' => 'Active',
            'effective_date' => now()->toDateString(),
            'reason' => 'Intake board — approved',
            'note' => 'Client approved and activated from Clients → Pending.',
            'changed_by' => $user?->id,
            'changed_by_name' => $user?->name ?? 'System',
        ]);
        $c->forceFill(['status' => 'Active', 'status_id' => $status?->id])->save();
    }

    private function note(Client $c, string $body, string $who, $user, string $tag, bool $isAi): void
    {
        $data = [
            'organization_id' => $c->organization_id,
            'client_id' => $c->id,
            'user_id' => $isAi ? null : $user?->id,
            'author_name' => $isAi ? self::AI : $who,
            'body' => $body,
            'category' => 'Intake',
            'is_pinned' => false,
        ];
        $n = new ClientNote($data);
        if (\Illuminate\Support\Facades\Schema::hasColumn('client_notes', 'intake_step')) {
            $n->forceFill(['intake_step' => $tag]);
        }
        $n->save();
    }

    // ── helpers ──

    /** Plan name for people to read ("Aetna Better Health (via Availity)" → "Aetna Better Health"). */
    public function planName(Client $c): string
    {
        return trim((string) preg_replace('/\s*\(via [^)]*\)/i', '', (string) $c->mco_name));
    }

    public function workerOf(Client $c): ?Contact
    {
        return $this->flowKey($c) === 'DHS' ? $c->aswContact() : $c->caseCoordinator();
    }

    private function workerRole(Client $c): string
    {
        return match ($this->flowKey($c)) {
            'DHS' => 'Adult Services worker',
            'DAAA' => 'Insurance worker · '.($this->planName($c) ?: 'plan'),
            default => 'Case coordinator · '.($this->planName($c) ?: 'plan'),
        };
    }

    private function lastUpd(Client $c, IntakeBoardState $s): int
    {
        $t = $s->last_activity_at;
        $n = $c->notes->max('created_at');
        if ($n && (! $t || Carbon::parse($n)->gt($t))) {
            $t = Carbon::parse($n);
        }

        return $t ? (int) max(0, $t->copy()->startOfDay()->diffInDays(Carbon::today())) : 0;
    }

    private function pendingDays(Client $c): ?int
    {
        $from = $c->intake_date ?: $c->created_at;

        return $from ? (int) max(0, Carbon::parse($from)->startOfDay()->diffInDays(Carbon::today())) : null;
    }

    public function bizDays($from): int
    {
        $d = Carbon::parse($from)->startOfDay();
        $to = Carbon::today();
        $n = 0;
        while ($d->lt($to)) {
            $d->addDay();
            if (! $d->isWeekend()) {
                $n++;
            }
        }

        return $n;
    }

    private function ago($at): string
    {
        if (! $at) {
            return '';
        }
        $at = Carbon::parse($at);
        $d = (int) $at->copy()->startOfDay()->diffInDays(Carbon::today());

        return $d === 0 ? 'Today '.$at->format('g:i A') : ($d === 1 ? 'Yesterday' : $at->format('M j'));
    }

    private function initials(?string $n): string
    {
        $p = preg_split('/\s+/', trim((string) $n)) ?: [];

        return strtoupper(mb_substr($p[0] ?? '', 0, 1).mb_substr($p[1] ?? '', 0, 1));
    }

    private function findDoc(Client $c, array $needles)
    {
        return $c->documents->first(function ($d) use ($needles) {
            $hay = strtolower(($d->name ?? '').' '.($d->original_filename ?? '').' '.($d->category ?? '').' '.($d->folder ?? ''));
            foreach ($needles as $n) {
                if (str_contains($hay, $n)) {
                    return true;
                }
            }

            return false;
        });
    }

    private function contacts(Client $c): array
    {
        $pcp = $c->pcpContact();
        $cg = $c->active_assignment?->employee;
        $w = $this->workerOf($c);
        $out = [
            ['role' => 'Doctor', 'name' => $pcp?->name ?: 'Not on file', 'detail' => $pcp ? implode(' · ', array_filter([$pcp->phone, $pcp->fax ? 'fax '.$pcp->fax : 'no fax on file'])) : 'Add the doctor on the chart'],
            ['role' => 'Caregiver', 'name' => $cg ? trim($cg->first_name.' '.$cg->last_name) : 'Not linked', 'detail' => $cg ? 'CHAMPS provider ID: '.($cg->champs_provider_id ?: 'not on file yet') : 'Link the caregiver on the chart'],
            ['role' => $this->workerRole($c), 'name' => $w?->name ?: 'Not assigned yet', 'detail' => $w ? (implode(' · ', array_filter([$w->phone, $w->email])) ?: 'No phone or email yet') : ($this->flowKey($c) === 'DHS' ? 'Ask the county 3–5 business days after the packet' : 'Requested from the plan')],
        ];
        if ($this->flowKey($c) === 'DHS') {
            $o = \App\Support\CountyOffices::forClient($c);
            $out[] = ['role' => 'County office', 'name' => $o?->name ?: 'Not in the Directory yet', 'detail' => $o?->fax ? 'fax '.$o->fax : ''];
        }

        return $out;
    }

    private function papers(Client $c, IntakeBoardState $s, int $i): array
    {
        $done = (bool) $s->done_at;
        $has = fn (array $n) => (bool) $this->findDoc($c, $n);
        $list = match ($this->flowKey($c)) {
            'DHS' => [
                ['SSHC application', $has(['client application', 'sshc application', 'enrollment / application']) || $i > 0],
                ['DHS-390', $has(['dhs-390', 'dhs 390'])],
                ['MSA-4676', $has(['4676'])],
                ['Medical Needs form', $has(['medical needs', '6200'])],
                ['Packet faxed to DHS', (bool) $s->packet_sent_at || $i > 2],
                ['Adult Services worker', (bool) $c->aswContact()],
                ['Intro email with CHAMPS IDs', $i > 3 || $done],
                ['Time & Task sheet', $done || (bool) ($s->step === 'tt' && $s->flag('doc'))],
            ],
            'DAAA' => [
                ['Application', $i > 0 || $done], ['Insurance worker', (bool) $c->caseCoordinator()], ['Plan HRA', $i > 2 || $done],
                ['DAAA referral', $i > 3 || $done], ['DAAA assessment', $i > 4 || $done], ['DAAA approval', $done || (bool) ($s->step === 'dap' && $s->flag('doc'))],
            ],
            default => [
                ['Application', $i > 0 || $done], ['Case coordinator', (bool) $c->caseCoordinator()], ['HRA visit', $i > 2 || $done], ['PA letter', $done || (bool) ($s->step === 'pa' && $s->flag('doc'))],
            ],
        };

        return array_map(fn ($p) => ['label' => $p[0], 'ok' => (bool) $p[1]], $list);
    }
}