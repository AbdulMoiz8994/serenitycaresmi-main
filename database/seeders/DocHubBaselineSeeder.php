<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Models\Document;
use App\Models\Employee;
use App\Services\DocumentHubService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Gives the Document Hub realistic baseline coverage so the "missing document"
 * needs-attention categories surface a small, believable set of gaps instead of
 * "everyone". Idempotent: only creates a document when the person is missing it,
 * and always leaves a deterministic handful uncovered per category.
 *
 * Also: enrolls most caregivers in CHAMPS (leaving a few not-associated) and
 * sets live-in exemption expiry dates on the live-in clients. Payroll-safe —
 * only document rows + compliance flags change; no hours/rates touched.
 */
class DocHubBaselineSeeder extends Seeder
{
    // How many to deliberately leave missing per category (the demo's gaps).
    private const LEAVE_ID_CLIENTS = 6;
    private const LEAVE_ID_CAREGIVERS = 5;
    private const LEAVE_MEDICAID = 6;
    private const LEAVE_CHAMPS = 5;
    private const LEAVE_DHS_MED = 6;

    public function run(): void
    {
        $log = [];

        $docs = Document::query()->whereNull('archived_at')
            ->get(['id', 'documentable_type', 'documentable_id', 'name', 'type']);
        $byOwner = [];
        foreach ($docs as $d) {
            $kind = str_contains((string) $d->documentable_type, 'Employee') ? 'Employee' : 'Client';
            $byOwner[$kind.':'.$d->documentable_id][] = $d;
        }
        $docsFor = fn (string $k, int $id) => $byOwner[$k.':'.$id] ?? [];
        $has = function (array $ds, callable $p) {
            foreach ($ds as $d) {
                if ($p($d)) {
                    return true;
                }
            }

            return false;
        };

        $activeClients = Client::query()->whereIn('status', ['Active', 'Pending'])
            ->orderBy('id')->get();
        $caregivers = Employee::query()->where('position', 'Caregiver')->orderBy('id')->get();

        // 1) Client ID cards — cover all-but-N missing ------------------------
        $missing = $activeClients->filter(fn ($c) => ! $has($docsFor('Client', $c->id), [DocumentHubService::class, 'isId']))->values();
        $toCover = $missing->slice(0, max(0, $missing->count() - self::LEAVE_ID_CLIENTS));
        foreach ($toCover as $c) {
            $this->makeDoc($c, DocumentHubService::DOC_ID, 'ID', 'Intake & Identity');
        }
        $log[] = "client ID: covered {$toCover->count()}, left ".min($missing->count(), self::LEAVE_ID_CLIENTS);

        // 2) Caregiver ID cards ----------------------------------------------
        $missing = $caregivers->filter(fn ($e) => ! $has($docsFor('Employee', $e->id), [DocumentHubService::class, 'isId']))->values();
        $toCover = $missing->slice(0, max(0, $missing->count() - self::LEAVE_ID_CAREGIVERS));
        foreach ($toCover as $e) {
            $this->makeDoc($e, DocumentHubService::DOC_ID, 'ID', 'Caregiver File');
        }
        $log[] = "cg ID: covered {$toCover->count()}, left ".min($missing->count(), self::LEAVE_ID_CAREGIVERS);

        // 3) Client Medicaid ID cards ----------------------------------------
        $missing = $activeClients->filter(fn ($c) => ! $has($docsFor('Client', $c->id), [DocumentHubService::class, 'isMedicaid']))->values();
        $toCover = $missing->slice(0, max(0, $missing->count() - self::LEAVE_MEDICAID));
        foreach ($toCover as $c) {
            $this->makeDoc($c, DocumentHubService::DOC_MEDICAID, 'insurance', 'Intake & Identity');
        }
        $log[] = "medicaid: covered {$toCover->count()}, left ".min($missing->count(), self::LEAVE_MEDICAID);

        // 4) DHS medical-needs forms — leave a handful missing ----------------
        $dhsMissing = $activeClients
            ->filter(fn ($c) => $c->program_display === 'DHS')
            ->filter(fn ($c) => ! $has($docsFor('Client', $c->id), [DocumentHubService::class, 'isMedNeeds']))
            ->values();
        $toCover = $dhsMissing->slice(0, max(0, $dhsMissing->count() - self::LEAVE_DHS_MED));
        foreach ($toCover as $c) {
            $this->makeDoc($c, DocumentHubService::DOC_MEDNEEDS, 'medical_needs', 'Medical');
        }
        $log[] = "dhs med: covered {$toCover->count()}, left ".min($dhsMissing->count(), self::LEAVE_DHS_MED);

        // 5) CHAMPS — enroll all but a few (is_champs_associated is derived
        //    from champs_association_date !== null, so set the date/clear it) --
        $keepMissing = $caregivers->take(self::LEAVE_CHAMPS)->pluck('id')->all();
        $champsFixed = 0;
        $i = 0;
        foreach ($caregivers as $e) {
            $shouldAssoc = ! in_array($e->id, $keepMissing, true);
            $isAssoc = $e->champs_association_date !== null;
            if ($isAssoc !== $shouldAssoc) {
                $e->champs_association_date = $shouldAssoc
                    ? Carbon::now()->subDays(120 + ($i % 40))
                    : null;
                $e->champs_status = $shouldAssoc ? 'Active' : 'Not enrolled';
                $e->saveQuietly();
                $champsFixed++;
            }
            $i++;
        }
        $log[] = "champs: set {$champsFixed}, left ".count($keepMissing).' missing';

        // 6) Live-in exemption expiry dates ----------------------------------
        $liveInClients = Client::query()->whereIn('status', ['Active', 'Pending'])
            ->where('lives_with_caregiver', true)->orderBy('id')->get();
        if ($liveInClients->count() < 4) {
            $extra = Client::query()->whereIn('status', ['Active', 'Pending'])
                ->where('lives_with_caregiver', false)->orderBy('id')
                ->limit(4 - $liveInClients->count())->get();
            foreach ($extra as $c) {
                $c->lives_with_caregiver = true;
                $c->saveQuietly();
                $liveInClients->push($c);
            }
        }
        $offsets = [8, 21, 34, 52]; // days from now (first one lapses very soon)
        $i = 0;
        foreach ($liveInClients as $c) {
            $c->live_in_exemption_status = 'approved';
            $c->live_in_exemption_approved_at = Carbon::now()->subMonths(11);
            $c->live_in_exemption_expires_at = Carbon::now()->addDays($offsets[$i % count($offsets)]);
            $c->saveQuietly();
            $i++;
        }
        $log[] = "live-in: dated {$i} clients";

        foreach ($log as $line) {
            $this->command?->info('DocHubBaseline — '.$line);
        }

        // Report the resulting needs-attention counts.
        $missing = (new DocumentHubService())->missing();
        foreach ($missing as $cat) {
            $this->command?->info("RESULT {$cat['key']} = {$cat['count']}");
        }
    }

    private function makeDoc($owner, string $name, string $type, string $category): void
    {
        $doc = new Document();
        $doc->organization_id = $owner->organization_id;
        $doc->documentable_type = get_class($owner);
        $doc->documentable_id = $owner->id;
        $doc->name = $name;
        $doc->type = $type;
        $doc->category = $category;
        $doc->verification_status = 'Verified';
        if (\Illuminate\Support\Facades\Schema::hasColumn('documents', 'is_signed')) {
            $doc->is_signed = false;
        }
        $doc->path = 'seeded/'.strtolower(str_replace(' ', '-', $name)).'-'.$owner->id.'.pdf';
        $doc->disk = 'local';
        $doc->mime_type = 'application/pdf';
        $doc->file_size = 0;
        $doc->original_filename = $name.'.pdf';
        $doc->saveQuietly();
    }
}
