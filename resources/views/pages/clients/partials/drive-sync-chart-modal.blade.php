{{-- Review-first Sync from Drive on the client chart. --}}
@php
    $chartDriveSync = $driveSync ?? [];
@endphp
<style>
.cds-bar-shimmer{
    background: linear-gradient(90deg, transparent 0%, rgba(255,255,255,.55) 45%, transparent 90%);
    background-size: 45% 100%;
    animation: cdsShimmer 1.4s ease-in-out infinite;
}
@keyframes cdsShimmer{
    0%{ background-position: -40% 0; }
    100%{ background-position: 140% 0; }
}
</style>
<div x-data="clientChartDriveSync(@js($client->id), @js($chartDriveSync))"
     @open-chart-drive-sync.window="openSync()">
    <div x-show="syncOpen" x-cloak
         class="fixed inset-0 z-[80] flex items-end sm:items-center justify-center p-0 sm:p-4 overflow-y-auto"
         style="background:rgba(15,23,42,.45)"
         @keydown.escape.window="if (syncOpen && canDismiss()) dismissSyncUi()">
        <div class="w-full sm:max-w-2xl sm:my-auto max-h-[100dvh] flex flex-col rounded-t-2xl sm:rounded-2xl bg-white border border-[#e2e8f0] shadow-xl overflow-hidden"
             :class="(step === 'assign' && !syncDocs.length) ? 'sm:max-h-none' : 'sm:max-h-[min(92dvh,44rem)]'"
             @click.outside="if (canDismiss()) dismissSyncUi()">
            <div class="shrink-0 px-4 sm:px-5 py-3.5 sm:py-4 border-b border-[#eef2f9] flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <h2 class="text-[16px] font-black text-[#0f172a] m-0">Sync from Drive</h2>
                    <p class="text-[13px] text-[#64748b] mt-1 mb-0" x-show="step === 'options'">
                        Find PDFs for this client<span x-show="syncIncludeCaregivers"> and caregivers</span>, review them, then choose what fills the chart.
                    </p>
                    <p class="text-[13px] text-[#64748b] mt-1 mb-0" x-show="step === 'discover'" x-cloak>
                        Mapping Drive folders — please wait
                    </p>
                    <p class="text-[13px] text-[#64748b] mt-1 mb-0" x-show="step === 'assign' && syncDocs.length" x-cloak>
                        Scan ready — choose Profile, Demographics, and Documents, then Apply
                    </p>
                    <p class="text-[13px] text-[#64748b] mt-1 mb-0" x-show="step === 'assign' && !syncDocs.length" x-cloak>
                        Search finished — nothing to apply for this chart
                    </p>
                    <p class="text-[13px] text-[#64748b] mt-1 mb-0" x-show="step === 'applying'" x-cloak>
                        Applying your selection — review below while import runs
                    </p>
                    <p class="text-[13px] text-[#64748b] mt-1 mb-0" x-show="step === 'done'" x-cloak>
                        Applied. Review the PDFs below, then open the chart / Documents tab.
                    </p>
                </div>
                <button type="button" class="shrink-0 text-[#94a3b8] hover:text-[#0f172a] text-xl leading-none p-1"
                        @click="dismissSyncUi()"
                        :disabled="!canDismiss()"
                        aria-label="Close">&times;</button>
            </div>

            {{-- Options --}}
            <div class="flex-1 min-h-0 overflow-y-auto overscroll-contain px-4 sm:px-5 py-4 space-y-4" x-show="step === 'options'">
                <div>
                    <div class="text-[11px] font-extrabold uppercase tracking-wide text-[#64748b] mb-2">Pull PDFs from</div>
                    <div class="flex flex-col gap-2">
                        <label class="flex items-start gap-2.5 p-3 rounded-xl border cursor-pointer"
                               :class="syncSource === 'google_api' ? 'border-[#E569B6] bg-[#f0fdfa]' : 'border-[#e2e8f0] bg-white'">
                            <input type="radio" value="google_api" x-model="syncSource" class="mt-1 shrink-0" style="accent-color:#E569B6" :disabled="!syncCfg.googleConfigured">
                            <span class="min-w-0">
                                <span class="block text-[13px] font-bold text-[#0f172a]">Google Drive (API)</span>
                                <span class="block text-[12px] text-[#64748b]">Search the shared Drive tree for matching folders.</span>
                            </span>
                        </label>
                        <label class="flex items-start gap-2.5 p-3 rounded-xl border cursor-pointer"
                               :class="syncSource === 'desktop' ? 'border-[#E569B6] bg-[#f0fdfa]' : 'border-[#e2e8f0] bg-white'">
                            <input type="radio" value="desktop" x-model="syncSource" class="mt-1 shrink-0" style="accent-color:#E569B6">
                            <span class="min-w-0">
                                <span class="block text-[13px] font-bold text-[#0f172a]">Google Drive for Desktop</span>
                                <span class="block text-[12px] text-[#64748b]">Local mounted path on this machine.</span>
                            </span>
                        </label>
                        <label class="flex items-start gap-2.5 p-3 rounded-xl border cursor-pointer"
                               :class="syncSource === 'local' ? 'border-[#E569B6] bg-[#f0fdfa]' : 'border-[#e2e8f0] bg-white'">
                            <input type="radio" value="local" x-model="syncSource" class="mt-1 shrink-0" style="accent-color:#E569B6">
                            <span class="min-w-0">
                                <span class="block text-[13px] font-bold text-[#0f172a]">Local folder</span>
                                <span class="block text-[12px] text-[#64748b]">Server directory / extracted ZIP of PDFs.</span>
                            </span>
                        </label>
                    </div>
                </div>

                <label class="flex items-start gap-2.5 cursor-pointer">
                    <input type="checkbox" x-model="syncIncludeCaregivers" class="mt-1 shrink-0" style="accent-color:#E569B6">
                    <span class="min-w-0">
                        <span class="block text-[13px] font-bold text-[#0f172a]">Include caregivers</span>
                        <span class="block text-[12px] text-[#64748b]">Also match assigned caregivers’ folders and forms.</span>
                    </span>
                </label>

                <div>
                    <div class="text-[11px] font-extrabold uppercase tracking-wide text-[#64748b] mb-2">Chart fields</div>
                    <div class="flex flex-col gap-2">
                        <label class="flex items-start gap-2.5 p-3 rounded-xl border cursor-pointer"
                               :class="syncApplyMode === 'fill_empty' ? 'border-[#E569B6] bg-[#f0fdfa]' : 'border-[#e2e8f0]'">
                            <input type="radio" value="fill_empty" x-model="syncApplyMode" class="mt-1 shrink-0" style="accent-color:#E569B6">
                            <span class="min-w-0">
                                <span class="block text-[13px] font-bold text-[#0f172a]">Fill empty fields only</span>
                                <span class="block text-[12px] text-[#64748b]">Recommended. Leaves existing chart values alone when they differ.</span>
                            </span>
                        </label>
                        <label class="flex items-start gap-2.5 p-3 rounded-xl border cursor-pointer"
                               :class="syncApplyMode === 'overwrite' ? 'border-[#E569B6] bg-[#f0fdfa]' : 'border-[#e2e8f0]'">
                            <input type="radio" value="overwrite" x-model="syncApplyMode" class="mt-1 shrink-0" style="accent-color:#E569B6">
                            <span class="min-w-0">
                                <span class="block text-[13px] font-bold text-[#0f172a]">Fill empty + overwrite conflicts</span>
                                <span class="block text-[12px] text-[#64748b]">Replace chart values that disagree with the PDF.</span>
                            </span>
                        </label>
                    </div>
                </div>

                <label x-show="syncSource === 'google_api'" class="flex items-start gap-2.5 cursor-pointer">
                    <input type="checkbox" x-model="syncForceReindex" class="mt-1 shrink-0" style="accent-color:#E569B6">
                    <span class="min-w-0">
                        <span class="block text-[13px] font-bold text-[#0f172a]">Re-index Drive</span>
                        <span class="block text-[12px] text-[#64748b]">Ignore the cached folder index (slower). Use after Drive folders changed.</span>
                    </span>
                </label>

                <p x-show="syncError" x-text="syncError" class="text-[13px] font-semibold text-[#991b1b] m-0"></p>
            </div>

            {{-- Discover / assign / applying --}}
            <div class="px-4 sm:px-5 py-4 space-y-4"
                 :class="(step === 'assign' && !syncDocs.length)
                    ? 'overflow-visible flex-none'
                    : 'flex-1 min-h-0 overflow-y-auto overscroll-contain'"
                 x-show="step === 'discover' || step === 'assign' || step === 'applying'" x-cloak>
                {{-- Discover: strong “in progress — wait” banner --}}
                <div x-show="step === 'discover'" x-cloak
                     class="rounded-2xl border-2 border-[#99f6e4] bg-gradient-to-br from-[#f0fdfa] via-white to-[#ecfeff] px-4 py-4 space-y-3 shadow-sm">
                    <div class="flex items-start gap-3">
                        <div class="shrink-0 relative h-11 w-11 rounded-xl bg-[#ccfbf1] border border-[#99f6e4] grid place-items-center text-[#0f766e]">
                            <svg class="h-6 w-6 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"/>
                                <path class="opacity-90" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.4 0 0 5.4 0 12h4z"/>
                            </svg>
                            <span class="absolute -top-1 -right-1 flex h-3 w-3">
                                <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-[#14b8a6] opacity-60"></span>
                                <span class="relative inline-flex rounded-full h-3 w-3 bg-[#0f766e]"></span>
                            </span>
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="inline-flex items-center gap-1.5 rounded-full bg-[#0f766e] text-white px-2.5 py-0.5 text-[11px] font-black uppercase tracking-wide">
                                    <span class="h-1.5 w-1.5 rounded-full bg-[#5eead4] animate-pulse"></span>
                                    In progress
                                </span>
                                <span class="text-[12px] font-bold text-[#0f766e]" x-text="(syncProgress.progress_percent || 0) + '%'"></span>
                            </div>
                            <div class="mt-1.5 text-[14px] font-black text-[#0f172a] leading-snug"
                                 x-text="syncStopping ? 'Stopping… finishing current Drive step' : (syncProgress.progress_message || 'Matching people to Drive folders…')"></div>
                            <p class="mt-1 mb-0 text-[12px] text-[#475569] leading-snug">
                                Please wait — do not select PDFs yet. Selection unlocks when mapping finishes.
                            </p>
                        </div>
                        <div class="flex items-center gap-2 shrink-0">
                            <button type="button"
                                    class="text-[12px] font-bold border rounded-lg px-3 py-1.5 text-[#b45309] border-[#fde68a] bg-[#fffbeb] disabled:opacity-60"
                                    @click="stopSync()"
                                    x-show="!syncStopping">Stop</button>
                            <button type="button"
                                    class="text-[12px] font-bold border rounded-lg px-3 py-1.5 text-[#991b1b] border-[#fecaca] bg-[#fef2f2]"
                                    @click="forceStopSync()"
                                    x-show="syncStopping">Force close</button>
                        </div>
                    </div>

                    <div class="relative h-2.5 rounded-full bg-[#ccfbf1] overflow-hidden">
                        <div class="absolute inset-y-0 left-0 bg-[#E569B6] transition-all duration-500 ease-out rounded-full"
                             :style="'width:' + discoverBarPercent() + '%'"></div>
                        <div class="cds-bar-shimmer absolute inset-0 opacity-40 pointer-events-none" aria-hidden="true"></div>
                    </div>

                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                        <div class="rounded-lg bg-white/80 border border-[#e2e8f0] px-2.5 py-2">
                            <div class="text-[10px] font-bold uppercase tracking-wide text-[#94a3b8]">People</div>
                            <div class="text-[12px] font-bold text-[#0f172a] truncate" x-text="syncProgress.people_label || '—'"></div>
                        </div>
                        <div class="rounded-lg bg-white/80 border border-[#e2e8f0] px-2.5 py-2">
                            <div class="text-[10px] font-bold uppercase tracking-wide text-[#94a3b8]">Matched</div>
                            <div class="text-[12px] font-bold text-[#0f172a]" x-text="syncProgress.people_matched || 0"></div>
                        </div>
                        <div class="rounded-lg bg-white/80 border border-[#e2e8f0] px-2.5 py-2">
                            <div class="text-[10px] font-bold uppercase tracking-wide text-[#94a3b8]">Found</div>
                            <div class="text-[12px] font-bold text-[#0f172a]" x-text="syncDocs.length"></div>
                        </div>
                        <div class="rounded-lg bg-white/80 border border-[#e2e8f0] px-2.5 py-2">
                            <div class="text-[10px] font-bold uppercase tracking-wide text-[#94a3b8]">Ready</div>
                            <div class="text-[12px] font-bold text-[#0f172a]" x-text="syncProgress.documents_ready || 0"></div>
                        </div>
                    </div>
                </div>

                {{-- Applying: compact progress --}}
                <div x-show="step === 'applying'" x-cloak class="space-y-3">
                    <div class="flex items-start sm:items-center justify-between gap-3 flex-wrap">
                        <div class="flex items-center gap-2 min-w-0">
                            <svg class="h-4 w-4 text-[#E569B6] animate-spin shrink-0" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"/>
                                <path class="opacity-90" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.4 0 0 5.4 0 12h4z"/>
                            </svg>
                            <div class="text-[13px] font-bold text-[#0f172a] min-w-0"
                                 x-text="syncProgress.progress_message || 'Importing selected files…'"></div>
                        </div>
                    </div>
                    <div class="h-2 rounded-full bg-[#e2e8f0] overflow-hidden">
                        <div class="h-full bg-[#E569B6] transition-all" :style="'width:' + (syncProgress.progress_percent || 0) + '%'"></div>
                    </div>
                    <div class="grid grid-cols-2 gap-2 text-[12px] text-[#64748b]">
                        <div>People: <b class="text-[#0f172a]" x-text="syncProgress.people_label || '—'"></b></div>
                        <div>Matched: <b class="text-[#0f172a]" x-text="syncProgress.people_matched || 0"></b></div>
                        <div>Found: <b class="text-[#0f172a]" x-text="syncDocs.length"></b></div>
                        <div>Ready: <b class="text-[#0f172a]" x-text="syncProgress.documents_ready || 0"></b></div>
                    </div>
                </div>

                {{-- Discover: read-only file list (no selection until scan ready) --}}
                <div x-show="step === 'discover' && syncDocs.length" x-cloak class="space-y-2">
                    <div class="flex items-center justify-between gap-2 flex-wrap">
                        <div class="text-[11px] font-extrabold uppercase tracking-wide text-[#64748b]">
                            Found so far
                            <span class="normal-case font-semibold tracking-normal text-[#94a3b8]"
                                  x-text="' · ' + syncDocs.length + (syncDocs.length === 1 ? ' file' : ' files')"></span>
                        </div>
                        <span class="inline-flex items-center gap-1 rounded-full bg-[#fff7ed] border border-[#fed7aa] text-[#c2410c] px-2 py-0.5 text-[10px] font-black uppercase tracking-wide">
                            <span class="h-1.5 w-1.5 rounded-full bg-[#f97316] animate-pulse"></span>
                            Selection locked
                        </span>
                    </div>
                    <div class="rounded-xl border border-dashed border-[#cbd5e1] overflow-hidden bg-[#f8fafc] divide-y divide-[#eef2f9] max-h-[min(40vh,16rem)] overflow-y-auto">
                        <template x-for="group in docsByPerson" :key="'d-'+group.key">
                            <div>
                                <div class="sticky top-0 z-[1] flex items-center gap-2 px-3 py-2 bg-[#f8fafc] border-b border-[#eef2f9]">
                                    <span class="inline-flex h-6 w-6 items-center justify-center rounded-full text-[10px] font-black"
                                          :class="group.entity_type === 'caregiver' ? 'bg-[#ede9fe] text-[#5b21b6]' : 'bg-[#ccfbf1] text-[#0f766e]'"
                                          x-text="group.initials"></span>
                                    <div class="min-w-0 flex-1">
                                        <div class="text-[12px] font-bold text-[#0f172a] truncate" x-text="group.name"></div>
                                        <div class="text-[10px] font-semibold uppercase tracking-wide text-[#94a3b8]"
                                             x-text="(group.entity_type === 'caregiver' ? 'Caregiver' : 'Client') + ' · ' + group.docs.length + (group.docs.length === 1 ? ' file' : ' files')"></div>
                                    </div>
                                </div>
                                <template x-for="doc in group.docs" :key="'d-'+doc.id">
                                    <div class="px-3 py-2 flex items-start gap-2.5">
                                        <div class="mt-0.5 shrink-0 h-8 w-8 rounded-lg grid place-items-center border border-[#e2e8f0] bg-[#f8fafc] text-[#94a3b8]">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" class="h-3.5 w-3.5" aria-hidden="true">
                                                <path d="M14 3H7a2 2 0 00-2 2v14a2 2 0 002 2h10a2 2 0 002-2V8l-5-5z" stroke-linejoin="round"/>
                                                <path d="M14 3v5h5" stroke-linecap="round"/>
                                            </svg>
                                        </div>
                                        <div class="min-w-0 flex-1">
                                            <div class="text-[12px] font-bold text-[#475569] leading-snug break-words" x-text="doc.filename || ('File #' + doc.id)"></div>
                                            <div class="mt-0.5 text-[10px] text-[#94a3b8]" x-text="doc.detected_document_type || statusLabel(doc)"></div>
                                        </div>
                                        <button type="button"
                                                class="shrink-0 inline-flex items-center gap-1 rounded-lg border border-[#e2e8f0] bg-white px-2 py-1 text-[10px] font-bold text-[#64748b] hover:bg-[#f8fafc]"
                                                @click="openPreview(doc)">Open</button>
                                    </div>
                                </template>
                            </div>
                        </template>
                    </div>
                </div>

                {{-- Assign: interactive selection --}}
                <div x-show="step === 'assign' && syncDocs.length" x-cloak class="space-y-3">
                    <div class="flex items-center justify-between gap-2 flex-wrap">
                        <div class="text-[11px] font-extrabold uppercase tracking-wide text-[#64748b]">
                            Review &amp; select
                            <span class="normal-case font-semibold tracking-normal text-[#94a3b8]"
                                  x-text="' · ' + syncDocs.length + (syncDocs.length === 1 ? ' file' : ' files')"></span>
                        </div>
                        <div class="flex items-center gap-2">
                            <button type="button" class="text-[11px] font-bold text-[#E569B6] hover:underline"
                                    @click="selectAllUploads()">Select all documents</button>
                            <span class="text-[#cbd5e1]">·</span>
                            <button type="button" class="text-[11px] font-bold text-[#64748b] hover:underline"
                                    @click="clearAllUses()">Clear uses</button>
                        </div>
                    </div>

                    <div class="rounded-xl border border-[#e2e8f0] overflow-hidden bg-white divide-y divide-[#eef2f9] max-h-[min(52vh,22rem)] overflow-y-auto">
                        <template x-for="group in docsByPerson" :key="group.key">
                            <div>
                                <div class="sticky top-0 z-[1] flex items-center gap-2 px-3 py-2 bg-[#f8fafc] border-b border-[#eef2f9]">
                                    <span class="inline-flex h-6 w-6 items-center justify-center rounded-full text-[10px] font-black"
                                          :class="group.entity_type === 'caregiver' ? 'bg-[#ede9fe] text-[#5b21b6]' : 'bg-[#ccfbf1] text-[#0f766e]'"
                                          x-text="group.initials"></span>
                                    <div class="min-w-0 flex-1">
                                        <div class="text-[12px] font-bold text-[#0f172a] truncate" x-text="group.name"></div>
                                        <div class="text-[10px] font-semibold uppercase tracking-wide text-[#94a3b8]"
                                             x-text="(group.entity_type === 'caregiver' ? 'Caregiver' : 'Client') + ' · ' + group.docs.length + (group.docs.length === 1 ? ' file' : ' files')"></div>
                                    </div>
                                </div>
                                <template x-for="doc in group.docs" :key="doc.id">
                                    <div class="px-3 py-2.5 hover:bg-[#f8fafc] transition-colors"
                                         :class="rowHighlight(doc)">
                                        <div class="flex items-start gap-2.5">
                                            <div class="mt-0.5 shrink-0 h-9 w-9 rounded-lg grid place-items-center border"
                                                 :class="fileIconClass(doc)">
                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" class="h-4 w-4" aria-hidden="true">
                                                    <path d="M14 3H7a2 2 0 00-2 2v14a2 2 0 002 2h10a2 2 0 002-2V8l-5-5z" stroke-linejoin="round"/>
                                                    <path d="M14 3v5h5" stroke-linecap="round"/>
                                                </svg>
                                            </div>
                                            <div class="min-w-0 flex-1">
                                                <div class="flex items-start justify-between gap-2">
                                                    <div class="min-w-0">
                                                        <div class="text-[13px] font-bold text-[#0f172a] leading-snug break-words" x-text="doc.filename || ('File #' + doc.id)"></div>
                                                        <div class="mt-1 flex flex-wrap items-center gap-1.5">
                                                            <span class="inline-flex items-center rounded-md px-1.5 py-0.5 text-[10px] font-bold uppercase tracking-wide"
                                                                  :class="statusBadgeClass(doc)"
                                                                  x-text="statusLabel(doc)"></span>
                                                            <span class="inline-flex items-center rounded-md bg-[#f1f5f9] text-[#475569] px-1.5 py-0.5 text-[10px] font-semibold"
                                                                  x-show="doc.detected_document_type"
                                                                  x-text="doc.detected_document_type"></span>
                                                        </div>
                                                    </div>
                                                    <button type="button"
                                                            class="shrink-0 inline-flex items-center gap-1 rounded-lg border border-[#c7d7ee] bg-white px-2.5 py-1.5 text-[11px] font-bold text-[#E569B6] hover:bg-[#f0fdfa] transition"
                                                            @click="openPreview(doc)"
                                                            title="Open to verify">
                                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="h-3.5 w-3.5" aria-hidden="true"><path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z"/><circle cx="12" cy="12" r="3"/></svg>
                                                        Open
                                                    </button>
                                                </div>

                                                <div x-show="doc.selectable !== false" class="mt-2.5 flex flex-wrap gap-1.5">
                                                    <button type="button"
                                                            class="inline-flex items-center gap-1 rounded-full border px-2.5 py-1 text-[11px] font-bold transition"
                                                            :class="Number(profileDocId) === Number(doc.id) ? 'border-[#E569B6] bg-[#f0fdfa] text-[#134e4a]' : 'border-[#e2e8f0] bg-white text-[#64748b] hover:border-[#94a3b8]'"
                                                            @click="toggleProfile(doc.id)">
                                                        <span class="h-1.5 w-1.5 rounded-full" :class="Number(profileDocId) === Number(doc.id) ? 'bg-[#E569B6]' : 'bg-[#cbd5e1]'"></span>
                                                        Profile pic
                                                    </button>
                                                    <button type="button"
                                                            class="inline-flex items-center gap-1 rounded-full border px-2.5 py-1 text-[11px] font-bold transition"
                                                            :class="isInList(demographicsDocIds, doc.id) ? 'border-[#E569B6] bg-[#f0fdfa] text-[#134e4a]' : 'border-[#e2e8f0] bg-white text-[#64748b] hover:border-[#94a3b8]'"
                                                            @click="toggleList('demographicsDocIds', doc.id)">
                                                        <span class="h-1.5 w-1.5 rounded-full" :class="isInList(demographicsDocIds, doc.id) ? 'bg-[#E569B6]' : 'bg-[#cbd5e1]'"></span>
                                                        Demographics
                                                    </button>
                                                    <button type="button"
                                                            class="inline-flex items-center gap-1 rounded-full border px-2.5 py-1 text-[11px] font-bold transition"
                                                            :class="isInList(uploadDocIds, doc.id) ? 'border-[#E569B6] bg-[#f0fdfa] text-[#134e4a]' : 'border-[#e2e8f0] bg-white text-[#64748b] hover:border-[#94a3b8]'"
                                                            @click="toggleList('uploadDocIds', doc.id)">
                                                        <span class="h-1.5 w-1.5 rounded-full" :class="isInList(uploadDocIds, doc.id) ? 'bg-[#E569B6]' : 'bg-[#cbd5e1]'"></span>
                                                        Documents
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </template>
                    </div>

                    <div class="rounded-xl border border-[#e2e8f0] bg-[#f8fafc] px-3 py-2.5 flex flex-wrap gap-x-4 gap-y-1 text-[11px] text-[#64748b]">
                        <span>Profile: <b class="text-[#0f172a]" x-text="profileDocId ? '1 selected' : 'None'"></b></span>
                        <span>Demographics: <b class="text-[#0f172a]" x-text="demographicsDocIds.length"></b></span>
                        <span>Documents: <b class="text-[#0f172a]" x-text="uploadDocIds.length"></b></span>
                        <label class="inline-flex items-center gap-1.5 cursor-pointer ml-auto">
                            <input type="radio" class="shrink-0" style="accent-color:#E569B6" :value="0" x-model.number="profileDocId">
                            <span class="font-semibold">No profile picture</span>
                        </label>
                    </div>
                    <p x-show="syncError" x-text="syncError" class="text-[13px] font-semibold text-[#991b1b] m-0"></p>
                </div>

                {{-- Applying: read-only review of what was selected --}}
                <div x-show="step === 'applying' && selectedDocs.length" x-cloak class="space-y-2">
                    <div class="text-[11px] font-extrabold uppercase tracking-wide text-[#64748b]">
                        Applying selection
                        <span class="normal-case font-semibold tracking-normal text-[#94a3b8]"
                              x-text="' · ' + selectedDocs.length + (selectedDocs.length === 1 ? ' file' : ' files')"></span>
                    </div>
                    <div class="rounded-xl border border-[#ccfbf1] overflow-hidden bg-[#f0fdfa] divide-y divide-[#99f6e4]/40 max-h-[min(40vh,16rem)] overflow-y-auto">
                        <template x-for="doc in selectedDocs" :key="'a-'+doc.id">
                            <div class="px-3 py-2.5 flex items-start gap-2.5 bg-white/70">
                                <div class="min-w-0 flex-1">
                                    <div class="text-[12px] font-bold text-[#0f172a] leading-snug break-words" x-text="doc.filename"></div>
                                    <div class="mt-1 flex flex-wrap gap-1">
                                        <span x-show="Number(profileDocId) === Number(doc.id)"
                                              class="inline-flex rounded-full bg-[#ccfbf1] text-[#0f766e] px-2 py-0.5 text-[10px] font-bold">Profile pic</span>
                                        <span x-show="isInList(demographicsDocIds, doc.id)"
                                              class="inline-flex rounded-full bg-[#ccfbf1] text-[#0f766e] px-2 py-0.5 text-[10px] font-bold">Demographics</span>
                                        <span x-show="isInList(uploadDocIds, doc.id)"
                                              class="inline-flex rounded-full bg-[#ccfbf1] text-[#0f766e] px-2 py-0.5 text-[10px] font-bold">Documents</span>
                                    </div>
                                </div>
                                <button type="button" class="shrink-0 text-[11px] font-bold text-[#E569B6] hover:underline"
                                        @click="openPreview(doc)">Open</button>
                            </div>
                        </template>
                    </div>
                </div>

                {{-- Empty state: nothing matched --}}
                <div x-show="step === 'assign' && !syncDocs.length" x-cloak
                     class="rounded-2xl border border-[#e2e8f0] bg-[#f8fafc] px-4 sm:px-5 py-5 text-center">
                    <div class="mx-auto mb-3 flex h-11 w-11 items-center justify-center rounded-xl bg-[#f0fdfa] border border-[#99f6e4] text-[#0f766e]">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" class="h-6 w-6" aria-hidden="true">
                            <path d="M14 3H7a2 2 0 00-2 2v14a2 2 0 002 2h10a2 2 0 002-2V8l-5-5z" stroke-linejoin="round"/>
                            <path d="M14 3v5h5M9 13h6M9 17h4" stroke-linecap="round"/>
                        </svg>
                    </div>
                    <h3 class="text-[15px] font-black text-[#0f172a] m-0 tracking-tight">No PDFs found for this client</h3>
                    <p class="text-[13px] text-[#64748b] mt-1.5 mb-0 leading-snug max-w-md mx-auto">
                        Drive didn’t return a matching folder or files for this chart’s name or Medicaid ID.
                    </p>
                    <ul class="mt-3.5 text-left text-[12px] text-[#475569] space-y-1.5 max-w-md mx-auto m-0 pl-0 list-none">
                        <li class="flex gap-2 items-start rounded-lg bg-white border border-[#eef2f9] px-3 py-2">
                            <span class="mt-0.5 shrink-0 w-5 h-5 rounded-md bg-[#eff6ff] text-[#1d4ed8] text-[11px] font-bold grid place-items-center">1</span>
                            <span>Confirm the Drive Patient Folder name matches this client (or includes their Medicaid ID).</span>
                        </li>
                        <li class="flex gap-2 items-start rounded-lg bg-white border border-[#eef2f9] px-3 py-2">
                            <span class="mt-0.5 shrink-0 w-5 h-5 rounded-md bg-[#eff6ff] text-[#1d4ed8] text-[11px] font-bold grid place-items-center">2</span>
                            <span>Abandon and retry with <b class="text-[#0f172a]">Google Drive (API)</b>, or change source / caregivers.</span>
                        </li>
                    </ul>
                    <div class="mt-4 flex flex-col sm:flex-row gap-2 justify-center">
                        <button type="button"
                                class="vx-btn vx-pri w-full sm:w-auto justify-center"
                                @click="abandonSync()"
                                :disabled="syncBusy || !syncCfg.canEdit">
                            Abandon &amp; start over
                        </button>
                        <button type="button" class="vx-btn w-full sm:w-auto justify-center" @click="dismissSyncUi()">
                            Close
                        </button>
                    </div>
                </div>
            </div>

            <div class="flex-1 min-h-0 overflow-y-auto px-4 sm:px-5 py-4 space-y-4" x-show="step === 'done'" x-cloak>
                <div x-show="syncProgress.awaiting_overwrite_decision"
                     class="rounded-xl border border-[#fcd34d] bg-[#fffbeb] px-4 py-3 space-y-3">
                    <p class="text-[13px] text-[#92400e] m-0 leading-relaxed">
                        Empty chart fields were filled where possible.
                        <b x-text="syncProgress.conflicts_remaining || 0"></b> conflicting field(s) still differ from the PDF.
                    </p>
                    <div class="flex flex-col sm:flex-row gap-2">
                        <button type="button" class="vx-btn w-full sm:w-auto justify-center"
                                :disabled="syncBusy || !syncCfg.canEdit"
                                @click="decideSync('dismiss_overwrite')">Keep chart values</button>
                        <button type="button" class="vx-btn w-full sm:w-auto justify-center"
                                style="background:#b45309;border-color:#b45309;color:#fff"
                                :disabled="syncBusy || !syncCfg.canEdit"
                                @click="decideSync('overwrite')">Overwrite conflicts with PDF</button>
                    </div>
                </div>
                <p x-show="!syncProgress.awaiting_overwrite_decision" class="text-[13px] font-semibold text-[#067647] m-0"
                   x-text="syncDoneMessage || 'Sync finished. Refresh the chart to see filled fields and Documents.'"></p>

                <div x-show="selectedDocs.length" class="space-y-2">
                    <div class="text-[11px] font-extrabold uppercase tracking-wide text-[#64748b]">
                        Applied PDFs
                        <span class="normal-case font-semibold tracking-normal text-[#94a3b8]"
                              x-text="' · ' + selectedDocs.length + (selectedDocs.length === 1 ? ' file' : ' files')"></span>
                    </div>
                    <div class="rounded-xl border border-[#e2e8f0] overflow-hidden bg-white divide-y divide-[#eef2f9] max-h-[min(48vh,20rem)] overflow-y-auto">
                        <template x-for="doc in selectedDocs" :key="'done-'+doc.id">
                            <div class="px-3 py-2.5 flex items-start gap-2.5">
                                <div class="min-w-0 flex-1">
                                    <div class="text-[13px] font-bold text-[#0f172a] leading-snug break-words" x-text="doc.filename"></div>
                                    <div class="mt-1 flex flex-wrap items-center gap-1.5">
                                        <span class="inline-flex items-center rounded-md px-1.5 py-0.5 text-[10px] font-bold uppercase tracking-wide"
                                              :class="statusBadgeClass(doc)"
                                              x-text="statusLabel(doc)"></span>
                                        <span class="inline-flex items-center rounded-md bg-[#f1f5f9] text-[#475569] px-1.5 py-0.5 text-[10px] font-semibold"
                                              x-show="doc.detected_document_type"
                                              x-text="doc.detected_document_type"></span>
                                        <span x-show="Number(profileDocId) === Number(doc.id)"
                                              class="inline-flex rounded-full bg-[#ccfbf1] text-[#0f766e] px-2 py-0.5 text-[10px] font-bold">Profile pic</span>
                                        <span x-show="isInList(demographicsDocIds, doc.id)"
                                              class="inline-flex rounded-full bg-[#ccfbf1] text-[#0f766e] px-2 py-0.5 text-[10px] font-bold">Demographics</span>
                                        <span x-show="isInList(uploadDocIds, doc.id)"
                                              class="inline-flex rounded-full bg-[#ccfbf1] text-[#0f766e] px-2 py-0.5 text-[10px] font-bold">Documents</span>
                                    </div>
                                </div>
                                <button type="button"
                                        class="shrink-0 inline-flex items-center gap-1 rounded-lg border border-[#c7d7ee] bg-white px-2.5 py-1.5 text-[11px] font-bold text-[#E569B6] hover:bg-[#f0fdfa]"
                                        @click="openPreview(doc)">
                                    Open
                                </button>
                            </div>
                        </template>
                    </div>
                </div>
                <p x-show="syncError" x-text="syncError" class="text-[13px] font-semibold text-[#991b1b] m-0"></p>
            </div>

            <div class="shrink-0 px-4 sm:px-5 py-3.5 sm:py-4 border-t border-[#eef2f9] flex flex-col-reverse sm:flex-row sm:justify-end gap-2" x-show="step === 'options'">
                <button type="button" class="vx-btn w-full sm:w-auto justify-center" @click="syncOpen = false">Cancel</button>
                <button type="button" class="vx-btn vx-pri w-full sm:w-auto justify-center" @click="startSync()"
                        :disabled="!syncCfg.allowed || !syncCfg.canEdit">
                    Start sync
                </button>
            </div>
            <div class="shrink-0 px-4 sm:px-5 py-3.5 sm:py-4 border-t border-[#eef2f9] flex flex-col-reverse sm:flex-row sm:justify-between gap-2"
                 x-show="step === 'assign' && syncDocs.length" x-cloak>
                <button type="button"
                        class="vx-btn w-full sm:w-auto justify-center text-[#991b1b] border-[#fecaca] bg-[#fef2f2]"
                        @click="abandonSync()"
                        :disabled="syncBusy || !syncCfg.canEdit">
                    Abandon &amp; start over
                </button>
                <div class="flex flex-col-reverse sm:flex-row gap-2 w-full sm:w-auto">
                    <button type="button" class="vx-btn w-full sm:w-auto justify-center" @click="dismissSyncUi()">Close</button>
                    <button type="button" class="vx-btn vx-pri w-full sm:w-auto justify-center" @click="confirmSync()"
                            :disabled="syncBusy || !syncCfg.canEdit || !hasSelection()">
                        Apply selected
                    </button>
                </div>
            </div>
            <div class="shrink-0 px-4 sm:px-5 py-3.5 sm:py-4 border-t border-[#eef2f9] flex flex-col-reverse sm:flex-row sm:justify-between gap-2"
                 x-show="step === 'done'" x-cloak>
                <button type="button"
                        class="vx-btn w-full sm:w-auto justify-center text-[#991b1b] border-[#fecaca] bg-[#fef2f2]"
                        @click="abandonSync()"
                        :disabled="syncBusy || !syncCfg.canEdit"
                        x-show="syncProgress.awaiting_overwrite_decision || syncProgress.awaiting_review">
                    Abandon &amp; start over
                </button>
                <button type="button" class="vx-btn vx-pri w-full sm:w-auto justify-center sm:ml-auto" @click="finishAndReload()"
                        x-show="!syncProgress.awaiting_overwrite_decision">Done</button>
            </div>
            <div class="shrink-0 px-4 sm:px-5 py-3 border-t border-[#eef2f9] flex justify-start"
                 x-show="step === 'discover' || step === 'applying'" x-cloak>
                <button type="button"
                        class="text-[12px] font-bold text-[#991b1b] hover:underline disabled:opacity-50"
                        @click="abandonSync()"
                        :disabled="syncBusy || !syncCfg.canEdit || !syncRunId">
                    Abandon &amp; start over
                </button>
            </div>
        </div>
    </div>
</div>

@once
@push('scripts')
<script>
function clientChartDriveSync(clientId, syncCfg) {
    return {
        clientId: Number(clientId),
        syncCfg: Object.assign({
            allowed: false, canEdit: false, startUrl: '', activeUrl: '', progressUrlTemplate: '',
            stopUrlTemplate: '', decideUrlTemplate: '', confirmUrlTemplate: '', abandonUrlTemplate: '',
            csrf: '',
            googleConfigured: false, googleFolderId: '', defaultSource: 'google_api',
            desktopRoot: '', localRoot: '',
        }, syncCfg || {}),
        syncOpen: false,
        step: 'options', // options | discover | assign | applying | done
        syncSource: 'google_api',
        syncApplyMode: 'fill_empty',
        syncIncludeCaregivers: true,
        syncForceReindex: false,
        syncError: '',
        syncRunId: null,
        syncPollTimer: null,
        syncStopping: false,
        syncBusy: false,
        syncProgress: { progress_percent: 0, progress_message: '', done: false },
        syncDocs: [],
        docsAfterId: 0,
        profileDocId: 0,
        demographicsDocIds: [],
        uploadDocIds: [],
        syncDoneMessage: '',

        init() {
            this.syncSource = this.syncCfg.defaultSource || 'google_api';
            if (this.syncSource === 'google_api' && !this.syncCfg.googleConfigured) {
                this.syncSource = this.syncCfg.desktopRoot ? 'desktop' : 'local';
            }
            this.resumeActiveSync();
        },

        get selectableDocs() {
            return this.syncDocs.filter(d => d.selectable !== false);
        },

        /** Selection only after scan reaches awaiting_review / assign. */
        get canSelectUses() {
            return this.step === 'assign' && this.syncDocs.length > 0;
        },

        get selectedDocs() {
            const ids = new Set([
                ...(this.profileDocId ? [Number(this.profileDocId)] : []),
                ...(this.demographicsDocIds || []).map(Number),
                ...(this.uploadDocIds || []).map(Number),
            ].filter(Boolean));
            return this.syncDocs.filter(d => ids.has(Number(d.id)));
        },

        get docsByPerson() {
            const map = {};
            this.syncDocs.forEach((doc) => {
                const name = (doc.person_name || '').trim() || 'Unassigned';
                const entity = doc.entity_type || 'client';
                const key = entity + '|' + name;
                if (!map[key]) {
                    const parts = name.split(/\s+/).filter(Boolean);
                    const initials = ((parts[0]?.[0] || '?') + (parts.length > 1 ? parts[parts.length - 1][0] : '')).toUpperCase();
                    map[key] = { key, name, entity_type: entity, initials, docs: [] };
                }
                map[key].docs.push(doc);
            });
            return Object.values(map).sort((a, b) => {
                if (a.entity_type !== b.entity_type) return a.entity_type === 'client' ? -1 : 1;
                return a.name.localeCompare(b.name);
            });
        },

        isInList(list, id) {
            const n = Number(id);
            return (list || []).map(Number).includes(n);
        },

        toggleList(field, id) {
            const n = Number(id);
            const cur = (this[field] || []).map(Number);
            this[field] = cur.includes(n) ? cur.filter(x => x !== n) : cur.concat([n]);
        },

        toggleProfile(id) {
            const n = Number(id);
            this.profileDocId = Number(this.profileDocId) === n ? 0 : n;
        },

        selectAllUploads() {
            this.uploadDocIds = this.selectableDocs
                .filter(d => ['ready', 'ambiguous', 'discovered', 'already_exists'].includes(String(d.status || '')))
                .map(d => Number(d.id));
        },

        clearAllUses() {
            this.profileDocId = 0;
            this.demographicsDocIds = [];
            this.uploadDocIds = [];
        },

        statusLabel(doc) {
            const s = String(doc.status || '');
            if (s === 'ready') return 'Ready';
            if (s === 'already_exists') return 'On file';
            if (s === 'ambiguous' || s === 'discovered') return 'Review';
            if (s === 'failed') return 'Failed';
            if (s === 'imported') return 'Imported';
            return s || 'File';
        },

        statusBadgeClass(doc) {
            const s = String(doc.status || '');
            if (s === 'ready') return 'bg-[#ecfdf5] text-[#067647]';
            if (s === 'already_exists') return 'bg-[#f1f5f9] text-[#64748b]';
            if (s === 'ambiguous' || s === 'discovered') return 'bg-[#fffbeb] text-[#b45309]';
            if (s === 'failed') return 'bg-[#fef2f2] text-[#b91c1c]';
            return 'bg-[#f1f5f9] text-[#475569]';
        },

        fileIconClass(doc) {
            const s = String(doc.status || '');
            if (s === 'ready') return 'border-[#99f6e4] bg-[#f0fdfa] text-[#0f766e]';
            if (s === 'ambiguous' || s === 'discovered') return 'border-[#fde68a] bg-[#fffbeb] text-[#b45309]';
            if (s === 'failed') return 'border-[#fecaca] bg-[#fef2f2] text-[#b91c1c]';
            return 'border-[#e2e8f0] bg-[#f8fafc] text-[#64748b]';
        },

        rowHighlight(doc) {
            if (this.step !== 'assign') return '';
            const id = Number(doc.id);
            if (Number(this.profileDocId) === id || this.isInList(this.demographicsDocIds, id) || this.isInList(this.uploadDocIds, id)) {
                return 'bg-[#f0fdfa]/60';
            }
            return '';
        },

        canDismiss() {
            if (this.step === 'options' || this.step === 'assign' || this.step === 'done') return true;
            if (this.syncStopping) return true;
            return !!(this.syncProgress && this.syncProgress.done && this.step !== 'applying');
        },

        url(template, id) { return String(template || '').replace('__ID__', id); },

        openSync() {
            if (!this.syncCfg.allowed || !this.syncCfg.canEdit) return;
            this.syncError = '';
            if (this.step === 'discover' || this.step === 'applying' || this.step === 'assign') {
                this.syncOpen = true;
                return;
            }
            this.step = 'options';
            this.syncDocs = [];
            this.docsAfterId = 0;
            this.profileDocId = 0;
            this.demographicsDocIds = [];
            this.uploadDocIds = [];
            this.syncProgress = { progress_percent: 0, progress_message: '', done: false };
            this.syncOpen = true;
        },

        dismissSyncUi() {
            if (!this.canDismiss()) return;
            clearInterval(this.syncPollTimer);
            this.syncPollTimer = null;
            this.syncStopping = false;
            this.syncOpen = false;
            if (this.step === 'discover' || this.step === 'applying') {
                this.step = 'options';
            }
        },

        async resumeActiveSync() {
            if (!this.syncCfg.allowed || !this.syncCfg.activeUrl) return;
            try {
                const res = await fetch(this.syncCfg.activeUrl, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                const data = await res.json();
                if (!res.ok || !data.ok || !data.run) return;
                const sourceIds = (data.run.progress && data.run.progress.summary && data.run.progress.summary.source_client_ids) || [];
                if (sourceIds.length && !sourceIds.map(Number).includes(this.clientId)) return;
                if (!data.run.progress?.client_sync_review && data.run.state !== 'awaiting_review') return;

                this.syncRunId = data.run.id;
                this.syncProgress = Object.assign({ done: false }, data.run.progress || {});
                this.mergeDocs(data.run.progress?.documents || []);
                if (data.run.state === 'awaiting_review') {
                    this.enterAssign();
                    this.syncOpen = true;
                    return;
                }
                if (data.run.state === 'running') {
                    this.step = data.run.progress?.awaiting_review ? 'assign' : 'discover';
                    if (this.step === 'discover' || (data.run.progress && !data.run.progress.awaiting_review && data.run.progress.status === 'running')) {
                        this.step = 'discover';
                        if (data.run.progress?.progress_stage === 'import' || data.run.progress?.progress_stage === 'import_queued' || data.run.progress?.progress_stage === 'field_extract') {
                            this.step = 'applying';
                        }
                    }
                    this.syncOpen = true;
                    this.startSyncPoll(data.run.id);
                }
            } catch (e) { /* ignore */ }
        },

        async startSync() {
            this.syncError = '';
            try {
                const body = new FormData();
                body.append('client_ids[]', this.clientId);
                body.append('drive_source', this.syncSource || 'google_api');
                body.append('drive_root', this.syncCfg.desktopRoot || '');
                body.append('local_root', this.syncCfg.localRoot || '');
                body.append('drive_folder_id', this.syncCfg.googleFolderId || '');
                body.append('include_caregivers', this.syncIncludeCaregivers ? '1' : '0');
                body.append('apply_mode', this.syncApplyMode || 'fill_empty');
                body.append('review_mode', '1');
                if (this.syncForceReindex) body.append('force_drive_reindex', '1');
                body.append('_token', this.syncCfg.csrf);

                const res = await fetch(this.syncCfg.startUrl, {
                    method: 'POST',
                    body,
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                const data = await res.json();
                if (!res.ok || !data.ok) throw new Error(data.message || 'Could not start sync.');

                this.syncRunId = data.run_id;
                this.syncDocs = [];
                this.docsAfterId = 0;
                this.step = 'discover';
                this.syncStopping = false;
                this.syncProgress = Object.assign({ done: false }, data.progress || {});
                this.mergeDocs(data.progress?.documents || []);
                this.startSyncPoll(data.run_id);
            } catch (e) {
                this.syncError = e.message || 'Sync failed to start.';
            }
        },

        startSyncPoll(runId) {
            clearInterval(this.syncPollTimer);
            const ms = this.syncStopping ? 1000 : 2000;
            this.syncPollTimer = setInterval(() => this.pollSync(runId), ms);
            this.pollSync(runId);
        },

        async pollSync(runId) {
            try {
                const after = this.docsAfterId > 0 ? ('?after_id=' + this.docsAfterId) : '';
                const res = await fetch(this.url(this.syncCfg.progressUrlTemplate, runId) + after, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                const data = await res.json();
                if (!data.ok) return;
                const progress = data.progress || {};
                if (progress.cancel_requested) this.syncStopping = true;
                this.syncProgress = Object.assign({}, progress);
                this.mergeDocs(progress.documents || []);

                if (progress.awaiting_review || progress.progress_stage === 'awaiting_review') {
                    clearInterval(this.syncPollTimer);
                    this.syncPollTimer = null;
                    this.syncStopping = false;
                    // Full list once more (after_id polls only append).
                    if (this.docsAfterId > 0) {
                        try {
                            const full = await fetch(this.url(this.syncCfg.progressUrlTemplate, runId), {
                                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                            });
                            const fullData = await full.json();
                            if (fullData.ok) this.mergeDocs(fullData.progress?.documents || []);
                        } catch (e) { /* use what we have */ }
                    }
                    this.enterAssign();
                    return;
                }

                const done = !!(progress.done || ['cancelled', 'failed', 'completed'].includes(progress.status));
                if (done && this.step === 'applying') {
                    clearInterval(this.syncPollTimer);
                    this.syncPollTimer = null;
                    this.syncStopping = false;
                    this.step = 'done';
                    this.syncDoneMessage = progress.progress_message || 'Sync finished.';
                    return;
                }
                if (done && this.step === 'discover' && progress.status === 'cancelled') {
                    clearInterval(this.syncPollTimer);
                    this.syncPollTimer = null;
                    this.syncStopping = false;
                    this.step = 'done';
                    this.syncDoneMessage = 'Sync stopped.';
                }
            } catch (e) { /* keep polling */ }
        },

        mergeDocs(docs) {
            if (!Array.isArray(docs) || !docs.length) return;
            const byId = {};
            this.syncDocs.forEach(d => { byId[d.id] = d; });
            docs.forEach(d => {
                byId[d.id] = Object.assign({}, byId[d.id] || {}, d);
                if (d.id > this.docsAfterId) this.docsAfterId = d.id;
            });
            this.syncDocs = Object.values(byId).sort((a, b) => a.id - b.id);
        },

        seedSelectionDefaults() {
            const ready = this.selectableDocs.filter(d =>
                ['ready', 'ambiguous', 'discovered', 'already_exists'].includes(String(d.status || ''))
            );
            if (!ready.length) return;
            this.uploadDocIds = ready
                .filter(d => d.status === 'ready' || d.status === 'already_exists')
                .map(d => d.id);
            if (!this.uploadDocIds.length) {
                this.uploadDocIds = ready.map(d => d.id);
            }
            this.demographicsDocIds = ready.filter(d => {
                const t = String(d.detected_document_type || '').toLowerCase();
                return t.includes('id') || t.includes('medicaid') || t.includes('mihealth') || t.includes('intake')
                    || t.includes('application') || t.includes('eligibility') || t.includes('dhs') || t.includes('msa');
            }).map(d => d.id);
            if (!this.demographicsDocIds.length) {
                this.demographicsDocIds = this.uploadDocIds.slice();
            }
            const idLike = ready.find(d => {
                const t = String(d.detected_document_type || d.filename || '').toLowerCase();
                return t.includes('id') || t.includes('photo') || /\.(jpe?g|png|webp)$/i.test(d.filename || '');
            });
            this.profileDocId = idLike ? idLike.id : 0;
        },

        enterAssign() {
            this.step = 'assign';
            this.seedSelectionDefaults();
        },

        hasSelection() {
            return !!(this.profileDocId || this.demographicsDocIds.length || this.uploadDocIds.length);
        },

        openPreview(doc) {
            if (!doc || !doc.preview_url) return;
            window.open(doc.preview_url, '_blank', 'noopener');
        },

        async confirmSync() {
            if (!this.syncRunId || this.syncBusy || !this.hasSelection() || this.step !== 'assign') return;
            this.syncBusy = true;
            this.syncError = '';
            try {
                const body = new FormData();
                body.append('_token', this.syncCfg.csrf);
                body.append('apply_mode', this.syncApplyMode || 'fill_empty');
                if (this.profileDocId) body.append('profile_document_id', Number(this.profileDocId));
                this.demographicsDocIds.map(Number).filter(Boolean).forEach(id => body.append('demographics_document_ids[]', id));
                this.uploadDocIds.map(Number).filter(Boolean).forEach(id => body.append('document_upload_ids[]', id));

                const res = await fetch(this.url(this.syncCfg.confirmUrlTemplate, this.syncRunId), {
                    method: 'POST',
                    body,
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok || data.ok === false) throw new Error(data.message || 'Could not apply selection.');

                this.step = 'applying';
                this.syncProgress = Object.assign({}, this.syncProgress, data.progress || {}, { done: false });
                this.startSyncPoll(this.syncRunId);
            } catch (e) {
                this.syncError = e.message || 'Could not apply selection.';
            } finally {
                this.syncBusy = false;
            }
        },

        async decideSync(mode) {
            if (!this.syncRunId || this.syncBusy) return;
            this.syncBusy = true;
            try {
                const body = new FormData();
                body.append('_token', this.syncCfg.csrf);
                body.append('apply_mode', mode);
                const res = await fetch(this.url(this.syncCfg.decideUrlTemplate, this.syncRunId), {
                    method: 'POST',
                    body,
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok || data.ok === false) throw new Error(data.message || 'Could not apply decision.');
                this.syncProgress = Object.assign({}, this.syncProgress, data.progress || {}, {
                    awaiting_overwrite_decision: false,
                });
                this.syncDoneMessage = data.message || 'Decision saved.';
            } catch (e) {
                this.syncError = e.message || 'Could not apply decision.';
            } finally {
                this.syncBusy = false;
            }
        },

        async stopSync(force = false) {
            if (!this.syncRunId) return;
            if (this.syncStopping && !force) return;
            this.syncStopping = true;
            try {
                const body = new FormData();
                body.append('_token', this.syncCfg.csrf);
                if (force) body.append('force', '1');
                await fetch(this.url(this.syncCfg.stopUrlTemplate, this.syncRunId), {
                    method: 'POST',
                    body,
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                if (force) this.dismissSyncUi();
                else this.startSyncPoll(this.syncRunId);
            } catch (e) {
                if (force) this.dismissSyncUi();
            }
        },

        forceStopSync() { this.stopSync(true); },

        async abandonSync() {
            if (this.syncBusy) return;
            const ok = typeof window.appConfirm === 'function'
                ? await window.appConfirm({
                    title: 'Abandon this sync?',
                    message: 'This ends the sync completely so you can start over from scratch. Nothing will be imported.',
                    confirmLabel: 'Abandon & start over',
                    cancelLabel: 'Keep going',
                    variant: 'danger',
                })
                : window.confirm('Abandon this sync completely and start over from scratch? Nothing will be imported.');
            if (!ok) return;
            this.syncBusy = true;
            this.syncError = '';
            clearInterval(this.syncPollTimer);
            this.syncPollTimer = null;
            try {
                if (this.syncRunId && this.syncCfg.abandonUrlTemplate) {
                    const body = new FormData();
                    body.append('_token', this.syncCfg.csrf);
                    const res = await fetch(this.url(this.syncCfg.abandonUrlTemplate, this.syncRunId), {
                        method: 'POST',
                        body,
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok || data.ok === false) {
                        throw new Error(data.message || 'Could not abandon sync.');
                    }
                }
            } catch (e) {
                this.syncError = e.message || 'Could not abandon sync.';
                this.syncBusy = false;
                return;
            }
            // Reset UI so staff can start a brand-new sync.
            this.syncRunId = null;
            this.syncDocs = [];
            this.docsAfterId = 0;
            this.profileDocId = 0;
            this.demographicsDocIds = [];
            this.uploadDocIds = [];
            this.syncStopping = false;
            this.syncProgress = { progress_percent: 0, progress_message: '', done: false };
            this.syncDoneMessage = '';
            this.step = 'options';
            this.syncBusy = false;
            this.syncOpen = true;
        },

        discoverBarPercent() {
            const p = Number(this.syncProgress?.progress_percent || 0);
            return p < 8 ? 8 : (p > 100 ? 100 : p);
        },

        finishAndReload() {
            this.syncOpen = false;
            window.location.reload();
        },
    };
}
</script>
@endpush
@endonce
