{{-- Secure save (Sep 30 2026): review old → new before saving; locked sections ask for the authenticator code.
     The server enforces the same rules (SettingsGuard) — this is the friendly front of it. --}}
@php
    $vxUser = auth()->user();
    $vxEnrolled = $vxUser ? app(\App\Services\TotpAuthService::class)->isEnrolled($vxUser) : false;
    $vxLeft = \App\Support\SettingsUnlock::required()
        ? max(0, \App\Support\SettingsUnlock::until(request()) - time())
        : 86400;
@endphp
<style>
.vxs-ov{position:fixed;inset:0;background:rgba(10,30,27,.45);display:flex;align-items:flex-start;justify-content:center;padding:9vh 16px;z-index:9999;font-family:'Instrument Sans',ui-sans-serif,system-ui,sans-serif}
.vxs-m{background:#fff;border-radius:16px;width:min(560px,100%);box-shadow:0 30px 80px rgba(0,0,0,.3);overflow:hidden;color:#0F172A}
.vxs-h{padding:18px 20px 4px}.vxs-h h3{margin:0;font-size:18px;font-weight:800}.vxs-h p{margin:4px 0 0;color:#5f716d;font-size:13px}
.vxs-b{padding:8px 20px 14px;max-height:55vh;overflow:auto}
.vxs-d{border:1px solid #e5e7eb;border-radius:10px;margin:8px 0}
.vxs-d div{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:10px;padding:8px 12px;border-top:1px solid #F8F9FB;font-size:13.5px}
.vxs-d div:first-child{border-top:0}.vxs-d s{color:#8a9a96}.vxs-d b{color:#C94A9A}
.vxs-d .n{color:#5f716d;font-style:italic}
.vxs-otp{display:flex;gap:8px;margin:10px 0 4px}
.vxs-otp input{width:44px;height:50px;text-align:center;font-size:21px;font-weight:800;border:1px solid #e5e7eb;border-radius:10px;outline:none}
.vxs-otp input:focus{border-color:#E569B6;box-shadow:0 0 0 3px rgba(229,105,182,.15)}
.vxs-pw{width:100%;border:1px solid #e5e7eb;border-radius:10px;padding:10px 12px;margin:10px 0 4px;font-size:15px}
.vxs-err{background:#fbe9e5;color:#a8321f;border-radius:9px;padding:8px 11px;font-size:13px;margin-top:8px}
.vxs-note{color:#7b8b87;font-size:12px}
.vxs-f{display:flex;gap:8px;justify-content:flex-end;padding:13px 20px;background:#F8F9FB;border-top:1px solid #e5e7eb}
.vxs-f button{border:1px solid #e5e7eb;background:#fff;border-radius:9px;padding:8px 15px;font-weight:700;font-size:13.5px;cursor:pointer;color:#0F172A}
.vxs-f .go{background:#0F172A;border-color:#0F172A;color:#fff}.vxs-f .go:disabled{opacity:.45;cursor:not-allowed}
</style>
<script>
(function () {
    if (window.__vxSecureSave) return; window.__vxSecureSave = true;
    const CFG = {
        unlockUrl: @js(route('settings.unlock')),
        csrf: @js(csrf_token()),
        enrolled: @js($vxEnrolled),
        openedAt: @js(time()),
        deadline: Date.now() + @js($vxLeft) * 1000,
    };
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const SECRET = /password|secret|api_?key|token|client_id|account_?key/i;
    const unlocked = () => Date.now() < CFG.deadline;

    function inScope(f) {
        if (!(f instanceof HTMLFormElement)) return false;
        if ((f.getAttribute('method') || 'get').toLowerCase() !== 'post') return false;
        if (f.hasAttribute('data-no-review')) return false;
        if (f.getAttributeNames().some(a => a === '@submit' || a.startsWith('@submit.') || a.startsWith('x-on:submit'))) return false;
        return f.hasAttribute('data-secure-save') || !!f.closest('[data-settings-panel]');
    }
    function isLocked(f) {
        const own = f.getAttribute('data-lock');
        if (own !== null) return own === '1';
        const p = f.closest('[data-lock]');
        return !!p && p.getAttribute('data-lock') === '1';
    }
    function sectionOf(f) {
        return f.getAttribute('data-section') || f.closest('[data-section]')?.getAttribute('data-section') || 'this section';
    }
    function snap(f) {
        const m = new Map();
        for (const [k, v] of new FormData(f).entries()) {
            if (k === '_token' || k === '_method' || k === '_opened_at' || k === '_tab') continue;
            const val = v instanceof File ? (v.name || '') : String(v);
            if (k.endsWith('[]')) m.set(k, (m.has(k) ? m.get(k) + ', ' : '') + val); else m.set(k, val);
        }
        return m;
    }
    function labelFor(f, name) {
        const el = f.querySelector('[name="' + CSS.escape(name) + '"]');
        if (el) {
            if (el.dataset.label) return el.dataset.label;
            if (el.id) { const l = document.querySelector('label[for="' + CSS.escape(el.id) + '"]'); if (l) return l.textContent.trim(); }
            let n = el.parentElement;
            for (let i = 0; i < 5 && n && n !== f; i++, n = n.parentElement) {
                const l = [...n.querySelectorAll('label, .field-label, h4')].find(x => !x.contains(el) && x.textContent.trim().length > 1 && x.textContent.trim().length < 70);
                if (l) return l.textContent.trim().replace(/\s+/g, ' ');
                const lab = n.getAttribute && n.getAttribute('label'); if (lab) return lab;
            }
        }
        const parts = name.replace(/\]/g, '').split('[').filter(p => p !== '' && isNaN(p));
        return (parts.slice(-1)[0] || name).replace(/_/g, ' ').replace(/^./, c => c.toUpperCase());
    }
    function pretty(f, name, v) {
        if (v === undefined || v === '') return '(blank)';
        const el = f.querySelector('[name="' + CSS.escape(name) + '"]');
        if (el && el.tagName === 'SELECT') { const o = [...el.options].find(o => o.value === v); if (o) return o.textContent.trim(); }
        if (el && el.type === 'checkbox' || (v === '1' || v === '0') && f.querySelectorAll('[name="' + CSS.escape(name) + '"]').length > 1) return v === '1' ? 'On' : 'Off';
        return v.length > 70 ? v.slice(0, 70) + '…' : v;
    }
    function diff(f) {
        const a = f.__vxSnap || new Map(), b = snap(f);
        const lines = [], lists = {};
        for (const k of new Set([...a.keys(), ...b.keys()])) {
            if (a.get(k) === b.get(k)) continue;
            const m = k.match(/^([^\[]+)\[(\d+)\]/);
            if (m) { (lists[m[1]] = lists[m[1]] || new Set()).add(m[2]); continue; }
            const secret = SECRET.test(k) || f.querySelector('[name="' + CSS.escape(k) + '"]')?.type === 'password';
            lines.push(secret ? [labelFor(f, k), null, 'new value (hidden)'] : [labelFor(f, k), pretty(f, k, a.get(k)), pretty(f, k, b.get(k))]);
        }
        for (const [root, idx] of Object.entries(lists)) {
            lines.push([root.replace(/_/g, ' ').replace(/^./, c => c.toUpperCase()) + ' list', null, idx.size + ' row' + (idx.size > 1 ? 's' : '') + ' added, removed or edited']);
        }
        return lines;
    }
    function close() { document.getElementById('vxs-ov')?.remove(); }
    function open(f, submitter) {
        const locked = isLocked(f), lines = diff(f), needCode = locked && !unlocked();
        const action = (submitter?.textContent || '').trim().replace(/\s+/g, ' ');
        const title = lines.length ? 'Save ' + sectionOf(f) + '?' : (action || 'Confirm');
        const body = lines.length
            ? '<div class="vxs-d">' + lines.slice(0, 12).map(l => '<div><span>' + esc(l[0]) + '</span><span>' + (l[1] === null ? '<span class="n">' + esc(l[2]) + '</span>' : '<s>' + esc(l[1]) + '</s> → <b>' + esc(l[2]) + '</b>') + '</span></div>').join('') + (lines.length > 12 ? '<div><span class="n">+' + (lines.length - 12) + ' more changes</span><span></span></div>' : '') + '</div>'
            : '<p class="vxs-note" style="font-size:13.5px;color:#2A3632">' + (action ? 'This will: <b>' + esc(action) + '</b> (' + esc(sectionOf(f)) + ').' : 'No field values changed. Continue?') + '</p>';
        const code = !needCode ? '' : (CFG.enrolled
            ? '<p style="margin:12px 0 0;font-weight:700">Enter the 6-digit code from your authenticator app</p><div class="vxs-otp">' + '<input inputmode="numeric" autocomplete="one-time-code" maxlength="1" aria-label="Digit">'.repeat(6) + '</div><p class="vxs-note">One code unlocks locked sections for a short time. 5 wrong codes locks your sign-in for 15 minutes.</p>'
            : '<p style="margin:12px 0 0;font-weight:700">Confirm with your password</p><input class="vxs-pw" type="password" autocomplete="current-password" aria-label="Password"><p class="vxs-note">You have no authenticator set up, so your password confirms this change.</p>');
        const ov = document.createElement('div');
        ov.className = 'vxs-ov'; ov.id = 'vxs-ov';
        ov.innerHTML = '<div class="vxs-m" role="dialog" aria-modal="true"><div class="vxs-h"><h3>' + esc(title) + '</h3>' + (locked ? '<p>' + esc(sectionOf(f)) + ' is locked: Owner only' + (needCode ? ', code needed.' : ' · unlocked now.') + '</p>' : '<p>Check the change, then save. It goes into Change history.</p>') + '</div><div class="vxs-b">' + body + code + '<div class="vxs-err" hidden></div></div><div class="vxs-f"><button type="button" data-x>Cancel</button><button type="button" class="go" data-go ' + (needCode ? 'disabled' : '') + '>' + (lines.length ? 'Save' : 'Confirm') + '</button></div></div>';
        document.body.appendChild(ov);
        const go = ov.querySelector('[data-go]'), err = ov.querySelector('.vxs-err');
        ov.querySelector('[data-x]').onclick = close;
        ov.addEventListener('click', e => { if (e.target === ov) close(); });
        const digits = [...ov.querySelectorAll('.vxs-otp input')], pw = ov.querySelector('.vxs-pw');
        const ready = () => { go.disabled = needCode && (CFG.enrolled ? digits.some(d => !d.value) : !(pw && pw.value)); };
        digits.forEach((d, i) => {
            d.addEventListener('input', () => { d.value = d.value.replace(/\D/g, '').slice(0, 1); if (d.value && digits[i + 1]) digits[i + 1].focus(); ready(); });
            d.addEventListener('keydown', e => { if (e.key === 'Backspace' && !d.value && digits[i - 1]) digits[i - 1].focus(); if (e.key === 'Enter' && !go.disabled) go.click(); });
            d.addEventListener('paste', e => { const t = (e.clipboardData?.getData('text') || '').replace(/\D/g, '').slice(0, 6); if (t.length === 6) { e.preventDefault(); digits.forEach((x, j) => x.value = t[j]); ready(); go.focus(); } });
        });
        pw?.addEventListener('input', ready);
        pw?.addEventListener('keydown', e => { if (e.key === 'Enter' && !go.disabled) go.click(); });
        (digits[0] || pw || go).focus();
        go.onclick = async () => {
            go.disabled = true; err.hidden = true;
            if (needCode) {
                try {
                    const r = await fetch(CFG.unlockUrl, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CFG.csrf, 'X-Requested-With': 'XMLHttpRequest' },
                        body: JSON.stringify(CFG.enrolled ? { code: digits.map(d => d.value).join('') } : { password: pw.value }) });
                    const j = await r.json().catch(() => ({}));
                    if (!r.ok || !j.ok) { err.textContent = j.message || 'That didn’t work.'; err.hidden = false; digits.forEach(d => d.value = ''); if (pw) pw.value = ''; (digits[0] || pw).focus(); ready(); return; }
                    CFG.deadline = Date.now() + Math.max(60, (j.until - Math.floor(Date.now() / 1000))) * 1000;
                    tick();
                } catch (e) { err.textContent = 'Couldn’t reach the server. Try again.'; err.hidden = false; go.disabled = false; return; }
            }
            if (submitter && submitter.name) { const h = document.createElement('input'); h.type = 'hidden'; h.name = submitter.name; h.value = submitter.value; f.appendChild(h); }
            f.__vxOk = true;
            HTMLFormElement.prototype.submit.call(f);
        };
    }
    function prep() {
        document.querySelectorAll('form').forEach(f => {
            if (!inScope(f) || f.__vxPrepped) return;
            f.__vxPrepped = true;
            if (!f.querySelector('input[name="_opened_at"]')) { const h = document.createElement('input'); h.type = 'hidden'; h.name = '_opened_at'; h.value = CFG.openedAt; f.appendChild(h); }
            f.__vxSnap = snap(f);
        });
    }
    // The "before" picture is taken right before the first click or keystroke in a form,
    // so rows drawn later by Alpine are part of it.
    ['pointerdown', 'focusin', 'keydown'].forEach(ev => document.addEventListener(ev, e => {
        const f = e.target?.closest?.('form');
        if (!f || !inScope(f) || f.__vxSnapLocked) return;
        if (!f.__vxPrepped) prep();
        f.__vxSnap = snap(f); f.__vxSnapLocked = true;
    }, true));
    document.addEventListener('submit', e => {
        const f = e.target;
        if (!inScope(f) || f.__vxOk) return;
        e.preventDefault(); e.stopImmediatePropagation();
        open(f, e.submitter);
    }, true);
    function tick() {
        const box = document.getElementById('vxUnlockState'), left = document.getElementById('vxUnlockLeft');
        if (!box) return;
        const s = Math.floor((CFG.deadline - Date.now()) / 1000);
        box.hidden = s <= 0;
        if (s > 0) { left.textContent = Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0'); clearTimeout(tick._t); tick._t = setTimeout(tick, 1000); }
    }
    const start = () => { setTimeout(prep, 350); setTimeout(prep, 1500); tick(); };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
    document.addEventListener('alpine:initialized', () => setTimeout(prep, 50));
    document.addEventListener('keydown', e => { if (e.key === 'Escape') close(); });
})();
</script>
