<?php

namespace App\Services\Billing;

use App\Models\BankConnection;
use App\Models\BankTransaction;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;

/**
 * Bank feed for the Deposits tab (and, later, the Accounting tab).
 *
 *  - Statement import: Bank of America CSV (Date, Description, Amount, …) or any
 *    CSV with date / description / amount (or debit + credit) columns.
 *  - Plaid: read-only link to the Bank of America account (all deposits and
 *    withdrawals). Needs PLAID_CLIENT_ID / PLAID_SECRET / PLAID_ENV in .env.
 *
 * Nothing here marks a payment received — that is always Ali's click.
 */
class BankFeedService
{
    // ---------------- Statement import ----------------

    /** @return array{imported: int, skipped: int, message: string} */
    public function importStatement(UploadedFile $file, ?int $orgId, ?string $account = null): array
    {
        $rows = [];
        if (($h = fopen($file->getRealPath(), 'r')) !== false) {
            while (($d = fgetcsv($h)) !== false) {
                $rows[] = $d;
            }
            fclose($h);
        }

        // Bank of America CSVs start with a summary block; find the real header.
        $headerIdx = null;
        foreach ($rows as $i => $r) {
            $norm = array_map(fn ($c) => strtolower(trim((string) $c)), $r);
            if (in_array('date', $norm, true) || in_array('posted date', $norm, true) || in_array('posting date', $norm, true)) {
                if (array_filter($norm, fn ($c) => str_contains($c, 'amount') || in_array($c, ['debit', 'credit'], true))) {
                    $headerIdx = $i;
                    break;
                }
            }
        }
        if ($headerIdx === null) {
            return ['imported' => 0, 'skipped' => 0, 'message' => 'Couldn\'t find the Date / Description / Amount columns. Download the statement as CSV from Bank of America and try again.'];
        }

        $header = array_map(fn ($c) => strtolower(trim((string) $c)), $rows[$headerIdx]);
        $find = function (array $names) use ($header) {
            foreach ($names as $n) {
                foreach ($header as $i => $h) {
                    if ($h === $n || str_contains($h, $n)) {
                        return $i;
                    }
                }
            }

            return null;
        };
        $cDate = $find(['posted date', 'posting date', 'date']);
        $cDesc = $find(['description', 'payee', 'memo']);
        $cAmt = $find(['amount']);
        $cDebit = $find(['debit']);
        $cCredit = $find(['credit']);

        $imported = 0;
        $skipped = 0;
        foreach (array_slice($rows, $headerIdx + 1) as $n => $r) {
            $date = $cDate !== null ? trim((string) ($r[$cDate] ?? '')) : '';
            if ($date === '') {
                continue;
            }
            try {
                $posted = Carbon::parse($date)->toDateString();
            } catch (\Throwable) {
                continue;
            }
            $amount = $cAmt !== null ? $this->money($r[$cAmt] ?? null) : null;
            if ($amount === null && ($cDebit !== null || $cCredit !== null)) {
                $credit = $this->money($r[$cCredit] ?? null) ?? 0;
                $debit = $this->money($r[$cDebit] ?? null) ?? 0;
                $amount = $credit - abs($debit);
            }
            if ($amount === null) {
                continue;
            }
            $desc = $cDesc !== null ? trim((string) ($r[$cDesc] ?? '')) : '';
            $ext = 'imp:'.sha1($posted.'|'.number_format($amount, 2, '.', '').'|'.$desc.'|'.$n);

            $exists = BankTransaction::query()
                ->where('organization_id', $orgId)->where('source', 'import')
                ->where(fn ($q) => $q->where('external_id', $ext)
                    ->orWhere(fn ($q2) => $q2->where('posted_on', $posted)->where('amount', $amount)->where('description', $desc)))
                ->exists();
            if ($exists) {
                $skipped++;

                continue;
            }

            BankTransaction::create([
                'organization_id' => $orgId,
                'source' => 'import',
                'external_id' => $ext,
                'account_name' => $account ?: 'Bank of America',
                'posted_on' => $posted,
                'amount' => round($amount, 2),
                'description' => mb_substr($desc, 0, 500),
                'status' => 'unmatched',
            ]);
            $imported++;
        }

        return [
            'imported' => $imported,
            'skipped' => $skipped,
            'message' => 'Imported '.$imported.' bank transaction'.($imported === 1 ? '' : 's').($skipped ? ' ('.$skipped.' already on file)' : '').'. Matching deposits now show next to their checks.',
        ];
    }

    // ---------------- Plaid ----------------

    public function plaidConfigured(): bool
    {
        return filled(config('services.plaid.client_id')) && filled(config('services.plaid.secret'));
    }

    protected function plaidUrl(string $path): string
    {
        $env = config('services.plaid.env', 'sandbox');
        $host = match ($env) { 'production' => 'https://production.plaid.com', 'development' => 'https://development.plaid.com', default => 'https://sandbox.plaid.com' };

        return $host.$path;
    }

    protected function plaidPost(string $path, array $body): array
    {
        $res = Http::acceptJson()->timeout(30)->post($this->plaidUrl($path), array_merge([
            'client_id' => config('services.plaid.client_id'),
            'secret' => config('services.plaid.secret'),
        ], $body));

        if (! $res->successful()) {
            $err = $res->json('error_message') ?: ('HTTP '.$res->status());
            throw new \RuntimeException('Plaid: '.$err);
        }

        return $res->json();
    }

    public function createLinkToken(int $userId): string
    {
        $data = $this->plaidPost('/link/token/create', [
            'user' => ['client_user_id' => (string) $userId],
            'client_name' => 'VELORA',
            'products' => ['transactions'],
            'country_codes' => ['US'],
            'language' => 'en',
        ]);

        return (string) $data['link_token'];
    }

    public function exchangePublicToken(string $publicToken, ?int $orgId, ?int $userId, ?string $institution): BankConnection
    {
        $data = $this->plaidPost('/item/public_token/exchange', ['public_token' => $publicToken]);

        return BankConnection::create([
            'organization_id' => $orgId,
            'provider' => 'plaid',
            'institution' => $institution ?: 'Bank of America',
            'item_id' => $data['item_id'] ?? null,
            'access_token' => $data['access_token'],
            'status' => 'active',
            'created_by' => $userId,
        ]);
    }

    /** Pull new / changed transactions with /transactions/sync. */
    public function syncPlaid(BankConnection $conn): array
    {
        $added = 0;
        $cursor = $conn->sync_cursor;
        $accounts = [];
        do {
            $data = $this->plaidPost('/transactions/sync', array_filter([
                'access_token' => $conn->access_token,
                'cursor' => $cursor,
                'count' => 500,
            ]));
            foreach ($data['accounts'] ?? [] as $acc) {
                $accounts[$acc['account_id']] = trim(($acc['name'] ?? 'Account').' ···'.($acc['mask'] ?? ''));
            }
            foreach (array_merge($data['added'] ?? [], $data['modified'] ?? []) as $t) {
                BankTransaction::updateOrCreate(
                    ['organization_id' => $conn->organization_id, 'source' => 'plaid', 'external_id' => $t['transaction_id']],
                    [
                        'bank_connection_id' => $conn->id,
                        'account_name' => $accounts[$t['account_id']] ?? null,
                        'posted_on' => $t['date'],
                        // Plaid: positive = money out. We store + deposit / - withdrawal.
                        'amount' => round(-1 * (float) $t['amount'], 2),
                        'description' => mb_substr((string) ($t['name'] ?? $t['merchant_name'] ?? ''), 0, 500),
                        'category' => $t['personal_finance_category']['primary'] ?? null,
                    ]
                );
                $added++;
            }
            foreach ($data['removed'] ?? [] as $t) {
                // Reversed by the bank: keep the row for the record, just mark it.
                BankTransaction::query()->where('source', 'plaid')->where('external_id', $t['transaction_id'])
                    ->where('status', 'unmatched')->update(['status' => 'removed']);
            }
            $cursor = $data['next_cursor'] ?? $cursor;
        } while (! empty($data['has_more']));

        $conn->sync_cursor = $cursor;
        $conn->last_synced_at = now();
        $conn->save();

        return ['synced' => $added, 'message' => 'Synced '.$added.' transaction'.($added === 1 ? '' : 's').' from '.$conn->institution.'.'];
    }

    private function money($v): ?float
    {
        if ($v === null || trim((string) $v) === '') {
            return null;
        }
        $neg = str_contains((string) $v, '(');
        $v = preg_replace('/[^0-9.\-]/', '', (string) $v);
        if ($v === '' || $v === '-') {
            return null;
        }

        return $neg ? -abs((float) $v) : (float) $v;
    }
}
