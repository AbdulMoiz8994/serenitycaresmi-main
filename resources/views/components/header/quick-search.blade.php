{{-- Header search (Sep 30 2026): works on every page. Click or Ctrl/⌘ K. Results follow the person's permissions. --}}
<button type="button" id="vxSearchBtn" class="vxq-btn" aria-label="Search (Ctrl K)">
    <svg width="17" height="17" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
    <span class="vxq-btn-t">Search clients, caregivers, pages, settings</span>
    <kbd id="vxSearchKbd">Ctrl K</kbd>
</button>
<style>
.vxq-btn{display:flex;align-items:center;gap:8px;flex:1;max-width:400px;min-width:0;background:rgba(255,255,255,.75);border:1px solid rgba(203,213,225,.8);border-radius:10px;padding:7px 11px;font-size:13px;color:#64748b;cursor:text;text-align:left;font-family:inherit;transition:border-color .15s,color .15s}
.vxq-btn:hover{border-color:#E569B6;color:#E569B6}
.vxq-btn svg{flex:none}
.vxq-btn-t{white-space:nowrap;overflow:hidden;text-overflow:ellipsis;min-width:0}
.vxq-btn kbd{margin-left:auto;flex:none;font:700 10.5px 'Instrument Sans',ui-sans-serif,sans-serif;border:1px solid #cbd5e1;border-radius:6px;padding:1px 6px;background:#F8F9FB;color:#7b8b87}
@media (max-width:767px){.vxq-btn-t,.vxq-btn kbd{display:none}.vxq-btn{flex:0 0 auto;padding:7px}}
.vxq-ov{position:fixed;inset:0;background:rgba(10,30,27,.42);display:flex;justify-content:center;align-items:flex-start;padding:11vh 16px;z-index:9998;font-family:'Instrument Sans',ui-sans-serif,system-ui,sans-serif}
.vxq{width:min(640px,100%);background:#fff;border-radius:16px;box-shadow:0 30px 80px rgba(0,0,0,.3);overflow:hidden;color:#0F172A}
.vxq-in{display:flex;align-items:center;gap:10px;padding:14px 16px;border-bottom:1px solid #e5e7eb}
.vxq-in input{flex:1;border:0;outline:0;font-size:16px;background:transparent}
.vxq-in kbd{font:700 11px 'Instrument Sans',sans-serif;border:1px solid #e5e7eb;border-radius:6px;padding:1px 6px;color:#7b8b87}
.vxq-res{max-height:56vh;overflow:auto;padding:4px 0}
.vxq-g{font-size:10.5px;font-weight:800;letter-spacing:.12em;text-transform:uppercase;color:#7b8b87;padding:10px 16px 4px}
.vxq-r{display:flex;align-items:center;gap:10px;padding:8px 16px;cursor:pointer;text-decoration:none;color:#0F172A}
.vxq-r.sel,.vxq-r:hover{background:#FCE8F5}
.vxq-r span{font-weight:600;font-size:14px;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.vxq-r small{margin-left:auto;color:#7b8b87;font-size:12px;white-space:nowrap;padding-left:10px}
.vxq-empty{padding:14px 16px;color:#7b8b87;font-size:13.5px}
.vxq-f{display:flex;flex-wrap:wrap;gap:14px;padding:9px 16px;border-top:1px solid #e5e7eb;font-size:11.5px;color:#7b8b87}
</style>
<script>
(function () {
    if (window.vxSearch) return;
    const URL_Q = @js(route('search.quick')), URL_PAGE = @js(route('search.global'));
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    let ov = null, timer = null, seq = 0, recent = [];
    try { recent = JSON.parse(sessionStorage.getItem('vxRecentSearch') || '[]'); } catch (e) {}
    function remember(item) {
        recent = [item].concat(recent.filter(r => r.url !== item.url)).slice(0, 5);
        try { sessionStorage.setItem('vxRecentSearch', JSON.stringify(recent)); } catch (e) {}
    }
    function rows(groups) {
        const box = ov.querySelector('.vxq-res');
        if (!groups.length) { box.innerHTML = '<div class="vxq-empty">No matches. Try a name, phone number, invoice number, page or setting.</div>'; return; }
        box.innerHTML = groups.map(g => '<div class="vxq-g">' + esc(g.label) + '</div>' + g.items.map(i =>
            '<a class="vxq-r" href="' + esc(i.url) + '" data-label="' + esc(i.label) + '" data-sub="' + esc(i.sub) + '"><span>' + esc(i.label) + '</span><small>' + esc(i.sub) + '</small></a>').join('')).join('');
        const first = box.querySelector('.vxq-r'); if (first) first.classList.add('sel');
    }
    function showRecent() {
        const box = ov.querySelector('.vxq-res');
        box.innerHTML = recent.length ? '<div class="vxq-g">Recent</div>' + recent.map(i => '<a class="vxq-r" href="' + esc(i.url) + '" data-label="' + esc(i.label) + '" data-sub="' + esc(i.sub) + '"><span>' + esc(i.label) + '</span><small>' + esc(i.sub) + '</small></a>').join('')
            : '<div class="vxq-empty">Type at least 2 letters. Searches clients, caregivers, staff, directory, invoices, pages and settings you can open.</div>';
    }
    async function run(q) {
        const my = ++seq;
        if (q.trim().length < 2) { showRecent(); return; }
        try {
            const r = await fetch(URL_Q + '?q=' + encodeURIComponent(q), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
            if (my !== seq || !ov) return;
            if (!r.ok) { ov.querySelector('.vxq-res').innerHTML = '<div class="vxq-empty">Search is unavailable right now.</div>'; return; }
            const j = await r.json(); rows(j.groups || []);
        } catch (e) { if (ov) ov.querySelector('.vxq-res').innerHTML = '<div class="vxq-empty">Couldn’t reach the server.</div>'; }
    }
    function move(d) {
        const r = [...ov.querySelectorAll('.vxq-r')]; if (!r.length) return;
        let i = r.findIndex(x => x.classList.contains('sel')); if (i >= 0) r[i].classList.remove('sel');
        i = Math.max(0, Math.min(r.length - 1, i + d)); r[i].classList.add('sel'); r[i].scrollIntoView({ block: 'nearest' });
    }
    function close() { if (ov) { ov.remove(); ov = null; } }
    function open() {
        if (ov) return;
        ov = document.createElement('div'); ov.className = 'vxq-ov';
        ov.innerHTML = '<div class="vxq" role="dialog" aria-modal="true" aria-label="Search"><div class="vxq-in"><svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></svg><input type="text" placeholder="Search clients, caregivers, pages, settings…" autocomplete="off" aria-label="Search"><kbd>Esc</kbd></div><div class="vxq-res"></div><div class="vxq-f"><span>Results follow your permissions</span><span>Never searches SSN or Medicaid ID</span><span>↑ ↓ to move · Enter to open</span></div></div>';
        document.body.appendChild(ov);
        const input = ov.querySelector('input');
        ov.addEventListener('click', e => {
            if (e.target === ov) { close(); return; }
            const a = e.target.closest('.vxq-r'); if (a) remember({ label: a.dataset.label, sub: a.dataset.sub, url: a.getAttribute('href') });
        });
        input.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(() => run(input.value), 180); });
        input.addEventListener('keydown', e => {
            if (e.key === 'ArrowDown') { e.preventDefault(); move(1); }
            else if (e.key === 'ArrowUp') { e.preventDefault(); move(-1); }
            else if (e.key === 'Escape') { close(); }
            else if (e.key === 'Enter') {
                e.preventDefault();
                const sel = ov.querySelector('.vxq-r.sel');
                if (sel) { remember({ label: sel.dataset.label, sub: sel.dataset.sub, url: sel.getAttribute('href') }); location.href = sel.getAttribute('href'); }
                else if (input.value.trim().length >= 2) { location.href = URL_PAGE + '?q=' + encodeURIComponent(input.value.trim()); }
            }
        });
        showRecent(); input.focus();
    }
    window.vxSearch = { open, close };
    document.getElementById('vxSearchBtn')?.addEventListener('click', open);
    if (/Mac|iPhone|iPad/.test(navigator.platform || '')) { const k = document.getElementById('vxSearchKbd'); if (k) k.textContent = '⌘ K'; }
    document.addEventListener('keydown', e => {
        if ((e.ctrlKey || e.metaKey) && !e.shiftKey && !e.altKey && (e.key === 'k' || e.key === 'K')) { e.preventDefault(); ov ? close() : open(); }
    });
})();
</script>
