<?php

namespace App\Services\Payroll;

use App\Models\Client;
use App\Models\Employee;
use App\Models\PayRecord;
use App\Models\PayrollAuditLog;
use App\Models\User;
use App\Services\Payroll\DTO\PayrollPaymentDto;
use App\Services\PayrollRecordWorkflowService;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Shared payroll import engine for Past payroll CSV and (future) API.
 * Writes only to existing PayRecord rows — never a parallel import table.
 *
 * Corrections locked for paystubs.csv:
 * - Never derive employee_tax from gross − net (leave taxes null).
 * - period_key from pay_period_end for compatibility; start/end remain authoritative;
 *   multi-month periods are flagged for review.
 * - external_paycheck_id stored exactly as the CSV provides it (trimmed only).
 * - Match: aw_employee_id → internal id → unique name → problems report (no guess).
 * - pdf_path data\paystubs\… resolves under storage/app/payroll-imports/paystubs\.
 */
class PayrollImportService
{
    public const HISTORY_IMPORTED = 'Imported: paid before Valora';

    public const HISTORY_MANUAL = 'Added by hand: paid outside Valora';

    public const HISTORY_PAYSTUBS = 'Imported: Payroll Relief paystubs';

    public const HISTORY_API = 'Imported: payroll API';

    /** CSV / export prefix that maps onto paystubs_import_root. */
    public const PAYSTUBS_CSV_PREFIX = 'data/paystubs';

    public function __construct(
        protected PayrollRecordWorkflowService $workflow,
    ) {}

    /**
     * Import a JSON array of normalized payment objects (same fields as paystubs.csv).
     *
     * @param  list<array<string, mixed>>  $payments
     * @return array{added:int,skipped:int,problems:list<string>,after_start:int,total:float,rows:int,multi_month:int,format:string}
     */
    public function importFromApiPayments(array $payments, ?int $orgId, ?User $actor, bool $preview): array
    {
        if ($payments === []) {
            throw new \InvalidArgumentException('payments must contain at least one payment.');
        }

        $dtos = [];
        $earlyProblems = [];

        foreach (array_values($payments) as $i => $row) {
            $line = $i + 1;
            if (! is_array($row)) {
                $earlyProblems[] = 'Row '.$line.': payment must be an object';

                continue;
            }

            $built = $this->dtoFromApiRow($row, $orgId, $line);
            if (is_string($built)) {
                $earlyProblems[] = 'Row '.$line.': '.$built;

                continue;
            }
            $dtos[] = $built;
        }

        $res = $this->importPayments($dtos, $orgId, $actor, $preview, 'api');
        $res['problems'] = array_values(array_merge($earlyProblems, $res['problems']));
        $res['rows'] = count($payments);

        return $res;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    public function dtoFromApiRow(array $row, ?int $orgId, int $line): PayrollPaymentDto|string
    {
        $paycheckId = trim((string) ($row['paycheck_id'] ?? $row['external_paycheck_id'] ?? ''));
        $awId = trim((string) ($row['payroll_employee_id'] ?? $row['aw_employee_id'] ?? $row['external_employee_id'] ?? ''));
        $internalId = $row['employee_id'] ?? null;
        $name = trim((string) ($row['employee_name'] ?? $row['caregiver'] ?? $row['name'] ?? ''));

        $gross = $this->money($row['gross'] ?? null);
        if ($gross === null) {
            return 'gross is required';
        }

        $periodStart = $this->parseDate(trim((string) ($row['pay_period_start'] ?? '')));
        $periodEnd = $this->parseDate(trim((string) ($row['pay_period_end'] ?? '')));
        $periodKey = null;
        if (! empty($row['period_key']) || ! empty($row['month'])) {
            $periodKey = $this->parseMonth($row['period_key'] ?? $row['month']);
        }
        if (! $periodKey && $periodEnd) {
            $periodKey = Carbon::parse($periodEnd)->format('Y-m');
        }
        if (! $periodKey && $periodStart) {
            $periodKey = Carbon::parse($periodStart)->format('Y-m');
        }
        if (! $periodKey) {
            return 'pay_period_end, pay_period_start, or period_key/month is required';
        }

        $multiMonth = false;
        if ($periodStart && $periodEnd) {
            $multiMonth = Carbon::parse($periodStart)->format('Y-m') !== Carbon::parse($periodEnd)->format('Y-m');
        }

        $employee = null;
        if ($internalId !== null && $internalId !== '') {
            $employee = Employee::withoutGlobalScopes()
                ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
                ->where('id', (int) $internalId)
                ->first();
            if (! $employee) {
                return 'employee_id '.$internalId.' not found in organization';
            }
        }
        if (! $employee) {
            $employee = $this->matchEmployee($orgId, $name, $awId);
        }

        $hours = $this->money($row['hours'] ?? null);
        $rate = $this->money($row['rate'] ?? null);
        if ($rate === null && $hours && abs($hours) > 0) {
            $rate = round($gross / $hours, 2);
        }

        $paidDate = $this->parseDate(trim((string) ($row['pay_date'] ?? $row['paid_date'] ?? '')));
        $method = $this->mapPaymentMethod(isset($row['payment_method']) || isset($row['pay_method'])
            ? (string) ($row['payment_method'] ?? $row['pay_method'])
            : null);
        $check = trim((string) ($row['check_number'] ?? $row['check'] ?? ''));

        return new PayrollPaymentDto(
            employeeId: $employee?->id,
            externalEmployeeId: $awId !== '' ? $awId : null,
            employeeName: $name !== '' ? $name : ($employee?->name),
            clientId: isset($row['client_id']) && $row['client_id'] !== '' && $row['client_id'] !== null
                ? (int) $row['client_id']
                : null,
            periodKey: $periodKey,
            payPeriodStart: $periodStart,
            payPeriodEnd: $periodEnd,
            multiMonthPeriod: $multiMonth,
            paidDate: $paidDate,
            hours: $hours,
            rate: $rate,
            gross: $gross,
            net: $this->money($row['net'] ?? null),
            payMethod: $method,
            checkNumber: $check !== '' ? $check : null,
            externalPaycheckId: $paycheckId !== '' ? $paycheckId : null,
            earningsDetail: isset($row['earnings_detail']) && trim((string) $row['earnings_detail']) !== ''
                ? trim((string) $row['earnings_detail'])
                : null,
            flags: isset($row['flags']) && trim((string) $row['flags']) !== '' ? trim((string) $row['flags']) : null,
            notes: isset($row['notes']) && trim((string) $row['notes']) !== '' ? trim((string) $row['notes']) : null,
            pdfPath: isset($row['pdf_path']) && trim((string) $row['pdf_path']) !== '' ? trim((string) $row['pdf_path']) : null,
            source: self::HISTORY_API,
            sourceLine: $line,
        );
    }

    /**
     * @return array{added:int,skipped:int,problems:list<string>,after_start:int,total:float,rows:int,multi_month:int,format:string}
     */
    public function importFromUploadedFile(UploadedFile $file, ?int $orgId, ?User $actor, bool $preview): array
    {
        $parsed = $this->parseUploadedFile($file, $orgId);
        $res = $this->importPayments($parsed['dtos'], $orgId, $actor, $preview, $parsed['format']);
        $res['problems'] = array_values(array_merge($parsed['early_problems'], $res['problems']));
        $res['rows'] = $parsed['sheet_row_count'];

        return $res;
    }

    /**
     * Fast stage: store the sheet on disk and inspect headers only.
     * Caregiver matching happens later in chunk requests (keeps the bar moving).
     *
     * @return array{token:string,format:string,filename:string,sheet_row_count:int,payment_count:int,early_problem_count:int,early_problems:list<string>}
     */
    public function stageUploadedFile(UploadedFile $file, ?int $orgId, ?User $actor): array
    {
        $token = (string) Str::uuid();
        $original = $file->getClientOriginalName();
        $ext = strtolower($file->getClientOriginalExtension() ?: 'csv');
        if (! in_array($ext, ['csv', 'txt', 'xlsx', 'xls'], true)) {
            $ext = 'csv';
        }

        $dir = storage_path('app/payroll-imports');
        if (! is_dir($dir) && ! mkdir($dir, 0755, true) && ! is_dir($dir)) {
            throw new \InvalidArgumentException('Could not create import staging directory.');
        }

        $storedName = $token.'.'.$ext;
        $path = $dir.DIRECTORY_SEPARATOR.$storedName;
        // Copy (never move) so PHP temp uploads and Pest fixtures stay intact.
        $source = $file->getRealPath() ?: $file->getPathname();
        if ($source === '' || ! is_file($source) || ! @copy($source, $path)) {
            throw new \InvalidArgumentException('Could not store the uploaded sheet for import.');
        }

        $meta = $this->normalizeStagedSheet($path, $ext);
        Cache::put($this->stageCacheKey($token), [
            'user_id' => $actor?->id,
            'org_id' => $orgId,
            'path' => $meta['path'],
            'ext' => $meta['ext'],
            'format' => $meta['format'],
            'columns' => $meta['columns'],
            'filename' => $original,
            'sheet_row_count' => $meta['sheet_row_count'],
        ], now()->addHours(2));

        return [
            'token' => $token,
            'format' => $meta['format'],
            'filename' => $original,
            'sheet_row_count' => $meta['sheet_row_count'],
            'payment_count' => $meta['sheet_row_count'],
            'early_problem_count' => 0,
            'early_problems' => [],
        ];
    }

    /**
     * Process one chunk: parse + match + preview/import from the staged file.
     *
     * @return array{offset:int,next_offset:int,done:bool,processed:int,payment_count:int,sheet_row_count:int,format:string,preview:bool,added:int,skipped:int,problems:list<string>,after_start:int,total:float,multi_month:int,activities:list<array{stage:string,message:string}>}
     */
    public function processStagedChunk(string $token, int $offset, int $limit, ?User $actor, bool $preview, ?int $orgId): array
    {
        $payload = Cache::get($this->stageCacheKey($token));
        if (! is_array($payload) || empty($payload['path']) || empty($payload['columns']) || empty($payload['format'])) {
            throw new \InvalidArgumentException('Import session expired. Upload the sheet again.');
        }
        if ($actor && isset($payload['user_id']) && (int) $payload['user_id'] !== (int) $actor->id) {
            throw new \InvalidArgumentException('Import session belongs to another user.');
        }
        if ($orgId !== null && array_key_exists('org_id', $payload) && $payload['org_id'] !== null
            && (int) $payload['org_id'] !== (int) $orgId) {
            throw new \InvalidArgumentException('Import session organization mismatch.');
        }

        $resolvedOrg = $orgId ?? $payload['org_id'] ?? null;
        $sheetRows = (int) $payload['sheet_row_count'];
        $limit = max(1, min(200, $limit));
        $offset = max(0, $offset);
        $slice = $this->readCsvDataSlice((string) $payload['path'], $offset, $limit);

        $empIndex = Cache::remember(
            $this->stageCacheKey($token).':emp',
            now()->addHours(2),
            fn () => $this->buildEmployeeIndex($resolvedOrg)
        );
        $clientIndex = null;
        if ($payload['format'] === 'legacy') {
            $clientIndex = Cache::remember(
                $this->stageCacheKey($token).':cli',
                now()->addHours(2),
                fn () => $this->buildClientIndex($resolvedOrg)
            );
        }

        $parsed = $payload['format'] === 'paystubs'
            ? $this->parsePaystubsDataRows($slice, $payload['columns'], $empIndex, $offset)
            : $this->parseLegacyDataRows($slice, $payload['columns'], $empIndex, $clientIndex, $offset);

        $chunk = $this->importPayments(
            $parsed['dtos'],
            $resolvedOrg,
            $actor,
            $preview,
            (string) $payload['format'],
            $empIndex['org_by_id'] ?? []
        );
        $problems = array_values(array_merge($parsed['early_problems'], $chunk['problems']));

        $next = $offset + count($slice);
        $done = $next >= $sheetRows;
        $activities = [[
            'stage' => $preview ? 'preview' : 'import',
            'message' => sprintf(
                'Rows %d–%d of %d: %d %s, %d already on file, %d need a look',
                $sheetRows === 0 ? 0 : $offset + 1,
                $next,
                $sheetRows,
                $chunk['added'],
                $preview ? 'would add' : 'added',
                $chunk['skipped'],
                count($problems)
            ),
        ]];
        foreach (array_slice($problems, 0, 8) as $problem) {
            $activities[] = ['stage' => 'problem', 'message' => $problem];
        }

        if ($done) {
            // Keep the staged file after preview so Import can reuse it; delete after a real import.
            if (! $preview) {
                $this->forgetStagedImport($token, $payload);
            }
            $activities[] = [
                'stage' => 'done',
                'message' => $preview
                    ? 'Preview finished — nothing was saved'
                    : 'Import finished',
            ];
        }

        return [
            'offset' => $offset,
            'next_offset' => $next,
            'done' => $done,
            'processed' => $next,
            'payment_count' => $sheetRows,
            'sheet_row_count' => $sheetRows,
            'format' => (string) $payload['format'],
            'preview' => $preview,
            'added' => $chunk['added'],
            'skipped' => $chunk['skipped'],
            'problems' => $problems,
            'early_problems' => $parsed['early_problems'],
            'after_start' => $chunk['after_start'],
            'total' => $chunk['total'],
            'multi_month' => $chunk['multi_month'],
            'activities' => $activities,
        ];
    }

    protected function stageCacheKey(string $token): string
    {
        return 'payroll_history_import:'.$token;
    }

    /** @param  array<string, mixed>  $payload */
    protected function forgetStagedImport(string $token, array $payload): void
    {
        $key = $this->stageCacheKey($token);
        Cache::forget($key);
        Cache::forget($key.':emp');
        Cache::forget($key.':cli');
        $path = (string) ($payload['path'] ?? '');
        if ($path !== '' && is_file($path)) {
            @unlink($path);
        }
    }

    /**
     * Inspect headers, count rows, convert Excel → CSV once for fast slicing.
     *
     * @return array{path:string,ext:string,format:string,columns:array<string, ?int>,sheet_row_count:int}
     */
    protected function normalizeStagedSheet(string $path, string $ext): array
    {
        if (in_array($ext, ['xlsx', 'xls'], true)) {
            if (! class_exists(\PhpOffice\PhpSpreadsheet\IOFactory::class)) {
                throw new \InvalidArgumentException('Excel support is not available on this server.');
            }
            $rows = \PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getActiveSheet()->toArray(null, true, false, false);
            $csvPath = preg_replace('/\.[^.]+$/', '.csv', $path) ?: ($path.'.csv');
            $fh = fopen($csvPath, 'w');
            if ($fh === false) {
                throw new \InvalidArgumentException('Could not normalize Excel sheet for import.');
            }
            foreach ($rows as $row) {
                if (! is_array($row)) {
                    continue;
                }
                fputcsv($fh, array_map(fn ($c) => (string) ($c ?? ''), $row));
            }
            fclose($fh);
            @unlink($path);
            $path = $csvPath;
            $ext = 'csv';
        }

        $fh = fopen($path, 'r');
        if ($fh === false) {
            throw new \InvalidArgumentException('Could not read the uploaded sheet.');
        }
        $header = fgetcsv($fh);
        if ($header === false) {
            fclose($fh);
            throw new \InvalidArgumentException('The file needs a header row and at least one payment.');
        }
        $head = array_map(fn ($h) => $this->normHeader((string) $h), $header);
        $format = $this->isPaystubsHeader($head) ? 'paystubs' : 'legacy';
        $columns = $format === 'paystubs'
            ? $this->paystubsColumnMap($head)
            : $this->legacyColumnMap($head);

        $count = 0;
        while (($row = fgetcsv($fh)) !== false) {
            if (! is_array($row) || ! array_filter($row, fn ($c) => trim((string) $c) !== '')) {
                continue;
            }
            $count++;
        }
        fclose($fh);

        if ($count < 1) {
            throw new \InvalidArgumentException('The file needs a header row and at least one payment.');
        }

        return [
            'path' => $path,
            'ext' => $ext,
            'format' => $format,
            'columns' => $columns,
            'sheet_row_count' => $count,
        ];
    }

    /** @return list<array<int, string>> */
    protected function readCsvDataSlice(string $path, int $offset, int $limit): array
    {
        $fh = fopen($path, 'r');
        if ($fh === false) {
            throw new \InvalidArgumentException('Import file is missing. Upload the sheet again.');
        }
        fgetcsv($fh); // header
        $skipped = 0;
        while ($skipped < $offset && ($row = fgetcsv($fh)) !== false) {
            if (! is_array($row) || ! array_filter($row, fn ($c) => trim((string) $c) !== '')) {
                continue;
            }
            $skipped++;
        }
        $out = [];
        while (count($out) < $limit && ($row = fgetcsv($fh)) !== false) {
            if (! is_array($row) || ! array_filter($row, fn ($c) => trim((string) $c) !== '')) {
                continue;
            }
            $out[] = array_map(fn ($c) => (string) ($c ?? ''), $row);
        }
        fclose($fh);

        return $out;
    }

    /**
     * @return array{format:string,dtos:list<PayrollPaymentDto>,early_problems:list<string>,sheet_row_count:int}
     */
    public function parseUploadedFile(UploadedFile $file, ?int $orgId): array
    {
        $rows = array_values(array_filter(
            $this->readSheet($file),
            fn ($r) => is_array($r) && array_filter($r, fn ($c) => trim((string) $c) !== '')
        ));
        if (count($rows) < 2) {
            throw new \InvalidArgumentException('The file needs a header row and at least one payment.');
        }

        $head = array_map(fn ($h) => $this->normHeader((string) $h), $rows[0]);
        $empIndex = $this->buildEmployeeIndex($orgId);
        if ($this->isPaystubsHeader($head)) {
            $cols = $this->paystubsColumnMap($head);
            $body = array_slice($rows, 1);
            $parsed = $this->parsePaystubsDataRows($body, $cols, $empIndex, 0);

            return [
                'format' => 'paystubs',
                'dtos' => $parsed['dtos'],
                'early_problems' => $parsed['early_problems'],
                'sheet_row_count' => count($body),
            ];
        }

        $cols = $this->legacyColumnMap($head);
        $body = array_slice($rows, 1);
        $parsed = $this->parseLegacyDataRows($body, $cols, $empIndex, $this->buildClientIndex($orgId), 0);

        return [
            'format' => 'legacy',
            'dtos' => $parsed['dtos'],
            'early_problems' => $parsed['early_problems'],
            'sheet_row_count' => count($body),
        ];
    }

    /** Strip UTF-8 BOM and normalize a header cell. */
    public function normHeader(string $s): string
    {
        return $this->norm(preg_replace('/^\xEF\xBB\xBF/', '', $s) ?? $s);
    }

    /**
     * @param  iterable<PayrollPaymentDto>  $dtos
     * @return array{added:int,skipped:int,problems:list<string>,after_start:int,total:float,rows:int,multi_month:int,format:string}
     */
    /**
     * @param  array<int, int>  $orgByEmployeeId  employee_id => organization_id
     */
    public function importPayments(iterable $dtos, ?int $orgId, ?User $actor, bool $preview, string $format = 'dto', array $orgByEmployeeId = []): array
    {
        $start = app(\App\Services\GlobalSettingsService::class)->valoraStartMonth();
        $res = [
            'added' => 0,
            'skipped' => 0,
            'problems' => [],
            'after_start' => 0,
            'total' => 0.0,
            'rows' => 0,
            'multi_month' => 0,
            'format' => $format,
        ];

        $list = is_array($dtos) ? $dtos : iterator_to_array($dtos, false);
        $paycheckSet = $this->existingPaycheckIdSet($orgId, $list);
        if ($orgByEmployeeId === [] && ! $preview) {
            $ids = [];
            foreach ($list as $dto) {
                if ($dto->employeeId) {
                    $ids[$dto->employeeId] = true;
                }
            }
            if ($ids !== []) {
                $orgByEmployeeId = Employee::withoutGlobalScopes()
                    ->whereIn('id', array_keys($ids))
                    ->pluck('organization_id', 'id')
                    ->map(fn ($v) => (int) $v)
                    ->all();
            }
        }

        foreach ($list as $dto) {
            $res['rows']++;
            $line = $dto->sourceLine > 0 ? $dto->sourceLine : $res['rows'];

            if ($dto->employeeId === null) {
                $label = $dto->employeeName ?: ($dto->externalEmployeeId ?: 'unknown');
                $res['problems'][] = 'Row '.$line.': caregiver "'.$label.'" not found (or more than one match)';

                continue;
            }

            if ($dto->multiMonthPeriod) {
                $res['multi_month']++;
            }

            if ($start && $dto->periodKey >= $start) {
                $res['after_start']++;
            }

            if ($preview) {
                if ($this->alreadyImported($dto, $paycheckSet)) {
                    $res['skipped']++;
                } else {
                    $res['added']++;
                    $res['total'] += $dto->gross;
                }

                continue;
            }

            $out = $this->persistPayment(
                $dto,
                $actor,
                $paycheckSet,
                $orgByEmployeeId[$dto->employeeId] ?? null
            );
            if ($out['ok']) {
                $res['added']++;
                $res['total'] += $dto->gross;
                if ($dto->externalPaycheckId) {
                    $paycheckSet[$dto->externalPaycheckId] = true;
                }
            } elseif (! empty($out['skip'])) {
                $res['skipped']++;
            } else {
                $res['problems'][] = 'Row '.$line.': '.$out['why'];
            }
        }

        $res['total'] = round($res['total'], 2);

        return $res;
    }

    /**
     * @param  array{employee_id:int, client_id:?int, month:string, hours:?float, gross:float, net:?float, paid_date:?string, check:?string, note:?string, pay_method?:?string, rate?:?float, external_paycheck_id?:?string, earnings_detail?:?string, pay_period_start?:?string, pay_period_end?:?string, flags?:?string, pdf_path?:?string, multi_month?:bool}  $d
     * @return array{ok:bool, why?:string, skip?:bool, id?:int}
     */
    public function addPastPayment(array $d, string $source, ?User $u): array
    {
        $e = Employee::withoutGlobalScopes()->find($d['employee_id']);
        if (! $e) {
            return ['ok' => false, 'why' => 'Caregiver not found'];
        }

        $dto = new PayrollPaymentDto(
            employeeId: (int) $e->id,
            externalEmployeeId: null,
            employeeName: $e->name,
            clientId: $d['client_id'] ?? null,
            periodKey: $d['month'],
            payPeriodStart: $d['pay_period_start'] ?? null,
            payPeriodEnd: $d['pay_period_end'] ?? null,
            multiMonthPeriod: (bool) ($d['multi_month'] ?? false),
            paidDate: $d['paid_date'] ?? null,
            hours: isset($d['hours']) && $d['hours'] !== null ? round((float) $d['hours'], 2) : null,
            rate: isset($d['rate']) && $d['rate'] !== null ? round((float) $d['rate'], 2) : null,
            gross: (float) $d['gross'],
            net: isset($d['net']) && $d['net'] !== null ? round((float) $d['net'], 2) : null,
            payMethod: $d['pay_method'] ?? null,
            checkNumber: ($d['check'] ?? '') !== '' ? (string) $d['check'] : null,
            externalPaycheckId: ($d['external_paycheck_id'] ?? '') !== '' ? (string) $d['external_paycheck_id'] : null,
            earningsDetail: $d['earnings_detail'] ?? null,
            flags: $d['flags'] ?? null,
            notes: $d['note'] ?? null,
            pdfPath: $d['pdf_path'] ?? null,
            source: $source,
        );

        return $this->persistPayment($dto, $u);
    }

    public function parseMonth($v): ?string
    {
        if ($v instanceof \DateTimeInterface) {
            return Carbon::instance($v)->format('Y-m');
        }
        $s = trim((string) $v);
        if ($s === '') {
            return null;
        }
        if (is_numeric($s) && (float) $s > 20000 && (float) $s < 80000) {
            return Carbon::create(1899, 12, 30)->addDays((int) $s)->format('Y-m');
        }
        if (preg_match('/^(\d{4})-(\d{1,2})$/', $s, $m)) {
            return $m[2] >= 1 && $m[2] <= 12 ? sprintf('%04d-%02d', $m[1], $m[2]) : null;
        }
        if (preg_match('/^(\d{1,2})\/(\d{4})$/', $s, $m)) {
            return $m[1] >= 1 && $m[1] <= 12 ? sprintf('%04d-%02d', $m[2], $m[1]) : null;
        }
        try {
            $d = Carbon::parse(preg_match('/^[A-Za-z]+\s+\d{4}$/', $s) ? '1 '.$s : $s);

            return $d->year > 2000 ? $d->format('Y-m') : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public function matchEmployee(?int $orgId, string $name, string $externalOrInternalId): ?Employee
    {
        $id = $this->resolveEmployeeId($this->buildEmployeeIndex($orgId), $name, $externalOrInternalId);

        return $id ? Employee::withoutGlobalScopes()->find($id) : null;
    }

    /**
     * One DB load for the whole import — avoids per-row caregiver queries.
     *
     * @return array{by_aw: array<string, int>, by_id: array<int, int>, by_name: array<string, list<int>>, org_by_id: array<int, int>}
     */
    protected function buildEmployeeIndex(?int $orgId): array
    {
        $byAw = [];
        $byId = [];
        $byName = [];
        $orgById = [];

        Employee::withoutGlobalScopes()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->select(['id', 'first_name', 'last_name', 'aw_employee_id', 'organization_id'])
            ->orderBy('id')
            ->chunkById(1000, function ($emps) use (&$byAw, &$byId, &$byName, &$orgById) {
                foreach ($emps as $e) {
                    $id = (int) $e->id;
                    $byId[$id] = $id;
                    $orgById[$id] = (int) $e->organization_id;
                    $aw = trim((string) ($e->aw_employee_id ?? ''));
                    if ($aw !== '') {
                        $byAw[$aw] = $id;
                    }
                    $key = $this->nameKey(($e->first_name ?? '').' '.($e->last_name ?? ''));
                    if ($key !== '') {
                        $byName[$key][] = $id;
                    }
                }
            });

        return [
            'by_aw' => $byAw,
            'by_id' => $byId,
            'by_name' => $byName,
            'org_by_id' => $orgById,
        ];
    }

    /**
     * @return array{by_name: array<string, list<int>>}
     */
    protected function buildClientIndex(?int $orgId): array
    {
        $byName = [];
        Client::withoutGlobalScopes()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->select(['id', 'first_name', 'last_name'])
            ->orderBy('id')
            ->chunkById(1000, function ($clients) use (&$byName) {
                foreach ($clients as $c) {
                    $key = $this->nameKey(($c->first_name ?? '').' '.($c->last_name ?? ''));
                    if ($key !== '') {
                        $byName[$key][] = (int) $c->id;
                    }
                }
            });

        return ['by_name' => $byName];
    }

    /** @param  array{by_aw: array<string, int>, by_id: array<int, int>, by_name: array<string, list<int>>, org_by_id: array<int, int>}  $index */
    protected function resolveEmployeeId(array $index, string $name, string $externalOrInternalId): ?int
    {
        if ($externalOrInternalId !== '') {
            if (isset($index['by_aw'][$externalOrInternalId])) {
                return $index['by_aw'][$externalOrInternalId];
            }
            if (ctype_digit($externalOrInternalId)) {
                $id = (int) $externalOrInternalId;
                if (isset($index['by_id'][$id])) {
                    return $id;
                }
            }
        }

        if ($name === '') {
            return null;
        }

        $hits = $index['by_name'][$this->nameKey($name)] ?? [];

        return count($hits) === 1 ? $hits[0] : null;
    }

    /** @param  array{by_name: array<string, list<int>>}  $index */
    protected function resolveClientId(array $index, string $name): ?int
    {
        if ($name === '') {
            return null;
        }
        $hits = $index['by_name'][$this->nameKey($name)] ?? [];

        return count($hits) === 1 ? $hits[0] : null;
    }

    public function nameKey(string $n): string
    {
        $n = strtolower(trim($n));
        if (str_contains($n, ',')) {
            [$last, $first] = array_map('trim', explode(',', $n, 2));
            $n = $first.' '.$last;
        }
        $parts = array_values(array_filter(preg_split('/\s+/', preg_replace('/[^a-z\s]/', '', $n))));

        return $parts ? $parts[0].'|'.end($parts) : '';
    }

    public function money($v): ?float
    {
        if ($v === null || $v === '') {
            return null;
        }
        $s = str_replace([',', '$', ' '], '', (string) $v);
        if (preg_match('/^\((.*)\)$/', $s, $m)) {
            $s = '-'.$m[1];
        }
        $n = preg_replace('/[^0-9.\-]/', '', $s);

        return $n === '' || $n === '-' || ! is_numeric($n) ? null : round((float) $n, 2);
    }

    public function norm(string $s): string
    {
        return preg_replace('/[^a-z0-9#]/', '', strtolower($s));
    }

    public function readSheet(UploadedFile $file): array
    {
        $ext = strtolower($file->getClientOriginalExtension());
        if (in_array($ext, ['xlsx', 'xls'], true) && class_exists(\PhpOffice\PhpSpreadsheet\IOFactory::class)) {
            $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file->getRealPath())->getActiveSheet();

            return $sheet->toArray(null, true, false, false);
        }
        $rows = [];
        $fh = fopen($file->getRealPath(), 'r');
        while (($row = fgetcsv($fh)) !== false) {
            $rows[] = $row;
        }
        fclose($fh);

        return $rows;
    }

    public function mapPaymentMethod(?string $raw): ?string
    {
        if ($raw === null || trim($raw) === '') {
            return null;
        }
        $s = strtolower(trim($raw));
        if (str_contains($s, 'direct')) {
            return PayRecord::PAY_METHOD_DIRECT_DEPOSIT;
        }
        if (str_contains($s, 'check') || str_contains($s, 'cheque')) {
            return PayRecord::PAY_METHOD_CHECK;
        }
        if (str_contains($s, 'none') || str_contains($s, 'zero')) {
            return PayRecord::PAY_METHOD_NONE;
        }
        if (str_contains($s, 'unknown')) {
            return PayRecord::PAY_METHOD_UNKNOWN;
        }

        return substr(preg_replace('/\s+/', '_', $s), 0, 20);
    }

    /** @param  list<string>  $head normalized headers */
    protected function isPaystubsHeader(array $head): bool
    {
        return in_array('paycheckid', $head, true)
            && (in_array('payrollemployeeid', $head, true) || in_array('employeename', $head, true));
    }

    /** @param  list<string>  $head @return array<string, ?int> */
    protected function paystubsColumnMap(array $head): array
    {
        $col = $this->headerLocator($head);
        $c = [
            'paycheck' => $col(['paycheckid']),
            'aw' => $col(['payrollemployeeid', 'awemployeeid', 'awid']),
            'name' => $col(['employeename', 'caregiver', 'name']),
            'pay_date' => $col(['paydate']),
            'period_start' => $col(['payperiodstart']),
            'period_end' => $col(['payperiodend']),
            'hours' => $col(['hours', 'hrs']),
            'rate' => $col(['rate', 'hourlyrate', 'payrate']),
            'gross' => $col(['gross', 'grosspay']),
            'net' => $col(['net', 'netpay']),
            'method' => $col(['paymentmethod', 'paymethod']),
            'check' => $col(['checknumber', 'check']),
            'earnings' => $col(['earningsdetail', 'earnings']),
            'flags' => $col(['flags']),
            'notes' => $col(['notes']),
            'pdf' => $col(['pdfpath', 'stubpath']),
        ];
        if ($c['paycheck'] === null || ($c['aw'] === null && $c['name'] === null) || $c['gross'] === null) {
            throw new \InvalidArgumentException('paystubs.csv needs paycheck_id, payroll_employee_id or employee_name, and gross.');
        }

        return $c;
    }

    /** @param  list<string>  $head @return array<string, ?int> */
    protected function legacyColumnMap(array $head): array
    {
        $col = $this->headerLocator($head);
        $c = [
            'id' => $col(['employeeid', 'empid', 'awid', 'employee#', 'id']),
            'date' => $col(['paydate', 'paidon', 'datepaid', 'checkdate']),
            'check' => $col(['checknumber', 'check#', 'check']),
            'name' => $col(['caregiver', 'caregivername', 'employeename', 'employee', 'name']),
            'client' => $col(['client', 'clientname', 'patient']),
            'month' => $col(['monthworked', 'workmonth', 'month', 'period', 'servicemonth']),
            'hours' => $col(['hours', 'hrs']),
            'net' => $col(['netpay', 'net']),
            'gross' => $col(['gross', 'grosspay', 'amount', 'total']),
            'method' => $col(['paymentmethod', 'paymethod', 'method']),
        ];
        if ($c['name'] === null && $c['id'] === null) {
            throw new \InvalidArgumentException('No Caregiver / Employee column found.');
        }
        if ($c['month'] === null || $c['gross'] === null) {
            throw new \InvalidArgumentException('Month and Gross (or Amount) columns are required.');
        }

        return $c;
    }

    /**
     * @param  list<array<int, mixed>>  $rows
     * @param  array<string, ?int>  $c
     * @param  array{by_aw: array<string, int>, by_id: array<int, int>, by_name: array<string, list<int>>, org_by_id: array<int, int>}  $empIndex
     * @return array{dtos:list<PayrollPaymentDto>,early_problems:list<string>}
     */
    protected function parsePaystubsDataRows(array $rows, array $c, array $empIndex, int $dataOffset): array
    {
        $dtos = [];
        $earlyProblems = [];

        foreach ($rows as $n => $row) {
            $line = $dataOffset + $n + 2;
            $get = fn (?int $i) => $i !== null ? trim((string) ($row[$i] ?? '')) : '';

            $paycheckId = $get($c['paycheck']);
            $awId = $get($c['aw']);
            $name = $get($c['name']);
            $gross = $this->money($get($c['gross']));
            if ($gross === null) {
                $label = $name !== '' ? $name : ($awId !== '' ? $awId : 'unknown');
                $earlyProblems[] = 'Row '.$line.': no gross amount ('.$label.')';

                continue;
            }

            $periodEnd = $this->parseDate($get($c['period_end']));
            $periodStart = $this->parseDate($get($c['period_start']));
            $periodKey = $periodEnd ? substr($periodEnd, 0, 7) : null;
            if (! $periodKey && $periodStart) {
                $periodKey = substr($periodStart, 0, 7);
            }
            if (! $periodKey) {
                $label = $name !== '' ? $name : ($awId !== '' ? $awId : 'unknown');
                $earlyProblems[] = 'Row '.$line.': pay period not understood ('.$label.')';

                continue;
            }

            $multiMonth = false;
            if ($periodStart && $periodEnd) {
                $multiMonth = substr($periodStart, 0, 7) !== substr($periodEnd, 0, 7);
            }

            $employeeId = $this->resolveEmployeeId($empIndex, $name, $awId);
            $hours = $this->money($get($c['hours']));
            $rate = $this->money($get($c['rate']));
            if ($rate === null && $hours && abs($hours) > 0) {
                $rate = round($gross / $hours, 2);
            }

            $notes = $get($c['notes']);
            if ($paycheckId === '') {
                $notes = trim(($notes ? $notes.' | ' : '').'missing paycheck_id');
            }

            $dtos[] = new PayrollPaymentDto(
                employeeId: $employeeId,
                externalEmployeeId: $awId !== '' ? $awId : null,
                employeeName: $name !== '' ? $name : null,
                clientId: null,
                periodKey: $periodKey,
                payPeriodStart: $periodStart,
                payPeriodEnd: $periodEnd,
                multiMonthPeriod: $multiMonth,
                paidDate: $this->parseDate($get($c['pay_date'])),
                hours: $hours,
                rate: $rate,
                gross: $gross,
                net: $this->money($get($c['net'])),
                payMethod: $this->mapPaymentMethod($get($c['method'])),
                checkNumber: $get($c['check']) !== '' ? $get($c['check']) : null,
                externalPaycheckId: $paycheckId !== '' ? $paycheckId : null,
                earningsDetail: $get($c['earnings']) !== '' ? $get($c['earnings']) : null,
                flags: $get($c['flags']) !== '' ? $get($c['flags']) : null,
                notes: $notes !== '' ? $notes : null,
                pdfPath: $get($c['pdf']) !== '' ? $get($c['pdf']) : null,
                source: self::HISTORY_PAYSTUBS,
                sourceLine: $line,
            );
        }

        return ['dtos' => $dtos, 'early_problems' => $earlyProblems];
    }

    /**
     * @param  list<array<int, mixed>>  $rows
     * @param  array<string, ?int>  $c
     * @param  array{by_aw: array<string, int>, by_id: array<int, int>, by_name: array<string, list<int>>, org_by_id: array<int, int>}  $empIndex
     * @param  array{by_name: array<string, list<int>>}  $clientIndex
     * @return array{dtos:list<PayrollPaymentDto>,early_problems:list<string>}
     */
    protected function parseLegacyDataRows(array $rows, array $c, array $empIndex, array $clientIndex, int $dataOffset): array
    {
        $dtos = [];
        $earlyProblems = [];

        foreach ($rows as $n => $row) {
            $line = $dataOffset + $n + 2;
            $get = fn (?int $i) => $i !== null ? trim((string) ($row[$i] ?? '')) : '';
            $name = $get($c['name']);
            $id = $get($c['id']);
            $employeeId = $this->resolveEmployeeId($empIndex, $name, $id);
            $month = $this->parseMonth($get($c['month']));
            $gross = $this->money($get($c['gross']));

            if (! $month || $gross === null) {
                $label = $name !== '' ? $name : ($id !== '' ? $id : 'unknown');
                $earlyProblems[] = 'Row '.$line.': '.(! $month ? 'month not understood' : 'no gross amount').' ('.$label.')';

                continue;
            }

            $hours = $this->money($get($c['hours']));
            $rate = $hours && abs($hours) > 0 ? round($gross / $hours, 2) : null;

            $dtos[] = new PayrollPaymentDto(
                employeeId: $employeeId,
                externalEmployeeId: $id !== '' ? $id : null,
                employeeName: $name !== '' ? $name : null,
                clientId: $this->resolveClientId($clientIndex, $get($c['client'])),
                periodKey: $month,
                payPeriodStart: null,
                payPeriodEnd: null,
                multiMonthPeriod: false,
                paidDate: $this->parseDate($get($c['date'])),
                hours: $hours,
                rate: $rate,
                gross: $gross,
                net: $this->money($get($c['net'])),
                payMethod: $this->mapPaymentMethod($get($c['method'])),
                checkNumber: $get($c['check']) !== '' ? $get($c['check']) : null,
                externalPaycheckId: null,
                earningsDetail: null,
                flags: null,
                notes: null,
                pdfPath: null,
                source: self::HISTORY_IMPORTED,
                sourceLine: $line,
            );
        }

        return ['dtos' => $dtos, 'early_problems' => $earlyProblems];
    }

    protected function findClient(?int $orgId, string $name): ?Client
    {
        $id = $this->resolveClientId($this->buildClientIndex($orgId), $name);

        return $id ? Client::withoutGlobalScopes()->find($id) : null;
    }

    /** @return \Closure(array<int, string>): (?int) */
    protected function headerLocator(array $head): \Closure
    {
        $used = [];

        return function (array $names) use ($head, &$used): ?int {
            foreach ([true, false] as $exact) {
                foreach ($names as $n) {
                    foreach ($head as $i => $h) {
                        if (isset($used[$i]) || $h === '') {
                            continue;
                        }
                        if ($exact ? $h === $n : str_contains($h, $n)) {
                            $used[$i] = true;

                            return $i;
                        }
                    }
                }
            }

            return null;
        };
    }

    protected function parseDate(string $v): ?string
    {
        if ($v === '') {
            return null;
        }
        // Hot path for Payroll Relief / US sheets (M/D/YYYY or MM/DD/YYYY).
        if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', $v, $m)) {
            $month = (int) $m[1];
            $day = (int) $m[2];
            $year = (int) $m[3];
            if ($month >= 1 && $month <= 12 && $day >= 1 && $day <= 31 && checkdate($month, $day, $year)) {
                return sprintf('%04d-%02d-%02d', $year, $month, $day);
            }

            return null;
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $v, $m)) {
            return $m[1].'-'.$m[2].'-'.$m[3];
        }
        try {
            return Carbon::parse($v)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param  list<PayrollPaymentDto>  $dtos
     * @return array<string, true>
     */
    protected function existingPaycheckIdSet(?int $orgId, array $dtos): array
    {
        $ids = [];
        foreach ($dtos as $dto) {
            if ($dto->externalPaycheckId) {
                $ids[$dto->externalPaycheckId] = true;
            }
        }
        if ($ids === []) {
            return [];
        }

        return PayRecord::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->whereIn('external_paycheck_id', array_keys($ids))
            ->pluck('external_paycheck_id')
            ->flip()
            ->map(fn () => true)
            ->all();
    }

    /** @param  array<string, true>|null  $paycheckSet */
    protected function alreadyImported(PayrollPaymentDto $dto, ?array $paycheckSet = null): bool
    {
        if ($dto->externalPaycheckId) {
            if (is_array($paycheckSet)) {
                return isset($paycheckSet[$dto->externalPaycheckId]);
            }

            return PayRecord::query()
                ->where('employee_id', $dto->employeeId)
                ->where('external_paycheck_id', $dto->externalPaycheckId)
                ->exists();
        }

        return PayRecord::query()
            ->where('employee_id', $dto->employeeId)
            ->where('period_key', $dto->periodKey)
            ->when($dto->clientId, fn ($q) => $q->where('client_id', $dto->clientId), fn ($q) => $q->whereNull('client_id'))
            ->where('record_type', PayRecord::RECORD_EXTERNAL)
            ->whereIn('adjustment_reason', [self::HISTORY_IMPORTED, self::HISTORY_MANUAL, self::HISTORY_PAYSTUBS, self::HISTORY_API])
            ->where('gross', $dto->gross)
            ->exists();
    }

    /**
     * @param  array<string, true>|null  $paycheckSet
     * @return array{ok:bool, why?:string, skip?:bool, id?:int}
     */
    protected function persistPayment(PayrollPaymentDto $dto, ?User $u, ?array $paycheckSet = null, ?int $organizationId = null): array
    {
        $employeeId = (int) $dto->employeeId;
        if (! $organizationId) {
            $e = Employee::withoutGlobalScopes()->find($employeeId);
            if (! $e) {
                return ['ok' => false, 'why' => 'Caregiver not found'];
            }
            $organizationId = (int) $e->organization_id;
        }

        if ($dto->externalPaycheckId) {
            if (is_array($paycheckSet) && isset($paycheckSet[$dto->externalPaycheckId])) {
                return ['ok' => false, 'why' => 'Already recorded', 'skip' => true];
            }
            if (! is_array($paycheckSet)) {
                $existing = PayRecord::query()
                    ->where('organization_id', $organizationId)
                    ->where('external_paycheck_id', $dto->externalPaycheckId)
                    ->first();
                if ($existing) {
                    return ['ok' => false, 'why' => 'Already recorded', 'skip' => true];
                }
            }
        } else {
            $dupe = PayRecord::query()->where('employee_id', $employeeId)->where('period_key', $dto->periodKey)
                ->when($dto->clientId, fn ($q) => $q->where('client_id', $dto->clientId), fn ($q) => $q->whereNull('client_id'))
                ->where('record_type', PayRecord::RECORD_EXTERNAL)
                ->whereIn('adjustment_reason', [self::HISTORY_IMPORTED, self::HISTORY_MANUAL, self::HISTORY_PAYSTUBS, self::HISTORY_API])
                ->where('gross', $dto->gross)->exists();
            if ($dupe) {
                return ['ok' => false, 'why' => 'Already recorded', 'skip' => true];
            }
        }

        $r = PayRecord::create([
            'organization_id' => $organizationId,
            'employee_id' => $employeeId,
            'client_id' => $dto->clientId,
            'period' => Carbon::createFromFormat('!Y-m', $dto->periodKey)->format('F Y'),
            'period_key' => $dto->periodKey,
            'pay_period_start' => $dto->payPeriodStart,
            'pay_period_end' => $dto->payPeriodEnd,
            'record_type' => PayRecord::RECORD_EXTERNAL,
            'adjustment_reason' => $dto->source,
            'external_paycheck_id' => $dto->externalPaycheckId,
            'earnings_detail' => $dto->earningsDetail,
            'service_dates' => ($dto->payPeriodStart && $dto->payPeriodEnd)
                ? $dto->payPeriodStart.'..'.$dto->payPeriodEnd
                : null,
        ]);

        $r->hours = $dto->hours;
        $r->rate = $dto->rate;
        $r->gross = $dto->gross;
        $r->net = $dto->net;
        // Taxes intentionally left null — CSV has no tax breakdown; gross−net is not tax.
        $r->employee_tax = null;
        $r->employer_tax = null;
        $r->pay_method = $dto->payMethod;
        $r->check_number = $dto->checkNumber;
        $r->status = PayRecord::STATUS_PAID;
        $r->paid_date = $dto->paidDate
            ? Carbon::parse($dto->paidDate)
            : $this->defaultPayDate($dto->periodKey);
        $r->locked_at = now();

        $events = $r->lifecycle_events ?? [];
        if ($dto->multiMonthPeriod) {
            $events = $this->workflow->appendLifecycleEvent(
                $events,
                'Review: multi-month pay period '.$dto->payPeriodStart.' .. '.$dto->payPeriodEnd,
                'completed'
            );
        }
        if ($dto->flags) {
            $events = $this->workflow->appendLifecycleEvent($events, 'Flags: '.$dto->flags, 'completed');
        }
        if ($dto->notes) {
            $events = $this->workflow->appendLifecycleEvent($events, 'Note: '.$dto->notes, 'completed');
        }
        if ($dto->pdfPath) {
            $attached = $this->attachPaystubFromCsvPath($r, $dto->pdfPath, $u);
            $events = $this->workflow->appendLifecycleEvent(
                $events,
                $attached
                    ? 'Pay stub attached from import'
                    : 'Stub path (pending attach): '.$dto->pdfPath,
                $attached ? 'completed' : 'pending'
            );
        }
        $r->lifecycle_events = $events;
        $r->saveQuietly();

        if ($u) {
            $this->log(
                $r,
                $u,
                'history_added',
                $dto->source.' · '.$dto->periodKey.' · $'.number_format($dto->gross, 2)
                .($dto->externalPaycheckId ? ' · paycheck '.$dto->externalPaycheckId : '')
                .($dto->multiMonthPeriod ? ' · multi-month' : '')
            );
        }

        return ['ok' => true, 'id' => $r->id];
    }

    /**
     * Map CSV pdf_path (data\paystubs\…) onto the local import folder and copy into payroll/stubs.
     */
    public function attachPaystubFromCsvPath(PayRecord $record, string $csvPath, ?User $actor = null): bool
    {
        $source = $this->resolveLocalPaystubPath($csvPath);
        if (! $source) {
            return false;
        }

        $dir = storage_path('app/'.trim((string) config('payroll.storage_stub_prefix', 'payroll/stubs'), '/'));
        if (! is_dir($dir) && ! mkdir($dir, 0775, true) && ! is_dir($dir)) {
            return false;
        }

        $ext = strtolower(pathinfo($source, PATHINFO_EXTENSION) ?: 'pdf');
        $name = 'stub-'.$record->id.'-'.now()->format('YmdHis').'-'.Str::lower(Str::random(4)).'.'.$ext;
        $dest = $dir.DIRECTORY_SEPARATOR.$name;
        if (! @copy($source, $dest)) {
            return false;
        }

        $record->stub_path = trim((string) config('payroll.storage_stub_prefix', 'payroll/stubs'), '/').'/'.$name;
        if ($actor) {
            $this->log($record, $actor, 'stub_saved', basename($source).' ← '.$csvPath);
        }

        return true;
    }

    /**
     * Resolve CSV pdf_path to an absolute file under payroll-imports/paystubs.
     *
     * Example CSV: data\paystubs\AHMED, SAQIA__5756435\2026-03-02_xxx%2Byyy.pdf
     * On disk exports often keep encoding: …/2026-03-02_xxx%2Byyy.pdf
     * Also try decoded: …/2026-03-02_xxx+yyy.pdf
     */
    public function resolveLocalPaystubPath(?string $csvPath): ?string
    {
        if ($csvPath === null || trim($csvPath) === '') {
            return null;
        }

        $normalized = str_replace('\\', '/', trim($csvPath));
        $normalized = ltrim($normalized, '/');
        $prefix = self::PAYSTUBS_CSV_PREFIX.'/';
        if (str_starts_with(strtolower($normalized), $prefix)) {
            $normalized = substr($normalized, strlen($prefix));
        } elseif (str_starts_with(strtolower($normalized), 'data/paystubs')) {
            $normalized = ltrim(substr($normalized, strlen('data/paystubs')), '/');
        }

        if ($normalized === '') {
            return null;
        }

        $root = rtrim((string) config('payroll.paystubs_import_root', storage_path('app/payroll-imports/paystubs')), DIRECTORY_SEPARATOR.'\\/');
        $candidates = [];

        // Prefer as-exported encoded names first (common for unzipped Payroll Relief packs).
        $candidates[] = $root.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $normalized);

        $decodedParts = array_map(
            static fn (string $part) => rawurldecode($part),
            explode('/', $normalized)
        );
        $candidates[] = $root.DIRECTORY_SEPARATOR.implode(DIRECTORY_SEPARATOR, $decodedParts);
        $candidates[] = $root.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, rawurldecode($normalized));

        foreach (array_unique($candidates) as $path) {
            if (is_file($path)) {
                return $path;
            }
        }

        return null;
    }

    /**
     * Attach stubs for already-imported paystubs rows that still have a pending pdf_path.
     *
     * @return array{scanned:int,attached:int,missing_file:int,no_path:int}
     */
    public function attachPendingImportedStubs(?int $orgId, ?User $actor = null): array
    {
        $res = ['scanned' => 0, 'attached' => 0, 'missing_file' => 0, 'no_path' => 0];

        PayRecord::query()
            ->where('record_type', PayRecord::RECORD_EXTERNAL)
            ->where('adjustment_reason', self::HISTORY_PAYSTUBS)
            ->whereNull('stub_path')
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->orderBy('id')
            ->chunkById(100, function ($rows) use (&$res, $actor) {
                foreach ($rows as $r) {
                    $res['scanned']++;
                    $csvPath = $this->pendingStubPathFromEvents($r);
                    if (! $csvPath) {
                        $res['no_path']++;

                        continue;
                    }
                    if (! $this->attachPaystubFromCsvPath($r, $csvPath, $actor)) {
                        $res['missing_file']++;

                        continue;
                    }

                    $events = $r->lifecycle_events ?? [];
                    foreach ($events as $i => $e) {
                        $label = is_array($e) ? (string) ($e['label'] ?? '') : (string) $e;
                        if (stripos($label, 'Stub path (pending attach)') !== false) {
                            if (is_array($e)) {
                                $events[$i]['label'] = 'Pay stub attached from import';
                                $events[$i]['state'] = 'completed';
                            } else {
                                $events[$i] = 'Pay stub attached from import';
                            }
                        }
                    }
                    $r->lifecycle_events = $events;
                    $r->saveQuietly();
                    $res['attached']++;
                }
            });

        return $res;
    }

    protected function pendingStubPathFromEvents(PayRecord $r): ?string
    {
        foreach ($r->lifecycle_events ?? [] as $e) {
            $label = is_array($e) ? (string) ($e['label'] ?? '') : (string) $e;
            if (preg_match('/Stub path \(pending attach\):\s*(.+)$/i', $label, $m)) {
                return trim($m[1]);
            }
        }

        return null;
    }

    protected function defaultPayDate(string $periodKey): Carbon
    {
        $d = Carbon::createFromFormat('!Y-m', $periodKey)->addMonthNoOverflow()->startOfMonth();
        while ($d->dayOfWeek !== Carbon::FRIDAY) {
            $d->addDay();
        }

        return $d->addDays(7);
    }

    protected function log(?PayRecord $r, User $u, string $action, ?string $detail = null, ?int $orgId = null): void
    {
        try {
            PayrollAuditLog::create([
                'organization_id' => $r?->organization_id ?? $orgId ?? $u->organization_id ?? 1,
                'pay_record_id' => $r?->id,
                'actor_name' => $u->name,
                'actor_role' => method_exists($u, 'getRoleNames') ? (string) $u->getRoleNames()->first() : null,
                'action' => $action,
                'detail' => $detail,
                'occurred_at' => now(),
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
