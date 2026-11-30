import toastr from 'toastr';

const STORAGE_KEY = 'dm_watch_runs';
const SEEN_KEY = 'dm_watch_seen';

/** Prevent duplicate watchers if app.js boots more than once (Vite HMR / soft navigations). */
let watchStarted = false;
let pollTimer = null;
let inFlight = false;
let idleCycles = 0;

function loadJson(key, fallback) {
    try {
        const raw = localStorage.getItem(key);
        if (! raw) return fallback;
        const parsed = JSON.parse(raw);
        return parsed ?? fallback;
    } catch {
        return fallback;
    }
}

function saveJson(key, value) {
    try {
        localStorage.setItem(key, JSON.stringify(value));
    } catch {
        // ignore quota / private mode
    }
}

export function trackRun(runId) {
    const id = Number(runId);
    if (! id) return;
    const ids = loadJson(STORAGE_KEY, []);
    if (! ids.includes(id)) {
        ids.push(id);
        saveJson(STORAGE_KEY, ids.slice(-20));
    }
}

function clearTrackedRuns() {
    saveJson(STORAGE_KEY, []);
}

function markSeen(runId, signature) {
    const seen = loadJson(SEEN_KEY, {});
    seen[String(runId)] = signature;
    saveJson(SEEN_KEY, seen);
}

function wasSeen(runId, signature) {
    const seen = loadJson(SEEN_KEY, {});
    return seen[String(runId)] === signature;
}

function toastTitle(run) {
    return run?.client_sync ? 'Sync from Drive' : 'Document Migration';
}

function actionLabel(run, kind) {
    if (run?.client_sync) {
        if (kind === 'decide') return 'Review on Clients';
        if (kind === 'open') return 'Open on Clients';
        return 'View on Clients';
    }
    if (kind === 'decide') return 'Decide now';
    if (kind === 'open') return 'Open';
    return 'View results';
}

function actionHref(run) {
    return run?.url || '#';
}

function actionLink(run, kind, color) {
    const label = actionLabel(run, kind);
    const href = actionHref(run);
    const cls = run?.client_sync ? 'dm-client-sync-link' : '';
    return `<a href="${href}" class="${cls}" data-run-id="${run.id}" style="color:${color};font-weight:700;text-decoration:underline">${label}</a>`;
}

function notify(type, title, message, options = {}) {
    const fn = toastr[type] || toastr.info;
    fn(message, title, {
        timeOut: options.sticky ? 0 : 7000,
        extendedTimeOut: options.sticky ? 0 : 3000,
        closeButton: true,
        progressBar: ! options.sticky,
        preventDuplicates: true,
        ...options,
    });
}

function stopPolling() {
    if (pollTimer) {
        window.clearTimeout(pollTimer);
        pollTimer = null;
    }
}

function scheduleNext(ms) {
    stopPolling();
    pollTimer = window.setTimeout(tick, ms);
}

/**
 * Clients Sync toasts should open the Clients popup when already on /clients,
 * otherwise navigate to Clients with ?drive_sync_run=.
 */
function bindClientSyncToastClicks() {
    if (document.documentElement.dataset.dmClientSyncClicks === '1') {
        return;
    }
    document.documentElement.dataset.dmClientSyncClicks = '1';
    document.addEventListener('click', (event) => {
        const link = event.target?.closest?.('a.dm-client-sync-link');
        if (! link) return;
        const runId = Number(link.getAttribute('data-run-id') || 0);
        if (! runId) return;

        const onClients = /\/clients\/?$/.test(window.location.pathname)
            || window.location.pathname.endsWith('/clients');
        if (onClients && typeof window.__openClientDriveSyncResult === 'function') {
            event.preventDefault();
            window.__openClientDriveSyncResult(runId);
            return;
        }
        // Leave default navigation to clients.index?drive_sync_run=…
    });
}

async function pollActive(url) {
    const { data } = await window.axios.get(url, { headers: { Accept: 'application/json' } });
    if (! data?.ok) return 0;

    const runs = Array.isArray(data.runs) ? data.runs : [];
    for (const run of runs) {
        trackRun(run.id);
        const signature = [
            run.status,
            run.progress_stage,
            run.progress_percent,
            run.progress_message,
            run.awaiting_overwrite_decision ? 'await' : '',
            run.conflicts_remaining || 0,
            run.client_sync ? 'cs' : 'dm',
        ].join('|');

        if (wasSeen(run.id, signature)) {
            continue;
        }
        markSeen(run.id, signature);

        // Only toast on terminal / decision states — not every mid-run progress tick.
        if (run.is_actively_running) {
            continue;
        }

        const title = toastTitle(run);

        if (run.awaiting_overwrite_decision) {
            notify(
                'warning',
                title,
                `Run #${run.id}: extraction finished with ${run.conflicts_remaining || 0} conflict(s). Choose fill-empty vs overwrite. ${actionLink(run, 'decide', '#92400e')}`,
                { escapeHtml: false, sticky: true }
            );
            continue;
        }

        if (run.status === 'failed') {
            notify(
                'error',
                title,
                `Run #${run.id}: ${run.progress_message || 'Failed'}. ${actionLink(run, 'open', '#991b1b')}`,
                { escapeHtml: false, timeOut: 12000 }
            );
            continue;
        }

        if (run.status === 'cancelled') {
            notify(
                'warning',
                title,
                `Run #${run.id}: ${run.client_sync ? 'sync' : 'scan'} stopped. ${actionLink(run, 'open', '#92400e')}`,
                { escapeHtml: false, timeOut: 8000 }
            );
            continue;
        }

        if (run.status === 'completed' || run.field_extract_status === 'completed') {
            notify(
                'success',
                title,
                `Run #${run.id}: ${run.progress_message || 'Complete'}. ${actionLink(run, 'view', '#065f46')}`,
                { escapeHtml: false, timeOut: 10000 }
            );
        }
    }

    return runs.length;
}

let activeUrl = null;
let basePollMs = 8000;

async function tick() {
    if (! activeUrl || inFlight) {
        return;
    }
    if (document.hidden) {
        scheduleNext(basePollMs * 4);
        return;
    }

    inFlight = true;
    try {
        const count = await pollActive(activeUrl);
        if (count > 0) {
            idleCycles = 0;
            scheduleNext(basePollMs);
            return;
        }

        // No active / awaiting runs: back off, then stop (don't hang every page).
        idleCycles += 1;
        if (idleCycles >= 3) {
            clearTrackedRuns();
            stopPolling();
            return;
        }
        scheduleNext(basePollMs * Math.min(8, 2 ** idleCycles));
    } catch {
        scheduleNext(basePollMs * 4);
    } finally {
        inFlight = false;
    }
}

/**
 * Global document-migration toast watcher.
 * Only keeps polling while migrations are active; stops when idle so Billing
 * and other pages are not flooded with /settings/document-migration/my-active.
 */
export function initDocumentMigrationWatch() {
    if (watchStarted) {
        return;
    }

    const cfgEl = document.getElementById('dm-watch-config');
    if (! cfgEl) {
        return;
    }

    let cfg = {};
    try {
        cfg = JSON.parse(cfgEl.textContent || '{}');
    } catch {
        return;
    }

    if (! cfg.activeUrl) {
        return;
    }

    watchStarted = true;
    activeUrl = cfg.activeUrl;
    basePollMs = Math.max(5000, Number(cfg.pollMs || 8000));
    bindClientSyncToastClicks();

    if (cfg.watchRunId) {
        trackRun(cfg.watchRunId);
    }

    const flashRun = cfgEl.dataset.watchRun;
    if (flashRun) {
        trackRun(flashRun);
    }

    const hasTracked = loadJson(STORAGE_KEY, []).length > 0;
    const forceWatch = Boolean(cfg.watchRunId || flashRun);

    // Most pages: one cheap check. Only keep a timer if something is actually running.
    if (! forceWatch && ! hasTracked) {
        pollActive(activeUrl)
            .then((count) => {
                if (count > 0) {
                    idleCycles = 0;
                    scheduleNext(basePollMs);
                }
            })
            .catch(() => {});
        return;
    }

    tick();
}
