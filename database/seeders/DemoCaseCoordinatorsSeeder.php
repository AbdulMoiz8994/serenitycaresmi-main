<?php

namespace Database\Seeders;

use App\Models\Contact;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Demo hardening: give every demo client a proper DHS Case Coordinator
 * (+ a shared ASW Supervisor) so the authorization "request" modals resolve
 * a To / CC recipient instead of showing "No coordinator on file".
 *
 * Idempotent, org/location aware, and uses raw DB writes so the model
 * global scopes (LocationScope) and the BelongsToOrganization trait can't
 * silently hide rows or null out organization_id.
 */
class DemoCaseCoordinatorsSeeder extends Seeder
{
    public function run(): void
    {
        $pools    = [];
        $attached = 0;
        $skipped  = 0;

        $defaultOrg = DB::table('clients')
            ->whereNotNull('organization_id')
            ->orderBy('id')
            ->value('organization_id');

        $clients = DB::table('clients')
            ->select('id', 'organization_id', 'location_id')
            ->orderBy('id')
            ->get();

        foreach ($clients as $client) {
            $hasCoord = DB::table('client_contact')
                ->join('contacts', 'contacts.id', '=', 'client_contact.contact_id')
                ->where('client_contact.client_id', $client->id)
                ->where('contacts.type', Contact::TYPE_CASE_COORDINATOR)
                ->exists();

            if ($hasCoord) {
                $skipped++;
                continue;
            }

            $orgId = $client->organization_id ?? $defaultOrg;
            $locId = $client->location_id;
            $key   = ($orgId ?? 'x') . '-' . ($locId ?? 'x');

            if (! isset($pools[$key])) {
                $pools[$key] = $this->buildPool($orgId, $locId);
            }

            $pool    = &$pools[$key];
            $coordId = $pool['coords'][$pool['i'] % count($pool['coords'])];
            $pool['i']++;
            unset($pool);

            DB::table('client_contact')->updateOrInsert(
                ['client_id' => $client->id, 'contact_id' => $coordId],
                ['role' => 'coordinator', 'created_at' => now(), 'updated_at' => now()]
            );

            $attached++;
        }

        $this->command->info(
            "DemoCaseCoordinatorsSeeder: attached a coordinator to {$attached} client(s); {$skipped} already had a Case Coordinator."
        );
    }

    private function buildPool($orgId, $locId): array
    {
        $supId = $this->ensureContact('Denise Harmon', Contact::TYPE_ASW_SUPERVISOR, $orgId, $locId, [
            'job_title' => 'DHS Adult Services Supervisor',
            'email'     => 'denise.harmon@michigan.gov.test',
            'phone'     => '(313) 555-0142',
        ]);

        $seeds = [
            ['Marcus Bell',    'marcus.bell@michigan.gov.test',    '(313) 555-0111'],
            ['Priya Nair',     'priya.nair@michigan.gov.test',     '(313) 555-0122'],
            ['Gloria Estrada', 'gloria.estrada@michigan.gov.test', '(313) 555-0133'],
        ];

        $coords = [];
        foreach ($seeds as [$name, $email, $phone]) {
            $coords[] = $this->ensureContact($name, Contact::TYPE_CASE_COORDINATOR, $orgId, $locId, [
                'job_title'         => 'DHS Case Coordinator',
                'email'             => $email,
                'phone'             => $phone,
                'parent_contact_id' => $supId,
            ]);
        }

        return ['coords' => $coords, 'i' => 0];
    }

    private function ensureContact(string $name, string $type, $orgId, $locId, array $attrs): int
    {
        $existing = DB::table('contacts')
            ->where('name', $name)
            ->where('type', $type)
            ->where('organization_id', $orgId)
            ->value('id');

        if ($existing) {
            return (int) $existing;
        }

        return (int) DB::table('contacts')->insertGetId(array_merge($attrs, [
            'name'            => $name,
            'type'            => $type,
            'organization_id' => $orgId,
            'location_id'     => $locId,
            'is_active'       => true,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]));
    }
}
