{{--
  Shared e-sign send modal (Forms fill/edit + chart packet).
  Alpine parent must provide:
    esignOpen, esignChoice, esignPrimaryEntered, esignSecondary, esignAlsoPrimary,
    esignProvider, primaryEmail, esignError, confirmEsignSend(), showEsignProvider (bool)
  Does NOT close on outside click.
--}}
<div
    x-show="esignOpen"
    x-cloak
    class="fixed inset-0 z-[99999] flex items-center justify-center p-4"
    role="dialog"
    aria-modal="true"
    aria-labelledby="esign-send-title"
>
    <div class="absolute inset-0 bg-[#C94A9A]/45 backdrop-blur-[2px]" aria-hidden="true"></div>

    <div
        class="relative w-full max-w-md rounded-2xl border border-[#E3EAE6] bg-white shadow-2xl overflow-hidden"
        @click.stop
    >
        <div class="bg-[#C94A9A] px-5 py-4 text-white">
            <p class="text-[11px] font-semibold uppercase tracking-wide text-[#DFEEE9]">Serenity Cares e-signature</p>
            <h2 id="esign-send-title" class="text-[18px] font-bold mt-0.5">Where should we send it?</h2>
            <p class="text-[12px] text-[#C6E7DF] mt-1">Use the primary email on file, enter one if missing, or send to a secondary address.</p>
        </div>

        <div class="p-5 space-y-4">
            <label
                class="flex gap-3 rounded-xl border p-3 cursor-pointer transition"
                :class="esignChoice === 'primary' ? 'border-[#C94A9A] bg-[#DFEEE9]' : 'border-[#E3EAE6] bg-white'"
                @click="esignChoice = 'primary'"
            >
                <input
                    type="radio"
                    class="mt-1 text-[#C94A9A] focus:ring-[#C94A9A]"
                    name="esign_choice_ui"
                    value="primary"
                    x-model="esignChoice"
                >
                <span class="min-w-0 flex-1">
                    <span class="block text-[13px] font-semibold text-[#122420]">Primary email</span>
                    <template x-if="primaryEmail">
                        <span class="block text-[12px] text-[#54655F] mt-0.5 break-all" x-text="primaryEmail"></span>
                    </template>
                    <template x-if="!primaryEmail">
                        <span class="block text-[12px] text-[#54655F] mt-0.5">
                            No primary on file — enter one below. It will be saved on this record.
                        </span>
                        <input
                            type="email"
                            x-show="esignChoice === 'primary'"
                            x-cloak
                            x-model="esignPrimaryEntered"
                            @click.stop
                            placeholder="primary@example.com"
                            class="mt-2 w-full rounded-lg border border-[#E3EAE6] px-3 py-2 text-[13px] focus:outline-none focus:ring-2 focus:ring-[#C94A9A]/35"
                        >
                    </template>
                </span>
            </label>

            <label
                class="flex gap-3 rounded-xl border p-3 cursor-pointer transition"
                :class="esignChoice === 'secondary' ? 'border-[#C94A9A] bg-[#DFEEE9]' : 'border-[#E3EAE6] bg-white'"
                @click="esignChoice = 'secondary'"
            >
                <input
                    type="radio"
                    class="mt-1 text-[#C94A9A] focus:ring-[#C94A9A]"
                    name="esign_choice_ui"
                    value="secondary"
                    x-model="esignChoice"
                >
                <span class="min-w-0 flex-1">
                    <span class="block text-[13px] font-semibold text-[#122420]">Secondary email</span>
                    <span class="block text-[12px] text-[#54655F] mt-0.5">Send to a different address for this request.</span>
                    <input
                        type="email"
                        x-show="esignChoice === 'secondary'"
                        x-cloak
                        x-model="esignSecondary"
                        @click.stop
                        placeholder="name@example.com"
                        class="mt-2 w-full rounded-lg border border-[#E3EAE6] px-3 py-2 text-[13px] focus:outline-none focus:ring-2 focus:ring-[#C94A9A]/35"
                    >
                    <label
                        x-show="esignChoice === 'secondary' && (primaryEmail || esignPrimaryEntered)"
                        x-cloak
                        class="mt-2 flex items-center gap-2 text-[12px] text-[#54655F]"
                        @click.stop
                    >
                        <input type="checkbox" class="rounded border-[#E3EAE6] text-[#C94A9A] focus:ring-[#C94A9A]" x-model="esignAlsoPrimary">
                        Also send to primary
                        <span x-text="primaryEmail || esignPrimaryEntered"></span>
                    </label>
                </span>
            </label>

            <div x-show="showEsignProvider !== false" x-cloak>
                <label class="block text-[12px] font-semibold text-[#54655F] mb-1">E-sign provider</label>
                <select
                    x-model="esignProvider"
                    class="w-full rounded-lg border border-[#E3EAE6] px-3 py-2 text-[13px] focus:outline-none focus:ring-2 focus:ring-[#C94A9A]/35"
                >
                    <option value="auto">Auto (Serenity Cares email + DocuSign if configured)</option>
                    <option value="serenitycaresmi">Serenity Cares only</option>
                    <option value="docusign">DocuSign only</option>
                </select>
            </div>

            <p x-show="esignError" x-cloak class="text-[12px] font-semibold text-[#BC443B]" x-text="esignError"></p>
        </div>

        <div class="flex items-center justify-end gap-2 px-5 py-4 border-t border-[#E3EAE6] bg-[#F5F8F6]">
            <button
                type="button"
                class="inline-flex items-center px-4 py-2 rounded-xl border border-[#E3EAE6] bg-white text-[13px] font-semibold text-[#122420] hover:bg-[#EEF3F0]"
                @click="esignOpen = false; esignError = ''"
            >
                Cancel
            </button>
            <button
                type="button"
                class="inline-flex items-center px-4 py-2.5 rounded-xl bg-[#C94A9A] hover:bg-[#0B5E50] text-white text-[13px] font-semibold"
                @click="confirmEsignSend()"
            >
                Send e-signature
            </button>
        </div>
    </div>
</div>
