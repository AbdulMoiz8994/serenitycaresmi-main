@extends('layouts.app')

{{-- Directory hub (Sep 28 2026): search-first, grouped rail, split-view detail.
     Data: DirectoryController@index → DirectoryHubService::pageData; detail = directory.card (JSON).
     Old layout: /directory?classic=1. Add / edit use the existing directory forms. --}}
@section('content')
<style>
.dx{font-size:14px;line-height:1.45;--ink:#15211f;--muted:#5d6b68;--faint:#8a9794;--line:#e3e8e6;--line2:#d3dbd8;--sink:#f6f8f7;--brand:#E569B6;--brand2:#C94A9A;--soft:#FCE8F5;--amberbg:#fdf6e7;--red:#b93815;--redbg:#fdf0ea;--slatebg:#eef1f0;--slate:#5b6664;color:var(--ink);padding-bottom:40px}
.dx *{box-sizing:border-box}
:where(.dx) button{font-family:inherit;color:inherit;cursor:pointer}
.dx [hidden]{display:none!important}
.dx-head{display:flex;justify-content:space-between;align-items:flex-end;gap:14px;flex-wrap:wrap;margin-bottom:14px}
.dx-eb{font-size:12px;font-weight:600;color:var(--brand)}
.dx-h1{margin:2px 0 4px;font-size:28px;line-height:1.1;font-weight:800;letter-spacing:-.02em;color:#0f172a}
.dx-sub{color:var(--muted);font-size:13.5px}
.dx-btn{height:36px;padding:0 13px;border-radius:10px;border:1px solid var(--line2);background:#fff;font-weight:600;font-size:13px;display:inline-flex;align-items:center;gap:6px;white-space:nowrap;text-decoration:none;color:var(--ink)}
.dx-btn:hover{border-color:var(--brand);color:var(--brand2)}
.dx-btn.pri{background:var(--brand);border-color:var(--brand);color:#fff}
.dx-btn.pri:hover{background:var(--brand2);color:#fff}
.dx-btn.sm{height:30px;padding:0 10px;font-size:12.5px;border-radius:8px}
.dx-card{background:#fff;border:1px solid var(--line);border-radius:14px}
.dx-search{display:flex;gap:10px;align-items:center;background:#fff;border:1px solid var(--line);border-radius:14px;padding:10px 14px;margin-bottom:14px}
.dx-search input{flex:1;border:0;outline:0;font-size:16px;min-width:0;background:transparent;box-shadow:none}
.dx-search svg{flex:none;color:var(--faint)}
.dx-grid{display:grid;grid-template-columns:210px minmax(0,1fr) 370px;gap:14px;align-items:start}
.dx-rail{padding:8px}
.dx-rail h5{margin:12px 8px 4px;font-size:11px;letter-spacing:.07em;text-transform:uppercase;color:var(--faint);font-weight:600}
.dx-rail button{display:flex;gap:8px;justify-content:space-between;align-items:center;width:100%;border:0;background:transparent;padding:7px 9px;border-radius:9px;text-align:left;font-weight:500;font-size:13.5px}
.dx-rail button:hover{background:var(--sink)}
.dx-rail button.on{background:var(--soft);color:var(--brand2);font-weight:600}
.dx-rail small{color:var(--faint);font-weight:500}
.dx-rail .warn small{color:var(--red);font-weight:700}
.dx-list{overflow:hidden}
.dx-lh{display:flex;justify-content:space-between;align-items:center;gap:8px;padding:12px 14px;border-bottom:1px solid var(--line)}
.dx-lh b{font-size:15px}
.dx-row{display:grid;grid-template-columns:38px minmax(0,1fr) auto;gap:11px;align-items:center;padding:10px 14px;border-bottom:1px solid var(--line);cursor:pointer}
.dx-row:hover{background:var(--sink)}
.dx-row.on{background:#eef6f3;box-shadow:inset 3px 0 0 var(--brand)}
.dx-row.off{opacity:.6}
.dx-ico{width:38px;height:38px;border-radius:10px;display:grid;place-items:center;background:var(--soft);color:var(--brand2);font-weight:700;font-size:13px}
.dx-ico.sl{background:var(--slatebg);color:var(--slate)}.dx-ico.am{background:var(--amberbg);color:#8a5a12}
.dx-nm{display:block;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.dx-meta{display:block;font-size:12.5px;color:var(--muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.dx-rt{display:flex;gap:6px;align-items:center}
.dx-qa{display:flex;gap:4px}
.dx-qa a,.dx-qa button{width:30px;height:30px;border-radius:8px;border:1px solid var(--line2);background:#fff;display:grid;place-items:center;color:var(--muted)}
.dx-qa a:hover,.dx-qa button:hover{color:var(--brand2);border-color:var(--brand)}
.dx-cnt{font-size:12px;color:var(--muted);min-width:64px;text-align:right}
.dx-band{padding:10px 14px;border-bottom:1px solid var(--line);background:var(--soft);font-size:13px}
.dx-sep{padding:8px 14px;font-size:11.5px;color:var(--faint);text-transform:uppercase;letter-spacing:.06em;border-bottom:1px solid var(--line)}
.dx-det{position:sticky;top:14px;max-height:calc(100vh - 28px);overflow:auto}
.dx-dh{padding:16px 18px;border-bottom:1px solid var(--line)}
.dx-dh h2{margin:6px 0 2px;font-size:20px;line-height:1.2;font-weight:700}
.dx-sec{padding:14px 18px;border-bottom:1px solid var(--line)}
.dx-sec:last-child{border-bottom:0}
.dx-sec h6{margin:0 0 8px;font-size:11.5px;letter-spacing:.06em;text-transform:uppercase;color:var(--faint);font-weight:600}
.dx-cm{display:grid;grid-template-columns:62px minmax(0,1fr) auto;gap:8px;align-items:center;padding:4px 0;font-size:13.5px}
.dx-cm span{color:var(--muted)}
.dx-cm b{font-weight:600;overflow-wrap:anywhere}
.dx-acts{display:flex;gap:6px;flex-wrap:wrap;margin-top:10px}
.dx-cl{display:flex;justify-content:space-between;gap:8px;padding:6px 0;border-top:1px solid var(--line);font-size:13.5px}
.dx-cl:first-of-type{border-top:0}
.dx-cl a{color:var(--brand);font-weight:600;text-decoration:none}
.dx-kv{display:grid;grid-template-columns:120px minmax(0,1fr);gap:6px 10px;font-size:13.5px;margin:0}
.dx-kv dt{color:var(--muted)}.dx-kv dd{margin:0;font-weight:500;min-width:0;overflow-wrap:anywhere}
.dx-kv a{color:var(--brand)}
.dx-pill{font-size:11.5px;font-weight:600;border-radius:999px;padding:2px 9px;white-space:nowrap;display:inline-block;background:var(--slatebg);color:var(--slate)}
.dx-pill.amb{background:var(--amberbg);color:#8a5a12}
.dx-alert{background:var(--amberbg);border:1px solid #f1d9a6;border-radius:10px;padding:9px 11px;font-size:13px;color:#6f4a0f}
.dx-tl div{display:grid;grid-template-columns:50px minmax(0,1fr);gap:8px;padding:4px 0;font-size:13px}
.dx-tl span{color:var(--faint)}
.dx-empty{padding:36px 18px;text-align:center;color:var(--muted)}
.dx-toast{position:fixed;bottom:22px;left:50%;transform:translateX(-50%);background:var(--brand2);color:#fff;border-radius:10px;padding:10px 16px;font-weight:600;z-index:90;box-shadow:0 8px 24px rgba(0,0,0,.18)}
@media (max-width:1180px){.dx-grid{grid-template-columns:200px minmax(0,1fr)}.dx-det{grid-column:1/-1;position:static;max-height:none}}
@media (max-width:760px){.dx-grid{grid-template-columns:minmax(0,1fr)}.dx-rail{display:flex;flex-wrap:wrap;gap:4px}.dx-rail h5{width:100%}.dx-rail button{width:auto}.dx-qa{display:none}}
</style>

<div class="dx" id="dx">
  <div class="dx-head">
    <div><div class="dx-eb">People & places you work with</div><h1 class="dx-h1">Directory</h1>
      <div class="dx-sub">Payers, ASWs, case coordinators, doctors, pharmacies and referral sources. Search a client's name to see their whole case team.</div></div>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
      <a class="dx-btn" href="{{ route('directory.export') }}">Export</a>
      @can('create', \App\Models\Contact::class)<a class="dx-btn pri" href="{{ route('directory.create') }}">+ Add contact</a>@endcan
    </div>
  </div>
  <label class="dx-search"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg><input id="dxQ" type="search" placeholder="Search a name, phone, fax, county — or a client to see who's on their case" aria-label="Search the directory" autocomplete="off"></label>
  <div class="dx-grid">
    <nav class="dx-card dx-rail" id="dxRail" aria-label="Directory groups"></nav>
    <section class="dx-card dx-list"><div class="dx-lh"><b id="dxTitle">Everyone</b><span class="dx-sub" id="dxCount"></span></div><div id="dxRows"></div></section>
    <aside class="dx-card dx-det" id="dxDet"><div class="dx-empty">Pick someone to see their details.</div></aside>
  </div>
</div>

<script>
(function(){
const D = @json($hub);
const CARD = @json(url('/directory')) + '/';
const CLASSIC = @json(route('directory', ['classic' => 1]));
const $ = id => document.getElementById(id);
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const I = {
  phone:'<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.4 1.8.7 2.7a2 2 0 0 1-.5 2.1L8 9.8a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.7.7a2 2 0 0 1 1.7 2z"/></svg>',
  fax:'<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 9V3h12v6M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="7"/></svg>',
  mail:'<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/></svg>',
  copy:'<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h10"/></svg>'
};
const MAIN = ['asw','sup','county','payer','cc','doc','rx','ref','ven'];
const ICO = {payer:'sl',rx:'sl',ven:'sl',systems:'sl',ref:'am',family:'am'};
const byId = {}; D.rows.forEach(r => byId[r.id]=r);
let grp = 'all', q = '', sel = null, card = null;
const params = new URLSearchParams(location.search);
if (params.get('group')) grp = params.get('group');
if (params.get('open')) sel = +params.get('open');

function toast(m){ const t=document.createElement('div'); t.className='dx-toast'; t.textContent=m; $('dx').appendChild(t); setTimeout(()=>t.remove(),2200); }
function copy(v){ const done=()=>toast('Copied '+v); try{ navigator.clipboard.writeText(v).then(done,()=>toast(v)); }catch(e){ toast(v); } }
function initials(n){ return n.replace(/^Dr\.?\s+/i,'').split(/\s+/).filter(w=>/^[A-Za-z]/.test(w)).map(w=>w[0]).slice(0,2).join('').toUpperCase() || '·'; }
const digits = s => String(s||'').replace(/\D/g,'');
function hit(r){ if(!q) return true; const s=(r.name+' '+r.type+' '+r.org+' '+r.email+' '+r.county+' '+r.city).toLowerCase(); if(s.includes(q)) return true; const d=digits(q); return d.length>=3 && (digits(r.phone).includes(d)||digits(r.fax).includes(d)); }

function rail(){
  const sec = {}; D.groups.forEach(g => (sec[g.section]=sec[g.section]||[]).push(g));
  let h = `<button type="button" data-g="all" class="${grp==='all'?'on':''}">Everyone <small>${D.rows.filter(r=>MAIN.includes(r.g)).length}</small></button>`;
  Object.entries(sec).forEach(([s,gs]) => {
    if (s==='Elsewhere') return;
    h += `<h5>${esc(s)}</h5>` + gs.map(g=>`<button type="button" data-g="${g.key}" class="${grp===g.key?'on':''}">${esc(g.label)} <small>${g.n}</small></button>`).join('');
  });
  if (D.gaps.length) h += `<h5>Needs attention</h5>` + D.gaps.map(x=>`<button type="button" data-g="gap:${x.key}" class="warn ${grp==='gap:'+x.key?'on':''}">${esc(x.label)} <small>${x.n}</small></button>`).join('');
  h += `<h5>Elsewhere</h5>` + (sec['Elsewhere']||[]).map(g=>`<button type="button" data-g="${g.key}" class="${grp===g.key?'on':''}">${esc(g.label)} <small>${g.n}</small></button>`).join('');
  h += `<h5>More</h5><button type="button" data-href="${esc(CLASSIC)}">Classic table</button>`;
  $('dxRail').innerHTML = h;
}
function row(r){
  const cls = ICO[r.g]||'';
  const meta = [r.type, r.org, r.county ? r.county+' County' : '', r.phone].filter(Boolean).join(' · ');
  return `<div class="dx-row ${sel===r.id?'on':''} ${r.active?'':'off'}" data-id="${r.id}" role="button" tabindex="0"><span class="dx-ico ${cls}">${esc(initials(r.name))}</span>
    <span style="min-width:0"><span class="dx-nm">${esc(r.name)}${r.active?'':' <span class="dx-pill">Inactive</span>'}</span><span class="dx-meta">${esc(meta)}</span></span>
    <span class="dx-rt"><span class="dx-qa">${r.phone?`<button type="button" title="Copy phone ${esc(r.phone)}" data-copy="${esc(r.phone)}">${I.phone}</button>`:''}${r.fax?`<button type="button" title="Send a fax to ${esc(r.fax)}" data-fax="${r.id}">${I.fax}</button>`:''}${r.email?`<button type="button" title="Email ${esc(r.email)}" data-mail="${esc(r.email)}">${I.mail}</button>`:''}</span><span class="dx-cnt">${r.n?r.n+' client'+(r.n===1?'':'s'):'—'}</span></span></div>`;
}
function list(){
  const el = $('dxRows'); let title = 'Everyone', rows = [], html = '';
  if (grp.startsWith('gap:')) {
    const g = D.gaps.find(x => 'gap:'+x.key === grp); if (!g) { grp='all'; return list(); }
    title = g.label;
    html = `<div style="padding:12px 14px;border-bottom:1px solid var(--line)"><div class="dx-alert">${esc(g.text)}</div>${g.link?`<div class="dx-acts"><a class="dx-btn sm pri" href="${esc(g.link.url)}">${esc(g.link.label)}</a></div>`:''}</div>`;
    if (g.clients) html += g.clients.map(c=>`<div class="dx-row" data-client="${esc(c.url)}" role="button" tabindex="0"><span class="dx-ico am">${esc(initials(c.name))}</span><span style="min-width:0"><span class="dx-nm">${esc(c.name)}</span><span class="dx-meta">${esc([c.program,c.status].filter(Boolean).join(' · '))}</span></span><span class="dx-rt"><span class="dx-cnt">Open chart →</span></span></div>`).join('') + (g.n>g.clients.length?`<div class="dx-sep">Showing ${g.clients.length} of ${g.n}</div>`:'');
    else html += (g.ids||[]).map(id=>byId[id]).filter(Boolean).map(row).join('');
    el.innerHTML = html; $('dxTitle').textContent = title; $('dxCount').textContent = ''; return;
  }
  // Searching a client's name → their case team first.
  const clientHits = q.length >= 2 ? D.clients.filter(c => c.name.toLowerCase().includes(q)).slice(0,3) : [];
  clientHits.forEach(c => {
    const team = c.team.map(id=>byId[id]).filter(Boolean);
    html += `<div class="dx-band"><b>${esc(c.name)}'s case team</b>${c.program?' · '+esc(c.program):''}${c.status && c.status!=='Active'?' · '+esc(c.status):''}</div>` + (team.length ? team.map(row).join('') : '<div class="dx-empty" style="padding:14px">No one linked yet.</div>');
  });
  if (q) { rows = D.rows.filter(hit); title = 'Search'; if (clientHits.length && rows.length) html += `<div class="dx-sep">People & places matching “${esc(q)}”</div>`; }
  else if (grp === 'all') rows = D.rows.filter(r => MAIN.includes(r.g));
  else { rows = D.rows.filter(r => r.g === grp); title = (D.groups.find(g=>g.key===grp)||{}).label || 'Directory'; }
  rows.sort((a,b) => (b.active-a.active) || a.name.localeCompare(b.name));
  html += rows.map(row).join('');
  if (!html) html = grp==='county' && !q
    ? `<div class="dx-empty">No county offices yet.<br><span class="dx-sub">Add Wayne, Oakland and Macomb once — the DHS packet goes to the office fax, and each ASW can point to theirs.</span><div class="dx-acts" style="justify-content:center"><a class="dx-btn sm pri" href="{{ route('directory.create') }}">+ Add county office</a></div></div>`
    : `<div class="dx-empty">Nothing matches${q?' “'+esc(q)+'”':''}.</div>`;
  el.innerHTML = html; $('dxTitle').textContent = title; $('dxCount').textContent = rows.length + ' shown';
}
function cm(label, v){ return v ? `<div class="dx-cm"><span>${label}</span><b>${esc(v)}</b><span class="dx-qa"><button type="button" title="Copy" data-copy="${esc(v)}">${I.copy}</button></span></div>` : `<div class="dx-cm"><span>${label}</span><b style="color:var(--faint);font-weight:400">—</b><span></span></div>`; }
function detail(){
  const el = $('dxDet'); const c = card;
  if (!c) { el.innerHTML = '<div class="dx-empty">Pick someone to see their details.</div>'; return; }
  let h = `<div class="dx-dh"><span class="dx-pill">${esc(c.type)}</span>${c.active?'':' <span class="dx-pill amb">Inactive</span>'}<h2>${esc(c.name)}</h2><div class="dx-sub">${esc([c.title,c.org,c.county?c.county+' County':''].filter(Boolean).join(' · '))}</div>
    <div class="dx-acts">${c.urls.fax?`<a class="dx-btn sm pri" href="${esc(c.urls.fax)}">${I.fax} Send fax</a>`:''}${c.urls.email?`<a class="dx-btn sm ${c.urls.fax?'':'pri'}" href="${esc(c.urls.email)}">${I.mail} Email</a>`:''}${c.phone?`<a class="dx-btn sm" href="${esc(c.urls.call)}">${I.phone} Log a call</a>`:''}<a class="dx-btn sm" href="${esc(c.urls.edit)}">Edit</a><a class="dx-btn sm" href="${esc(c.urls.page)}">Full page</a></div></div>
    <div class="dx-sec"><h6>Contact</h6>${cm('Phone',c.phone)}${cm('Fax',c.fax)}${cm('Email',c.email)}${c.address?cm('Address',c.address):''}</div>`;
  if (c.payer) h += `<div class="dx-sec"><h6>How to work with them</h6><dl class="dx-kv"><dt>Prior auth requests</dt><dd>${esc(c.payer.method)} · ${esc(c.payer.send_to)}${c.payer.destination?' — '+esc(c.payer.destination):''}${c.payer.is_default?' <span class="dx-pill amb">Default — not set</span>':''}</dd><dt>Claims</dt><dd>${esc(c.payer.claims||'—')}</dd>${c.payer.rate?`<dt>Rate</dt><dd>${esc(c.payer.rate)}</dd>`:''}<dt>Case coordinators</dt><dd>${c.children.length?c.children.map(x=>`<a href="#" data-open="${x.id}">${esc(x.name)}</a>`).join(', '):'<span style="color:var(--faint)">None linked</span>'}</dd></dl><div class="dx-acts"><a class="dx-btn sm" href="${esc(c.payer.rules_url)}">Change how PA requests go</a></div></div>`;
  if (c.g==='asw') h += `<div class="dx-sec"><h6>DHS</h6><dl class="dx-kv"><dt>County</dt><dd>${esc(c.county||'—')}</dd><dt>Supervisor</dt><dd>${c.parent?`<a href="#" data-open="${c.parent.id}">${esc(c.parent.name)}</a>`:'<span style="color:var(--faint)">Not set</span>'}</dd><dt>Home Help invoices</dt><dd>${c.email?'Emailed to '+esc(c.email):'<span style="color:var(--red)">No email — invoices can’t be sent</span>'}</dd></dl></div>`;
  else if (c.parent) h += `<div class="dx-sec"><h6>${c.g==='cc'?'Payer':'Linked to'}</h6><a href="#" data-open="${c.parent.id}" style="color:var(--brand);font-weight:600">${esc(c.parent.name)}</a> <span class="dx-sub">${esc(c.parent.type)}</span></div>`;
  if (c.children.length && c.g!=='payer') h += `<div class="dx-sec"><h6>${c.g==='sup'?'Their ASWs':'Linked contacts'} (${c.children.length})</h6>${c.children.map(x=>`<div class="dx-cl"><a href="#" data-open="${x.id}">${esc(x.name)}</a><span class="dx-sub">${x.n} client${x.n===1?'':'s'}</span></div>`).join('')}</div>`;
  if (c.system) h += `<div class="dx-sec"><h6>System</h6><dl class="dx-kv"><dt>Used for</dt><dd>${esc(c.system.app_area||'—')}</dd><dt>How</dt><dd>${esc(c.system.data_flow||'—')}</dd><dt>Agent</dt><dd>${esc(c.system.agent||'—')}</dd></dl><div class="dx-sub" style="margin-top:8px">Logins are kept in Settings, never here.</div></div>`;
  if (c.clients.length) h += `<div class="dx-sec"><h6>Clients (${c.clients.length})</h6>${c.clients.slice(0,25).map(k=>`<div class="dx-cl"><a href="${esc(k.url)}">${esc(k.name)}</a><span>${k.status && k.status!=='Active'?`<span class="dx-pill">${esc(k.status)}</span> `:''}<span class="dx-sub">${esc(k.program)}</span></span></div>`).join('')}${c.clients.length>25?`<div class="dx-cl"><span class="dx-sub">+${c.clients.length-25} more — see the full page</span><span></span></div>`:''}</div>`;
  h += `<div class="dx-sec"><h6>Recent contact</h6>${c.recent.length?`<div class="dx-tl">${c.recent.map(m=>`<div><span>${esc(m.when)}</span>${esc(m.what)}</div>`).join('')}</div>`:'<div class="dx-sub">No faxes, emails or calls logged with them yet.</div>'}</div>`;
  if (c.notes) h += `<div class="dx-sec"><h6>Notes</h6><div style="white-space:pre-wrap;font-size:13.5px">${esc(c.notes)}</div></div>`;
  el.innerHTML = h;
}
async function open(id){
  sel = id; list();
  $('dxDet').innerHTML = '<div class="dx-empty">Loading…</div>';
  try { const r = await fetch(CARD+id+'/card', {headers:{Accept:'application/json'}}); if(!r.ok) throw 0; card = await r.json(); }
  catch(e){ card = null; $('dxDet').innerHTML = '<div class="dx-empty">Couldn’t load this contact.</div>'; return; }
  detail();
  const u = new URL(location.href); u.searchParams.set('open', id); history.replaceState(null,'',u);
  if (window.innerWidth < 1180) $('dxDet').scrollIntoView({behavior:'smooth'});
}
function render(){ rail(); list(); }
$('dx').addEventListener('click', e => {
  const cp = e.target.closest('[data-copy]'); if (cp){ e.stopPropagation(); copy(cp.dataset.copy); return; }
  const fx = e.target.closest('[data-fax]'); if (fx){ e.stopPropagation(); location.href = @json(route('communications.inbox', ['tab' => 'fax', 'compose' => 1])) + '&fax_contact=' + fx.dataset.fax; return; }
  const ml = e.target.closest('[data-mail]'); if (ml){ e.stopPropagation(); location.href = @json(route('communications.inbox', ['compose' => 1])) + '&to=' + encodeURIComponent(ml.dataset.mail); return; }
  const op = e.target.closest('[data-open]'); if (op){ e.preventDefault(); const id=+op.dataset.open; if (byId[id] && !(grp==='all'||byId[id].g===grp)) grp='all'; open(id); rail(); return; }
  const hr = e.target.closest('[data-href]'); if (hr){ location.href = hr.dataset.href; return; }
  const g = e.target.closest('[data-g]'); if (g){ grp = g.dataset.g; q=''; $('dxQ').value=''; const u=new URL(location.href); u.searchParams.set('group',grp); history.replaceState(null,'',u); render(); return; }
  const cl = e.target.closest('[data-client]'); if (cl){ location.href = cl.dataset.client; return; }
  const r = e.target.closest('.dx-row[data-id]'); if (r){ open(+r.dataset.id); }
});
$('dx').addEventListener('keydown', e => { const r = e.target.closest('.dx-row'); if (r && e.key==='Enter'){ if (r.dataset.id) open(+r.dataset.id); else if (r.dataset.client) location.href=r.dataset.client; } });
let qt; $('dxQ').addEventListener('input', e => { clearTimeout(qt); qt = setTimeout(()=>{ q = e.target.value.toLowerCase().trim(); list(); }, 120); });
render();
if (sel && byId[sel]) open(sel);
})();
</script>
@endsection
