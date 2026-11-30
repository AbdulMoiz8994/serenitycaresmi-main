{{-- Header bell (Sep 30 2026): real items only — approvals you can act on, your messages, and (Owner) system notices. --}}
@php
    $vxBellCount = 0;
    try { $vxBellCount = auth()->check() ? app(\App\Services\BellService::class)->unreadCount(auth()->user()) : 0; } catch (\Throwable $e) { report($e); }
@endphp
<style>
#vxBell{position:relative}
.vxb-btn{position:relative;padding:8px;color:#64748b;background:none;border:0;cursor:pointer;display:flex}
.vxb-btn:hover{color:#E569B6}
.vxb-n{position:absolute;top:2px;right:1px;min-width:17px;height:17px;padding:0 4px;border-radius:999px;background:#6ECED9;color:#1b1305;font:900 10px/17px 'Instrument Sans',ui-sans-serif,sans-serif;text-align:center}
.vxb-p{position:absolute;right:0;top:calc(100% + 8px);width:400px;max-width:92vw;background:#fff;border:1px solid #e5e7eb;border-radius:16px;box-shadow:0 20px 50px rgba(16,42,38,.2);z-index:60;overflow:hidden;font-family:'Instrument Sans',ui-sans-serif,system-ui,sans-serif;color:#0F172A}
.vxb-h{display:flex;align-items:center;gap:8px;padding:12px 16px;border-bottom:1px solid #F8F9FB}
.vxb-h b{flex:1;font-size:14px}
.vxb-link{background:none;border:0;font:700 12px 'Instrument Sans',sans-serif;color:#E569B6;cursor:pointer;text-decoration:none}
.vxb-link:hover{text-decoration:underline}
.vxb-tabs{display:flex;flex-wrap:wrap;gap:4px;padding:8px 12px;border-bottom:1px solid #F8F9FB}
.vxb-tab{border:0;background:none;border-radius:999px;padding:4px 10px;font:700 12px 'Instrument Sans',sans-serif;color:#7b8b87;cursor:pointer}
.vxb-tab.on{background:#FCE8F5;color:#C94A9A}
.vxb-list{max-height:400px;overflow:auto}
.vxb-i{display:flex;gap:10px;padding:11px 16px;border-bottom:1px solid #f1f5f3;text-decoration:none;color:#0F172A}
.vxb-i:hover{background:#F8F9FB}
.vxb-dot{margin-top:6px;width:8px;height:8px;border-radius:50%;flex:none}
.vxb-t{display:block;font-size:13px;font-weight:800}
.vxb-i.read .vxb-t{font-weight:600;color:#5f716d}
.vxb-s{display:block;font-size:12px;color:#7b8b87;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.vxb-w{font-size:11px;color:#9aa8a4;flex:none}
.vxb-e{padding:26px 16px;text-align:center;font-size:13px;color:#7b8b87}
.vxb-f{display:flex;justify-content:space-between;padding:10px 16px;border-top:1px solid #F8F9FB;font-size:12px}
.vxb-f a{color:#E569B6;font-weight:700;text-decoration:none}.vxb-f a+a{color:#7b8b87;font-weight:600}
</style>
<div id="vxBell">
    <button type="button" id="vxBellBtn" class="vxb-btn" aria-label="Notifications" aria-haspopup="true" aria-expanded="false">
        <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"></path></svg>
        <span id="vxBellCount" class="vxb-n" @if(! $vxBellCount) hidden @endif>{{ $vxBellCount > 99 ? '99+' : $vxBellCount }}</span>
    </button>
    <div id="vxBellPanel" hidden class="vxb-p">
        <div class="vxb-h">
            <b>Notifications</b>
            <button type="button" id="vxBellAll" class="vxb-link">Mark all read</button>
        </div>
        <div id="vxBellTabs" class="vxb-tabs"></div>
        <div id="vxBellList" class="vxb-list"><div class="vxb-e">Loading…</div></div>
        <div class="vxb-f">
            <a href="{{ route('notifications.page') }}">View all</a>
            <a href="{{ route('profile') }}#notices">What reaches me</a>
        </div>
    </div>
</div>
<script>
(function () {
    if (window.__vxBell) return; window.__vxBell = true;
    const URL_LIST = @js(route('bell.index')), URL_READ = @js(route('bell.read')), URL_ALL = @js(route('bell.read-all'));
    const CSRF = @js(csrf_token());
    const $ = id => document.getElementById(id);
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    let data = null, tab = 'All';
    function setCount(n) { const b = $('vxBellCount'); if (!b) return; b.hidden = !n; b.textContent = n > 99 ? '99+' : n; }
    function when(at) {
        if (!at) return '';
        const d = new Date(at.replace(' ', 'T')), s = (Date.now() - d.getTime()) / 1000;
        if (isNaN(s)) return '';
        if (s < 3600) return Math.max(1, Math.round(s / 60)) + ' min';
        if (s < 86400) return Math.round(s / 3600) + ' h';
        return d.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
    }
    function draw() {
        const cats = ['All', 'Approvals', 'Messages', 'System'];
        $('vxBellTabs').innerHTML = cats.map(c => {
            const n = c === 'All' ? data.unread : (data.counts[c] || 0);
            return '<button type="button" data-tab="' + c + '" class="vxb-tab' + (c === tab ? ' on' : '') + '">' + c + (n ? ' ' + n : '') + '</button>';
        }).join('');
        const items = data.items.filter(i => tab === 'All' || i.cat === tab);
        $('vxBellList').innerHTML = items.length ? items.map(i =>
            '<a href="' + esc(i.url) + '" data-key="' + esc(i.key) + '" class="vxb-i' + (i.read ? ' read' : '') + '">' +
            '<span class="vxb-dot" style="background:' + (i.read ? 'transparent' : (i.urgent ? '#a8321f' : '#6ECED9')) + '"></span>' +
            '<span style="min-width:0;flex:1"><span class="vxb-t">' + esc(i.title) + '</span>' +
            '<span class="vxb-s">' + esc(i.sub) + '</span></span>' +
            '<span class="vxb-w">' + esc(i.at ? when(i.at) : i.cat) + '</span></a>').join('')
            : '<div class="vxb-e">Nothing here. You’re up to date.</div>';
    }
    async function load() {
        try {
            const r = await fetch(URL_LIST, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' });
            if (!r.ok) throw 0;
            data = await r.json(); setCount(data.unread); draw();
        } catch (e) { $('vxBellList').innerHTML = '<div class="vxb-e">Couldn’t load notifications.</div>'; }
    }
    function post(url, body) {
        return fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF }, body: JSON.stringify(body || {}) });
    }
    function toggle(open) {
        const p = $('vxBellPanel'); const show = open ?? p.hidden;
        p.hidden = !show; $('vxBellBtn').setAttribute('aria-expanded', show ? 'true' : 'false');
        if (show) load();
    }
    document.addEventListener('DOMContentLoaded', () => {
        $('vxBellBtn')?.addEventListener('click', e => { e.stopPropagation(); toggle(); });
        $('vxBellTabs')?.addEventListener('click', e => { const b = e.target.closest('[data-tab]'); if (b) { tab = b.dataset.tab; draw(); } });
        $('vxBellAll')?.addEventListener('click', async () => { await post(URL_ALL); await load(); });
        $('vxBellList')?.addEventListener('click', e => {
            const a = e.target.closest('a[data-key]'); if (!a) return;
            e.preventDefault();
            post(URL_READ, { key: a.dataset.key }).finally(() => { location.href = a.getAttribute('href'); });
        });
        document.addEventListener('click', e => { if (!e.target.closest('#vxBell')) { const p = $('vxBellPanel'); if (p && !p.hidden) toggle(false); } });
        document.addEventListener('keydown', e => { if (e.key === 'Escape') { const p = $('vxBellPanel'); if (p && !p.hidden) toggle(false); } });
        // Keep the count fresh while the page is open.
        setInterval(async () => {
            if (document.hidden) return;
            try { const r = await fetch(URL_LIST, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' }); if (r.ok) { const j = await r.json(); setCount(j.unread); if (!$('vxBellPanel').hidden) { data = j; draw(); } } } catch (e) {}
        }, 120000);
    });
})();
</script>
