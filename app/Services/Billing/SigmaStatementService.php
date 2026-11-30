<?php

namespace App\Services\Billing;

use App\Models\SigmaStatement;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Stores Sigma remittance PDFs (Checks/EFT advice).
 *
 * The PDF is an approval statement for humans / deposit matching — it is NOT
 * parsed to post payments. Line-level posting always comes from CSV/Excel/JSON.
 */
class SigmaStatementService
{
    /**
     * @param  array{document_id?: ?string, check_eft_no?: ?string, check_eft_date?: ?string, check_eft_amount?: ?float|string, source?: string, meta?: array}  $attrs
     */
    public function store(UploadedFile $file, ?int $orgId, ?User $user = null, array $attrs = []): SigmaStatement
    {
        $hint = $this->hintsFromFilename($file->getClientOriginalName());
        $documentId = $this->clean($attrs['document_id'] ?? null);
        $checkEftNo = $this->clean($attrs['check_eft_no'] ?? null) ?: $hint['check_eft_no'];
        $amount = $this->money($attrs['check_eft_amount'] ?? null) ?? $hint['check_eft_amount'];
        $date = $this->date($attrs['check_eft_date'] ?? null) ?? $hint['check_eft_date'];

        $dir = 'sigma-statements/'.($orgId ?: 'global');
        $safeName = now()->format('Y-m-d_His').'_'.preg_replace('/[^A-Za-z0-9._-]+/', '_', $file->getClientOriginalName());
        $path = Storage::disk('local')->putFileAs($dir, $file, $safeName);

        return SigmaStatement::create([
            'organization_id' => $orgId,
            'document_id' => $documentId,
            'check_eft_no' => $checkEftNo,
            'check_eft_date' => $date,
            'check_eft_amount' => $amount,
            'original_name' => $file->getClientOriginalName(),
            'disk' => 'local',
            'path' => $path,
            'mime' => $file->getMimeType() ?: 'application/pdf',
            'size' => $file->getSize() ?: null,
            'uploaded_by' => $user?->id,
            'source' => $attrs['source'] ?? 'api',
            'meta' => array_merge($hint['meta'] ?? [], $attrs['meta'] ?? []),
        ]);
    }

    /**
     * Filename pattern from Sigma downloads: YYYY-MM-DD_<digits>_<amount>.pdf
     * e.g. 2026-09-04_9016772973_1734.26.pdf
     *
     * @return array{check_eft_no: ?string, check_eft_date: ?string, check_eft_amount: ?float, meta: array}
     */
    public function hintsFromFilename(string $filename): array
    {
        $base = pathinfo($filename, PATHINFO_FILENAME);
        $out = [
            'check_eft_no' => null,
            'check_eft_date' => null,
            'check_eft_amount' => null,
            'meta' => ['filename' => $filename],
        ];

        if (preg_match('/^(\d{4}-\d{2}-\d{2})_(\d+)_(\d+(?:\.\d+)?)$/', $base, $m)) {
            $out['check_eft_date'] = $m[1];
            $out['check_eft_no'] = $m[2];
            $out['check_eft_amount'] = (float) $m[3];
            $out['meta']['parsed_from_filename'] = true;
        }

        return $out;
    }

    /**
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator
     */
    public function listForOrg(?int $orgId, int $perPage = 25)
    {
        return SigmaStatement::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    protected function clean(mixed $v): ?string
    {
        if ($v === null) {
            return null;
        }
        $s = trim((string) $v);

        return $s === '' ? null : $s;
    }

    protected function money(mixed $v): ?float
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (is_numeric($v)) {
            return (float) $v;
        }
        $s = preg_replace('/[^0-9.\-]/', '', (string) $v);

        return $s === '' ? null : (float) $s;
    }

    protected function date(mixed $v): ?string
    {
        if ($v === null || trim((string) $v) === '') {
            return null;
        }
        try {
            return Carbon::parse((string) $v)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }
}
