<?php

namespace App\Console\Commands;

use App\Models\BackgroundCheckRun;
use App\Models\Employee;
use App\Services\BackgroundCheckRecorder;
use App\Services\Screening\OigLeieService;
use App\Services\Screening\SamGovClient;
use App\Support\CaregiverStatus;
use Illuminate\Console\Command;

/**
 * Monthly exclusion screening (1st of the month): SAM.gov, OIG LEIE and the
 * sex-offender registry for every caregiver who is active, on hold or pending.
 *
 * Every run is written to Check History through BackgroundCheckRecorder.
 * When a screening isn't connected, the run is logged as queued ("Submitted")
 * for the agent — it is NEVER marked Clear without a real result. (Until Sep
 * 2026 this command stamped "Clear · tracked (screening not connected)",
 * which looked like a pass.) Idempotent per caregiver, per check, per month.
 * Flagged rows are left alone until someone reviews them.
 */
class RunBackgroundCheckBatchCommand extends Command
{
    protected $signature = 'background-checks:run-batch {--org= : Only screen one organization ID}';

    protected $description = 'Run the monthly SAM.gov / OIG / sex-offender registry screening across caregivers';

    public function handle(BackgroundCheckRecorder $recorder, SamGovClient $samGov, OigLeieService $oigLeie): int
    {
        $caregivers = Employee::withoutGlobalScopes()
            ->when($this->option('org'), fn ($q) => $q->where('organization_id', (int) $this->option('org')))
            ->where('position', 'Caregiver')
            ->with('backgroundChecks')
            ->get()
            ->filter(fn (Employee $c) => in_array(CaregiverStatus::normalize($c), ['Active', 'On Hold', 'Pending'], true));

        $samLive = $samGov->isConfigured();
        $oigLive = $oigLeie->isEnabled();
        $monthStart = now()->startOfMonth()->toDateString();

        $counts = ['clear' => 0, 'flagged' => 0, 'queued' => 0, 'skipped' => 0];

        foreach ($caregivers as $caregiver) {
            foreach (['SAM', 'OIG', 'NSOPW'] as $type) {
                $check = $caregiver->backgroundChecks->firstWhere('type', $type);
                if ($check && $check->status === 'Flagged') {
                    $counts['skipped']++;

                    continue; // waits for review
                }

                $already = BackgroundCheckRun::where('employee_id', $caregiver->id)
                    ->where('type', $type)
                    ->where('run_date', '>=', $monthStart)
                    ->where(fn ($q) => $q->where('source', 'Monthly batch')->orWhereIn('status', ['Clear', 'Flagged']))
                    ->exists();
                if ($already) {
                    $counts['skipped']++;

                    continue;
                }

                $status = 'Submitted';
                $result = 'Queued — screening not connected yet';

                $live = $type === 'SAM' ? $samLive : ($type === 'OIG' ? $oigLive : false);
                if ($live) {
                    $outcome = $type === 'SAM'
                        ? $samGov->screen((string) $caregiver->first_name, (string) $caregiver->last_name)
                        : $oigLeie->screen((string) $caregiver->first_name, (string) $caregiver->last_name);

                    if (($outcome['ok'] ?? false) === true) {
                        $status = ($outcome['excluded'] ?? false) ? 'Flagged' : 'Clear';
                        $result = $outcome['message'] ?? ($status === 'Clear' ? 'No match' : 'Possible match — verify');
                    } else {
                        $result = $outcome['message'] ?? 'Screening unavailable — queued';
                    }
                }

                $recorder->record($caregiver, [
                    'type' => $type,
                    'status' => $status,
                    'last_run' => now()->toDateString(),
                    'result' => $result,
                ], null, 'Monthly batch');

                $counts[$status === 'Clear' ? 'clear' : ($status === 'Flagged' ? 'flagged' : 'queued')]++;
            }
        }

        $this->info(sprintf(
            'Monthly screening — %d caregivers: %d clear, %d possible match, %d queued (not connected), %d skipped (already run this month or flagged). SAM %s, OIG %s, sex-offender registry not connected.',
            $caregivers->count(),
            $counts['clear'],
            $counts['flagged'],
            $counts['queued'],
            $counts['skipped'],
            $samLive ? 'live' : 'not connected',
            $oigLive ? 'live' : 'not connected',
        ));

        return self::SUCCESS;
    }
}
