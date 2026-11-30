<script>
function clientRegistry(rows, tabCounts, itDays, syncCfg) {
    return {
        rows: rows || [],
        tabCounts: tabCounts || {},
        itDays: itDays || {},
        syncCfg: Object.assign({
            allowed: false, canEdit: false, startUrl: '', activeUrl: '', progressUrlTemplate: '', stopUrlTemplate: '',
            decideUrlTemplate: '', csrf: '', googleConfigured: false, googleFolderId: '', defaultSource: 'google_api',
            desktopRoot: '', localRoot: '',
        }, syncCfg || {}),
        search: '',
        tab: new URLSearchParams(window.location.search).get('tab') || 'all',
        program: new URLSearchParams(window.location.search).get('program') || 'all',
        alert: new URLSearchParams(window.location.search).get('alert') || '',
        view: new URLSearchParams(window.location.search).get('view') || (() => { try { return localStorage.getItem('vxPendingView') || 'tracker'; } catch (e) { return 'list'; } })(),
        page: 1,
        perPage: '25',
        selected: [],
        syncOpen: false,
        syncRunning: false,
        syncStopping: false,
        syncNeedsDecision: false,
        syncSource: 'google_api',
        syncApplyMode: 'fill_empty',
        syncIncludeCaregivers: true,
        syncForceReindex: false,
        syncError: '',
        syncRunId: null,
        syncPollTimer: null,
        syncProgress: { progress_percent: 0, progress_message: '', done: false },
        syncResultOpen: false,
        syncResultLoading: false,
        syncResultBusy: false,
        syncResultRunId: null,
        syncResultError: '',
        syncResultMessage: '',
        syncResult: {},
        kpiFilter: 'all',
        showFilters: false,
        openMenu: null,

        pillClass(tone) {
            return ({
                gray:   'bg-[#f1f5f9] text-[#475569] border-[#e2e8f0]',
                blue:   'bg-[#FCE8F5] text-[#E569B6] border-[#F5C6E4]',
                green:  'bg-[#ecfdf3] text-[#067647] border-[#d1fadf]',
                amber:  'bg-[#fff8eb] text-[#b54708] border-[#fdecc8]',
                red:    'bg-[#fef3f2] text-[#d92d20] border-[#fee4e2]',
                indigo: 'bg-[#FCE8F5] text-[#E569B6] border-[#F5C6E4]',
            })[tone] || 'bg-[#f1f5f9] text-[#475569] border-[#e2e8f0]';
        },
        applyKpi(filter) {
            this.kpiFilter = this.kpiFilter === filter ? 'all' : filter;
            this.tab = filter === 'pending' ? 'all' : (filter === 'all' ? this.tab : 'all');
            this.alert = '';
            this.page = 1;
        },
        get allSelected() { return this.allPagedSelected; },
        toggleAll() { this.togglePaged(!this.allSelected); },

        init() {
            this.syncSource = this.syncCfg.defaultSource || 'google_api';
            if (this.syncSource === 'google_api' && !this.syncCfg.googleConfigured) {
                this.syncSource = this.syncCfg.desktopRoot ? 'desktop' : 'local';
            }
            this.$watch('search', () => { this.page = 1; });
            this.$watch('tab', () => { this.page = 1; });
            this.$watch('program', () => { this.page = 1; });
            this.$watch('alert', () => { this.page = 1; });

            // Toast / deep-link: open Clients Sync result popup instead of Settings migration.
            window.__openClientDriveSyncResult = (runId) => this.openSyncResult(runId);
            const deepRun = Number(new URLSearchParams(window.location.search).get('drive_sync_run') || 0);
            if (deepRun) {
                this.openSyncResult(deepRun);
                const u = new URL(window.location.href);
                u.searchParams.delete('drive_sync_run');
                history.replaceState(null, '', u.toString());
            } else {
                this.resumeActiveSync();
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
                const run = data.run;
                if (run.state === 'running') {
                    this.syncOpen = true;
                    this.syncRunning = true;
                    this.syncNeedsDecision = false;
                    this.syncStopping = !!(run.progress && run.progress.cancel_requested);
                    this.syncRunId = run.id;
                    this.syncProgress = Object.assign({ done: false }, run.progress || {});
                    this.startSyncPoll(run.id);
                    return;
                }
                if (run.state === 'awaiting_decision') {
                    this.syncNeedsDecision = true;
                    this.syncResultRunId = run.id;
                    this.syncRunId = run.id;
                    this.openSyncResult(run.id);
                }
            } catch (e) { /* ignore */ }
        },

        resumeSyncPopup() {
            if (!this.syncRunId) return;
            this.syncOpen = true;
            this.syncRunning = true;
            this.startSyncPoll(this.syncRunId);
        },

        pickStatus(t) { this.tab = t; this.alert = ''; },
        pickAlert(a) { this.alert = (this.alert === a ? '' : a); this.tab = 'all'; },
        setView(v) {
            this.view = v;
            try { localStorage.setItem('vxPendingView', v); } catch (e) {}
            const u = new URL(window.location.href);
            u.searchParams.set('tab', 'pending');
            if (v === 'tracker') { u.searchParams.set('view', 'tracker'); } else { u.searchParams.delete('view'); }
            history.replaceState(null, '', u.toString());
        },
        get trackerOn() { return this.tab === 'pending' && !this.alert && this.view === 'tracker'; },

        matchesStatus(r, tab) {
            const statusKey = r.status_key || '';
            switch (tab) {
                case 'active': return statusKey === 'active';
                case 'pending': return statusKey === 'pending';
                case 'pending_dhs': return statusKey === 'pending' && r.program === 'DHS';
                case 'pending_mich': return statusKey === 'pending' && r.program === 'MICH';
                case 'on_hold': return statusKey === 'on_hold';
                case 'denied': return statusKey === 'denied';
                case 'recovery': return statusKey === 'recovery';
                case 'discharged': return statusKey === 'discharged';
                case 'deceased': return statusKey === 'deceased';
                default: return true;
            }
        },
        matchFilters(r, tab) {
            const q = this.search.toLowerCase();
            const hay = [r.name, r.ssn_last4, r.medicaid, r.phone, r.county, r.caregiver, r.mco].filter(Boolean).join(' ').toLowerCase();
            if (q && !hay.includes(q)) return false;
            if (this.program !== 'all' && r.program !== this.program) return false;
            if (this.alert && r.auth_alert !== this.alert) return false;
            if (this.kpiFilter === 'expiring' && !r.auth_expiring) return false;
            if (this.kpiFilter === 'expired' && !r.auth_expired) return false;
            if (this.kpiFilter === 'compliance' && !r.compliance_missing) return false;
            if (this.kpiFilter === 'pending' && r.status_key !== 'pending') return false;
            return this.matchesStatus(r, tab);
        },
        get filtered() { return this.rows.filter(r => this.matchFilters(r, this.tab)); },
        countTab(t) {
            if (this.program === 'all' && !this.search && this.tabCounts[t] !== undefined) return this.tabCounts[t];
            return this.rows.filter(r => {
                const q = this.search.toLowerCase();
                const hay = [r.name, r.ssn_last4, r.medicaid, r.county, r.caregiver, r.mco].filter(Boolean).join(' ').toLowerCase();
                if (q && !hay.includes(q)) return false;
                if (this.program !== 'all' && r.program !== this.program) return false;
                return this.matchesStatus(r, t);
            }).length;
        },
        get total() { return this.filtered.length; },
        get effectivePerPage() { return this.perPage === 'all' ? (this.total || 1) : Number(this.perPage); },
        get totalPages() { return Math.max(1, Math.ceil(this.total / this.effectivePerPage)); },
        get paged() {
            const start = (this.page - 1) * this.effectivePerPage;
            return this.filtered.slice(start, start + this.effectivePerPage);
        },
        get startEntry() { return this.total === 0 ? 0 : (this.page - 1) * this.effectivePerPage + 1; },
        get endEntry() { return Math.min(this.page * this.effectivePerPage, this.total); },
        get allPagedSelected() {
            const ids = this.paged.map(r => r.id);
            return ids.length > 0 && ids.every(id => this.selected.includes(id));
        },
        toggleSelect(id) {
            this.selected = this.selected.includes(id)
                ? this.selected.filter(x => x !== id)
                : this.selected.concat([id]);
        },
        togglePaged(on) {
            const ids = this.paged.map(r => r.id);
            this.selected = on
                ? Array.from(new Set(this.selected.concat(ids)))
                : this.selected.filter(id => !ids.includes(id));
        },
        selectFiltered() {
            this.selected = this.filtered.map(r => r.id);
        },

        openSync() {
            if (!this.selected.length || !this.syncCfg.allowed) return;
            this.syncError = '';
            this.syncRunning = false;
            this.syncStopping = false;
            this.syncProgress = { progress_percent: 0, progress_message: '', done: false };
            this.syncOpen = true;
        },
        closeSync() {
            clearInterval(this.syncPollTimer);
            this.syncPollTimer = null;
            this.syncOpen = false;
            this.syncRunning = false;
            this.syncStopping = false;
        },
        url(template, id) { return String(template || '').replace('__ID__', id); },

        async startSync() {
            this.syncError = '';
            if (!this.selected.length) {
                this.syncError = 'Select at least one client.';
                return;
            }
            try {
                const body = new FormData();
                this.selected.forEach(id => body.append('client_ids[]', id));
                body.append('drive_source', this.syncSource || 'google_api');
                body.append('drive_root', this.syncCfg.desktopRoot || '');
                body.append('local_root', this.syncCfg.localRoot || '');
                body.append('drive_folder_id', this.syncCfg.googleFolderId || '');
                body.append('include_caregivers', this.syncIncludeCaregivers ? '1' : '0');
                body.append('apply_mode', this.syncApplyMode || 'fill_empty');
                if (this.syncForceReindex) body.append('force_drive_reindex', '1');
                body.append('_token', this.syncCfg.csrf);

                const res = await fetch(this.syncCfg.startUrl, {
                    method: 'POST',
                    body,
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                const data = await res.json();
                if (!res.ok || !data.ok) {
                    throw new Error(data.message || 'Could not start sync.');
                }
                this.syncRunning = true;
                this.syncStopping = false;
                this.syncRunId = data.run_id;
                this.syncProgress = Object.assign({ done: false }, data.progress || {});
                try {
                    const key = 'dm_watch_runs';
                    const ids = JSON.parse(localStorage.getItem(key) || '[]');
                    if (!ids.includes(data.run_id)) {
                        ids.push(data.run_id);
                        localStorage.setItem(key, JSON.stringify(ids.slice(-20)));
                    }
                } catch (e) { /* ignore */ }
                this.startSyncPoll(data.run_id);
            } catch (e) {
                this.syncError = e.message || 'Sync failed to start.';
            }
        },

        startSyncPoll(runId) {
            clearInterval(this.syncPollTimer);
            const ms = this.syncStopping ? 1000 : 2500;
            this.syncPollTimer = setInterval(() => this.pollSync(runId), ms);
            this.pollSync(runId);
        },

        async pollSync(runId) {
            try {
                const res = await fetch(this.url(this.syncCfg.progressUrlTemplate, runId), {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                const data = await res.json();
                if (!data.ok) return;
                const progress = data.progress || {};
                if (progress.cancel_requested) {
                    this.syncStopping = true;
                }
                const done = !!(progress.done || ['cancelled', 'failed', 'completed'].includes(progress.status));
                // While stopping, keep a clear message even if the worker still reports indexing ticks.
                if (this.syncStopping && !done) {
                    progress.progress_message = 'Stopping… finishing current Drive step';
                    progress.progress_stage = 'cancelling';
                }
                this.syncProgress = Object.assign({}, progress, { done });
                if (done) {
                    this.syncStopping = false;
                    this.syncRunning = false;
                    clearInterval(this.syncPollTimer);
                    this.syncPollTimer = null;
                    if (progress.awaiting_overwrite_decision) {
                        this.syncNeedsDecision = true;
                        this.syncResultRunId = runId;
                        this.openSyncResult(runId);
                    } else {
                        this.syncNeedsDecision = false;
                    }
                }
            } catch (e) { /* keep polling */ }
        },

        async openSyncResult(runId) {
            const id = Number(runId);
            if (!id) return;
            this.syncResultOpen = true;
            this.syncResultLoading = true;
            this.syncResultBusy = false;
            this.syncResultError = '';
            this.syncResultMessage = '';
            this.syncResultRunId = id;
            this.syncResult = {};
            try {
                const res = await fetch(this.url(this.syncCfg.progressUrlTemplate, id), {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                const data = await res.json();
                if (!res.ok || !data.ok) {
                    throw new Error(data.message || 'Could not load sync results.');
                }
                this.syncResult = data.progress || {};
                if (!this.syncResult.awaiting_overwrite_decision) {
                    this.syncResultMessage = this.syncResult.progress_message
                        || 'Sync finished. Open a chart to review filled fields and Documents.';
                }
            } catch (e) {
                this.syncResultError = e.message || 'Could not load sync results.';
            } finally {
                this.syncResultLoading = false;
            }
        },

        async decideSyncResult(mode) {
            if (!this.syncResultRunId || this.syncResultBusy) return;
            this.syncResultBusy = true;
            this.syncResultError = '';
            try {
                const body = new FormData();
                body.append('_token', this.syncCfg.csrf);
                body.append('apply_mode', mode);
                const res = await fetch(this.url(this.syncCfg.decideUrlTemplate, this.syncResultRunId), {
                    method: 'POST',
                    body,
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok || data.ok === false) {
                    throw new Error(data.message || 'Could not apply decision.');
                }
                this.syncResult = Object.assign({}, this.syncResult, data.progress || {}, {
                    awaiting_overwrite_decision: false,
                    conflicts_remaining: 0,
                });
                this.syncNeedsDecision = false;
                this.syncResultMessage = data.message || 'Decision saved.';
            } catch (e) {
                this.syncResultError = e.message || 'Could not apply decision.';
            } finally {
                this.syncResultBusy = false;
            }
        },

        dismissSyncUi() {
            clearInterval(this.syncPollTimer);
            this.syncPollTimer = null;
            this.syncStopping = false;
            this.syncRunning = false;
            this.syncOpen = false;
            this.syncProgress = Object.assign({}, this.syncProgress, { done: true });
        },

        async stopSync(force = false) {
            if (!this.syncRunId || this.syncProgress.done) return;
            if (this.syncStopping && !force) return;
            this.syncStopping = true;
            this.syncError = '';
            this.syncProgress = Object.assign({}, this.syncProgress, {
                progress_message: force ? 'Force-stopping…' : 'Stopping… finishing current Drive step',
                progress_stage: 'cancelling',
                cancel_requested: true,
            });
            // Poll faster while waiting for the worker to honor cancel.
            this.startSyncPoll(this.syncRunId);
            try {
                const body = new FormData();
                body.append('_token', this.syncCfg.csrf);
                if (force) body.append('force', '1');
                const res = await fetch(this.url(this.syncCfg.stopUrlTemplate, this.syncRunId), {
                    method: 'POST',
                    body,
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok || data.ok === false) {
                    // Worker already gone — still unblock the UI.
                    if (force) {
                        this.dismissSyncUi();
                        return;
                    }
                    this.syncError = data.message || 'Could not stop sync.';
                    return;
                }
                if (data.progress) {
                    const progress = data.progress;
                    const done = !!(progress.done || ['cancelled', 'failed', 'completed'].includes(progress.status));
                    this.syncProgress = Object.assign({}, progress, {
                        done,
                        progress_message: done ? (progress.progress_message || 'Sync stopped.') : 'Stopping… finishing current Drive step',
                    });
                    if (done) {
                        this.syncStopping = false;
                        this.syncRunning = false;
                        clearInterval(this.syncPollTimer);
                        this.syncPollTimer = null;
                    }
                }
                if (force) {
                    this.dismissSyncUi();
                }
            } catch (e) {
                if (force) {
                    this.dismissSyncUi();
                    return;
                }
                this.syncError = e.message || 'Could not stop sync.';
            }
        },

        async forceStopSync() {
            await this.stopSync(true);
        },
    };
}


</script>
