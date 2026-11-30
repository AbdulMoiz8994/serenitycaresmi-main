<?php

namespace App\Http\Controllers;

use App\Models\CareDetail;
use App\Models\Client;
use App\Support\ClientRegistryStatus;
use App\Support\PayerRequestRules;
use Carbon\Carbon;

/**
 * Agency-wide Authorizations page (VELORA v3).
 *
 * One row per ACTIVE client, built from the client's current authorization
 * (Client::currentAuthorization / authStatus) — the same source the client
 * chart, Clients list and Dashboard use, so every count matches. Superseded
 * records and non-active clients are not listed here (they stay on the chart).
 *
 * One vocabulary for every program: past the end date reads Expired, within
 * 30 days reads Expiring. Each row also carries its payer and that payer's
 * request rule (Settings → Payer request rules): email, fax or portal.
 */
class AuthorizationController extends Controller
{
    /** Request templates that belong to the authorization loop (Follow-up column). */
    protected const AUTH_TEMPLATES = ['Reassessment', 'Auth', 'TimeTaskRequest', 'Response', 'AuthRequest'];

    public function index()
    {
        $this->authorize('viewAny', Client::class);

        $clients = Client::with(['careDetails', 'coverageType', 'contacts', 'statusRecord', 'documents'])->get();
        $rules = PayerRequestRules::all();

        $latestByClient = \App\Models\ClientRequest::whereIn('client_id', $clients->pluck('id'))
            ->whereIn('template', self::AUTH_TEMPLATES)
            ->orderByDesc('created_at')
            ->get()
            ->groupBy('client_id');

        $today = now()->startOfDay();
        $rows = [];
        foreach ($clients as $client) {
            $statusName = $client->statusRecord?->name ?? $client->status ?? 'Active';
            if (ClientRegistryStatus::normalize($statusName) !== 'active') {
                continue;
            }
            $rows[] = $this->buildRow($client, $rules, optional($latestByClient->get($client->id))->first(), $today);
        }

        // Soonest end date first; PDF-on-file / no Care Detail ahead of empty charts.
        usort($rows, function ($a, $b) {
            $rank = fn ($r) => match ($r['bucket'] ?? '') {
                'doc_only' => -200000,
                'none' => -100000,
                'reassess' => -50000 + (int) ($r['days'] ?? 0),
                default => $r['days'] ?? 0,
            };

            return $rank($a) <=> $rank($b);
        });

        $count = fn ($b) => count(array_filter($rows, fn ($r) => $r['bucket'] === $b));
        $kpis = [
            'total' => count($rows),
            'with_auth' => count(array_filter($rows, fn ($r) => ! empty($r['auth_id']))),
            'exp' => $count('exp'),
            'reassess' => $count('reassess'),
            'd30' => $count('d30'),
            'doc_only' => $count('doc_only'),
            'none' => $count('none'),
        ];

        // "Renewals ahead": authorizations ending in each of the next six months.
        $months = [];
        for ($i = 0; $i < 6; $i++) {
            $m = $today->copy()->startOfMonth()->addMonthsNoOverflow($i);
            $key = $m->format('Y-m');
            $months[] = [
                'key' => $key,
                'label' => $i === 0 ? 'Rest of '.$m->format('M') : $m->format('F').($m->year !== $today->year ? ' ’'.$m->format('y') : ''),
                'title' => 'Ending in '.$m->format('F Y'),
                'n' => count(array_filter($rows, fn ($r) => $r['days'] !== null && $r['days'] >= 0 && $r['end_month'] === $key)),
            ];
        }

        $payers = collect($rows)->pluck('payer')->unique()->sort()->values()
            ->map(fn ($p) => ['name' => $p, 'n' => count(array_filter($rows, fn ($r) => $r['payer'] === $p))])
            ->all();

        // For the "Log authorization" picker: every client you can log a PA against.
        $clientOptions = $clients
            ->map(fn (Client $c) => [
                'id' => $c->id,
                'name' => trim($c->first_name.' '.$c->last_name) ?: 'Client #'.$c->id,
            ])
            ->sortBy('name')
            ->values();

        return view('pages.authorizations.index', [
            'title' => 'Authorizations',
            'rows' => $rows,
            'kpis' => $kpis,
            'months' => $months,
            'payers' => $payers,
            'clientOptions' => $clientOptions,
        ]);
    }

    /** The payer shown for a client: MCO name, or DHS Home Help for DHS clients. */
    protected function payerFor(Client $client): string
    {
        $mco = trim((string) $client->mco_name);
        if ($mco !== '') {
            return $mco;
        }

        return $client->program_label === 'DHS' ? PayerRequestRules::DHS_PAYER : 'No payer on file';
    }

    /** @return array<string, mixed> */
    protected function buildRow(Client $client, array $rules, $latestReq, Carbon $today): array
    {
        $name = trim($client->first_name.' '.$client->last_name) ?: 'Client #'.$client->id;
        $initials = strtoupper(mb_substr($client->first_name ?: 'C', 0, 1).mb_substr($client->last_name ?: '', 0, 1));
        $program = $client->program_label;
        $auth = $client->currentAuthorization();
        $hasAuthDoc = $client->hasAuthorizationDocument();
        $end = $auth?->end_date;
        $start = $auth?->start_date;
        $days = $end ? (int) $today->diffInDays($end->copy()->startOfDay(), false) : null;

        // Care Detail missing: split "PDF uploaded, needs entry" from truly empty.
        // Care Detail present without end date is still on file (not "none").
        // DHS past the sheet end date is a reassessment (never "Expired").
        if (! $auth) {
            $bucket = $hasAuthDoc ? 'doc_only' : 'none';
        } elseif ($days === null) {
            $bucket = 'ok';
        } elseif ($program === 'DHS' && $days < 0) {
            $bucket = 'reassess';
        } else {
            $bucket = $days < 0 ? 'exp' : ($days <= 30 ? 'd30' : ($days <= 60 ? 'd60' : 'ok'));
        }

        // Hours / units line
        $hours = $auth?->hours_per_month;
        $amount = null;
        if ($auth) {
            if ($hours) {
                $amount = rtrim(rtrim(number_format($hours, 1), '0'), '.').' hrs/mo';
            } elseif ($auth->total_units) {
                $amount = ($auth->billing_code ?: 'T1019').' · '.number_format((float) $auth->total_units).' units';
            } else {
                $amount = 'Hours not set';
            }
        }

        $period = null;
        if ($start && $end) {
            $period = $start->format('M j').' → '.$end->format('M j').($end->year !== $today->year ? ', '.$end->format('Y') : '');
        } elseif ($end) {
            $period = 'Ends '.$end->format('M j, Y');
        }

        $flag = null;
        if ($start && $end && $start->gt($end)) {
            $flag = 'Check dates';
        } elseif ($start && $start->gt($today)) {
            $flag = 'Starts '.$start->format('M j');
        }

        if (! $auth) {
            $endsLabel = $hasAuthDoc ? 'PDF on file' : 'None on file';
            $endsSub = $hasAuthDoc
                ? 'Enter the Care Detail on the chart'
                : 'Request one to bill';
        } elseif ($days === null) {
            $endsLabel = 'No end date';
            $endsSub = 'Add the end date on the chart';
        } elseif ($days < 0 && $program === 'DHS') {
            $endsLabel = abs($days) === 1 ? '1 day overdue' : abs($days).' days overdue';
            $endsSub = 'Reassessment due · '.$end->format('M j, Y');
        } elseif ($days < 0) {
            $endsLabel = abs($days) === 1 ? '1 day ago' : abs($days).' days ago';
            $endsSub = 'Ended '.$end->format('M j, Y');
        } else {
            $endsLabel = $days === 0 ? 'Today' : ($days === 1 ? 'Tomorrow' : 'in '.$days.' days');
            $endsSub = 'Ends '.$end->format('M j, Y');
        }

        $payer = $this->payerFor($client);
        $rule = PayerRequestRules::forPayer($payer, $program, (bool) $auth, $rules);
        $coord = $client->caseCoordinator();
        $asw = $client->aswContact();

        $what = ! $auth
            ? ($program === 'DHS' ? 'Time & Task sheet' : 'prior authorization')
            : ($program === 'DHS' ? 'authorization' : 'prior authorization');

        $method = $rule['method'];
        $reqLabel = $method === 'portal'
            ? ($auth ? 'Renew in portal' : 'Request in portal')
            : (($auth ? 'Renew by ' : 'Request by ').($method === 'fax' ? 'fax' : 'email'));

        return [
            'id' => $client->id,
            'client_id' => $client->id,
            'auth_id' => $auth?->id,
            'name' => $name,
            'initials' => $initials, 'photo' => $client->photoUrl(),
            'county' => $client->county,
            'program' => $program,
            'program_display' => $client->program_display,
            'payer' => $payer,
            'coord' => $coord?->name,
            'asw' => $asw?->name,
            'amount' => $amount,
            'period' => $period,
            'auth_num' => $auth?->authorization_number,
            'flag' => $flag,
            'days' => $days,
            'bucket' => $bucket,
            'has_auth_doc' => $hasAuthDoc,
            'end_month' => $end ? $end->format('Y-m') : null,
            'ends_label' => $endsLabel,
            'ends_sub' => $endsSub,
            'method' => $method,
            'rule_default' => $rule['is_default'],
            'rule_label' => $rule['is_default']
                ? 'No rule set · email to coordinator'
                : (PayerRequestRules::METHODS[$method].($rule['template'] ? ' · '.PayerRequestRules::TEMPLATES[$rule['template']] : '')),
            'what' => $what,
            'req_label' => $reqLabel,
            'follow_up' => $this->followUpMeta($latestReq),
            'search' => mb_strtolower($name.' '.$payer.' '.($coord?->name ?? '').' '.($asw?->name ?? '').' '.$client->county.' '.($auth?->authorization_number ?? '')),
        ];
    }

    /**
     * Who a request goes to under a rule: [contact|null, display name, email|null, recipient_type].
     *
     * @return array{0: mixed, 1: string, 2: ?string, 3: string}
     */
    protected function recipientFor(Client $client, array $rule): array
    {
        if ($rule['send_to'] === 'payer') {
            return [null, $rule['destination'] !== '' ? $rule['destination'] : $rule['payer'], $rule['method'] === 'email' ? ($rule['destination'] ?: null) : null, 'payer'];
        }
        if ($rule['send_to'] === 'asw') {
            $asw = $client->aswContact();

            return [$asw, $asw?->name ?? 'No ASW on the chart', $asw?->email, 'asw'];
        }
        // Coordinator (the long-standing default). DHS falls back to the ASW
        // exactly like the existing reassessment request did.
        $c = $client->caseCoordinator() ?? ($client->program_label === 'DHS' ? $client->aswContact() : null);

        return [$c, $c?->name ?? 'No case coordinator on the chart', $c?->email, 'case_coordinator'];
    }

    /** ClientRequest.template for this client's situation. */
    protected function requestTemplateFor(Client $client, bool $hasAuth): string
    {
        if ($client->program_label === 'DHS') {
            return $hasAuth ? 'Reassessment' : 'TimeTaskRequest';
        }

        return 'Auth';
    }

    /**
     * Email subject + body for this client, rendered from the admin-editable
     * templates in Settings. Falls back to a plain message if a template
     * can't render.
     *
     * @return array{subject:string, body:string}
     */
    protected function renderEmail(Client $client, array $rule, bool $hasAuth, ?string $recipientName, string $role): array
    {
        $name = trim(($client->first_name ?? '').' '.($client->last_name ?? ''));
        try {
            if ($rule['template'] === 'reassessment') {
                return \App\Support\ReassessmentEmailTemplate::renderFor($client);
            }
            if ($rule['template'] === 'time_task') {
                return \App\Support\TimeTaskRequestEmailTemplate::renderFor($client, $recipientName ?? '', $role);
            }
            if ($rule['template'] === 'prior_auth' && class_exists(\App\Support\PriorAuthorizationRequestEmailTemplate::class)
                && method_exists(\App\Support\PriorAuthorizationRequestEmailTemplate::class, 'renderFor')) {
                return \App\Support\PriorAuthorizationRequestEmailTemplate::renderFor($client, $recipientName, $role);
            }
        } catch (\Throwable $e) {
            report($e);
        }

        $auth = $client->currentAuthorization();
        $endTxt = $auth?->end_date ? $auth->end_date->format('F j, Y') : null;

        return [
            'subject' => ($hasAuth ? 'Authorization renewal' : 'Authorization request').' — '.$name,
            'body' => 'Hello'.($recipientName ? ' '.strtok($recipientName, ' ') : '').",\n\n"
                ."We provide home care services for {$name}. "
                .($hasAuth && $endTxt
                    ? "Their current authorization ".($auth->end_date->isPast() ? 'ended' : 'ends')." on {$endTxt}. Could you send the renewed authorization with the new dates and hours/units?"
                    : 'We do not have a current authorization on file. Could you send one when you can?')
                ."\n\nThank you,\n".(config('app.agency_name') ?: 'Supportive Solutions Home Care'),
        ];
    }

    /**
     * JSON for the request drawer: how this client's payer takes requests and a
     * pre-filled draft (email fields, fax pages, or portal steps).
     */
    public function requestPreview($id)
    {
        $client = Client::withoutGlobalScopes()->with(['careDetails', 'coverageType', 'contacts'])->findOrFail($id);
        $this->authorize('view', $client);

        $auth = $client->currentAuthorization();
        $hasAuth = (bool) $auth;
        $payer = $this->payerFor($client);
        $rule = PayerRequestRules::forPayer($payer, $client->program_label, $hasAuth);
        [$contact, $toName, $toEmail, $recipientType] = $this->recipientFor($client, $rule);
        $role = $recipientType === 'asw' ? 'Adult Services Worker' : 'Case Coordinator';
        $name = trim(($client->first_name ?? '').' '.($client->last_name ?? ''));

        $out = [
            'client_id' => $client->id,
            'name' => $name,
            'payer' => $payer,
            'method' => $rule['method'],
            'is_default' => $rule['is_default'],
            'send_to' => PayerRequestRules::SEND_TO[$rule['send_to']],
            'note' => $rule['note'],
            'template' => $rule['template'] ? PayerRequestRules::TEMPLATES[$rule['template']] : '',
            'what' => $hasAuth ? ($client->program_label === 'DHS' ? 'authorization' : 'prior authorization') : ($client->program_label === 'DHS' ? 'Time & Task sheet' : 'prior authorization'),
            'has_auth' => $hasAuth,
            'to_name' => $toName,
            'to_email' => $toEmail,
            'rules_url' => route('settings.payer-request-rules'),
        ];

        if ($rule['method'] === 'email') {
            $mail = $this->renderEmail($client, $rule, $hasAuth, $contact?->name, $role);
            $supervisor = $client->program_label === 'DHS' && method_exists($client, 'aswSupervisor') ? $client->aswSupervisor() : null;
            $out += [
                'to' => $toEmail ? trim($toName.' <'.$toEmail.'>') : '',
                'to_missing' => ! $toEmail,
                'cc' => $supervisor?->email ?? '',
                'subject' => $mail['subject'],
                'body' => $mail['body'],
            ];
        } elseif ($rule['method'] === 'fax') {
            $pages = [['label' => 'Fax cover sheet', 'ok' => true]];
            foreach (array_filter(array_map('trim', explode(',', $rule['attach']))) as $a) {
                if (strcasecmp($a, 'Fax cover sheet') === 0) {
                    continue;
                }
                $ok = true;
                if (stripos($a, 'authorization') !== false) {
                    $ok = $hasAuth;
                }
                $pages[] = ['label' => $a, 'ok' => $ok];
            }
            $pages[] = ['label' => $rule['template'] ? PayerRequestRules::TEMPLATES[$rule['template']] : 'Request form', 'ok' => true];
            $out += [
                'fax_to' => $rule['send_to'] === 'payer' ? $rule['destination'] : ($contact?->fax ?? ''),
                'fax_missing' => ($rule['send_to'] === 'payer' ? $rule['destination'] : ($contact?->fax ?? '')) === '',
                'pages' => $pages,
                'cover_note' => ($hasAuth ? 'Authorization renewal' : 'Authorization request').' for '.$name,
            ];
        } else {
            $out += [
                'portal' => $rule['destination'] !== '' ? $rule['destination'] : $payer.' provider portal',
            ];
        }

        return response()->json($out);
    }

    /**
     * Stage one request from the drawer, following the payer's rule. Email and
     * fax are saved as DRAFTS (nothing transmits until delivery is set up);
     * a portal request is logged as a to-do for staff to submit in the portal.
     */
    public function stageRequest(\Illuminate\Http\Request $request, $id)
    {
        $client = Client::withoutGlobalScopes()->with(['careDetails', 'coverageType', 'contacts'])->findOrFail($id);
        $this->authorize('update', $client);

        $data = $request->validate([
            'method' => ['required', 'in:email,fax,portal'],
            'to' => ['nullable', 'string', 'max:300'],
            'cc' => ['nullable', 'string', 'max:300'],
            'subject' => ['nullable', 'string', 'max:250'],
            'body' => ['nullable', 'string', 'max:10000'],
            'fax_to' => ['nullable', 'string', 'max:60'],
            'cover_note' => ['nullable', 'string', 'max:500'],
            'portal_ref' => ['nullable', 'string', 'max:120'],
        ]);

        $auth = $client->currentAuthorization();
        $hasAuth = (bool) $auth;
        $payer = $this->payerFor($client);
        $rule = PayerRequestRules::forPayer($payer, $client->program_label, $hasAuth);
        [$contact, $toName, $toEmail, $recipientType] = $this->recipientFor($client, $rule);
        $name = trim(($client->first_name ?? '').' '.($client->last_name ?? '')) ?: 'Client #'.$client->id;
        $method = $data['method'];

        $email = $toEmail;
        if ($method === 'email' && ! empty($data['to']) && preg_match('/[\w.+-]+@[\w-]+\.[\w.-]+/', $data['to'], $m)) {
            $email = $m[0];
        }
        if ($method === 'email' && ! $email) {
            return back()->with('warning', "No email address for {$name}'s {$toName}. Add one on the chart or in the payer rule, then try again.");
        }

        $notes = match ($method) {
            'email' => ucfirst(($hasAuth ? 'authorization renewal' : 'authorization request'))." email for {$name} ({$payer}). To {$email}."
                .(! empty($data['cc']) ? " CC {$data['cc']}." : '').' Draft — nothing sends until email delivery is configured.',
            'fax' => "Fax packet for {$name} ({$payer}) to ".($data['fax_to'] ?: 'fax number not set').'.'
                .(! empty($data['cover_note']) ? ' Cover note: '.$data['cover_note'].'.' : '').' Draft — nothing transmits until fax delivery is configured.',
            default => "Submit the ".($hasAuth ? 'authorization renewal' : 'authorization request')." for {$name} in the {$payer} portal."
                .(! empty($data['portal_ref']) ? ' Portal reference #'.$data['portal_ref'].'.' : ' Log the portal reference # once submitted.'),
        };

        \App\Models\ClientRequest::create([
            'organization_id' => $client->organization_id,
            'client_id' => $client->id,
            'coordinator_id' => $contact?->id,
            'template' => $this->requestTemplateFor($client, $hasAuth),
            'method' => match ($method) { 'fax' => 'Fax', 'portal' => 'Portal', default => 'Email' },
            'delivery_method' => $method,
            'recipient_type' => $recipientType,
            'recipient_email' => $method === 'email' ? $email : null,
            'recipient_fax' => $method === 'fax' ? ($data['fax_to'] ?? null) : null,
            'subject' => $method === 'email' ? ($data['subject'] ?? null) : null,
            'body_snapshot' => $method === 'email' ? ($data['body'] ?? null) : ($data['cover_note'] ?? null),
            'status' => \App\Models\ClientRequest::STATUS_DRAFT,
            'sent_by' => $request->user()?->id,
            'notes' => $notes,
        ]);

        $msg = match ($method) {
            'email' => "Email draft staged for {$name}. Nothing sends until email delivery is set up.",
            'fax' => "Fax packet staged for {$name}. Nothing transmits until fax delivery is set up.",
            default => "Portal to-do logged for {$name}. Submit it in the {$payer} portal, then log the update.",
        };

        return back()->with('success', $msg);
    }

    /**
     * Turn the latest authorization request into a compact follow-up state:
     * what was requested, how, its status, and when. Drafts read "draft
     * staged"; a sent request reads "awaiting" and, after a week with no reply,
     * "follow-up due"; a logged response closes the loop.
     *
     * @param \App\Models\ClientRequest|null $req
     * @return array{label:string, tone:string, date:?string}
     */
    protected function followUpMeta($req): array
    {
        if (! $req) {
            return ['label' => 'Not requested', 'tone' => 'grey', 'date' => null];
        }

        if ($req->response_status) {
            $respWhen = $req->responded_at ?? $req->created_at;
            $respDate = $respWhen ? $respWhen->format('M j') : null;

            return match ($req->response_status) {
                'approved' => ['label' => 'Approved', 'tone' => 'green', 'date' => $respDate],
                'updated' => ['label' => 'Updated', 'tone' => 'green', 'date' => $respDate],
                'denied' => ['label' => 'Denied', 'tone' => 'red', 'date' => $respDate],
                default => ['label' => 'Response logged', 'tone' => 'blue', 'date' => $respDate],
            };
        }

        $when = $req->sent_at ?? $req->created_at;
        $dateLabel = $when ? $when->format('M j') : null;
        $via = match (strtolower((string) $req->delivery_method)) {
            'fax' => 'Fax',
            'portal' => 'Portal',
            default => 'Email',
        };

        if ($via === 'Portal' && $req->status !== \App\Models\ClientRequest::STATUS_SENT) {
            return ['label' => 'Portal — to submit', 'tone' => 'amber', 'date' => $dateLabel];
        }

        if ($req->status === \App\Models\ClientRequest::STATUS_SENT) {
            $days = $when ? (int) $when->copy()->startOfDay()->diffInDays(now()->startOfDay()) : 0;
            if ($days >= 7) {
                return ['label' => $via.' sent — follow-up due', 'tone' => 'amber', 'date' => $dateLabel];
            }

            return ['label' => $via.' sent — awaiting', 'tone' => 'blue', 'date' => $dateLabel];
        }

        if ($req->status === \App\Models\ClientRequest::STATUS_MANUAL) {
            return ['label' => 'Request logged', 'tone' => 'green', 'date' => $dateLabel];
        }

        return ['label' => $via.' draft staged', 'tone' => 'violet', 'date' => $dateLabel];
    }

    /**
     * Stage the right request for every selected client in one action, each
     * following its payer's rule (Settings → Payer request rules): an email
     * draft, a fax draft, or a portal to-do. The request type is derived per
     * client from its program (never trusted from the page). Nothing sends.
     */
    public function bulkRequest(\Illuminate\Http\Request $request)
    {
        $this->authorize('viewAny', Client::class);

        $data = $request->validate([
            'client_ids' => ['required', 'array', 'min:1'],
            'client_ids.*' => ['integer'],
        ]);

        $rules = PayerRequestRules::all();
        $staged = ['email' => 0, 'fax' => 0, 'portal' => 0];
        $skipped = [];

        foreach (array_values(array_unique($data['client_ids'])) as $clientId) {
            $client = Client::withoutGlobalScopes()->with(['contacts', 'careDetails', 'coverageType'])->find($clientId);
            if (! $client) {
                continue;
            }

            $name = trim(($client->first_name ?? '').' '.($client->last_name ?? '')) ?: ('Client #'.$client->id);
            $program = $client->program_label;
            if ($program === '—') {
                $skipped[] = $name.' (verify program first)';
                continue;
            }

            $hasAuth = (bool) $client->currentAuthorization();
            $payer = $this->payerFor($client);
            $rule = PayerRequestRules::forPayer($payer, $program, $hasAuth, $rules);
            [$contact, $toName, $toEmail, $recipientType] = $this->recipientFor($client, $rule);
            $role = $recipientType === 'asw' ? 'Adult Services Worker' : 'Case Coordinator';
            $template = $this->requestTemplateFor($client, $hasAuth);
            $what = $hasAuth ? 'authorization renewal' : 'authorization request';
            $method = $rule['method'];

            $base = [
                'organization_id' => $client->organization_id,
                'client_id' => $client->id,
                'coordinator_id' => $contact?->id,
                'template' => $template,
                'delivery_method' => $method,
                'recipient_type' => $recipientType,
                'status' => \App\Models\ClientRequest::STATUS_DRAFT,
                'sent_by' => $request->user()?->id,
            ];

            if ($method === 'email') {
                if (! $toEmail) {
                    $skipped[] = $name.' (no email for '.$toName.')';
                    continue;
                }
                $mail = $this->renderEmail($client, $rule, $hasAuth, $contact?->name, $role);
                \App\Models\ClientRequest::create($base + [
                    'method' => 'Email',
                    'recipient_email' => $toEmail,
                    'subject' => $mail['subject'],
                    'body_snapshot' => $mail['body'],
                    'notes' => 'Bulk-staged '.$what." email for {$name} ({$payer}). To {$toName} <{$toEmail}>. Draft — nothing sends until email delivery is configured.",
                ]);
                $staged['email']++;
                continue;
            }

            if ($method === 'fax') {
                $faxTo = $rule['send_to'] === 'payer' ? $rule['destination'] : (string) ($contact?->fax ?? '');
                if ($faxTo === '') {
                    $skipped[] = $name.' (no fax number for '.$payer.')';
                    continue;
                }
                \App\Models\ClientRequest::create($base + [
                    'method' => 'Fax',
                    'recipient_fax' => $faxTo,
                    'notes' => 'Bulk-staged '.$what." fax for {$name} ({$payer}) to {$faxTo}. Draft — nothing transmits until fax delivery is configured.",
                ]);
                $staged['fax']++;
                continue;
            }

            \App\Models\ClientRequest::create($base + [
                'method' => 'Portal',
                'notes' => 'Submit the '.$what." for {$name} in the {$payer} portal, then log the reference #.",
            ]);
            $staged['portal']++;
        }

        $total = array_sum($staged);
        $parts = [];
        if ($staged['email']) {
            $parts[] = $staged['email'].' email'.($staged['email'] === 1 ? '' : 's');
        }
        if ($staged['fax']) {
            $parts[] = $staged['fax'].' fax'.($staged['fax'] === 1 ? '' : 'es');
        }
        if ($staged['portal']) {
            $parts[] = $staged['portal'].' portal to-do'.($staged['portal'] === 1 ? '' : 's');
        }

        $msg = $total > 0
            ? 'Staged '.implode(', ', $parts).'. Everything is a draft; nothing sends until delivery is set up.'
            : 'No requests were staged.';
        if (! empty($skipped)) {
            $shown = array_slice($skipped, 0, 5);
            $more = count($skipped) - count($shown);
            $msg .= ' Skipped '.count($skipped).': '.implode('; ', $shown).($more > 0 ? " and {$more} more" : '').'.';
        }

        return back()->with($total > 0 ? 'success' : 'warning', $msg);
    }

    /**
     * Close the loop: record the response to an authorization request. When a
     * reassessment / prior-auth reply comes back, staff logs the outcome here and
     * in one step the system (a) updates the authorization itself with any new
     * effective dates / hours / units, (b) files the response document to the
     * client's chart, and (c) stamps the outcome on the request so the Follow-up
     * column flips to "Approved · <date>". Manual today; the same endpoint is what
     * inbound email will call once delivery is wired.
     */
    public function logResponse(\Illuminate\Http\Request $request, $id)
    {
        $client = Client::withoutGlobalScopes()->findOrFail($id);
        $this->authorize('update', $client);

        $data = $request->validate([
            'care_detail_id'   => ['nullable', 'integer'],
            'outcome'          => ['required', 'in:approved,updated,denied,info'],
            'effective_start'  => ['nullable', 'date'],
            'effective_end'    => ['nullable', 'date'],
            'authorized_hours' => ['nullable', 'numeric', 'min:0'],
            'total_units'      => ['nullable', 'numeric', 'min:0'],
            'note'             => ['nullable', 'string', 'max:2000'],
            'document'         => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx', 'max:20480'],
        ]);

        $name = trim(($client->first_name ?? '').' '.($client->last_name ?? '')) ?: ('Client #'.$client->id);

        // 1. Apply any new authorization values to the CareDetail (approved/updated only).
        $applied = [];
        if (! empty($data['care_detail_id']) && in_array($data['outcome'], ['approved', 'updated'], true)) {
            $auth = \App\Models\CareDetail::where('client_id', $client->id)->find($data['care_detail_id']);
            if ($auth) {
                if (! empty($data['effective_start'])) { $auth->start_date = $data['effective_start']; $applied[] = 'start '.\Carbon\Carbon::parse($data['effective_start'])->format('M j, Y'); }
                if (! empty($data['effective_end']))   { $auth->end_date = $data['effective_end']; $applied[] = 'end '.\Carbon\Carbon::parse($data['effective_end'])->format('M j, Y'); }
                if (($data['authorized_hours'] ?? null) !== null && $data['authorized_hours'] !== '') { $auth->monthly_hours = (float) $data['authorized_hours']; $applied[] = rtrim(rtrim(number_format((float) $data['authorized_hours'], 1), '0'), '.').' hrs/mo'; }
                if (($data['total_units'] ?? null) !== null && $data['total_units'] !== '') { $auth->total_units = (float) $data['total_units']; $applied[] = ((int) $data['total_units']).' units'; }
                if (! empty($applied)) { $auth->save(); }
            }
        }

        // 2. File the response document (approval letter / updated sheet) to the chart.
        $docId = null;
        if ($request->hasFile('document')) {
            $doc = app(\App\Services\DocumentStorageService::class)->storeUploadedFile(
                $request->file('document'),
                $client,
                'Authorization response — '.$name.' ('.now()->format('M j, Y').')',
                'CHAMPS & Enrollment',
            );
            $docId = $doc->id;
        }

        // 3. Stamp the outcome on the latest request (or create a manual record) so
        //    the Follow-up column reflects it and the loop is visibly closed.
        $req = \App\Models\ClientRequest::where('client_id', $client->id)->orderByDesc('created_at')->first();
        if (! $req) {
            $req = new \App\Models\ClientRequest([
                'organization_id' => $client->organization_id,
                'client_id'       => $client->id,
                'template'        => 'Response',
                'method'          => 'Manual',
                'status'          => \App\Models\ClientRequest::STATUS_MANUAL,
            ]);
        }
        $req->response_status = $data['outcome'];
        $req->responded_at = now();
        $req->response_note = $data['note'] ?? null;
        if ($docId) {
            $req->response_doc_id = $docId;
        }
        $req->save();

        $summary = match ($data['outcome']) {
            'approved' => 'Approval', 'updated' => 'Update', 'denied' => 'Denial', default => 'Response',
        };
        $extra = $applied ? ' — authorization set to '.implode(', ', $applied) : '';

        return back()->with('success', "{$summary} logged for {$name}{$extra}.".($docId ? ' Response document filed to the chart.' : ''));
    }
}
