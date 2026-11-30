<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Add inline "Record payment / EOB" directly on the Billing & Claims list, so a
 * coordinator can post a payment and upload an EOB without opening the claim.
 *
 * Uses the EXISTING record-eob endpoint (paid_amount required + optional
 * payment_date, payer_reference, adjustment/denial, eob_document file). A small
 * "+ Payment / EOB" button on each row dispatches a window event; one Alpine
 * modal listens, prefills the outstanding amount, and POSTs multipart to the
 * claim's record-eob route.
 *
 * Anchored + idempotent; backs the view up to .bak-inlinepay.
 */
class BillingInlinePaymentSeeder extends Seeder
{
    public function run(): void
    {
        $view = base_path('resources/views/pages/billing-claims-audit/index.blade.php');
        if (! is_file($view)) {
            $this->command?->warn('BillingInlinePayment skipped: view missing.');

            return;
        }
        $src = file_get_contents($view);
        $bak = $view.'.bak-inlinepay';
        if (! is_file($bak)) {
            file_put_contents($bak, $src);
        }

        // Per-row trigger button, prepended before the View PDF / View claim link.
        $button = <<<'HTML'
<button type="button" onclick="window.dispatchEvent(new CustomEvent('billing-pay',{detail:{action:'{{ route('billing-claims-audit.record-eob', $claim) }}',claimNo:'{{ $claim->claim_number ?? '#'.$claim->id }}',amount:'{{ $claim->balance_amount ?: $claim->total_amount }}'}}))" class="text-[12px] font-semibold text-[#059669] hover:underline mr-3">+ Payment / EOB</button>
                                @if($claim->hasDownloadablePdf())
HTML;

        // Single modal, injected before @endsection.
        $modal = <<<'HTML'
{{-- Inline record-payment / EOB modal → posts to the existing record-eob endpoint --}}
<div x-data="{ open:false, action:'', claimNo:'', amount:'' }"
     @billing-pay.window="open=true; action=$event.detail.action; claimNo=$event.detail.claimNo; amount=$event.detail.amount"
     x-show="open" x-cloak
     @keydown.escape.window="open=false" @click.self="open=false"
     class="fixed inset-0 z-[999] flex items-start justify-center p-4 pt-16 bg-gray-900/50 backdrop-blur-sm">
    <form :action="action" method="POST" enctype="multipart/form-data"
          class="w-full max-w-md bg-white rounded-2xl shadow-2xl p-6 space-y-4">
        @csrf
        <div class="flex items-center justify-between">
            <h3 class="text-[16px] font-bold text-[#0f172a]">Record payment / EOB</h3>
            <button type="button" @click="open=false" class="text-gray-400 hover:text-gray-600 text-2xl leading-none">&times;</button>
        </div>
        <p class="text-[12px] text-[#64748b]">Claim <span class="font-semibold text-[#334155]" x-text="claimNo"></span></p>
        <div>
            <label class="block text-[12px] font-semibold text-[#334155] mb-1">Payment amount <span class="text-red-500">*</span></label>
            <input type="number" step="0.01" min="0" name="paid_amount" x-model="amount" required
                   class="w-full border border-[#cbd5e1] rounded-lg px-3 py-2 text-[13px] focus:outline-none focus:border-[#2563eb]">
        </div>
        <div class="grid grid-cols-2 gap-3">
            <div>
                <label class="block text-[12px] font-semibold text-[#334155] mb-1">Payment date</label>
                <input type="date" name="payment_date"
                       class="w-full border border-[#cbd5e1] rounded-lg px-3 py-2 text-[13px] focus:outline-none focus:border-[#2563eb]">
            </div>
            <div>
                <label class="block text-[12px] font-semibold text-[#334155] mb-1">Payer reference</label>
                <input type="text" name="payer_reference" placeholder="EFT / check #"
                       class="w-full border border-[#cbd5e1] rounded-lg px-3 py-2 text-[13px] focus:outline-none focus:border-[#2563eb]">
            </div>
        </div>
        <div>
            <label class="block text-[12px] font-semibold text-[#334155] mb-1">EOB / remittance (PDF or image)</label>
            <input type="file" name="eob_document" accept=".pdf,.jpg,.jpeg,.png"
                   class="w-full text-[12px] text-[#64748b] file:mr-3 file:py-1.5 file:px-3 file:rounded-md file:border-0 file:bg-[#eff6ff] file:text-[#2563eb] file:font-semibold">
        </div>
        <details class="text-[12px]">
            <summary class="cursor-pointer font-semibold text-[#64748b] select-none">Adjustment / denial (optional)</summary>
            <div class="grid grid-cols-2 gap-3 mt-2">
                <input type="number" step="0.01" min="0" name="adjustment_amount" placeholder="Adjustment $"
                       class="border border-[#cbd5e1] rounded-lg px-3 py-2 text-[13px]">
                <input type="number" step="0.01" min="0" name="denial_amount" placeholder="Denial $"
                       class="border border-[#cbd5e1] rounded-lg px-3 py-2 text-[13px]">
            </div>
            <input type="text" name="adjustment_reason" placeholder="Adjustment / denial reason"
                   class="w-full border border-[#cbd5e1] rounded-lg px-3 py-2 text-[13px] mt-2">
        </details>
        <div class="flex justify-end gap-2 pt-1">
            <button type="button" @click="open=false" class="px-4 py-2 rounded-lg border border-[#e2e8f0] text-[#475569] text-[13px] font-semibold hover:bg-[#f8fafc]">Cancel</button>
            <button type="submit" class="px-4 py-2 rounded-lg bg-[#2563eb] text-white text-[13px] font-semibold hover:bg-[#1d4ed8]">Record payment</button>
        </div>
    </form>
</div>
@endsection
HTML;

        $map = [
            '@if($claim->hasDownloadablePdf())' => $button,
            '@endsection' => $modal,
        ];

        $applied = 0;
        $missed = [];
        foreach ($map as $search => $replace) {
            if (strpos($src, $search) !== false) {
                $src = str_replace($search, $replace, $src);
                $applied++;
            } else {
                $missed[] = substr($search, 0, 34);
            }
        }
        file_put_contents($view, $src);

        $msg = "BillingInlinePayment — {$applied}/".count($map).' applied';
        if ($missed) {
            $msg .= ' (MISSED: '.implode(' | ', $missed).')';
        }
        $this->command?->info($msg);
    }
}
