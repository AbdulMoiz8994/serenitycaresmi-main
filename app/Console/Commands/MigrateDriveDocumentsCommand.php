<?php

namespace App\Console\Commands;

use App\Jobs\ImportDocumentMigrationDocumentsJob;
use App\Models\DocumentMigrationRun;
use App\Models\User;
use App\Services\DocumentMigration\DocumentMigrationService;
use Illuminate\Console\Command;

class MigrateDriveDocumentsCommand extends Command
{
    protected $signature = 'documents:migrate-drive
        {--excel= : Absolute path to the Smartsheet Excel export}
        {--drive= : Override DRIVE_MIGRATION_ROOT (desktop) or folder id (google_api)}
        {--source=google_api : Drive source: google_api|desktop|local}
        {--run= : Existing migration run id (required with --import)}
        {--dry-run : Build manifest only (default)}
        {--import : Import READY documents for --run=}
        {--user= : User id that initiates the run}
        {--sync-import : Run import synchronously instead of queueing}';

    protected $description = 'One-time Google Drive document migration (Desktop path or OAuth API). Dry-run is the default.';

    public function handle(DocumentMigrationService $service): int
    {
        try {
            $service->assertLocalEnvironmentAllowed();
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info('Environment OK: APP_ENV='.app()->environment().' · DB='.config('database.default').'/'.config('database.connections.'.config('database.default').'.database'));

        $import = (bool) $this->option('import');
        $dryRun = ! $import || (bool) $this->option('dry-run');

        if ($import && $this->option('run')) {
            $run = DocumentMigrationRun::query()->findOrFail((int) $this->option('run'));
            $actor = $this->resolveUser($run->initiated_by);
            if ($this->option('sync-import')) {
                $service->importReady($run, $actor);
                $this->info('Import completed for run #'.$run->id);
            } else {
                ImportDocumentMigrationDocumentsJob::dispatch($run->id, $actor->id);
                $this->info('Import queued for run #'.$run->id);
            }

            return self::SUCCESS;
        }

        if ($import && ! $this->option('run')) {
            $this->error('--import requires --run=');

            return self::FAILURE;
        }

        $excel = (string) $this->option('excel');
        if ($excel === '' || ! is_file($excel)) {
            $this->error('Provide a readable --excel= path.');

            return self::FAILURE;
        }

        $source = $service->normalizeDriveSource((string) $this->option('source'));
        $drive = (string) ($this->option('drive') ?: match ($source) {
            'google_api' => config('document_migration.google.folder_id'),
            'local' => config('document_migration.local_root'),
            default => config('document_migration.drive_root'),
        });
        $verify = $service->verifyDrive($drive, $source);
        if (! $verify['ok']) {
            $this->error($verify['message']);

            return self::FAILURE;
        }

        $actor = $this->resolveUser($this->option('user') ? (int) $this->option('user') : null);
        $run = $service->dryRun(
            $excel,
            basename($excel),
            $verify['path'],
            $actor,
            $actor->organization_id,
            null,
            null,
            'active',
            null,
            $source
        );

        $summary = $run->summary ?? [];
        $this->info('Dry-run #'.$run->id.' completed.');
        foreach ($summary as $key => $value) {
            if (! is_array($value)) {
                $this->line(str_pad((string) $key, 40).' '.$value);
            }
        }

        if ($dryRun) {
            $this->comment('No documents were imported. Review the admin page, then run with --import --run='.$run->id);
        }

        return self::SUCCESS;
    }

    protected function resolveUser(?int $id): User
    {
        if ($id) {
            return User::query()->findOrFail($id);
        }

        $user = User::query()->whereIn('role', ['Super Administrator', 'Administrator'])->orderBy('id')->first();
        if (! $user) {
            throw new \RuntimeException('No Super Administrator / Administrator user found. Pass --user=');
        }

        return $user;
    }
}
