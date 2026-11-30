<?php

namespace App\Console\Commands;

use App\Services\Payroll\PayrollImportService;
use Illuminate\Console\Command;

class AttachImportedPaystubsCommand extends Command
{
    protected $signature = 'payroll:attach-imported-stubs {--org= : Limit to organization id}';

    protected $description = 'Attach pay stub PDFs from storage/app/payroll-imports/paystubs for imported past payroll rows still missing a stub';

    public function handle(PayrollImportService $import): int
    {
        $org = $this->option('org') !== null && $this->option('org') !== ''
            ? (int) $this->option('org')
            : null;

        $this->info('Linking pending paystubs from '.config('payroll.paystubs_import_root'));
        $res = $import->attachPendingImportedStubs($org, null);

        $this->table(
            ['Scanned', 'Attached', 'File missing', 'No path in events'],
            [[$res['scanned'], $res['attached'], $res['missing_file'], $res['no_path']]]
        );

        return self::SUCCESS;
    }
}
