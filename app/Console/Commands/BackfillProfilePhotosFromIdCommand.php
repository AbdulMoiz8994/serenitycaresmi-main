<?php

namespace App\Console\Commands;

use App\Services\IdPhotoAgentService;
use Illuminate\Console\Command;

class BackfillProfilePhotosFromIdCommand extends Command
{
    protected $signature = 'charts:backfill-id-photos
                            {--org= : Limit to organization id}
                            {--dry-run : Count matches without writing photo_path}
                            {--queue : Dispatch ProcessIdProfilePhotosJob instead of running inline}
                            {--all-statuses : Include Inactive/Discharged (default: Active + Pending cohort)}
                            {--clients-only : Only clients}
                            {--caregivers-only : Only caregivers}
                            {--status=* : Limit to these status names (repeatable)}';

    protected $description = 'ID Photo agent: set chart avatars from front ID documents when photo_path is empty';

    public function handle(IdPhotoAgentService $agent): int
    {
        $options = $this->buildOptions();

        $out = $agent->runCatchUp($options);
        $run = $out['run'];

        if (! empty($out['queued'])) {
            $this->info("Queued ID Photo catch-up (run #{$run->id}).");

            return self::SUCCESS;
        }

        $res = $out['result'] ?? [];
        $dryRun = (bool) ($options['dry_run'] ?? false);

        $this->info(($dryRun ? 'Dry run' : 'Catch-up')." finished — audit run #{$run->id}");
        $this->table(
            [
                'Candidates',
                'Front ID',
                $dryRun ? 'Would update' : 'Updated',
                'File missing',
                'Cannot read',
                'Back ID only',
                'No ID',
            ],
            [[
                $res['candidates'] ?? 0,
                $res['with_id'] ?? 0,
                $res['updated'] ?? 0,
                $res['file_missing'] ?? 0,
                $res['no_image'] ?? 0,
                $res['skipped_back_only'] ?? 0,
                $res['no_id'] ?? 0,
            ]]
        );

        return self::SUCCESS;
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildOptions(): array
    {
        $statuses = array_values(array_filter(array_map(
            'strval',
            (array) $this->option('status')
        )));

        return [
            'org_id' => $this->option('org') !== null && $this->option('org') !== ''
                ? (int) $this->option('org')
                : null,
            'dry_run' => (bool) $this->option('dry-run'),
            'queue' => (bool) $this->option('queue'),
            'all_statuses' => (bool) $this->option('all-statuses'),
            'clients_only' => (bool) $this->option('clients-only'),
            'caregivers_only' => (bool) $this->option('caregivers-only'),
            'statuses' => $statuses !== [] ? $statuses : null,
            'source' => 'artisan',
            'user_id' => null,
        ];
    }
}
