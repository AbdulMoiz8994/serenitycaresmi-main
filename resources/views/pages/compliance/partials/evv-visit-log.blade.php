{{-- Compliance › EVV › Visit log (Sep 28 2026) — replaces the Visit Reports tab.
     Same data and actions as before: VisitReportService (list via compliance.evv.visits,
     detail + corrections via the visit-reports.* endpoints). EVV never blocks billing or pay. --}}
<style>
.vl{--ink:#15211f;--muted:#5d6b68;--faint:#8a9794;--line:#e3e8e6;--line2:#d3dbd8;--sink:#f6f8f7;--brand:#E569B6;--brand2:#C94A9A;--soft:#FCE8F5;--amberbg:#fdf6e7;--red:#b93815;--redbg:#fdf0ea;--slatebg:#eef1f0;--slate:#5b6664;font-size:14px;color:var(--ink)}
.vl *{box-sizing:border-box}
:where(.vl) button{font-family:inherit;cursor:pointer}
.vl-bar{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:12px}
.vl-bar select,.vl-bar input{height:34px;border:1px solid var(--line2);border-radius:9px;padding:0 10px;background:#fff;font-size:13px}
.vl-kpis{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;margin-bottom:12px}
.vl-kpi{background:#fff;border:1px solid var(--line);border-radius:12px;padding:12px 14px;text-align:left}
.vl-kpi b{font-size:22px;display:block;line-height:1.1}
.vl-kpi span{font-size:12.5px;color:var(--muted)}
.vl-kpi.warn b{color:var(--red)}
.vl-chips{display:flex;gap:6px;flex-wrap:wrap;margin-bottom:12px}
.vl-chip{border:1px solid var(--line2);background:#fff;border-radius:999px;padding:6px 12px;font-size:13px;font-weight:600;color:var(--ink)}
.vl-chip small{color:var(--faint);font-weight:500;margin-left:4px}
.vl-chip.on{background:var(--brand);border-color:var(--brand);color:#fff}
.vl-chip.on small{color:#cfe9e2}
.vl-grid{display:grid;grid-template-columns:minmax(0,1fr) 380px;gap:14px;align-items:start}
.vl-card{background:#fff;border:1px solid var(--line);border-radius:14px}
.vl-tw{overflow-x:auto}
.vl table{width:100%;border-collapse:collapse;font-size:13.5px}
.vl th{text-align:left;font-size:11.5px;letter-spacing:.05em;text-transform:uppercase;color:var(--faint);font-weight:600;padding:10px 12px;border-bottom:1px solid var(--line);white-space:nowrap}
.vl td{padding:10px 12px;border-bottom:1px solid var(--line);vertical-align:top}
.vl tr.vl-r{cursor:pointer}
.vl tr.vl-r:hover td{background:var(--sink)}
.vl tr.on td{background:#eef6f3}
.vl td .s{display:block;font-size:12px;color:var(--muted)}
.vl .tn{font-variant-numeric:tabular-nums;white-space:nowrap}
.vl-pill{font-size:11.5px;font-weight:600;border-radius:999px;padding:2px 9px;white-space:nowrap;display:inline-block}
.vl-pill.ok{background:var(--soft);color:var(--brand2)}.vl-pill.amb{background:var(--amberbg);color:#8a5a12}.vl-pill.red{background:var(--redbg);color:var(--red)}.vl-pill.sl{background:var(--slatebg);color:var(--slate)}
.vl-loc{font-size:12.5px;white-space:nowrap}
.vl-loc.ok{color:var(--brand2)}.vl-loc.bad{color:var(--red)}.vl-loc.none{color:var(--faint)}
.vl-det{position:sticky;top:14px;max-height:calc(100vh - 28px);overflow:auto}
.vl-dh{padding:16px 18px;border-bottom:1px solid var(--line)}
.vl-dh h3{margin:6px 0 2px;font-size:19px;font-weight:700}
.vl-sec{padding:14px 18px;border-bottom:1px solid var(--line)}
.vl-sec:last-child{border-bottom:0}
.vl-sec h6{margin:0 0 8px;font-size:11.5px;letter-spacing:.06em;text-transform:uppercase;color:var(--faint);font-weight:600}
.vl-kv{display:grid;grid-template-columns:120px minmax(0,1fr);gap:6px 10px;font-size:13.5px;margin:0}
.vl-kv dt{color:var(--muted)}.vl-kv dd{margin:0;font-weight:500;min-width:0;overflow-wrap:anywhere}
.vl-fx{display:flex;flex-direction:column;gap:8px}
.vl-fx label{display:flex;flex-direction:column;gap:4px;font-size:12px;color:var(--muted)}
.vl-fx input,.vl-fx select,.vl-fx textarea{border:1px solid var(--line2);border-radius:9px;padding:7px 10px;background:#fff;font-size:13.5px;color:var(--ink)}
.vl-btn{height:32px;padding:0 12px;border-radius:9px;border:1px solid var(--line2);background:#fff;font-weight:600;font-size:12.5px;color:var(--ink)}
.vl-btn.pri{background:var(--brand);border-color:var(--brand);color:#fff}
.vl-btn[disabled]{opacity:.55}
.vl-acts{display:flex;gap:6px;flex-wrap:wrap}
.vl-note{background:var(--sink);border-radius:9px;padding:9px 11px;font-size:12.5px;color:var(--muted)}
.vl-alert{background:var(--amberbg);border:1px solid #f1d9a6;border-radius:10px;padding:9px 11px;font-size:13px;color:#6f4a0f;margin-top:10px}
.vl-alert.red{background:var(--redbg);border-color:#f3c8b8;color:#8a2a10}
.vl-empty{padding:34px 18px;text-align:center;color:var(--muted)}
.vl-err{color:var(--red);font-size:12.5px;font-weight:600}
.vl-toast{position:fixed;bottom:22px;left:50%;transform:translateX(-50%);background:var(--brand2);color:#fff;border-radius:10px;padding:10px 16px;font-weight:600;z-index:90}
@media (max-width:1180px){.vl-grid{grid-template-columns:minmax(0,1fr)}.vl-det{position:static;max-height:none}}
@media (max-width:760px){.vl-kpis{grid-template-columns:1fr 1fr}}
</style>

<div class="vl" id="vl">
  <div class="vl-bar">
    <select id="vlPeriod" aria-label="Period"><option value="this_week">This week</option><option value="last_week">Last week</option><option value="this_month">This month</option><option value="last_month">Last month</option><option value="today">Today</option><option value="all">All time</option></select>
    <select id="vlCg" aria-label="Caregiver"><option value="">All caregivers</option></select>
    <select id="vlCl" aria-label="Client"><option value="">All clients</option></select>
    <input id="vlQ" type="search" placeholder="Search client or caregiver" aria-label="Search visits">
  </div>
  <div class="vl-kpis" id="vlKpis"></div>
  <div class="vl-chips" id="vlChips"></div>
  <div class="vl-grid">
    <div class="vl-card vl-tw"><table><thead><tr><th>Visit</th><th>Clock in / out</th><th>Hours</th><th>Location</th><th>Status</th></tr></thead><tbody id="vlRows"><tr><td colspan="5" class="vl-empty">Loading visits…</td></tr></tbody></table></div>
    <aside class="vl-card vl-det" id="vlDet"><div class="vl-empty">Pick a visit to see the details and fix it.</div></aside>
  </div>
</div>

<script>
window.vxLog = window.vxLog || (function(){
  const LIST = @json(route('compliance.evv.visits'));
  const VR = @json(url('/visit-reports')) + '/';
  const CSRF = document.querySelector('meta[name="csrf-token"]')?.content || '';
  const $ = id => document.getElementById(id);
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const P = new URLSearchParams(location.search);
  const ST = {needs_review:['Needs a fix','amb'], missed:['Missed','red'], in_progress:['In progress','sl'], complete:['OK','ok'], scheduled:['Scheduled','sl']};
  let S = {period: P.get('date_preset') === 'custom' ? 'custom' : (P.get('date_preset') || 'this_week'), from: P.get('date_from'), to: P.get('date_to'),
           emp: P.get('employee_id') || '', cli: P.get('client_id') || '', st: P.get('report_status') || 'needs_review', q: '', open: +(P.get('open')||0) || null};
  let data = null, booted = false, can = false;

  const fdt = v => { const d=new Date(v); return isNaN(d)?String(v||''):d.toLocaleString([], {month:'short',day:'numeric',hour:'numeric',minute:'2-digit'}); };
  const ymd = d => d.getFullYear()+'-'+String(d.getMonth()+1).padStart(2,'0')+'-'+String(d.getDate()).padStart(2,'0');
  function range(){
    const t = new Date(); t.setHours(0,0,0,0); const dow = (t.getDay()+6)%7;
    if (S.period==='last_week'){ const a=new Date(t); a.setDate(t.getDate()-dow-7); const b=new Date(a); b.setDate(a.getDate()+6); return ['custom', ymd(a), ymd(b)]; }
    if (S.period==='this_month'){ return ['custom', ymd(new Date(t.getFullYear(), t.getMonth(), 1)), ymd(new Date(t.getFullYear(), t.getMonth()+1, 0))]; }
    if (S.period==='last_month'){ return ['custom', ymd(new Date(t.getFullYear(), t.getMonth()-1, 1)), ymd(new Date(t.getFullYear(), t.getMonth(), 0))]; }
    if (S.period==='custom') return ['custom', S.from, S.to];
    return [S.period, null, null];
  }
  function toast(m){ const t=document.createElement('div'); t.className='vl-toast'; t.textContent=m; document.body.appendChild(t); setTimeout(()=>t.remove(),2600); }
  async function post(url, body){
    const r = await fetch(url, {method:'POST', headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':CSRF,'X-Requested-With':'XMLHttpRequest'}, body: JSON.stringify(body||{})});
    const j = await r.json().catch(()=>({}));
    if (!r.ok || j.ok === false) throw new Error(j.message || (j.errors ? Object.values(j.errors)[0][0] : 'That didn’t go through.'));
    return j;
  }
  async function load(){
    const [p,f,t] = range();
    const qs = new URLSearchParams({date_preset:p}); if (f) qs.set('date_from', f); if (t) qs.set('date_to', t);
    if (S.emp) qs.set('employee_id', S.emp); if (S.cli) qs.set('client_id', S.cli);
    $('vlRows').innerHTML = '<tr><td colspan="5" class="vl-empty">Loading visits…</td></tr>';
    try { const r = await fetch(LIST+'?'+qs, {headers:{Accept:'application/json'}}); data = await r.json(); can = !!data.can_manage; }
    catch(e){ $('vlRows').innerHTML = '<tr><td colspan="5" class="vl-empty">Couldn’t load visits. Refresh to try again.</td></tr>'; return; }
    if (!$('vlCg').dataset.done){ $('vlCg').insertAdjacentHTML('beforeend', (data.caregivers||[]).map(o=>`<option value="${o.id}">${esc(o.name)}</option>`).join('')); $('vlCl').insertAdjacentHTML('beforeend', (data.clients||[]).map(o=>`<option value="${o.id}">${esc(o.name)}</option>`).join('')); $('vlCg').dataset.done=1; $('vlCg').value=S.emp; $('vlCl').value=S.cli; }
    draw();
    if (S.open) openVisit(S.open);
  }
  function rows(){ const q=S.q; return (data.rows||[]).filter(r => (S.st==='all'||r.status===S.st) && (!q || (r.client+' '+r.caregiver).toLowerCase().includes(q))); }
  function locCell(r){ if (r.location_match_bool===null || r.location_match==='—') return '<span class="vl-loc none">No GPS</span>'; if (r.location_overridden) return '<span class="vl-loc ok">Approved (override)</span>'; return r.location_match_bool ? '<span class="vl-loc ok">✓ At the home</span>' : '<span class="vl-loc bad">✗ Away from the home</span>'; }
  function draw(){
    const all = data.rows||[], c = {}; all.forEach(r => c[r.status]=(c[r.status]||0)+1);
    const clocked = all.filter(r => ['complete','needs_review'].includes(r.status)).length;
    const rate = clocked ? Math.round((c.complete||0)/clocked*100) : null;
    $('vlKpis').innerHTML = `<div class="vl-kpi"><b>${all.length}</b><span>Visits in this period</span></div><div class="vl-kpi ${(c.needs_review||0)?'warn':''}"><b>${c.needs_review||0}</b><span>Need a fix</span></div><div class="vl-kpi ${(c.missed||0)?'warn':''}"><b>${c.missed||0}</b><span>Missed</span></div><div class="vl-kpi"><b>${rate===null?'—':rate+'%'}</b><span>Clean clock-ins · state line 85%</span></div>`;
    const chips = [['needs_review','Needs a fix'],['missed','Missed'],['in_progress','In progress'],['complete','OK'],['scheduled','Scheduled'],['all','All']];
    $('vlChips').innerHTML = chips.map(([k,l]) => `<button type="button" class="vl-chip ${S.st===k?'on':''}" data-st="${k}">${l}<small>${k==='all'?all.length:(c[k]||0)}</small></button>`).join('') + (data.backlog ? `<span style="align-self:center;font-size:12.5px;color:var(--muted);margin-left:6px">${data.backlog} need a fix across all dates</span>` : '');
    const rs = rows();
    $('vlRows').innerHTML = rs.length ? rs.map(r => { const s = ST[r.status]||[r.status_label,'sl']; return `<tr class="vl-r ${S.open===r.id?'on':''}" data-v="${r.id}"><td><b>${esc(r.client)}</b><span class="s">${esc(r.caregiver)} · ${esc(r.date)}</span></td><td class="tn">${esc(r.clock_in)}<span class="s">${esc(r.clock_out)}</span></td><td class="tn">${esc(r.duration)}</td><td>${locCell(r)}</td><td><span class="vl-pill ${s[1]}">${esc(s[0])}</span></td></tr>`; }).join('')
      : `<tr><td colspan="5" class="vl-empty">${S.st==='needs_review'?'Nothing needs a fix in this period.':'No visits here.'}</td></tr>`;
  }
  async function openVisit(id){
    S.open = id; if (data) draw();
    const el = $('vlDet'); el.innerHTML = '<div class="vl-empty">Loading…</div>';
    let v; try { const r = await fetch(VR+id, {headers:{Accept:'application/json'}}); const j = await r.json(); if(!j.ok) throw 0; v = j.visit; } catch(e){ el.innerHTML = '<div class="vl-empty">Couldn’t load this visit.</div>'; return; }
    const s = ST[v.status]||[v.status_label,'sl'];
    const why = v.status==='needs_review' ? (v.clock_out==='—' ? 'Clocked in but never clocked out.' : (v.location_match==='—' ? 'No GPS from the phone on clock-in or clock-out.' : (v.location_match_bool===false ? 'Clocked in or out away from the client’s home.' : 'The times need a look.'))) : (v.status==='missed' ? 'No clock-in for this visit.' : '');
    const pending = (v.time_corrections||[]).find(c => !c.approved);
    let h = `<div class="vl-dh"><span class="vl-pill ${s[1]}">${esc(s[0])}</span><h3>${esc(v.client)}</h3><div style="color:var(--muted);font-size:13px">${esc(v.caregiver)} · ${esc(v.date)}${v.scheduled_time && v.scheduled_time!=='—'?' · booked '+esc(v.scheduled_time):''}</div>${why?`<div class="vl-alert ${v.status==='missed'?'red':''}">${esc(why)}</div>`:''}</div>
      <div class="vl-sec"><h6>Visit</h6><dl class="vl-kv"><dt>Clock in</dt><dd>${esc(v.clock_in)}</dd><dt>Clock out</dt><dd>${esc(v.clock_out)}</dd><dt>Hours</dt><dd>${esc(v.duration)}${v.units?' · '+v.units+' units':''}</dd><dt>Location</dt><dd>${locCell(v)}</dd>${v.address?`<dt>Home address</dt><dd>${esc(v.address)}</dd>`:''}<dt>Billing & pay</dt><dd>Not held — EVV never blocks billing or pay</dd></dl></div>`;
    if (v.visit_notes || (v.care_tasks||[]).length) h += `<div class="vl-sec"><h6>What the caregiver logged</h6>${v.visit_notes?`<div style="font-size:13.5px;white-space:pre-wrap">${esc(typeof v.visit_notes==='string'?v.visit_notes:JSON.stringify(v.visit_notes))}</div>`:''}${(v.care_tasks||[]).length?`<ul style="margin:6px 0 0;padding-left:18px;font-size:13.5px">${v.care_tasks.map(t=>`<li>${esc(t.label||t.name||t.title||t)}${t.done===false?' — not done':''}</li>`).join('')}</ul>`:''}</div>`;
    if (can && (v.can_fix || v.can_approve_location || pending || ['scheduled','needs_review'].includes(v.status))) {
      h += `<div class="vl-sec"><h6>Fix it</h6><div class="vl-fx">`;
      if (pending) h += `<div class="vl-note">A ${pending.field==='actual_clock_out'?'clock-out':'clock-in'} change to <b>${esc(fdt(pending.proposed))}</b> is waiting — “${esc(pending.reason||'')}”.</div><div class="vl-acts"><button type="button" class="vl-btn pri" data-act="approve">Approve the change</button></div>`;
      else if (v.can_fix) h += `<label>Which time<select id="vlField"><option value="actual_clock_out" ${v.clock_out==='—'?'selected':''}>Clock-out</option><option value="actual_clock_in">Clock-in</option></select></label><label>Correct date & time<input type="datetime-local" id="vlTime"></label><label>Reason<select id="vlWhy"><option>Forgot to clock out</option><option>Forgot to clock in</option><option>Phone died / no signal</option><option>App problem</option><option>Other</option></select></label><label>Note<input id="vlNote" maxlength="400" placeholder="What happened — required"></label><div class="vl-acts"><button type="button" class="vl-btn pri" data-act="fix">Save the correct time</button></div>`;
      if (v.can_approve_location) h += `<div style="height:4px"></div><label>Why the location is OK<input id="vlLocWhy" maxlength="400" placeholder="e.g. Took the client to an appointment"></label><div class="vl-acts"><button type="button" class="vl-btn" data-act="loc">Approve location</button></div>`;
      if (['scheduled','needs_review'].includes(v.status) && v.clock_in==='—') h += `<div class="vl-acts"><button type="button" class="vl-btn" data-act="missed">Mark missed</button></div>`;
      h += `<div class="vl-err" id="vlErr"></div></div></div>`;
    }
    const hist = [...(v.time_corrections||[]).map(c=>`${c.approved?'Approved':'Proposed'}: ${c.field==='actual_clock_out'?'clock-out':'clock-in'} → ${fdt(c.proposed)}${c.reason?' — “'+c.reason+'”':''}`), ...(v.location_overrides||[]).map(o=>`Location approved${o.reason?' — “'+o.reason+'”':''}`)];
    if (hist.length) h += `<div class="vl-sec"><h6>History</h6><ul style="margin:0;padding-left:18px;font-size:13px">${hist.map(x=>`<li>${esc(x)}</li>`).join('')}</ul>${v.original_evv?'<div style="font-size:12px;color:var(--faint);margin-top:6px">The original clock times are kept on record.</div>':''}</div>`;
    el.innerHTML = h;
    const err = m => { const e=$('vlErr'); if(e) e.textContent=m; };
    const done = async m => { toast(m); await load(); };
    el.querySelector('[data-act="fix"]')?.addEventListener('click', async ev => {
      const t=$('vlTime').value, note=$('vlNote').value.trim(); if(!t){err('Pick the correct date and time.');return;} if(!note){err('Add a short note.');return;}
      ev.target.disabled=true;
      try { await post(VR+id+'/propose-correction', {field:$('vlField').value, proposed_time:t.replace('T',' ')+':00', reason:$('vlWhy').value+' — '+note});
            try { await post(VR+id+'/approve-correction', {}); await done('Time corrected. The original stays on record.'); }
            catch(e2){ await done('Change saved — waiting for approval.'); } }
      catch(e){ err(e.message); ev.target.disabled=false; }
    });
    el.querySelector('[data-act="approve"]')?.addEventListener('click', async ev => { ev.target.disabled=true; try { await post(VR+id+'/approve-correction', {}); await done('Change approved.'); } catch(e){ err(e.message); ev.target.disabled=false; } });
    el.querySelector('[data-act="loc"]')?.addEventListener('click', async ev => { const r=$('vlLocWhy').value.trim(); if(!r){err('Say why the location is OK.');return;} ev.target.disabled=true; try { await post(VR+id+'/approve-location', {reason:r}); await done('Location approved. The original GPS is kept.'); } catch(e){ err(e.message); ev.target.disabled=false; } });
    el.querySelector('[data-act="missed"]')?.addEventListener('click', async ev => { ev.target.disabled=true; try { await post(VR+id+'/mark-missed', {}); await done('Marked missed — a follow-up was added.'); } catch(e){ err(e.message); ev.target.disabled=false; } });
    const u = new URL(location.href); u.searchParams.set('open', id); history.replaceState(null,'',u);
    if (window.innerWidth < 1180) el.scrollIntoView({behavior:'smooth'});
  }
  function boot(){
    if (booted) return; booted = true;
    const sel = $('vlPeriod'); if ([...sel.options].some(o=>o.value===S.period)) sel.value = S.period; else if (S.period==='custom') { sel.insertAdjacentHTML('beforeend', `<option value="custom">${esc(S.from||'')} – ${esc(S.to||'')}</option>`); sel.value='custom'; }
    sel.onchange = e => { S.period = e.target.value; S.open=null; load(); };
    $('vlCg').onchange = e => { S.emp = e.target.value; load(); };
    $('vlCl').onchange = e => { S.cli = e.target.value; load(); };
    let qt; $('vlQ').oninput = e => { clearTimeout(qt); qt=setTimeout(()=>{ S.q = e.target.value.toLowerCase().trim(); draw(); },120); };
    $('vl').addEventListener('click', e => {
      const c = e.target.closest('[data-st]'); if (c){ S.st = c.dataset.st; draw(); return; }
      const r = e.target.closest('tr[data-v]'); if (r) openVisit(+r.dataset.v);
    });
    load();
  }
  return {boot};
})();
</script>
