<?php

namespace App\Services\Directory;

use App\Models\Client;
use App\Models\Communication;
use App\Models\Contact;
use App\Support\PayerRequestRules;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Directory hub (Sep 28 2026) — search-first directory with case teams,
 * quick actions and a "needs attention" list. Reads the same contacts +
 * client_contact tables the rest of the app uses (nothing copied).
 *
 * Family / emergency contacts live on the client chart and systems & portals
 * (type Other) belong to Settings — both are kept out of "Everyone" but stay
 * reachable under "Elsewhere" and in search.
 */
class DirectoryHubService
{
    /** group key => [label, section, types] */
    public const GROUPS = [
        'asw' => ['ASWs', 'DHS', [Contact::TYPE_AGENCY_STAFF]],
        'sup' => ['ASW supervisors', 'DHS', [Contact::TYPE_ASW_SUPERVISOR]],
        'county' => ['County offices', 'DHS', [Contact::TYPE_DHS_COUNTY_OFFICE]],
        'payer' => ['Payers & insurance', 'MICH & insurance', [Contact::TYPE_INSURANCE]],
        'cc' => ['Case coordinators', 'MICH & insurance', [Contact::TYPE_CASE_COORDINATOR]],
        'doc' => ['Doctors', 'Care & community', [Contact::TYPE_PCP]],
        'rx' => ['Pharmacies & facilities', 'Care & community', [Contact::TYPE_PHARMACY]],
        'ref' => ['Referral sources', 'Care & community', [Contact::TYPE_REFERRAL]],
        'ven' => ['Vendors', 'Care & community', [Contact::TYPE_VENDOR]],
        'family' => ['Client family contacts', 'Elsewhere', [Contact::TYPE_FAMILY_EMERGENCY]],
        'systems' => ['Systems & portals', 'Elsewhere', [Contact::TYPE_OTHER]],
    ];

    /** How a type is shown (the stored value for ASWs is "Agency Staff Contact"). */
    public static function typeLabel(?string $type): string
    {
        return match ($type) {
            Contact::TYPE_AGENCY_STAFF => 'ASW (Adult Services Worker)',
            Contact::TYPE_PCP => 'Doctor',
            Contact::TYPE_INSURANCE => 'Payer',
            Contact::TYPE_OTHER => 'System / portal',
            default => (string) $type,
        };
    }

    public static function groupFor(?string $type): string
    {
        foreach (self::GROUPS as $k => $g) {
            if (in_array($type, $g[2], true)) {
                return $k;
            }
        }

        return 'ven';
    }

    public function pageData(): array
    {
        $contacts = Contact::query()->withCount('clients')->orderBy('name')->get();
        $links = DB::table('client_contact')
            ->join('clients', 'clients.id', '=', 'client_contact.client_id')
            ->whereIn('client_contact.contact_id', $contacts->pluck('id'))
            ->get(['client_contact.client_id', 'client_contact.contact_id']);

        $rows = $contacts->map(fn (Contact $c) => [
            'id' => $c->id,
            'g' => self::groupFor($c->type),
            'name' => (string) $c->name,
            'type' => self::typeLabel($c->type),
            'org' => (string) ($c->clinic_name ?: $c->job_title ?: ''),
            'title' => (string) ($c->job_title ?? ''),
            'phone' => (string) ($c->phone ?? ''),
            'fax' => (string) ($c->fax ?? ''),
            'email' => (string) ($c->email ?? ''),
            'county' => (string) ($c->county ?? ''),
            'city' => (string) ($c->city ?? ''),
            'n' => (int) $c->clients_count,
            'active' => (bool) $c->is_active,
        ])->values();

        // Clients with at least one directory link → used for "search a client, see their team".
        $clientIds = $links->pluck('client_id')->unique();
        $clients = Client::query()->whereIn('id', $clientIds)->with('coverageType:id,name')
            ->get(['id', 'first_name', 'last_name', 'status', 'coverage_type_id'])
            ->map(fn (Client $c) => [
                'id' => $c->id,
                'name' => trim($c->first_name.' '.$c->last_name),
                'program' => $c->program_label === '—' ? '' : $c->program_label,
                'status' => (string) $c->status,
                'team' => $links->where('client_id', $c->id)->pluck('contact_id')->unique()->values(),
            ])->values();

        $counts = [];
        foreach (array_keys(self::GROUPS) as $k) {
            $counts[$k] = $rows->where('g', $k)->count();
        }

        return [
            'rows' => $rows,
            'clients' => $clients,
            'groups' => collect(self::GROUPS)->map(fn ($g, $k) => ['key' => $k, 'label' => $g[0], 'section' => $g[1], 'n' => $counts[$k]])->values(),
            'gaps' => $this->gaps($rows),
        ];
    }

    /** "Needs attention" — each gap names the rows or clients it refers to. */
    public function gaps(Collection $rows): array
    {
        $gaps = [];

        // Active / pending clients with no doctor linked (the Medical Needs fax needs one).
        $noDoc = Client::query()
            ->whereIn('status', ['Active', 'Pending'])
            ->whereDoesntHave('contacts', fn ($q) => $q->where('type', Contact::TYPE_PCP))
            ->with('coverageType:id,name')
            ->orderBy('first_name')
            ->get(['id', 'first_name', 'last_name', 'status', 'coverage_type_id']);
        if ($noDoc->isNotEmpty()) {
            $gaps[] = [
                'key' => 'nodoc', 'label' => 'Clients with no doctor', 'n' => $noDoc->count(),
                'text' => $noDoc->count().' active or pending clients have no doctor on file. The Medical Needs fax (DHS) and physician orders need one — open the client and add their doctor under Contacts.',
                'clients' => $noDoc->take(300)->map(fn ($c) => ['id' => $c->id, 'name' => trim($c->first_name.' '.$c->last_name), 'program' => $c->program_label === '—' ? '' : $c->program_label, 'status' => $c->status, 'url' => route('clients.show', $c->id)])->values(),
            ];
        }

        // DHS clients whose worker is saved as a case coordinator (DHS uses ASWs).
        $ccOnDhs = DB::table('client_contact')
            ->join('contacts', 'contacts.id', '=', 'client_contact.contact_id')
            ->join('clients', 'clients.id', '=', 'client_contact.client_id')
            ->leftJoin('coverage_types', 'coverage_types.id', '=', 'clients.coverage_type_id')
            ->where('contacts.type', Contact::TYPE_CASE_COORDINATOR)
            ->where(fn ($q) => $q->where('coverage_types.name', 'like', '%DHS%')->orWhere('coverage_types.name', 'like', '%Home Help%'))
            ->when(auth()->check() && ! auth()->user()->isSuperAdmin(), fn ($q) => $q->where('contacts.organization_id', auth()->user()->organization_id))
            ->distinct()->pluck('contacts.id');
        if ($ccOnDhs->isNotEmpty()) {
            $gaps[] = ['key' => 'wrongtype', 'label' => 'Saved as the wrong type', 'n' => $ccOnDhs->count(),
                'text' => 'These are saved as case coordinators but work DHS cases. DHS uses ASWs — edit each one and change the type to ASW.', 'ids' => $ccOnDhs->values()];
        }

        $noFax = $rows->filter(fn ($r) => in_array($r['g'], ['doc', 'rx', 'county'], true) && $r['fax'] === '' && $r['active'])->pluck('id')->values();
        if ($noFax->isNotEmpty()) {
            $gaps[] = ['key' => 'nofax', 'label' => 'Missing fax', 'n' => $noFax->count(), 'text' => 'Doctors, pharmacies and county offices get faxed forms — these have no fax number.', 'ids' => $noFax];
        }

        $orphan = $rows->filter(fn ($r) => in_array($r['g'], ['asw', 'cc', 'doc'], true) && $r['n'] === 0 && $r['active'])->pluck('id')->values();
        if ($orphan->isNotEmpty()) {
            $gaps[] = ['key' => 'orphan', 'label' => 'Not linked to any client', 'n' => $orphan->count(), 'text' => 'ASWs, case coordinators and doctors with no client. Link them from the client\'s chart, or mark them inactive if they\'re no longer used.', 'ids' => $orphan];
        }

        $rules = PayerRequestRules::all();
        $noRule = $rows->filter(fn ($r) => $r['g'] === 'payer' && $r['active'] && ! isset($rules[mb_strtolower(trim($r['name']))]))->pluck('id')->values();
        if ($noRule->isNotEmpty()) {
            $gaps[] = ['key' => 'norule', 'label' => 'PA request method not set', 'n' => $noRule->count(), 'text' => 'These payers fall back to "email the case coordinator". Set fax, email or portal in Settings › Payer request rules.', 'ids' => $noRule, 'link' => ['label' => 'Open Payer request rules', 'url' => $this->rulesUrl()]];
        }

        return $gaps;
    }

    public function card(Contact $c): array
    {
        $g = self::groupFor($c->type);
        $clients = $c->clients()->with('coverageType:id,name')->orderBy('first_name')
            ->get(['clients.id', 'clients.first_name', 'clients.last_name', 'clients.status', 'clients.coverage_type_id'])
            ->map(fn ($k) => ['id' => $k->id, 'name' => trim($k->first_name.' '.$k->last_name), 'program' => $k->program_label === '—' ? '' : $k->program_label, 'status' => (string) $k->status, 'role' => (string) ($k->pivot->role ?? ''), 'url' => route('clients.show', $k->id)])->values();

        $parent = $c->parent_contact_id ? Contact::query()->find($c->parent_contact_id, ['id', 'name', 'type']) : null;
        $children = Contact::query()->where('parent_contact_id', $c->id)->withCount('clients')->orderBy('name')->get(['id', 'name', 'type'])
            ->map(fn ($x) => ['id' => $x->id, 'name' => $x->name, 'type' => self::typeLabel($x->type), 'n' => $x->clients_count])->values();

        $digits = fn ($v) => substr(preg_replace('/\D/', '', (string) $v), -10);
        $recent = Communication::query()
            ->where(function ($q) use ($c, $digits) {
                $q->where(fn ($w) => $w->where('recipient_type', Contact::class)->where('recipient_id', $c->id));
                if ($c->email) {
                    $q->orWhere('recipient_email', $c->email);
                }
                if ($c->fax && strlen($digits($c->fax)) === 10) {
                    $q->orWhereRaw("RIGHT(REGEXP_REPLACE(COALESCE(recipient_fax,''),'[^0-9]',''),10) = ?", [$digits($c->fax)]);
                }
            })
            ->orderByDesc(DB::raw('COALESCE(sent_at, created_at)'))
            ->limit(6)
            ->get(['id', 'channel', 'direction', 'subject', 'status', 'sent_at', 'created_at'])
            ->map(fn ($m) => [
                'when' => optional($m->sent_at ?? $m->created_at)->format('M j'),
                'what' => trim(ucfirst((string) $m->channel).' '.($m->direction === 'inbound' ? 'received' : 'sent').' — '.($m->subject ?: '(no subject)')),
                'status' => (string) $m->status,
            ])->values();

        $payer = null;
        if ($g === 'payer') {
            $rule = PayerRequestRules::forPayer($c->name, 'MICH', true);
            $payer = [
                'method' => PayerRequestRules::METHODS[$rule['method']] ?? ucfirst((string) $rule['method']),
                'send_to' => PayerRequestRules::SEND_TO[$rule['send_to']] ?? (string) $rule['send_to'],
                'destination' => (string) ($rule['destination'] ?? ''),
                'is_default' => (bool) ($rule['is_default'] ?? false),
                'claims' => $c->claimChannelLabel(),
                'rate' => $c->contracted_rate ? $c->formattedContractedRate() : '',
                'coordinators' => $children->filter(fn ($x) => $x['type'] === Contact::TYPE_CASE_COORDINATOR)->values(),
                'rules_url' => $this->rulesUrl(),
            ];
        }

        return [
            'id' => $c->id,
            'g' => $g,
            'name' => (string) $c->name,
            'type' => self::typeLabel($c->type),
            'title' => (string) ($c->job_title ?? ''),
            'org' => (string) ($c->clinic_name ?? ''),
            'phone' => (string) ($c->phone ?? ''),
            'fax' => (string) ($c->fax ?? ''),
            'email' => (string) ($c->email ?? ''),
            'address' => trim(implode(', ', array_filter([$c->address_line1, $c->address_line2, $c->city, trim(($c->state ?? '').' '.($c->zip ?? ''))]))),
            'county' => (string) ($c->county ?? ''),
            'notes' => (string) ($c->notes ?? ''),
            'active' => (bool) $c->is_active,
            'parent' => $parent ? ['id' => $parent->id, 'name' => $parent->name, 'type' => self::typeLabel($parent->type)] : null,
            'children' => $children,
            'clients' => $clients,
            'recent' => $recent,
            'payer' => $payer,
            'system' => $g === 'systems' ? ['app_area' => (string) $c->app_area, 'data_flow' => (string) $c->data_flow, 'agent' => (string) $c->owning_agent] : null,
            'urls' => [
                'edit' => route('directory.edit', $c->id),
                'page' => route('directory.show', $c->id),
                'fax' => $c->fax ? route('communications.inbox', ['tab' => 'fax', 'compose' => 1, 'fax_contact' => $c->id]) : null,
                'email' => $c->email ? route('communications.inbox', ['compose' => 1, 'to' => $c->email]) : null,
                'call' => route('msgs.index', ['tab' => 'calls', 'log' => 'contact:'.$c->id]),
            ],
        ];
    }

    private function rulesUrl(): string
    {
        foreach (['settings.payer-request-rules', 'settings.payer_request_rules', 'settings.payer-rules'] as $n) {
            if (\Illuminate\Support\Facades\Route::has($n)) {
                return route($n);
            }
        }

        return url('/settings');
    }
}
