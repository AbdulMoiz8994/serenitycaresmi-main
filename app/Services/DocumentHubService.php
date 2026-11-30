<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Document;
use App\Models\Employee;
use Illuminate\Support\Carbon;

/**
 * Builds the Document Hub "needs attention — missing documents" categories.
 *
 * Each category is an actionable gap (a required document that is absent, or a
 * dated form about to lapse), with the list of specific people so the UI can
 * link to each profile and let a coordinator attach the missing document inline.
 *
 * Detection is real (driven by the documents table + client/caregiver fields);
 * the DocHubBaselineSeeder gives most people baseline coverage so these lists
 * stay a realistic handful rather than "everyone".
 */
class DocumentHubService
{
    // Canonical names used when pre-filling the upload modal for a gap.
    public const DOC_ID = 'State ID Card';
    public const DOC_MEDICAID = 'Medicaid ID Card';
    public const DOC_MEDNEEDS = 'Medical Needs Form';
    public const DOC_LIVEIN = 'Live-in Caregiver Exemption';
    public const DOC_CHAMPS = 'CHAMPS Enrollment Confirmation';

    public const HORIZON_DAYS = 60;

    public static function isId($d): bool
    {
        $n = strtolower((string) $d->name);
        $t = strtolower((string) $d->type);

        return in_array($t, ['id', 'identification'], true)
            || str_contains($n, 'state id') || str_contains($n, 'driver')
            || str_starts_with($n, 'id ') || str_starts_with($n, 'id—') || str_starts_with($n, 'id -')
            || str_contains($n, 'front id') || str_contains($n, 'back id');
    }

    public static function isMedicaid($d): bool
    {
        return str_contains(strtolower((string) $d->name), 'medicaid');
    }

    public static function isMedNeeds($d): bool
    {
        $n = strtolower((string) $d->name);
        $t = strtolower((string) $d->type);

        return in_array($t, ['medical_needs', 'physician_order'], true)
            || str_contains($n, 'medical needs') || str_contains($n, 'physician order');
    }

    /**
     * @return array<int, array{key:string,label:string,tone:string,doc:string,count:int,people:array}>
     */
    public function missing(?int $orgId = null): array
    {
        $today = Carbon::now();

        // Preload non-archived documents grouped by owner.
        $docs = Document::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->whereNull('archived_at')
            ->get(['id', 'documentable_type', 'documentable_id', 'name', 'type']);

        $byOwner = [];
        foreach ($docs as $d) {
            $key = $this->ownerKind($d->documentable_type).':'.$d->documentable_id;
            $byOwner[$key][] = $d;
        }
        $docsFor = fn (string $kind, int $id) => $byOwner[$kind.':'.$id] ?? [];

        $activeClients = Client::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->whereIn('status', ['Active', 'Pending'])
            ->orderBy('first_name')->orderBy('last_name')
            ->get();

        $caregivers = Employee::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->where('position', 'Caregiver')
            ->orderBy('first_name')->orderBy('last_name')
            ->get();

        // 1) Live-in exemption expiring (or lapsed) ---------------------------
        $liveIn = [];
        foreach ($activeClients as $c) {
            if (! $c->lives_with_caregiver || ! $c->live_in_exemption_expires_at) {
                continue;
            }
            $exp = Carbon::parse($c->live_in_exemption_expires_at);
            if ($exp->lte($today->copy()->addDays(self::HORIZON_DAYS))) {
                $liveIn[] = $this->person(
                    $c, 'Client',
                    ($exp->isPast() ? 'lapsed ' : 'expires ').$exp->format('M j, Y')
                );
            }
        }

        // 2) DHS clients missing a medical-needs document --------------------
        $dhsMed = [];
        foreach ($activeClients as $c) {
            if ($c->program_display !== 'DHS') {
                continue;
            }
            if (! $this->has($docsFor('Client', $c->id), [self::class, 'isMedNeeds'])) {
                $dhsMed[] = $this->person($c, 'Client', 'DHS Home Help');
            }
        }

        // 3) Caregivers missing CHAMPS association ----------------------------
        $champs = [];
        foreach ($caregivers as $e) {
            if (! (bool) ($e->is_champs_associated ?? false)) {
                $champs[] = $this->person($e, 'Employee', 'Not CHAMPS-associated — cannot bill');
            }
        }

        // 4) Missing government ID (clients + caregivers) ---------------------
        $missingId = [];
        foreach ($activeClients as $c) {
            if (! $this->has($docsFor('Client', $c->id), [self::class, 'isId'])) {
                $missingId[] = $this->person($c, 'Client', 'Client');
            }
        }
        foreach ($caregivers as $e) {
            if (! $this->has($docsFor('Employee', $e->id), [self::class, 'isId'])) {
                $missingId[] = $this->person($e, 'Employee', 'Caregiver');
            }
        }

        // 5) Clients missing a Medicaid ID card -------------------------------
        $medicaid = [];
        foreach ($activeClients as $c) {
            if (! $this->has($docsFor('Client', $c->id), [self::class, 'isMedicaid'])) {
                $medicaid[] = $this->person($c, 'Client', 'Client');
            }
        }

        return [
            $this->cat('live_in', 'Live-in exemption expiring', 'amber', self::DOC_LIVEIN, $liveIn),
            $this->cat('dhs_medical', 'DHS medical needs missing', 'red', self::DOC_MEDNEEDS, $dhsMed),
            $this->cat('champs', 'Missing CHAMPS account', 'red', self::DOC_CHAMPS, $champs),
            $this->cat('missing_id', 'Missing ID', 'amber', self::DOC_ID, $missingId),
            $this->cat('medicaid', 'Missing Medicaid card', 'amber', self::DOC_MEDICAID, $medicaid),
        ];
    }

    protected function ownerKind(?string $morph): string
    {
        return str_contains((string) $morph, 'Employee') ? 'Employee' : 'Client';
    }

    protected function has(array $docs, callable $pred): bool
    {
        foreach ($docs as $d) {
            if ($pred($d)) {
                return true;
            }
        }

        return false;
    }

    protected function person($model, string $type, string $detail): array
    {
        $name = trim(($model->first_name ?? '').' '.($model->last_name ?? '')) ?: ('#'.$model->id);
        $url = $type === 'Employee'
            ? url('/caregivers/'.$model->id)
            : url('/clients/'.$model->id);

        return [
            'id' => $model->id,
            'name' => $name,
            'type' => $type,          // 'Client' | 'Employee' (matches upload modal)
            'url' => $url,
            'detail' => $detail,
        ];
    }

    protected function cat(string $key, string $label, string $tone, string $doc, array $people): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'tone' => $tone,
            'doc' => $doc,
            'count' => count($people),
            'people' => array_slice($people, 0, 40),
        ];
    }
}
