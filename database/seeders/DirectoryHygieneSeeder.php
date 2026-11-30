<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Models\Contact;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Directory tab hygiene:
 *  1. De-duplicate the two "Denise Carter" ASW entries (keep the MDHHS one, move
 *     any linked clients over, remove the empty duplicate). She is already in the
 *     DHS ASWs bucket (TYPE_AGENCY_STAFF maps there), so no re-typing is needed.
 *  2. Convert real gov / real-org email domains to demo-safe equivalents so the
 *     demo can never reach a real inbox (matches the app's .test/.example rule).
 *  3. Fill the empty/thin category buckets — DHS Supervisors, Vendors, Pharmacies.
 *  4. Clean junk: fix the "junk demo client" client name, soft-remove ZZTEST records.
 *  5. Fix count pluralization in the directory index view ("1 vendors" -> "1 vendor").
 *
 * Idempotent and safe to re-run.
 */
class DirectoryHygieneSeeder extends Seeder
{
    public function run(): void
    {
        $orgId = Contact::query()
            ->whereNotNull('organization_id')
            ->selectRaw('organization_id, COUNT(*) as c')
            ->groupBy('organization_id')
            ->orderByDesc('c')
            ->value('organization_id')
            ?? Client::whereNotNull('organization_id')->value('organization_id');

        $log = [];

        // 1) Merge duplicate Denise Carter ASW entries -------------------------
        $denises = Contact::query()
            ->where('type', Contact::TYPE_AGENCY_STAFF)
            ->where('name', 'Denise Carter')
            ->get();

        if ($denises->count() > 1) {
            // Keep the richest record: one that references MDHHS/DHS, else most clients.
            $keep = $denises->sortByDesc(function (Contact $c) {
                $mdhhs = Str::contains(Str::lower((string) $c->clinic_name.' '.$c->notes.' '.$c->email), ['mdhhs', 'dhs']) ? 100 : 0;

                return $mdhhs + $c->clients()->count();
            })->first();

            foreach ($denises as $dup) {
                if ($dup->id === $keep->id) {
                    continue;
                }
                // Move linked clients onto the kept record, then drop the duplicate.
                $clientIds = $dup->clients()->pluck('clients.id')->all();
                if ($clientIds) {
                    $keep->clients()->syncWithoutDetaching($clientIds);
                    $dup->clients()->detach();
                }
                $dup->delete();
            }
            // Make sure the kept record is clearly the MDHHS ASW.
            if (blank($keep->clinic_name)) {
                $keep->clinic_name = 'MDHHS · DHS Home Help';
            }
            $keep->save();
            $log[] = 'merged '.($denises->count() - 1).' duplicate Denise Carter';
        }

        // 2) Demo-safe email domains ------------------------------------------
        $domainMap = [
            '@mdhhs.michigan.gov' => '@demo-mdhhs.example',
            '@michigan.gov' => '@demo-michigan.example',
            '@regionalhealth.com' => '@demo-regionalhealth.example',
            '@comforthospice.com' => '@demo-comforthospice.example',
        ];
        $emailFixes = 0;
        foreach (Contact::query()->whereNotNull('email')->get() as $c) {
            $email = (string) $c->email;
            $new = $email;
            foreach ($domainMap as $real => $safe) {
                if (Str::endsWith(Str::lower($new), $real)) {
                    $new = Str::replaceLast($real, $safe, $new);
                }
            }
            // Any remaining real .gov address -> demo-safe.
            if (Str::endsWith(Str::lower($new), '.gov')) {
                $new = Str::replaceLast('.gov', '.gov.example', $new);
            }
            if ($new !== $email) {
                $c->email = $new;
                $c->save();
                $emailFixes++;
            }
        }
        $log[] = "rewrote {$emailFixes} real-domain emails";

        // 3) Fill empty / thin category buckets -------------------------------
        $seed = [
            // DHS Supervisors (TYPE_ASW_SUPERVISOR) — currently 0.
            ['name' => 'Patricia Nowak', 'type' => Contact::TYPE_ASW_SUPERVISOR, 'job_title' => 'Adult Services Field Supervisor', 'clinic_name' => 'MDHHS · Wayne County', 'phone' => '(313) 555-8210', 'email' => 'p.nowak@demo-mdhhs.example'],
            ['name' => 'James Okonkwo', 'type' => Contact::TYPE_ASW_SUPERVISOR, 'job_title' => 'Home Help Program Supervisor', 'clinic_name' => 'MDHHS · Adult Services', 'phone' => '(517) 555-8215', 'email' => 'j.okonkwo@demo-mdhhs.example'],
            // Vendors / integrations (TYPE_VENDOR) — currently 1.
            ['name' => 'AccountantsWorld', 'type' => Contact::TYPE_VENDOR, 'job_title' => 'Payroll processing platform', 'clinic_name' => 'Payroll / W-2', 'phone' => '(888) 555-3100', 'email' => 'support@demo-accountantsworld.example'],
            ['name' => 'RingCentral', 'type' => Contact::TYPE_VENDOR, 'job_title' => 'Phone / SMS / eFax provider', 'clinic_name' => 'Communications', 'phone' => '(888) 555-3200', 'email' => 'support@demo-ringcentral.example'],
            // Pharmacies / facilities (TYPE_PHARMACY) — currently 1.
            ['name' => 'Dearborn Community Pharmacy', 'type' => Contact::TYPE_PHARMACY, 'job_title' => 'Retail pharmacy', 'clinic_name' => 'Dearborn, MI', 'phone' => '(313) 555-7420', 'email' => 'rx@demo-dearbornpharmacy.example'],
            ['name' => 'MedFirst Pharmacy', 'type' => Contact::TYPE_PHARMACY, 'job_title' => 'Long-term-care pharmacy', 'clinic_name' => 'Detroit, MI', 'phone' => '(313) 555-7430', 'email' => 'orders@demo-medfirst.example'],
        ];
        $seeded = 0;
        foreach ($seed as $row) {
            $contact = Contact::firstOrNew([
                'organization_id' => $orgId,
                'name' => $row['name'],
                'type' => $row['type'],
            ]);
            $contact->job_title = $row['job_title'];
            $contact->clinic_name = $row['clinic_name'];
            $contact->phone = $row['phone'];
            $contact->email = $row['email'];
            $contact->is_active = true;
            if (! $contact->exists) {
                $seeded++;
            }
            $contact->save();
        }
        $log[] = "seeded {$seeded} supervisor/vendor/pharmacy contacts";

        // 4) Client junk cleanup ----------------------------------------------
        $aliFixed = Client::query()->where('first_name', 'Ali d')->update(['first_name' => 'Ali']);
        if ($aliFixed) {
            $log[] = "fixed {$aliFixed} 'Ali d' client name";
        }

        $junk = Client::query()
            ->where(function ($q) {
                $q->where('first_name', 'like', 'ZZTEST%')
                    ->orWhere('last_name', 'like', 'ZZTEST%')
                    ->orWhere('last_name', 'like', 'DeleteMe%')
                    ->orWhere('first_name', 'like', '%DeleteMe%');
            })
            ->get();
        $removed = 0;
        foreach ($junk as $client) {
            // Detach directory links first, then soft-remove the junk record.
            if (method_exists($client, 'contacts')) {
                try {
                    $client->contacts()->detach();
                } catch (\Throwable $e) {
                    // relation may not exist on Client; ignore.
                }
            }
            $client->delete();
            $removed++;
        }
        if ($removed) {
            $log[] = "removed {$removed} ZZTEST junk client(s)";
        }

        // 5) Pluralization fix in the directory index view --------------------
        $view = base_path('resources/views/pages/directory/_index-content.blade.php');
        if (is_file($view)) {
            $src = file_get_contents($view);
            $orig = $src;

            // Card count + hint (e.g. "1 vendors" -> "1 vendor").
            $src = str_replace(
                '{{ $count }} {{ $category[\'hint\'] }}',
                '{{ $count }} {{ \Illuminate\Support\Str::plural(\Illuminate\Support\Str::singular($category[\'hint\']), $count) }}',
                $src
            );
            // Active-category pill.
            $src = str_replace(
                '{{ $contacts->total() }} {{ $activeCategory[\'hint\'] }}',
                '{{ $contacts->total() }} {{ \Illuminate\Support\Str::plural(\Illuminate\Support\Str::singular($activeCategory[\'hint\']), $contacts->total()) }}',
                $src
            );
            // Keep the inline fallback plain; the guard below covers count == 1
            // for every footer template (contacts / workers / entries / ...).
            $src = str_replace(
                '(\':count \'.\Illuminate\Support\Str::plural(\'contact\', $contacts->total()).\' in this view\')',
                '\':count contacts in this view\'',
                $src
            );
            // Footer "N <noun> ..." — singularize the leading count-noun when N == 1.
            if (! str_contains($src, 'DIRECTORY_FOOTER_SINGULARIZE')) {
                $inject = "@php\n"
                    ."    /* DIRECTORY_FOOTER_SINGULARIZE */\n"
                    ."    if (isset(\$footerText) && (int) (\$contacts->total() ?? 0) === 1) {\n"
                    ."        \$footerText = preg_replace_callback('/^(\\d+)\\s+([A-Za-z]+)/', fn (\$m) => \$m[1].' '.\\Illuminate\\Support\\Str::singular(\$m[2]), \$footerText);\n"
                    ."    }\n"
                    ."@endphp\n";
                // Insert right after the first @php…@endphp block (where $footerText is built).
                $src = preg_replace('/@endphp/', "@endphp\n".$inject, $src, 1);
            }

            if ($src !== $orig) {
                file_put_contents($view, $src);
                $log[] = 'patched index-view pluralization';
            }
        }

        $this->command?->info('DirectoryHygiene — '.implode(' · ', $log ?: ['nothing to do']));
    }
}
