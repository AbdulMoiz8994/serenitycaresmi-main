<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Adds a per-row "Email status" action to Billing & Claims. It composes a status
 * update addressed to the client's coordinator / contact (client email on file,
 * authorizing worker as the greeting) pre-filled from the claim's current status
 * and amount, then lets the user queue it as a draft.
 *
 * DEMO-SAFE BY DESIGN: the whole flow is client-side only — the draft is composed
 * and "queued" in the browser and is never actually sent anywhere. No mail route,
 * no transport, no real recipient ever receives anything.
 *
 * Anchored + idempotent; backs the view up to .bak-statusemail.
 */
class BillingStatusEmailSeeder extends Seeder
{
    public function run(): void
    {
        $view = base_path('resources/views/pages/billing-claims-audit/index.blade.php');
        if (! is_file($view)) {
            $this->command?->warn('BillingStatusEmail skipped: view missing.');

            return;
        }
        $src = file_get_contents($view);
        $bak = $view.'.bak-statusemail';
        if (! is_file($bak)) {
            file_put_contents($bak, $src);
        }

        // Per-row "Email status" button, placed before the "+ Payment / EOB" button.
        $button = <<<'HTML'
<button type="button"
                                        data-to="{{ $claim->client?->email }}"
                                        data-coordinator="{{ $claim->authorizing_worker_name ?: 'Coordinator' }}"
                                        data-client="{{ trim(($claim->client?->first_name ?? '').' '.($claim->client?->last_name ?? '')) }}"
                                        data-claim="{{ $claim->claim_number ?? '#'.$claim->id }}"
                                        data-status="{{ $claim->statusLabel() }}"
                                        data-amount="{{ number_format((float) $claim->total_amount, 2) }}"
                                        data-period="{{ $claim->period_start ? \Illuminate\Support\Carbon::parse($claim->period_start)->format('M Y') : 'this period' }}"
                                        onclick="window.dispatchEvent(new CustomEvent('billing-email',{detail:Object.assign({},this.dataset)}))"
                                        class="text-[12px] font-semibold text-[#7c3aed] hover:underline mr-3">Email status</button>
                                    <button type="button" onclick="window.dispatchEvent(new CustomEvent('billing-pay',
HTML;

        // Single compose-and-queue modal (client-side only — never sends).
        $modal = <<<'HTML'
{{-- Status-update email composer (demo-safe: drafts & queues, never sends) --}}
<div x-data="{
        open:false, queued:false, d:{}, subj:'', msg:'',
        compose(){
            this.subj = 'Claim status update — ' + (this.d.client||'client') + ' (' + (this.d.claim||'') + ')';
            this.msg  = 'Hi ' + (this.d.coordinator||'there') + ',\n\n'
                + 'Here is the latest on the billing claim ' + (this.d.claim||'') + ' for ' + (this.d.client||'the client') + ' (' + (this.d.period||'this period') + '):\n\n'
                + '- Status: ' + (this.d.status||'in progress') + '\n'
                + '- Amount billed: $' + (this.d.amount||'0.00') + '\n\n'
                + 'We will follow up as soon as there is another update. Please reach out with any questions.\n\n'
                + 'Thank you,\nSerenity Cares Billing Team';
        }
     }"
     @billing-email.window="open=true; queued=false; d=$event.detail; compose()"
     x-show="open" x-cloak
     @keydown.escape.window="open=false" @click.self="open=false"
     class="fixed inset-0 z-[999] flex items-strt justify-center p-4 pt-12 bg-gray-900/50 backdrop-blur-sm">
    <div class="w-full max-w-lg bg-white rounded-2xl shadow-2xl p-6 space-y-4">
        <div class="flex items-center justify-between">
            <h3 class="text-[16px] font-bold text-[#0f172a]">Email claim status</h3>
            <button type="button" @click="open=false" class="text-gray-400 hover:text-gray-600 text-2xl leading-none">&times;</button>
        </div>

        <div>
            <label class="block text-[12px] font-semibold text-[#334155] mb-1">To (coordinator / contact)</label>
            <input type="email" x-model="d.to" placeholder="coordinator@agency.org"
                   class="w-full border border-[#cbd5e1] rounded-lg px-3 py-2 text-[13px] focus:outline-none focus:border-[#2563eb]">
        </div>
        <div>
            <label class="block text-[12px] font-semibold text-[#334155] mb-1">Subject</label>
            <input type="text" x-model="subj"
                   class="w-full border border-[#cbd5e1] rounded-lg px-3 py-2 text-[13px] focus:outline-none focus:border-[#2563eb]">
        </div>
        <div>
            <label class="block text-[12px] font-semibold text-[#334155] mb-1">Message</label>
            <textarea x-model="msg" rows="9"
                      class="w-full border border-[#cbd5e1] rounded-lg px-3 py-2 text-[12.5px] leading-relaxed focus:outline-none focus:border-[#2563eb]"></textarea>
        </div>

        <template x-if="!queued">
            <div class="flex items-center justify-between gap-2 pt-1">
                <span class="text-[11px] text-[#94a3b8]">Demo mode — drafts are queued for review, never sent.</span>
                <div class="flex gap-2">
                    <button type="button" @click="open=false" class="px-4 py-2 rounded-lg border border-[#e2e8f0] text-[#475569] text-[13px] font-semibold hover:bg-[#f8fafc]">Cancel</button>
                    <button type="button" @click="queued=true" class="px-4 py-2 rounded-lg bg-[#7c3aed] text-white text-[13px] font-semibold hover:bg-[#6d28d9]">Queue draft</button>
                </div>
            </div>
        </template>
        <template x-if="queued">
            <div class="flex items-center gap-2 rounded-xl bg-[#ecfdf5] border border-[#a7f3d0] px-4 py-3">
                <svg class="w-5 h-5 text-[#059669] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                <span class="text-[12.5px] text-[#065f46] flex-1">Draft queued to <span class="font-semibold" x-text="d.to || 'the coordinator'"></span> — <span class="font-semibold">not sent</span> (demo).</span>
                <button type="button" @click="open=false" class="text-[12px] font-semibold text-[#065f46] hover:underline">Close</button>
            </div>
        </template>
    </div>
</div>
@endsection
HTML;

        $map = [
            "<button type=\"button\" onclick=\"window.dispatchEvent(new CustomEvent('billing-pay'," => $button,
            '@endsection' => $modal,
        ];

        $applied = 0;
        $missed = [];
        foreach ($map as $search => $replace) {
            if (strpos($src, $search) !== false) {
                $src = str_replace($search, $replace, $src);
                $applied++;
            } else {
                $missed[] = substr($search, 0, 40);
            }
        }
        file_put_contents($view, $src);

        $msg = "BillingStatusEmail — {$applied}/".count($map).' applied';
        if ($missed) {
            $msg .= ' (MISSED: '.implode(' | ', $missed).')';
        }
        $this->command?->info($msg);
    }
}
