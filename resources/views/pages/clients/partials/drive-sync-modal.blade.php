{{-- Client Drive sync modal + progress (no Excel). Included from clients/index. --}}
<div x-show="syncOpen" x-cloak
     class="fixed inset-0 z-[80] flex items-end sm:items-center justify-center p-0 sm:p-4 overflow-y-auto"
     style="background:rgba(15,23,42,.45)"
     @keydown.escape.window="if (syncOpen && (!syncRunning || syncStopping || syncProgress.done)) dismissSyncUi()">
    <div class="w-full sm:max-w-lg sm:my-auto max-h-[100dvh] sm:max-h-[min(90dvh,40rem)] flex flex-col rounded-t-2xl sm:rounded-2xl bg-white border border-[#e2e8f0] shadow-xl overflow-hidden"
         @click.outside="if (!syncRunning || syncStopping || syncProgress.done) dismissSyncUi()">
        <div class="shrink-0 px-4 sm:px-5 py-3.5 sm:py-4 border-b border-[#eef2f9] flex items-start justify-between gap-3">
            <div class="min-w-0">
                <h2 class="text-[16px] font-black text-[#0f172a] m-0">Sync from Drive</h2>
                <p class="text-[13px] text-[#64748b] mt-1 mb-0">
                    Finds folders/PDFs for
                    <b x-text="selected.length"></b> selected client<span x-show="selected.length !== 1">s</span>
                    by name / Medicaid ID — no Excel upload.
                </p>
            </div>
            <button type="button" class="shrink-0 text-[#94a3b8] hover:text-[#0f172a] text-xl leading-none p-1"
                    @click="dismissSyncUi()"
                    :disabled="syncRunning && !syncStopping && !syncProgress.done"
                    aria-label="Close">&times;</button>
        </div>

        <div class="flex-1 min-h-0 overflow-y-auto overscroll-contain px-4 sm:px-5 py-4 space-y-4" x-show="!syncRunning">
            <div>
                <div class="text-[11px] font-extrabold uppercase tracking-wide text-[#64748b] mb-2">Pull PDFs from</div>
                <div class="flex flex-col gap-2">
                    <label class="flex items-start gap-2.5 p-3 rounded-xl border cursor-pointer"
                           :class="syncSource === 'google_api' ? 'border-[#E569B6] bg-[#f0fdfa]' : 'border-[#e2e8f0] bg-white'">
                        <input type="radio" value="google_api" x-model="syncSource" class="mt-1 shrink-0" style="accent-color:#E569B6" :disabled="!syncCfg.googleConfigured">
                        <span class="min-w-0">
                            <span class="block text-[13px] font-bold text-[#0f172a]">Google Drive (API)</span>
                            <span class="block text-[12px] text-[#64748b]">Search the shared Drive tree for matching client / caregiver folders.</span>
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

        <div class="flex-1 min-h-0 overflow-y-auto overscroll-contain px-4 sm:px-5 py-4" x-show="syncRunning" x-cloak>
            <div class="flex items-start sm:items-center justify-between gap-3 mb-3 flex-wrap">
                <div class="text-[13px] font-bold text-[#0f172a] min-w-0"
                     x-text="syncStopping ? 'Stopping… finishing current Drive step' : (syncProgress.progress_message || 'Working…')"></div>
                <div class="flex items-center gap-2 shrink-0">
                    <button type="button"
                            class="text-[12px] font-bold border rounded-lg px-3 py-1.5 disabled:opacity-60"
                            :class="syncStopping ? 'text-[#64748b] border-[#e2e8f0] bg-[#f8fafc]' : 'text-[#b45309] border-[#fde68a] bg-[#fffbeb]'"
                            @click="stopSync()"
                            x-show="!syncProgress.done && !syncStopping"
                            x-text="'Stop'"></button>
                    <button type="button"
                            class="text-[12px] font-bold border rounded-lg px-3 py-1.5 text-[#991b1b] border-[#fecaca] bg-[#fef2f2]"
                            @click="forceStopSync()"
                            x-show="!syncProgress.done && syncStopping"
                            x-text="'Force close'"></button>
                </div>
            </div>
            <p x-show="syncStopping && !syncProgress.done" class="mb-3 text-[12px] text-[#64748b]">
                Waiting for the worker to stop. If you cancelled it on the server, click <b>Force close</b>.
            </p>
            <div class="h-2 rounded-full bg-[#e2e8f0] overflow-hidden mb-3">
                <div class="h-full bg-[#E569B6] transition-all" :style="'width:' + (syncProgress.progress_percent || 0) + '%'"></div>
            </div>
            <div class="grid grid-cols-2 gap-2 text-[12px] text-[#64748b]">
                <div>People: <b class="text-[#0f172a]" x-text="syncProgress.people_label || '—'"></b></div>
                <div>Matched: <b class="text-[#0f172a]" x-text="syncProgress.people_matched || 0"></b></div>
                <div>Ready: <b class="text-[#0f172a]" x-text="syncProgress.documents_ready || 0"></b></div>
                <div>Imported: <b class="text-[#0f172a]" x-text="syncProgress.documents_imported || 0"></b></div>
            </div>
            <p x-show="syncProgress.done && syncProgress.status !== 'cancelled'" class="mt-3 mb-0 text-[13px] font-semibold text-[#067647]">
                Sync finished. Open a chart to review filled fields and Documents.
            </p>
            <p x-show="syncProgress.done && syncProgress.status === 'cancelled'" class="mt-3 mb-0 text-[13px] font-semibold text-[#b45309]">
                Sync stopped.
            </p>
        </div>

        <div class="shrink-0 px-4 sm:px-5 py-3.5 sm:py-4 border-t border-[#eef2f9] flex flex-col-reverse sm:flex-row sm:justify-end gap-2" x-show="!syncRunning">
            <button type="button" class="vx-btn w-full sm:w-auto justify-center" @click="syncOpen = false">Cancel</button>
            <button type="button" class="vx-btn vx-pri w-full sm:w-auto justify-center" @click="startSync()"
                    :disabled="!syncCfg.allowed || !syncCfg.canEdit || !selected.length">
                Start sync
            </button>
        </div>
        <div class="shrink-0 px-4 sm:px-5 py-3.5 sm:py-4 border-t border-[#eef2f9] flex justify-end gap-2" x-show="syncRunning && syncProgress.done" x-cloak>
            <button type="button" class="vx-btn vx-pri w-full sm:w-auto justify-center" @click="closeSync()">Done</button>
        </div>
    </div>
</div>

{{-- Post-sync actions (conflicts / review) — opened from toast or ?drive_sync_run= --}}
<div x-show="syncResultOpen" x-cloak
     class="fixed inset-0 z-[81] flex items-end sm:items-center justify-center p-0 sm:p-4 overflow-y-auto"
     style="background:rgba(15,23,42,.45)"
     @keydown.escape.window="if (syncResultOpen && !syncResultBusy) syncResultOpen = false">
    <div class="w-full sm:max-w-lg sm:my-auto max-h-[100dvh] sm:max-h-[min(90dvh,36rem)] flex flex-col rounded-t-2xl sm:rounded-2xl bg-white border border-[#e2e8f0] shadow-xl overflow-hidden"
         @click.outside="if (!syncResultBusy) syncResultOpen = false">
        <div class="shrink-0 px-4 sm:px-5 py-3.5 sm:py-4 border-b border-[#eef2f9] flex items-start justify-between gap-3">
            <div class="min-w-0">
                <h2 class="text-[16px] font-black text-[#0f172a] m-0">Sync from Drive</h2>
                <p class="text-[13px] text-[#64748b] mt-1 mb-0">
                    Run #<span x-text="syncResultRunId || '—'"></span>
                    <span x-show="syncResult.progress_message"> · <span x-text="syncResult.progress_message"></span></span>
                </p>
            </div>
            <button type="button" class="shrink-0 text-[#94a3b8] hover:text-[#0f172a] text-xl leading-none p-1"
                    @click="if (!syncResultBusy) syncResultOpen = false" :disabled="syncResultBusy" aria-label="Close">&times;</button>
        </div>

        <div class="flex-1 min-h-0 overflow-y-auto px-4 sm:px-5 py-4 space-y-4">
            <div x-show="syncResultLoading" class="text-[13px] text-[#64748b]">Loading sync results…</div>

            <div x-show="!syncResultLoading && syncResult.awaiting_overwrite_decision" class="rounded-xl border border-[#fcd34d] bg-[#fffbeb] px-4 py-3 space-y-3">
                <p class="text-[13px] text-[#92400e] m-0 leading-relaxed">
                    Extraction finished. Empty chart fields were filled where possible.
                    <b x-text="syncResult.conflicts_remaining || 0"></b> conflicting field(s) still differ from the PDF.
                    Choose whether to keep the chart values or overwrite them with PDF values.
                </p>
                <div class="flex flex-col sm:flex-row gap-2">
                    <button type="button" class="vx-btn w-full sm:w-auto justify-center"
                            :disabled="syncResultBusy || !syncCfg.canEdit"
                            @click="decideSyncResult('dismiss_overwrite')">
                        Keep chart values
                    </button>
                    <button type="button" class="vx-btn w-full sm:w-auto justify-center"
                            style="background:#b45309;border-color:#b45309;color:#fff"
                            :disabled="syncResultBusy || !syncCfg.canEdit"
                            @click="decideSyncResult('overwrite')">
                        Overwrite conflicts with PDF
                    </button>
                </div>
            </div>

            <div x-show="!syncResultLoading && !syncResult.awaiting_overwrite_decision" class="text-[13px] text-[#0f172a] space-y-2">
                <p class="m-0 font-semibold" x-text="syncResultMessage || 'Sync finished. Open a chart to review filled fields and Documents.'"></p>
                <p class="m-0 text-[#64748b]" x-show="syncResult.status">
                    Status: <b class="text-[#0f172a]" x-text="syncResult.status"></b>
                    <span x-show="syncResult.people_matched"> · Matched <b class="text-[#0f172a]" x-text="syncResult.people_matched"></b></span>
                    <span x-show="syncResult.documents_imported"> · Imported <b class="text-[#0f172a]" x-text="syncResult.documents_imported"></b></span>
                </p>
            </div>

            <p x-show="syncResultError" x-text="syncResultError" class="text-[13px] font-semibold text-[#991b1b] m-0"></p>
        </div>

        <div class="shrink-0 px-4 sm:px-5 py-3.5 sm:py-4 border-t border-[#eef2f9] flex justify-end gap-2">
            <button type="button" class="vx-btn vx-pri w-full sm:w-auto justify-center"
                    :disabled="syncResultBusy"
                    @click="syncResultOpen = false">
                Done
            </button>
        </div>
    </div>
</div>
