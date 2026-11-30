<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Models\Document;
use App\Models\Employee;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * READ-ONLY diagnostic for the Document Hub "missing document" categories.
 * Reports how many people fall into each gap so we can size seeding sensibly.
 */
class DiagDocHubSeeder extends Seeder
{
    public function run(): void
    {
        // Morph type values actually stored.
        $types = Document::query()->distinct()->pluck('documentable_type')->all();
        $this->command?->info('DOCUMENTABLE_TYPES: '.implode(' | ', $types));

        // Preload non-archived docs grouped by [type][id].
        $docs = Document::query()->whereNull('archived_at')->get();
        $byKey = [];
        foreach ($docs as $d) {
            $byKey[$d->documentable_type][$d->documentable_id][] = $d;
        }

        $clientTypes = array_values(array_filter($types, fn ($t) => str_contains((string) $t, 'Client') || $t === 'Client'));
        $empTypes = array_values(array_filter($types, fn ($t) => str_contains((string) $t, 'Employee') || $t === 'Employee'));

        $clientDocs = function (int $id) use ($byKey, $clientTypes) {
            $out = [];
            foreach ($clientTypes as $t) {
                foreach ($byKey[$t][$id] ?? [] as $d) {
                    $out[] = $d;
                }
            }

            return $out;
        };
        $empDocs = function (int $id) use ($byKey, $empTypes) {
            $out = [];
            foreach ($empTypes as $t) {
                foreach ($byKey[$t][$id] ?? [] as $d) {
                    $out[] = $d;
                }
            }

            return $out;
        };

        $isId = function ($d) {
            $n = strtolower((string) $d->name);
            $ty = strtolower((string) $d->type);

            return in_array($ty, ['id', 'identification'], true)
                || str_contains($n, 'state id') || str_contains($n, 'driver')
                || str_starts_with($n, 'id ') || str_starts_with($n, 'id—') || str_starts_with($n, 'id ')
                || str_contains($n, 'front id') || str_contains($n, 'back id');
        };
        $isMedicaid = function ($d) {
            $n = strtolower((string) $d->name);

            return str_contains($n, 'medicaid');
        };
        $isMedNeeds = function ($d) {
            $n = strtolower((string) $d->name);
            $ty = strtolower((string) $d->type);

            return in_array($ty, ['medical_needs', 'physician_order'], true)
                || str_contains($n, 'medical needs') || str_contains($n, 'physician order');
        };

        $activeClients = Client::query()->whereIn('status', ['Active', 'Pending'])->get();
        $michClients = $activeClients->filter(fn ($c) => $c->program_display === 'MICH');

        $missId = $activeClients->filter(fn ($c) => ! collect($clientDocs($c->id))->contains($isId))->count();
        $missMcd = $activeClients->filter(fn ($c) => ! collect($clientDocs($c->id))->contains($isMedicaid))->count();
        $missMed = $michClients->filter(fn ($c) => ! collect($clientDocs($c->id))->contains($isMedNeeds))->count();

        $caregivers = Employee::query()->get();
        $noChamps = $caregivers->filter(fn ($e) => ! (bool) ($e->is_champs_associated ?? false))->count();
        $cgMissId = $caregivers->filter(fn ($e) => ! collect($empDocs($e->id))->contains($isId))->count();

        $today = Carbon::now();
        $liveIn = Client::query()->where('lives_with_caregiver', true)->count();
        $liveInExp = Client::query()->where('lives_with_caregiver', true)
            ->whereNotNull('live_in_exemption_expires_at')->count();
        $liveInSoon = Client::query()->where('lives_with_caregiver', true)
            ->whereNotNull('live_in_exemption_expires_at')
            ->whereDate('live_in_exemption_expires_at', '<=', $today->copy()->addDays(60))->count();

        $this->command?->info("ACTIVE clients={$activeClients->count()} MICH={$michClients->count()} caregivers={$caregivers->count()}");
        $this->command?->info("MISSING id(clients)={$missId} medicaid={$missMcd} michMedNeeds={$missMed}");
        $this->command?->info("CAREGIVERS noChamps={$noChamps} missId={$cgMissId}");
        $this->command?->info("LIVEIN total={$liveIn} withExpiry={$liveInExp} expiring<=60d={$liveInSoon}");
    }
}
