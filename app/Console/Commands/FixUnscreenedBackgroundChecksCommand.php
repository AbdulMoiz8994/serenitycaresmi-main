<?php

namespace App\Console\Commands;

use App\Models\BackgroundCheck;
use App\Models\BackgroundCheckRun;
use App\Models\Employee;
use App\Services\BackgroundCheckRecorder;
use App\Support\BackgroundCheckTypes;
use Illuminate\Console\Command;

/**
 * One-time clean-up (Sep 28 2026): older runs were stamped "Clear" with a result
 * like "Tracked (screening not connected)" — nothing was actually screened.
 * Relabels them "Submitted" (not screened, needs to be run) and re-syncs each
 * caregiver's standing status. Nothing is deleted. Dry run unless --apply.
 * A JSON backup of every changed row is written first; --revert=<file> undoes it.
 */
class FixUnscreenedBackgroundChecksCommand extends Command
{
    protected $signature = 'background-checks:fix-unscreened {--apply : Write the changes} {--revert= : Path of a backup JSON to restore}';

    protected $description = 'Relabel background checks marked Clear that were never actually screened';

    public function handle(BackgroundCheckRecorder $recorder): int
    {
        if ($file = $this->option('revert')) {
            $data = json_decode((string) file_get_contents($file), true) ?: [];
            foreach ($data['runs'] ?? [] as $r) {
                BackgroundCheckRun::whereKey($r['id'])->update(['status' => $r['status'], 'next_due' => $r['next_due']]);
            }
            foreach ($data['summaries'] ?? [] as $s) {
                BackgroundCheck::whereKey($s['id'])->update(['status' => $s['status'], 'next_due' => $s['next_due'], 'approved_at' => $s['approved_at'], 'result' => $s['result'], 'last_run' => $s['last_run']]);
            }
            $this->info('Restored '.count($data['runs'] ?? []).' runs and '.count($data['summaries'] ?? []).' summaries.');

            return self::SUCCESS;
        }

        $runs = BackgroundCheckRun::query()->whereIn('status', ['Clear', 'On file'])->get()->filter(fn ($r) => BackgroundCheckTypes::isUnscreened($r->result));
        $sums = BackgroundCheck::query()->whereIn('status', ['Clear', 'On file'])->get()->filter(fn ($b) => BackgroundCheckTypes::isUnscreened($b->result));
        $this->info(sprintf('Found %d runs and %d standing checks marked Clear that were never screened.', $runs->count(), $sums->count()));
        foreach ($runs->groupBy('type') as $t => $g) {
            $this->line("  $t: ".$g->count().' runs');
        }
        if (! $this->option('apply')) {
            $this->line('Dry run — nothing changed. Re-run with --apply.');

            return self::SUCCESS;
        }

        $backup = storage_path('app/bg-unscreened-backup-'.now()->format('Ymd-His').'.json');
        file_put_contents($backup, json_encode([
            'runs' => $runs->map(fn ($r) => ['id' => $r->id, 'status' => $r->status, 'next_due' => $r->next_due?->toDateString()])->values(),
            'summaries' => $sums->map(fn ($b) => ['id' => $b->id, 'status' => $b->status, 'next_due' => $b->next_due?->toDateString(), 'approved_at' => $b->approved_at?->toDateString(), 'result' => $b->result, 'last_run' => $b->last_run?->toDateString()])->values(),
        ]));

        foreach ($runs as $r) {
            $r->forceFill(['status' => 'Submitted', 'next_due' => null])->save();
        }
        $pairs = $runs->map(fn ($r) => $r->employee_id.'|'.$r->type)->merge($sums->map(fn ($b) => $b->employee_id.'|'.$b->type))->unique();
        foreach ($pairs as $p) {
            [$emp, $type] = explode('|', $p, 2);
            if ($e = Employee::withoutGlobalScopes()->find($emp)) {
                $recorder->syncSummary($e, $type);
            }
        }
        // Any summary left pointing at an unscreened "Clear" (no runs behind it) is relabeled directly.
        foreach (BackgroundCheck::query()->whereIn('status', ['Clear', 'On file'])->get()->filter(fn ($b) => BackgroundCheckTypes::isUnscreened($b->result)) as $b) {
            $b->forceFill(['status' => 'Submitted', 'next_due' => null, 'approved_at' => null])->save();
        }
        $this->info('Done. Backup: '.$backup);

        return self::SUCCESS;
    }
}
