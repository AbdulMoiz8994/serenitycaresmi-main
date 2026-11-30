<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Increment 3 + 4 of the Authorization-tab feature:
 *   - "Log update" free-text note action (calls to the worker / insurer when
 *     email isn't possible) -> logged as a ClientRequest (Note / STATUS_MANUAL).
 *   - "Prior Authorization activity" panel that lists every request and note for
 *     the client, newest first. Because it lives on the universal Authorization
 *     tab it is automatically shown in the patient chart too.
 *
 * Adds route clients.log-auth-update, ClientController::logAuthUpdate, and a
 * panel + modal in authorization.blade (inserted before the Reassessment panel).
 */
class AuthActivityLogSeeder extends Seeder
{
    private int $applied = 0;

    private array $missed = [];

    public function run(): void
    {
        $base = base_path();

        // ---- 1. route -------------------------------------------------------
        $rt = $base.'/routes/web.php';
        $rc = file_get_contents($rt);
        if (strpos($rc, 'clients.log-auth-update') === false) {
            $anchor = "->name('clients.request-prior-auth')->whereNumber('id')->middleware('permission:edit_clients');";
            $new = $anchor."\n    Route::post('/clients/{id}/log-auth-update', [\\App\\Http\\Controllers\\ClientController::class, 'logAuthUpdate'])->name('clients.log-auth-update')->whereNumber('id')->middleware('permission:edit_clients');";
            $rc = $this->rep($rc, $anchor, $new);
            file_put_contents($rt, $rc);
        } else {
            $this->info('route already present');
        }

        // ---- 2. controller --------------------------------------------------
        $ctl = $base.'/app/Http/Controllers/ClientController.php';
        $cc = file_get_contents($ctl);
        if (strpos($cc, 'function logAuthUpdate') === false) {
            $anchor = '    public function requestPriorAuthEmail($id, Request $request)';
            $method = <<<'PHP'
    public function logAuthUpdate($id, Request $request)
    {
        $client = Client::withoutGlobalScopes()->findOrFail($id);
        $this->authorize('update', $client);

        $validated = $request->validate([
            'note' => ['required', 'string', 'max:2000'],
        ]);

        $name = trim(($client->first_name ?? '').' '.($client->last_name ?? ''));

        \App\Models\ClientRequest::create([
            'organization_id' => $client->organization_id,
            'client_id' => $client->id,
            'template' => 'Note',
            'method' => 'Manual',
            'status' => \App\Models\ClientRequest::STATUS_MANUAL,
            'sent_at' => now(),
            'sent_by' => $request->user()?->id,
            'notes' => $validated['note'],
        ]);

        return back()->with('success', "Update logged to {$name}'s Prior Authorization activity.");
    }


PHP;
            $cc = $this->rep($cc, $anchor, $method.$anchor);
            file_put_contents($ctl, $cc);
        } else {
            $this->info('controller method already present');
        }

        // ---- 3. blade -------------------------------------------------------
        $ab = $base.'/resources/views/pages/clients/tabs/authorization.blade.php';
        $a = file_get_contents($ab);

        // 3a. Alpine state
        $a = $this->rep($a, 'paOpen: false }', 'paOpen: false, paLogOpen: false }');

        // 3b. panel + modal before the Reassessment panel
        if (strpos($a, 'Prior Authorization activity') === false) {
            $hPos = strpos($a, '<h3 class="text-base font-bold text-[#0f172a]">Reassessment</h3>');
            $panelPos = $hPos !== false ? strrpos(substr($a, 0, $hPos), '<x-ui.panel>') : false;
            if ($panelPos !== false) {
                $block = $this->activityBlock();
                $a = substr($a, 0, $panelPos).$block."\n\n        ".substr($a, $panelPos);
                $this->applied++;
                $this->info('activity panel inserted');
            } else {
                $this->missed[] = 'activity panel (Reassessment anchor not found)';
            }
        } else {
            $this->info('activity panel already present');
        }

        file_put_contents($ab, $a);

        $this->report();
    }

    private function activityBlock(): string
    {
        return <<<'BLADE'
@php
            $paActivity = \App\Models\ClientRequest::where('client_id', $client->id)->orderByDesc('created_at')->get();
            $paTypeLabels = [
                'PriorAuthRequest' => 'Prior authorization request',
                'TimeTaskRequest' => 'Time & Task sheet request',
                'Reassessment' => 'Reassessment request',
                'MedicalNeeds' => 'Medical needs form',
                'Response' => 'Payer response',
                'Note' => 'Note / call log',
            ];
        @endphp
        <x-ui.panel>
            <div class="flex items-center justify-between mb-1">
                <h3 class="text-base font-bold text-[#0f172a]">Prior Authorization activity</h3>
                <button type="button" @click="paLogOpen = true" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-[12px] font-semibold text-[#2563eb] border border-[#c7d7ee] rounded-lg hover:bg-[#f3f8ff] transition">
                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14M5 12h14"/></svg>
                    Log update
                </button>
            </div>
            <p class="text-xs text-[#64748b] mb-4">Every request and call note for this client — synced to the chart. Use <b>Log update</b> when you phone the worker or insurer instead of emailing.</p>
            @forelse($paActivity as $req)
                @php $by = $req->sent_by ? optional(\App\Models\User::find($req->sent_by))->name : null; @endphp
                <div class="flex gap-3 py-3 border-t border-[#eef2f9] first:border-t-0">
                    <div class="mt-1 w-2 h-2 rounded-full shrink-0 {{ $req->status === \App\Models\ClientRequest::STATUS_MANUAL ? 'bg-[#8b5cf6]' : ($req->status === \App\Models\ClientRequest::STATUS_SENT ? 'bg-[#16a34a]' : 'bg-[#cbd5e1]') }}"></div>
                    <div class="flex-1 min-w-0">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-sm font-semibold text-[#0f172a]">{{ $paTypeLabels[$req->template] ?? ucfirst($req->template ?? 'Update') }}</span>
                            <span class="text-[11px] text-[#94a3b8] whitespace-nowrap">{{ optional($req->created_at)->format('M j, Y · g:i A') }}</span>
                        </div>
                        @if($req->notes)<p class="text-[13px] text-[#475569] mt-0.5 leading-relaxed">{{ $req->notes }}</p>@endif
                        @if($req->response_note)<p class="text-[13px] text-[#166534] mt-1 leading-relaxed"><b>Response:</b> {{ $req->response_note }}</p>@endif
                        <div class="text-[11px] text-[#94a3b8] mt-1">@if($req->recipient_email){{ $req->recipient_email }} · @endif{{ $by ? 'by '.$by : '' }}</div>
                    </div>
                </div>
            @empty
                <p class="text-sm text-[#94a3b8] italic py-4 text-center">No prior-authorization activity logged yet. Use <b>Request Prior Authorization</b> or <b>Log update</b> to start the trail.</p>
            @endforelse
        </x-ui.panel>

        <template x-teleport="body">
            <div x-show="paLogOpen" x-cloak class="fixed inset-0 z-[999999] flex items-center justify-center p-4">
                <div class="fixed inset-0 bg-black/40 backdrop-blur-sm" @click="paLogOpen = false"></div>
                <div class="relative bg-white rounded-2xl shadow-2xl w-full max-w-lg" @click.stop>
                    <div class="flex items-center justify-between px-6 py-5 border-b border-[#eef2f9]">
                        <h3 class="text-base font-bold text-[#0f172a]">Log an update</h3>
                        <button type="button" @click="paLogOpen = false" class="text-[#94a3b8] hover:text-[#475569] text-xl leading-none">&times;</button>
                    </div>
                    <form method="POST" action="{{ route('clients.log-auth-update', $client->id) }}">
                        @csrf
                        <div class="px-6 py-5 space-y-4">
                            <div>
                                <label class="block text-[11px] font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">Update / note</label>
                                <textarea name="note" rows="5" required maxlength="2000" placeholder="e.g. Called Blue Cross Complete — left a message on the PA line; following up Thursday." class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white outline-none focus:border-[#2563eb] leading-relaxed"></textarea>
                            </div>
                            <p class="text-[11px] text-[#94a3b8]">Saved to this client's Prior Authorization activity log. Use it for calls to the worker or insurer when email isn't possible.</p>
                        </div>
                        <div class="flex items-center justify-end gap-3 px-6 py-4 border-t border-[#eef2f9] bg-white">
                            <button type="button" @click="paLogOpen = false" class="px-4 py-2 text-sm font-semibold text-[#475569] border border-[#e2e8f0] rounded-[9px] hover:bg-gray-50 transition">Cancel</button>
                            <button type="submit" class="px-5 py-2 text-sm font-semibold text-white rounded-[9px] transition shadow-sm bg-[#2563eb] hover:bg-[#1d4ed8]">Save to log</button>
                        </div>
                    </form>
                </div>
            </div>
        </template>
BLADE;
    }

    private function rep(string $haystack, string $search, string $replace): string
    {
        if (strpos($haystack, $search) !== false) {
            $this->applied++;

            return str_replace($search, $replace, $haystack);
        }
        $this->missed[] = substr($search, 0, 55);

        return $haystack;
    }

    private function info(string $m): void
    {
        $this->command?->info($m);
    }

    private function report(): void
    {
        $this->command?->info("Applied {$this->applied} change(s).");
        if ($this->missed) {
            $this->command?->warn('MISSED '.count($this->missed).':');
            foreach ($this->missed as $m) {
                $this->command?->warn('   - '.$m);
            }
        }
    }
}
