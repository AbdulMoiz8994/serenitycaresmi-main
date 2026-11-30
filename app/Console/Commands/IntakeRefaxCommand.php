<?php

namespace App\Console\Commands;

use App\Models\Client;
use App\Models\ClientRequest;
use App\Services\Intake\IntakeTrackerService;
use Illuminate\Console\Command;

/**
 * Auto re-fax of the blank Medical Needs form (MDHHS-6200) to the doctor,
 * every 2 days, until the completed form is filed on the chart.
 * Rule from the onboarding checklist: "re-fax every 2 days until received".
 *
 * Only pending clients whose Medical Needs step is still open, that have been
 * faxed at least once, have no Medical Needs document on file, and whose last
 * fax is 2+ days old. Staged as a draft like every other fax — nothing
 * transmits until eFax delivery is configured.
 */
class IntakeRefaxCommand extends Command
{
    protected $signature = 'intake:refax-medical-needs {--dry : List who would be re-faxed without staging anything}';

    protected $description = 'Re-fax the Medical Needs form to the doctor every 2 days until it comes back';

    public function handle(IntakeTrackerService $svc): int
    {
        $dry = (bool) $this->option('dry');
        $rows = $svc->rows(Client::query()->get())->where('refax_due', true);
        $n = 0;

        foreach ($rows as $r) {
            $c = Client::withoutGlobalScopes()->with('contacts')->find($r['id']);
            $doctor = $c?->pcpContact();
            if (! $c || ! $doctor?->fax) {
                $this->line('Skipped '.$r['name'].': no doctor fax on file');
                continue;
            }
            $name = trim($c->first_name.' '.$c->last_name);
            $this->line(($dry ? 'Would re-fax ' : 'Re-faxed ').$name.' → '.$doctor->name.' '.$doctor->fax.' (attempt '.($r['mn_faxes'] + 1).')');
            $n++;
            if ($dry) {
                continue;
            }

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
                'sent_by' => null,
                'notes' => 'Automatic re-fax #'.$r['mn_faxes'].' (every 2 days until the form comes back): cover sheet + blank MDHHS-6200 to '
                    .$doctor->name." <{$doctor->fax}> for {$name}. Staged as a draft — nothing transmits until eFax delivery is configured.",
            ]);
        }

        $this->info($n.' re-fax'.($n === 1 ? '' : 'es').($dry ? ' due' : ' staged').'.');

        return self::SUCCESS;
    }
}
