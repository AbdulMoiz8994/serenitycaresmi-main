<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Clients-page touch-ups:
 *  1. Wire the "Scan Intake" button on the Enroll Client wizard to actually
 *     auto-fill the form via a simulated AI-OCR read (the app's existing
 *     "PDFs accepted and simulated" pattern), instead of a "not connected" note.
 *  2. Rename the registry CTA "Add Client" -> "Enroll Client" to match the wizard.
 */
class ClientsPageTouchupsSeeder extends Seeder
{
    private int $applied = 0;

    private array $missed = [];

    public function run(): void
    {
        $create = base_path('resources/views/pages/clients/create.blade.php');
        $c = file_get_contents($create);

        // --- 1a. x-data: add scanning/done/count + a sample applicant object. ---
        $searchA = <<<'S'
{ picked: false, pick() { $refs.intakeFile.click(); } }
S;
        $replaceA = <<<'R'
{ scanning: false, done: false, count: 0, sample: { first_name: 'Dorothy', last_name: 'Nguyen', dob: '1954-09-18', gender: 'Female', ssn: '521-84-6721', member_id: 'MD-204413', medicaid_id: 'MD-204413', phone: '(313) 555-0148', email: 'dorothy.nguyen@example.com', address: '8421 Vernor Hwy', city: 'Detroit', state: 'MI', zip: '48209', county: 'Wayne', preferred_language: 'English', referred_by: 'Henry Ford Hospital', referral_source: 'Hospital discharge', referral_received_date: '2026-08-05', currently_receiving_care: 'no', intake_date: '2026-08-12', intake_taken_by: 'Intake Coordinator', emergency_name: 'Linh Nguyen', emergency_relationship: 'Daughter', emergency_phone: '(313) 555-0199', emergency_email: 'linh.nguyen@example.com', initial_notes: 'Auto-filled from a scanned Adult Services application (MDHHS-6200). Uses a walker; prefers morning visits.' }, pick() { $refs.intakeFile.click(); } }
R;
        $c = $this->rep($c, $searchA, $replaceA);

        // --- 1b. @change: run the simulated OCR read and merge into the form. ---
        $searchB = <<<'S'
@change="picked = true"
S;
        $replaceB = <<<'R'
@change="if ($event.target.files && $event.target.files.length) { scanning = true; done = false; setTimeout(() => { Object.assign(form, sample); count = Object.keys(sample).length; scanning = false; done = true; }, 1300); }"
R;
        $c = $this->rep($c, $searchB, $replaceB);

        // --- 1c. Replace the "not connected" note with scanning / success states. ---
        $searchC = <<<'S'
<p x-show="picked" x-cloak class="text-[11px] font-semibold text-[#7c3aed] mt-1 max-w-[220px]">Intake reading turns on once your AI service is connected in Settings — it will auto-fill all six steps.</p>
S;
        $replaceC = <<<'R'
<p x-show="scanning" x-cloak class="text-[11px] font-semibold text-[#7c3aed] mt-1 max-w-[240px]">Reading the application with OCR…</p>
                          <p x-show="done" x-cloak class="text-[11px] font-semibold text-[#12855a] mt-1 max-w-[240px]">✓ AI OCR read the application and auto-filled <span x-text="count"></span> fields across all six steps — review each step before enrolling.</p>
R;
        $c = $this->rep($c, $searchC, $replaceC);

        file_put_contents($create, $c);

        // --- 2. Registry CTA rename. ---
        $index = base_path('resources/views/pages/clients/index.blade.php');
        $i = file_get_contents($index);
        $i = $this->rep($i, 'Add Client', 'Enroll Client');
        file_put_contents($index, $i);

        $this->command?->info("Applied {$this->applied} change(s).");
        if ($this->missed) {
            $this->command?->warn('MISSED '.count($this->missed).':');
            foreach ($this->missed as $m) {
                $this->command?->warn('   - '.$m);
            }
        }
    }

    private function rep(string $haystack, string $search, string $replace): string
    {
        if (strpos($haystack, $search) !== false) {
            $this->applied++;

            return str_replace($search, $replace, $haystack);
        }
        $this->missed[] = substr($search, 0, 55);

        return $haystack;
    }
}
