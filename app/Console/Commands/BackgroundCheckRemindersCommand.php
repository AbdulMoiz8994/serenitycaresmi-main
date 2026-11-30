<?php

namespace App\Console\Commands;

use App\Models\BackgroundCheckRun;
use App\Models\Employee;
use App\Models\Task;
use App\Services\BackgroundCheckStatus;
use App\Support\CaregiverStatus;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Daily background-check reminders, raised as tasks in Workflow Queues
 * (one open task per item, never duplicated, closed automatically once
 * the condition clears):
 *
 *   1. ICHAT renewal — 30 days before a caregiver's ICHAT expires (only
 *      caregivers with a client; ICHAT isn't required without one).
 *   2. Flag review — every open flag is due for review 7 days after it
 *      was raised; the task turns high priority once that date passes.
 *   3. Missed monthly run — from the 2nd of the month, if the automatic
 *      SAM.gov / OIG / sex-offender screening hasn't run.
 */
class BackgroundCheckRemindersCommand extends Command
{
    protected $signature = 'background-checks:reminders';

    protected $description = 'Raise ICHAT renewal, flag review and missed-monthly-run reminders';

    public function handle(BackgroundCheckStatus $status): int
    {
        $today = now()->startOfDay();

        $caregivers = Employee::withoutGlobalScopes()
            ->where('position', 'Caregiver')
            ->with(['backgroundChecks', 'clients:id,first_name,last_name,status'])
            ->get()
            ->filter(fn (Employee $c) => in_array(CaregiverStatus::normalize($c), ['Active', 'On Hold', 'Pending'], true));

        $ichatKeep = [];
        $flagKeep = [];
        $ichatNew = 0;
        $flagNew = 0;

        foreach ($caregivers as $c) {
            $s = $status->evaluate($c, $today);
            $name = trim($c->first_name.' '.$c->last_name);

            // 1. ICHAT renewal (30 days out, or already expired while serving).
            $ichat = $s['ichat'];
            $ichatCheck = $c->backgroundChecks->firstWhere('type', 'ICHAT');
            if ($ichatCheck && in_array($ichat['state'], ['due', 'expired'], true)) {
                $ichatKeep[] = $ichatCheck->id;
                $expired = $ichat['state'] === 'expired';
                $validTo = Carbon::parse($ichat['valid_to']);
                $created = $status->openTask(
                    $c->organization_id,
                    ($expired ? 'ICHAT expired — ' : 'Renew ICHAT — ').$name,
                    $expired
                        ? $name.'\'s ICHAT expired '.$validTo->format('M j, Y').' and they are serving a client. Run a new ICHAT on the State Police site ($10 at checkout) and record the result with the PDF.'
                        : $name.'\'s ICHAT expires '.$validTo->format('M j, Y').'. Run the renewal on the State Police site ($10 at checkout) and record the result with the PDF.',
                    ($expired ? $today : $validTo->copy()->subDays(7))->toDateString(),
                    ($expired || ($ichat['days'] ?? 99) <= 7) ? Task::PRIORITY_HIGH : Task::PRIORITY_MEDIUM,
                    $c->id,
                    null,
                    'background-checks:ichat',
                    $ichatCheck->id,
                );
                $ichatNew += $created ? 1 : 0;
            }

            // 2. Flag review deadline (7 days).
            if ($s['flag']) {
                $f = $s['flag'];
                $flagKeep[] = $f['check_id'];
                $overdue = $f['overdue_days'] > 0;
                $created = $status->openTask(
                    $c->organization_id,
                    ($overdue ? 'Flag review overdue — ' : 'Review flag — ').$name.' ('.$f['label'].')',
                    $f['label'].' returned a possible match for '.$name.' on '.$f['on'].'. Compare the address and date of birth, then choose "Not the same person" or "Same person" on the Background Checks page. Review by '.$f['review_by'].'.',
                    $f['review_by_date'],
                    $overdue ? Task::PRIORITY_HIGH : Task::PRIORITY_MEDIUM,
                    $c->id,
                    null,
                    'background-checks:flag',
                    $f['check_id'],
                );
                $flagNew += $created ? 1 : 0;
            }
        }

        $ichatClosed = $status->closeTasksExcept('background-checks:ichat', $ichatKeep);
        $flagClosed = $status->closeTasksExcept('background-checks:flag', $flagKeep);

        // 3. Missed monthly run (checked from the 2nd of the month).
        $monthKey = (int) $today->format('Ym');
        $monthStart = $today->copy()->startOfMonth();
        $ran = BackgroundCheckRun::whereIn('type', BackgroundCheckStatus::MONTHLY)
            ->where('run_date', '>=', $monthStart->toDateString())
            ->exists();
        $missedNew = 0;
        if (! $ran && $today->day >= 2) {
            $missedNew = $status->openTask(
                optional($caregivers->first())->organization_id,
                'Monthly background screening didn\'t run — '.$monthStart->format('F Y'),
                'The automatic SAM.gov, OIG and sex-offender registry screening scheduled for '.$monthStart->format('M j').' has not run. Open Background Checks and use Run now, then check that the scheduler (cron) is running.',
                $today->toDateString(),
                Task::PRIORITY_HIGH,
                null,
                null,
                'background-checks:monthly',
                $monthKey,
            ) ? 1 : 0;
        } else {
            $status->closeTasksExcept('background-checks:monthly', $ran ? [] : [$monthKey]);
        }

        $this->info(sprintf(
            'Background-check reminders — ICHAT: %d open (%d new, %d closed). Flags: %d open (%d new, %d closed). Monthly run: %s.',
            count($ichatKeep), $ichatNew, $ichatClosed,
            count($flagKeep), $flagNew, $flagClosed,
            $ran ? 'ran this month' : ($today->day >= 2 ? 'missed — task '.($missedNew ? 'opened' : 'already open') : 'not due yet'),
        ));

        return self::SUCCESS;
    }
}
