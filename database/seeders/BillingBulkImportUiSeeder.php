<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Wires up the bulk Sigma / EOB importer UI:
 *   - routes/web.php: register POST billing-claims-audit.bulk-import
 *   - index.blade.php: an "Import Sigma / EOB" button in the header, an upload
 *     modal that posts to the endpoint, and a flash banner for the result.
 *
 * Anchored + idempotent; backs each file up to .bak-bulkui.
 */
class BillingBulkImportUiSeeder extends Seeder
{
    public function run(): void
    {
        // ---- route ------------------------------------------------------
        $routeAnchor = "->name('billing-claims-audit.record-eob')->middleware('permission:edit_billing_claims_audit');";
        $routeReplace = <<<'PHP'
->name('billing-claims-audit.record-eob')->middleware('permission:edit_billing_claims_audit');
Route::post('/billing-claims-audit-bulk-import', [\App\Http\Controllers\BillingBulkImportController::class, 'store'])->name('billing-claims-audit.bulk-import')->middleware('permission:edit_billing_claims_audit');
PHP;

        $ra = $this->patch(base_path('routes/web.php'), [$routeAnchor => $routeReplace]);
        $this->command?->info("Route — {$ra} applied");

        // ---- view: button ----------------------------------------------
        $buttonAnchor = "<a href=\"{{ route('billing-claims-audit.aging', ['period' => \$period->format('Y-m')]) }}\"";
        $button = <<<'HTML'
<button type="button" onclick="window.dispatchEvent(new CustomEvent('sigma-import'))"
                       class="inline-flex items-center gap-1.5 px-4 py-2 text-[12px] font-semibold text-white bg-[#2563eb] rounded-xl hover:bg-[#1d4ed8] transition">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 16V4m0 0L8 8m4-4l4 4M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2"/></svg>
                        Import Sigma / EOB
                    </button>
                    <a href="{{ route('billing-claims-audit.aging', ['period' => $period->format('Y-m')]) }}"
HTML;

        // ---- view: modal + flash ---------------------------------------
        $modal = <<<'HTML'
{{-- Bulk Sigma / EOB import result banner --}}
@if(session('success') || session('error'))
    <div x-data="{ show:true }" x-show="show" x-init="setTimeout(() => show=false, 12000)" x-cloak
         class="fixed top-4 left-1/2 -translate-x-1/2 z-[1000] max-w-2xl w-[92%] {{ session('error') ? 'bg-[#dc2626]' : 'bg-[#059669]' }} text-white rounded-xl shadow-2xl px-4 py-3 text-[13px] font-medium flex items-start gap-3">
        <svg class="w-5 h-5 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
        <span class="flex-1">{{ session('success') ?? session('error') }}</span>
        <button type="button" @click="show=false" class="text-white/80 hover:text-white text-lg leading-none">&times;</button>
    </div>
@endif

{{-- Bulk Sigma / EOB import modal --}}
<div x-data="{ open:false }" @sigma-import.window="open=true" x-show="open" x-cloak
     @keydown.escape.window="open=false" @click.self="open=false"
     class="fixed inset-0 z-[999] flex items-start justify-center p-4 pt-16 bg-gray-900/50 backdrop-blur-sm">
    <form action="{{ route('billing-claims-audit.bulk-import') }}" method="POST" enctype="multipart/form-data"
          class="w-full max-w-lg bg-white rounded-2xl shadow-2xl p-6 space-y-4">
        @csrf
        <div class="flex items-center justify-between">
            <h3 class="text-[16px] font-bold text-[#0f172a]">Import Sigma / EOB (bulk)</h3>
            <button type="button" @click="open=false" class="text-gray-400 hover:text-gray-600 text-2xl leading-none">&times;</button>
        </div>
        <p class="text-[12.5px] text-[#64748b] leading-relaxed">Upload a Sigma remittance export (CSV or Excel) or an EOB. The AI reads each row, matches it to the right claim <span class="font-semibold text-[#334155]">across all months</span> — by claim number, or client&nbsp;+&nbsp;amount — and posts the payment. PDFs are accepted and simulated.</p>
        <div class="rounded-xl border-2 border-dashed border-[#cbd5e1] px-4 py-6 text-center bg-[#f8fafc]">
            <input type="file" name="report" required accept=".csv,.txt,.xlsx,.xls,.pdf"
                   class="w-full text-[12px] text-[#64748b] file:mr-3 file:py-1.5 file:px-3 file:rounded-md file:border-0 file:bg-[#eff6ff] file:text-[#2563eb] file:font-semibold">
            <p class="text-[11px] text-[#94a3b8] mt-2">CSV, Excel, or PDF · up to 20 MB · columns like Client, Amount, Claim #, Service Month, Reference</p>
        </div>
        <div class="flex justify-end gap-2 pt-1">
            <button type="button" @click="open=false" class="px-4 py-2 rounded-lg border border-[#e2e8f0] text-[#475569] text-[13px] font-semibold hover:bg-[#f8fafc]">Cancel</button>
            <button type="submit" class="px-4 py-2 rounded-lg bg-[#2563eb] text-white text-[13px] font-semibold hover:bg-[#1d4ed8]">Parse &amp; post payments</button>
        </div>
    </form>
</div>
@endsection
HTML;

        $va = $this->patch(base_path('resources/views/pages/billing-claims-audit/index.blade.php'), [
            $buttonAnchor => $button,
            '@endsection' => $modal,
        ]);
        $this->command?->info("View — {$va} applied");
    }

    /**
     * @param  array<string,string>  $map
     */
    private function patch(string $file, array $map): int
    {
        if (! is_file($file)) {
            $this->command?->warn('MISSING: '.$file);

            return 0;
        }
        $src = file_get_contents($file);
        $bak = $file.'.bak-bulkui';
        if (! is_file($bak)) {
            file_put_contents($bak, $src);
        }
        $applied = 0;
        foreach ($map as $search => $replace) {
            if (strpos($src, $search) !== false) {
                $src = str_replace($search, $replace, $src);
                $applied++;
            } else {
                $this->command?->warn('  anchor MISSED: '.substr($search, 0, 40));
            }
        }
        file_put_contents($file, $src);

        return $applied;
    }
}
