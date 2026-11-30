@extends('layouts.app')

{{-- Office Calendar (Sep 28 2026). Assessments, appointments, deadlines, payroll/billing dates.
     Care visits only as the optional "Scheduled visits" layer (booked ahead, never clock-ins).
     Data: CalendarController@events → OfficeCalendarService. --}}
@section('content')
<style>
.oc{font-size:14px;line-height:1.45;--ink:#15211f;--muted:#5d6b68;--faint:#8a9794;--line:#e3e8e6;--line2:#d3dbd8;--sink:#f6f8f7;--brand:#E569B6;--brand2:#C94A9A;--soft:#FCE8F5;--amberbg:#fdf6e7;--red:#b93815;--redbg:#fdf0ea;--slate:#5b6664;--slatebg:#eef1f0;color:var(--ink);padding-bottom:40px}
.oc *{box-sizing:border-box}
:where(.oc) button{font-family:inherit;color:inherit;cursor:pointer}
.oc [hidden]{display:none!important}
.oc-head{display:flex;align-items:flex-end;justify-content:space-between;gap:16px;flex-wrap:wrap}
.oc-eyebrow{font-size:12px;font-weight:600;color:var(--brand);letter-spacing:.02em}
.oc-h1{margin:2px 0 4px;font-size:28px;line-height:1.1;font-weight:800;letter-spacing:-.02em;color:#0f172a}
.oc-sub{color:var(--muted);font-size:13.5px}
.oc-sub b{color:var(--ink)}
.oc-btn{height:38px;padding:0 14px;border-radius:10px;border:1px solid var(--line2);background:#fff;font-weight:600;font-size:13.5px;display:inline-flex;align-items:center;gap:7px;text-decoration:none;color:var(--ink)}
.oc-btn:hover{border-color:var(--brand);color:var(--brand2)}
.oc-btn.pri{background:var(--brand);border-color:var(--brand);color:#fff}
.oc-btn.pri:hover{background:var(--brand2);color:#fff}
.oc-btn[disabled]{opacity:.55;cursor:default}
.oc-actions{display:flex;gap:8px;flex-wrap:wrap}
.oc-bar{margin-top:18px;display:flex;align-items:center;gap:10px;flex-wrap:wrap;background:#fff;border:1px solid var(--line);border-radius:14px;padding:10px 12px}
.oc-nav{display:flex;align-items:center;gap:6px}
.oc-ib{width:34px;height:34px;border-radius:9px;border:1px solid var(--line2);background:#fff;display:grid;place-items:center}
.oc-period{font-size:17px;font-weight:700;min-width:170px;text-align:center}
.oc-seg{display:inline-flex;background:var(--sink);border:1px solid var(--line);border-radius:10px;padding:3px}
.oc-seg button{border:0;background:transparent;padding:6px 12px;border-radius:8px;font-weight:600;font-size:13px;color:var(--muted)}
.oc-seg button.on{background:#fff;color:var(--brand2);box-shadow:0 1px 2px rgba(0,0,0,.08)}
.oc-today{border:0;background:transparent;font-weight:600;color:var(--brand);padding:6px 8px}
.oc-srch{margin-left:auto;height:34px;border:1px solid var(--line2);border-radius:9px;padding:0 10px;min-width:220px;font-size:13.5px}
.oc-layers{display:flex;gap:8px;flex-wrap:wrap;margin:12px 0 14px}
.oc-lay{display:inline-flex;align-items:center;gap:8px;border:1px solid var(--line2);background:#fff;border-radius:999px;padding:6px 12px 6px 9px;font-size:13px;font-weight:600}
.oc-lay i{width:10px;height:10px;border-radius:3px;display:block}
.oc-lay small{color:var(--faint);font-weight:500}
.oc-lay.off{background:transparent;color:var(--faint);border-style:dashed}
.oc-lay.off i{opacity:.35}
.oc-grid{display:grid;grid-template-columns:minmax(0,1fr) 290px;gap:16px;align-items:start}
.oc-card{background:#fff;border:1px solid var(--line);border-radius:14px}
.oc-main{overflow:hidden;position:relative;min-height:320px}
.oc-loading{position:absolute;top:10px;right:14px;font-size:12px;color:var(--faint)}
.oc-dow{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));border-bottom:1px solid var(--line)}
.oc-dow div{padding:10px 10px 8px;font-size:11.5px;font-weight:600;color:var(--faint);letter-spacing:.06em;text-transform:uppercase}
.oc-month{display:grid;grid-template-columns:repeat(7,minmax(0,1fr))}
.oc-day{min-height:122px;border-right:1px solid var(--line);border-bottom:1px solid var(--line);padding:7px 7px 8px;display:flex;flex-direction:column;gap:4px;min-width:0}
.oc-day:nth-child(7n){border-right:0}
.oc-day.out{background:#fafbfb}
.oc-day.out .oc-dn{color:#b6c0bd}
.oc-day.wk{background:#fbfcfb}
.oc-dn{font-size:13px;font-weight:600;color:var(--muted);display:flex;justify-content:space-between;align-items:center}
.oc-dn button{border:0;background:transparent;color:var(--faint);font-size:15px;line-height:1;padding:0 3px;opacity:0}
.oc-day:hover .oc-dn button{opacity:1}
.oc-day.today .oc-dn span{background:var(--brand);color:#fff;border-radius:999px;padding:1px 8px}
.oc-ev{display:flex;align-items:flex-start;gap:6px;border:0;text-align:left;width:100%;padding:3px 6px;border-radius:6px;font-size:12px;line-height:1.3;background:var(--sink);min-width:0}
.oc-ev .t{color:var(--faint);font-weight:500;font-variant-numeric:tabular-nums}
.oc-ev .n{display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;font-weight:600;word-break:break-word}
.oc-ev::before{content:"";width:3px;align-self:stretch;border-radius:2px;flex:none;background:var(--c)}
.oc-ev:hover{filter:brightness(.97);outline:1px solid var(--line2)}
.oc-ev.mut{background:transparent}
.oc-ev.mut .n{font-weight:500;color:var(--muted)}
.oc-ev.sm .n{font-weight:500}
.oc-ev.done .n{text-decoration:line-through;color:var(--faint)}
.oc-ev.need .n::after{content:" •";color:var(--red)}
.oc-more{border:0;background:transparent;font-size:11.5px;font-weight:600;color:var(--brand);text-align:left;padding:1px 6px}
.oc-week{display:grid;grid-template-columns:56px repeat(7,minmax(0,1fr))}
.oc-wh{padding:10px 8px;border-bottom:1px solid var(--line);font-size:12px;color:var(--faint);font-weight:600;text-transform:uppercase;letter-spacing:.05em}
.oc-wh b{display:block;color:var(--ink);font-size:18px;letter-spacing:0}
.oc-wh.today b{color:var(--brand)}
.oc-allday{grid-column:1/-1;display:grid;grid-template-columns:56px repeat(7,minmax(0,1fr));border-bottom:1px solid var(--line);background:var(--sink)}
.oc-allday>div{padding:6px 4px;display:flex;flex-direction:column;gap:3px;min-width:0;border-left:1px solid var(--line)}
.oc-allday>div:first-child{border-left:0;font-size:10.5px;color:var(--faint);font-weight:600;justify-content:center;align-items:center;text-transform:uppercase}
.oc-hours{grid-column:1/-1;display:grid;grid-template-columns:56px repeat(7,minmax(0,1fr));max-height:620px;overflow-y:auto}
.oc-hl{font-size:11px;color:var(--faint);text-align:right;padding-right:8px;height:48px;transform:translateY(-7px);font-variant-numeric:tabular-nums}
.oc-col{position:relative;border-left:1px solid var(--line);background:repeating-linear-gradient(180deg,transparent 0 47px,var(--line) 47px 48px)}
.oc-blk{position:absolute;left:4px;right:4px;border-radius:8px;padding:5px 7px;font-size:12px;border:0;text-align:left;overflow:hidden;background:var(--bgc);box-shadow:inset 3px 0 0 var(--c)}
.oc-blk b{display:block;font-size:12px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.oc-blk span{color:var(--muted);font-size:11px}
.oc-lg{padding:14px 18px 6px}
.oc-lg h4{margin:0 0 6px;font-size:12px;letter-spacing:.06em;text-transform:uppercase;color:var(--faint)}
.oc-row{display:grid;grid-template-columns:92px 12px minmax(0,1fr) auto;gap:12px;align-items:center;padding:10px 4px;border-top:1px solid var(--line);cursor:pointer}
.oc-row:hover{background:var(--sink)}
.oc-row .tm{font-variant-numeric:tabular-nums;color:var(--muted);font-size:13px}
.oc-row .dot{width:10px;height:10px;border-radius:3px}
.oc-row .ti{font-weight:600;min-width:0}
.oc-row .ti small{display:block;font-weight:400;color:var(--muted)}
.oc-pill{font-size:11.5px;font-weight:600;border-radius:999px;padding:3px 9px;white-space:nowrap}
.oc-pill.need{background:var(--redbg);color:var(--red)}
.oc-pill.auto{background:var(--slatebg);color:var(--slate)}
.oc-pill.ok{background:var(--soft);color:var(--brand2)}
.oc-rail{display:flex;flex-direction:column;gap:14px}
.oc-rail .oc-card{padding:14px 16px}
.oc-rail h3{margin:0 0 10px;font-size:14px;font-weight:700}
.oc-stat{display:grid;grid-template-columns:1fr 1fr;gap:8px}
.oc-stat>div{background:var(--sink);border-radius:10px;padding:10px}
.oc-stat b{font-size:22px;display:block;line-height:1.1}
.oc-stat span{font-size:12px;color:var(--muted)}
.oc-stat .warn b{color:var(--red)}
.oc-up{display:flex;flex-direction:column}
.oc-up button{display:grid;grid-template-columns:44px minmax(0,1fr);gap:10px;align-items:start;border:0;background:transparent;text-align:left;padding:9px 0;border-top:1px solid var(--line)}
.oc-up button:first-child{border-top:0}
.oc-dt{background:var(--soft);color:var(--brand2);border-radius:9px;text-align:center;padding:4px 0;line-height:1.1}
.oc-dt small{display:block;font-size:10px;font-weight:700;letter-spacing:.06em;text-transform:uppercase}
.oc-dt b{font-size:17px}
.oc-dt.amb{background:var(--amberbg);color:#8a5a12}
.oc-up .w b{display:block;font-size:13.5px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.oc-up .w span{font-size:12px;color:var(--muted)}
.oc-hint{font-size:12.5px;color:var(--muted);line-height:1.5}
.oc-hint a{color:var(--brand);font-weight:600}
.oc-empty{font-size:13px;color:var(--muted);padding:6px 0}
.oc-scrim{position:fixed;inset:0;background:rgba(18,33,31,.28);z-index:60}
.oc-drawer{position:fixed;top:0;right:0;bottom:0;width:min(440px,100%);background:#fff;z-index:61;box-shadow:-10px 0 30px rgba(0,0,0,.12);display:flex;flex-direction:column}
.oc-dh{padding:20px 22px 14px;border-bottom:1px solid var(--line);position:relative}
.oc-tag{display:inline-flex;align-items:center;gap:6px;font-size:12px;font-weight:600;color:var(--muted)}
.oc-tag i{width:9px;height:9px;border-radius:3px}
.oc-dh h2{margin:6px 40px 2px 0;font-size:20px;line-height:1.25;font-weight:700}
.oc-db{padding:16px 22px;overflow:auto;flex:1;display:flex;flex-direction:column;gap:14px}
.oc-kv{display:grid;grid-template-columns:110px minmax(0,1fr);gap:8px 12px;font-size:13.5px;margin:0}
.oc-kv dt{color:var(--muted)}
.oc-kv dd{margin:0;font-weight:500;min-width:0}
.oc-kv dd a{color:var(--brand)}
.oc-src{font-size:12.5px;color:var(--muted);background:var(--sink);border-radius:9px;padding:9px 11px}
.oc-df{padding:14px 22px;border-top:1px solid var(--line);display:flex;gap:8px;flex-wrap:wrap}
.oc-x{position:absolute;top:16px;right:16px;border:0;background:var(--sink);width:32px;height:32px;border-radius:9px}
.oc-modal{position:fixed;left:50%;top:50%;transform:translate(-50%,-50%);width:min(540px,calc(100% - 32px));max-height:calc(100vh - 40px);overflow:auto;background:#fff;border-radius:16px;z-index:61;box-shadow:0 20px 50px rgba(0,0,0,.2)}
.oc-mb{padding:18px 20px;display:flex;flex-direction:column;gap:12px}
.oc-types{display:grid;grid-template-columns:repeat(3,1fr);gap:8px}
.oc-types button{border:1px solid var(--line2);background:#fff;border-radius:10px;padding:10px;text-align:left;font-size:13px;font-weight:600}
.oc-types button small{display:block;font-weight:400;color:var(--muted);font-size:11.5px}
.oc-types button.on{border-color:var(--brand);background:var(--soft)}
.oc-f{display:grid;grid-template-columns:1fr 1fr;gap:10px}
.oc-f label{font-size:12px;color:var(--muted);display:flex;flex-direction:column;gap:4px}
.oc-f label.w{grid-column:1/-1}
.oc-f input,.oc-f select,.oc-f textarea{height:36px;border:1px solid var(--line2);border-radius:9px;padding:0 10px;font-size:13.5px;color:var(--ink);background:#fff}
.oc-f textarea{height:64px;padding:8px 10px}
.oc-err{color:var(--red);font-size:12.5px;font-weight:600}
.oc-toast{position:fixed;bottom:22px;left:50%;transform:translateX(-50%);background:var(--brand2);color:#fff;border-radius:10px;padding:10px 16px;font-size:13.5px;font-weight:600;z-index:70;box-shadow:0 8px 24px rgba(0,0,0,.18)}
@media (max-width:1180px){.oc-grid{grid-template-columns:minmax(0,1fr)}}
@media (max-width:760px){.oc-day{min-height:84px}.oc-ev .t{display:none}.oc-srch{min-width:0;flex:1 1 100%}.oc-scroll{overflow-x:auto}.oc-month,.oc-dow{min-width:640px}.oc-week{min-width:760px}.oc-types{grid-template-columns:1fr 1fr}}
</style>

<div class="oc" id="oc">
  <div class="oc-head">
    <div>
      <div class="oc-eyebrow">Office calendar</div>
      <h1 class="oc-h1">Calendar</h1>
      <div class="oc-sub" id="ocSub">Loading…</div>
    </div>
    <div class="oc-actions">
      <a class="oc-btn" href="{{ route('calendar.ical') }}" title="Download or subscribe in Google Calendar / Outlook">Subscribe (iCal)</a>
      @if($canManage)<button class="oc-btn pri" id="ocAdd" type="button">+ Add to calendar</button>@endif
    </div>
  </div>

  <div class="oc-bar">
    <div class="oc-nav">
      <button class="oc-ib" id="ocPrev" type="button" aria-label="Previous"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M15 18l-6-6 6-6"/></svg></button>
      <div class="oc-period" id="ocPeriod"></div>
      <button class="oc-ib" id="ocNext" type="button" aria-label="Next"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M9 18l6-6-6-6"/></svg></button>
      <button class="oc-today" id="ocToday" type="button">Today</button>
    </div>
    <div class="oc-seg" id="ocViews" role="tablist">
      <button type="button" data-v="month" class="on">Month</button><button type="button" data-v="week">Week</button><button type="button" data-v="list">List</button>
    </div>
    <input class="oc-srch" id="ocQ" type="search" placeholder="Search client, caregiver or title" aria-label="Search the calendar">
  </div>

  <div class="oc-layers" id="ocLayers"></div>

  <div class="oc-grid">
    <section class="oc-card oc-main"><div class="oc-loading" id="ocLoading" hidden>Loading…</div><div id="ocMain"></div></section>
    <aside class="oc-rail">
      <div class="oc-card"><h3>This week</h3><div class="oc-stat" id="ocStats"></div></div>
      <div class="oc-card"><h3>Needs you &amp; coming up</h3><div class="oc-up" id="ocUp"></div></div>
      <div class="oc-card oc-hint">
        <b style="color:var(--ink)">What's on this calendar.</b> Assessments, reassessments, appointments, office meetings and deadlines. Everyday care visits aren't here — most are unscheduled clock-ins, tracked in EVV and the caregiver app. Turn on <i>Scheduled visits</i> to see only visits someone booked ahead.
        <div style="margin-top:8px"><a href="{{ route('schedule.board') }}">Open the visit board</a> · <a href="{{ route('compliance', ['section' => 'evv']) }}">EVV tracker</a></div>
      </div>
    </aside>
  </div>

  <div id="ocOverlay" hidden></div>
</div>

<script>
(function(){
const LAYERS = @json($layers);
const CLIENTS = @json($clients);
const CAREGIVERS = @json($caregivers);
const CAN = @json($canManage);
const TODAY = new Date(@json($today) + 'T00:00:00');
const EV_URL = @json(route('calendar.events'));
const STORE_URL = @json(route('calendar.store'));
const MOVE_URL = @json(url('/calendar/items')) + '/';
const CSRF = document.querySelector('meta[name="csrf-token"]')?.content || '';
const MN=['January','February','March','April','May','June','July','August','September','October','November','December'], DN=['Sun','Mon','Tue','Wed','Thu','Fri','Sat'];
const $ = id => document.getElementById(id);
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const ymd = d => d.getFullYear()+'-'+String(d.getMonth()+1).padStart(2,'0')+'-'+String(d.getDate()).padStart(2,'0');
const pd = s => new Date(s+'T00:00:00');
const same = (a,b) => ymd(a)===ymd(b);
const sow = d => { const x=new Date(d); x.setDate(x.getDate()-x.getDay()); return x; };
const add = (d,n) => { const x=new Date(d); x.setDate(x.getDate()+n); return x; };
const fmtT = t => { if(!t) return ''; let [h,m]=t.split(':').map(Number); const ap=h>=12?'p':'a'; h=h%12||12; return h+(m?':'+String(m).padStart(2,'0'):'')+ap; };

let saved = {}; try { saved = JSON.parse(localStorage.getItem('vxCal')||'{}'); } catch(e) {}
let view = ['month','week','list'].includes(saved.view) ? saved.view : 'month';
Object.keys(LAYERS).forEach(k => { if (saved.layers && k in saved.layers) LAYERS[k].on = !!saved.layers[k]; });
let cur = new Date(TODAY.getFullYear(), TODAY.getMonth(), 1), wk = sow(TODAY), q = '';
let EV = [], byId = {}, loaded = {from:null,to:null};
function persist(){ try { localStorage.setItem('vxCal', JSON.stringify({view, layers:Object.fromEntries(Object.entries(LAYERS).map(([k,v])=>[k,v.on]))})); } catch(e) {} }

function range(){
  let a, b;
  if (view==='month'){ a = sow(cur); b = add(sow(new Date(cur.getFullYear(), cur.getMonth()+1, 0)), 6); }
  else if (view==='week'){ a = new Date(wk); b = add(wk,6); }
  else { a = new Date(TODAY); b = add(TODAY,35); }
  const r0 = add(TODAY, -30), r1 = add(TODAY, 30);     // rail + counts: last 30 days to next 30
  return [a < r0 ? a : r0, b > r1 ? b : r1];
}
async function load(){
  const [a,b] = range();
  if (loaded.from && a >= loaded.from && b <= loaded.to) return;
  $('ocLoading').hidden = false;
  try {
    const r = await fetch(EV_URL+'?from='+ymd(a)+'&to='+ymd(b), {headers:{'Accept':'application/json'}});
    const j = await r.json();
    EV = j.events || []; byId = {}; EV.forEach(e => byId[e.id]=e);
    loaded = {from:a, to:b};
  } catch(e) { $('ocMain').innerHTML = '<div class="oc-lg" style="padding:30px;color:var(--red)">Couldn\'t load the calendar. Refresh to try again.</div>'; }
  $('ocLoading').hidden = true;
}
function vis(){ return EV.filter(e => LAYERS[e.layer] && LAYERS[e.layer].on && (!q || (e.title+' '+(e.who||'')+' '+(e.caregiver||'')).toLowerCase().includes(q))); }
function onDay(d){ const k=ymd(d); return vis().filter(e => e.date===k).sort((a,b) => ((a.small?1:0)-(b.small?1:0)) || ((a.start||'00')<(b.start||'00') ? -1 : (a.start||'00')>(b.start||'00') ? 1 : 0)); }
function chip(e){
  const m = LAYERS[e.layer];
  const cls = ['oc-ev', m.muted?'mut':'', e.need?'need':'', e.small?'sm':'', e.done?'done':''].join(' ');
  return `<button type="button" class="${cls}" style="--c:${m.c};${m.muted?'':'background:'+m.bg}" data-id="${esc(e.id)}" title="${esc(e.title)}"><span class="n">${e.start?`<span class="t">${fmtT(e.start)}</span> `:''}${esc(e.short||e.title)}</span></button>`;
}
function renderLayers(){
  const a = TODAY, b = add(TODAY, 30);
  $('ocLayers').innerHTML = Object.entries(LAYERS).map(([k,m]) => {
    const n = EV.filter(e => e.layer===k && pd(e.date)>=a && pd(e.date)<=b && !e.small).length;
    return `<button type="button" class="oc-lay ${m.on?'':'off'}" data-k="${k}" aria-pressed="${m.on}" title="${m.on?'Hide':'Show'} ${esc(m.label)}"><i style="background:${m.c}"></i>${esc(m.label)} <small>${n}</small></button>`;
  }).join('');
}
function renderMonth(){
  const y=cur.getFullYear(), mo=cur.getMonth(), start=sow(new Date(y,mo,1));
  let cells='';
  for (let i=0;i<42;i++){ const d=add(start,i); if(i>=35 && d.getMonth()!==mo) break;
    const evs=onDay(d), show=evs.slice(0,4);
    cells += `<div class="oc-day ${d.getMonth()!==mo?'out':''} ${same(d,TODAY)?'today':''} ${d.getDay()%6===0?'wk':''}"><div class="oc-dn"><span>${d.getDate()}</span>${CAN?`<button type="button" data-addday="${ymd(d)}" title="Add on ${MN[d.getMonth()].slice(0,3)} ${d.getDate()}">+</button>`:''}</div>${show.map(chip).join('')}${evs.length>4?`<button type="button" class="oc-more" data-day="${ymd(d)}">+${evs.length-4} more</button>`:''}</div>`; }
  $('ocMain').innerHTML = `<div class="oc-scroll"><div class="oc-dow">${DN.map(x=>`<div>${x}</div>`).join('')}</div><div class="oc-month">${cells}</div></div>`;
  $('ocPeriod').textContent = MN[mo]+' '+y;
}
function renderWeek(){
  const days=[...Array(7)].map((_,i)=>add(wk,i)), H0=7, H1=20;
  const head = `<div class="oc-wh"></div>`+days.map(d=>`<div class="oc-wh ${same(d,TODAY)?'today':''}">${DN[d.getDay()]}<b>${d.getDate()}</b></div>`).join('');
  const ad = `<div>All day</div>`+days.map(d=>`<div>${onDay(d).filter(e=>!e.start).map(chip).join('')}</div>`).join('');
  let hrs = `<div>${[...Array(H1-H0)].map((_,i)=>`<div class="oc-hl">${fmtT((H0+i)+':00')}</div>`).join('')}</div>`;
  hrs += days.map(d => { const bl = onDay(d).filter(e=>e.start).map(e => {
      const [a,b]=e.start.split(':').map(Number); let st=Math.max(H0,a+b/60), en=st+1;
      if (e.end){ const [c,f]=e.end.split(':').map(Number); en=Math.max(st+.5,c+f/60); }
      const m=LAYERS[e.layer], top=(st-H0)*48, h=Math.max(26,(Math.min(H1,en)-st)*48-3);
      return `<button type="button" class="oc-blk" data-id="${esc(e.id)}" style="top:${top}px;height:${h}px;--c:${m.c};--bgc:${m.bg}"><b>${esc(e.short||e.title)}</b><span>${fmtT(e.start)}${e.end?' – '+fmtT(e.end):''}</span></button>`; }).join('');
    return `<div class="oc-col" style="height:${(H1-H0)*48}px">${bl}</div>`; }).join('');
  $('ocMain').innerHTML = `<div class="oc-scroll"><div class="oc-week">${head}<div class="oc-allday">${ad}</div><div class="oc-hours">${hrs}</div></div></div>`;
  const e=days[6]; $('ocPeriod').textContent = `${MN[days[0].getMonth()].slice(0,3)} ${days[0].getDate()} – ${days[0].getMonth()!==e.getMonth()?MN[e.getMonth()].slice(0,3)+' ':''}${e.getDate()}`;
  const hb = document.querySelector('.oc-hours'); if (hb) hb.scrollTop = 48;
}
function renderList(){
  const a=TODAY, b=add(TODAY,35);
  const evs = vis().filter(e => pd(e.date)>=a && pd(e.date)<=b).sort((x,y) => x.date<y.date?-1:x.date>y.date?1:((x.start||'00')<(y.start||'00')?-1:1));
  const g={}; evs.forEach(e => (g[e.date]=g[e.date]||[]).push(e));
  $('ocMain').innerHTML = Object.keys(g).map(k => { const d=pd(k); return `<div class="oc-lg"><h4>${same(d,TODAY)?'Today · ':''}${DN[d.getDay()]}, ${MN[d.getMonth()].slice(0,3)} ${d.getDate()}</h4>${g[k].map(e => { const m=LAYERS[e.layer]; return `<div class="oc-row" data-id="${esc(e.id)}" role="button" tabindex="0"><span class="tm">${e.start?fmtT(e.start)+(e.end?' – '+fmtT(e.end):''):'All day'}</span><span class="dot" style="background:${m.c}"></span><span class="ti">${esc(e.title)}<small>${esc(m.label)}${e.program?' · '+esc(e.program):''}${e.by?' · '+esc(e.by):''}</small></span>${e.need?'<span class="oc-pill need">Needs you</span>':e.done?'<span class="oc-pill ok">Done</span>':m.muted?'<span class="oc-pill auto">Automatic</span>':''}</div>`; }).join('')}</div>`; }).join('') || '<div class="oc-lg" style="padding:30px;color:var(--muted)">Nothing in the next 5 weeks matches.</div>';
  $('ocPeriod').textContent = 'Next 5 weeks';
}
function renderRail(){
  const ws=sow(TODAY), we=add(ws,7);
  const inW = EV.filter(e => pd(e.date)>=ws && pd(e.date)<we);
  const assess = inW.filter(e => e.layer==='assess' && !e.small).length;
  const dl = inW.filter(e => e.layer==='deadline').reduce((s,e) => s + (e.clients ? e.clients.length : 1), 0);
  const meet = inW.filter(e => e.layer==='appt').length;
  const lo = add(TODAY,-30), hi = add(TODAY,30);
  const need = EV.filter(e => e.need && pd(e.date) >= lo && pd(e.date) <= hi).length;
  $('ocStats').innerHTML = `<div><b>${assess}</b><span>Assessments</span></div><div class="${need?'warn':''}"><b>${need}</b><span>Need you</span></div><div><b>${dl}</b><span>Deadlines</span></div><div><b>${meet}</b><span>Meetings</span></div>`;
  const up = EV.filter(e => ((e.layer==='assess' && !e.small && !e.done) || e.need) && pd(e.date) >= add(TODAY,-30) && pd(e.date) <= add(TODAY,30))
    .sort((a,b) => a.date<b.date ? -1 : a.date>b.date ? 1 : ((b.need?1:0)-(a.need?1:0))).slice(0,8);
  $('ocUp').innerHTML = up.map(e => { const d=pd(e.date); return `<button type="button" data-id="${esc(e.id)}"><span class="oc-dt ${e.layer==='deadline'?'amb':''}"><small>${MN[d.getMonth()].slice(0,3)}</small><b>${d.getDate()}</b></span><span class="w"><b>${esc(e.title)}</b><span>${e.start?fmtT(e.start)+' · ':''}${e.need?'<span style="color:var(--red);font-weight:600">'+esc(e.why||'Needs you')+'</span>':esc(e.by||'')}</span></span></button>`; }).join('') || '<div class="oc-empty">Nothing coming up in the next 30 days.</div>';
  const nA = EV.filter(e => e.layer==='assess' && !e.small && !e.done && pd(e.date)>=TODAY).length;
  $('ocSub').innerHTML = `<b>${nA} assessment${nA===1?'':'s'}</b> coming up · ${need?`<b style="color:var(--red)">${need} need you</b>`:'nothing needs you'} · payroll and billing dates fill in automatically`;
}
async function render(){
  await load();
  renderLayers(); ({month:renderMonth, week:renderWeek, list:renderList})[view](); renderRail();
  document.querySelectorAll('#ocViews button').forEach(b => b.classList.toggle('on', b.dataset.v===view));
}
function toast(msg){ const t=document.createElement('div'); t.className='oc-toast'; t.textContent=msg; $('oc').appendChild(t); setTimeout(()=>t.remove(), 2600); }
function close(){ const o=$('ocOverlay'); o.hidden=true; o.innerHTML=''; }
async function post(url, body){
  const r = await fetch(url, {method:'POST', headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':CSRF,'X-Requested-With':'XMLHttpRequest'}, body:JSON.stringify(body)});
  const j = await r.json().catch(()=>({}));
  if (!r.ok) throw new Error(j.message || (j.errors ? Object.values(j.errors)[0][0] : 'Something went wrong.'));
  return j;
}
async function refresh(msg){ loaded={from:null,to:null}; close(); await render(); if (msg) toast(msg); }

function openEv(id){
  const e = byId[id]; if (!e) return; const m = LAYERS[e.layer], d = pd(e.date);
  const when = `${DN[d.getDay()]}, ${MN[d.getMonth()]} ${d.getDate()}${e.start?' · '+fmtT(e.start)+(e.end?' – '+fmtT(e.end):''):''}`;
  const rows = [];
  if (e.clients && e.clients.length>1) rows.push(['Clients', e.clients.map(c=>`<a href="${esc(c.url)}">${esc(c.name)}</a>`).join(', ')]);
  else if (e.who) rows.push([e.layer==='deadline' && e.kind==='ichat' ? 'Caregiver' : 'Client', e.client_url?`<a href="${esc(e.client_url)}">${esc(e.who)}</a>`:esc(e.who)]);
  if (e.caregiver) rows.push(['Caregiver', esc(e.caregiver)]);
  if (e.program) rows.push(['Program', esc(e.program)]);
  if (e.by) rows.push([e.layer==='assess'?'Done by':'Area', esc(e.by)]);
  if (e.desc) rows.push(['Notes', esc(e.desc)]);
  let acts = '';
  if (CAN && e.schedule_id && e.can_done) acts += `<button type="button" class="oc-btn pri" data-act="done">Mark done</button>`;
  if (CAN && e.schedule_id && e.can_move) acts += `<button type="button" class="oc-btn" data-act="move">Reschedule</button>`;
  if (e.url) acts += `<a class="oc-btn ${acts?'':'pri'}" href="${esc(e.url)}">${e.kind==='authorization'?'Open Authorizations':e.schedule_id?'Open details':'Open'}</a>`;
  if (e.client_url && e.kind!=='authorization') acts += `<a class="oc-btn" href="${esc(e.client_url)}">Open client</a>`;
  const o=$('ocOverlay');
  o.innerHTML = `<div class="oc-scrim"></div><div class="oc-drawer" role="dialog" aria-label="${esc(e.title)}"><div class="oc-dh"><button type="button" class="oc-x" aria-label="Close">✕</button><span class="oc-tag"><i style="background:${m.c}"></i>${esc(m.label)}</span><h2>${esc(e.title)}</h2><div class="oc-sub">${when}</div>${e.need?`<div style="margin-top:8px"><span class="oc-pill need">Needs you · ${esc(e.why||'')}</span></div>`:e.done?'<div style="margin-top:8px"><span class="oc-pill ok">Done</span></div>':e.auto?'<div style="margin-top:8px"><span class="oc-pill auto">Automatic</span></div>':''}</div>
    <div class="oc-db">${rows.length?`<dl class="oc-kv">${rows.map(r=>`<dt>${r[0]}</dt><dd>${r[1]}</dd>`).join('')}</dl>`:''}${e.src?`<div class="oc-src"><b>Where this comes from:</b> ${esc(e.src)}</div>`:''}<div id="ocMove" hidden></div><div class="oc-err" id="ocErr"></div></div>
    <div class="oc-df">${acts}</div></div>`;
  o.hidden=false;
  o.querySelector('.oc-scrim').onclick=close; o.querySelector('.oc-x').onclick=close;
  o.querySelector('[data-act="done"]')?.addEventListener('click', async ev => { ev.target.disabled=true; try { const j=await post(MOVE_URL+e.schedule_id+'/done', {}); refresh(j.message); } catch(err){ $('ocErr').textContent=err.message; ev.target.disabled=false; } });
  o.querySelector('[data-act="move"]')?.addEventListener('click', () => {
    const mv=$('ocMove'); mv.hidden=false;
    mv.innerHTML = `<div class="oc-f"><label>New date<input type="date" id="ocMvD" value="${e.date}"></label><label>Start time<input type="time" id="ocMvS" value="${e.start||''}"></label><label>End time<input type="time" id="ocMvE" value="${e.end||''}"></label><label style="justify-content:flex-end"><button type="button" class="oc-btn pri" id="ocMvGo">Save new date</button></label></div>${['hra','reassessment'].includes(e.kind)?'<div class="oc-hint" style="margin-top:6px">This also changes the date on the client\'s chart and moves the prep reminder.</div>':''}`;
    $('ocMvGo').onclick = async () => { $('ocMvGo').disabled=true; try { const j=await post(MOVE_URL+e.schedule_id+'/move', {date:$('ocMvD').value, start:$('ocMvS').value||null, end:$('ocMvE').value||null}); refresh(j.message); } catch(err){ $('ocErr').textContent=err.message; $('ocMvGo').disabled=false; } };
  });
}

const TYPES = [['assessment','Assessment','Intake / HRA / DHS'],['reassessment','Reassessment','Annual or 6-month'],['appointment','Appointment','Client or doctor'],['meeting','Office meeting','Huddle, training'],['reminder','Reminder','Just a date'],['visit','Scheduled visit','Booked ahead']];
function openAdd(date){
  const o=$('ocOverlay'); let type='assessment';
  const cOpts = CLIENTS.map(c=>`<option value="${c.id}">${esc(c.name)}${c.program?' · '+esc(c.program):''}${c.status && c.status!=='Active'?' ('+esc(c.status)+')':''}</option>`).join('');
  const gOpts = CAREGIVERS.map(c=>`<option value="${c.id}">${esc(c.name)}</option>`).join('');
  o.innerHTML = `<div class="oc-scrim"></div><div class="oc-modal" role="dialog" aria-label="Add to calendar"><div class="oc-dh"><h2 style="margin:0">Add to calendar</h2><button type="button" class="oc-x" aria-label="Close">✕</button></div><div class="oc-mb">
    <div class="oc-types">${TYPES.map((t,i)=>`<button type="button" data-t="${t[0]}" class="${i?'':'on'}">${t[1]}<small>${t[2]}</small></button>`).join('')}</div>
    <div class="oc-f">
      <label class="w" id="ocTiL" hidden>Title<input id="ocTi" maxlength="160" placeholder="e.g. Care team huddle"></label>
      <label class="w" id="ocClL">Client<select id="ocCl"><option value="">Choose a client…</option>${cOpts}</select></label>
      <label class="w" id="ocCgL" hidden>Caregiver<select id="ocCg"><option value="">Choose a caregiver…</option>${gOpts}</select></label>
      <label>Date<input type="date" id="ocD" value="${date||ymd(TODAY)}"></label>
      <label>Start time <input type="time" id="ocS"></label>
      <label>End time<input type="time" id="ocE"></label>
      <label id="ocByL">Done by<select id="ocBy"><option value="">—</option><option>ASW home visit</option><option>Case coordinator / MCO nurse</option><option>Office staff</option></select></label>
      <label class="w">Notes<textarea id="ocN" maxlength="2000" placeholder="Optional"></textarea></label>
    </div>
    <div class="oc-hint" id="ocAddHint"></div><div class="oc-err" id="ocAddErr"></div></div>
    <div class="oc-df" style="justify-content:flex-end"><button type="button" class="oc-btn" data-c>Cancel</button><button type="button" class="oc-btn pri" id="ocSave">Add</button></div></div>`;
  o.hidden=false;
  const hints = {assessment:'Sets the assessment date on the client\'s Intake tab (same field) and adds the prep reminder the business day before.', reassessment:'Logs the reassessment date on the client\'s chart and adds a reminder the business day before.', visit:'Only for visits booked ahead. Everyday visits don\'t need this — caregivers clock in from the app.', appointment:'', meeting:'', reminder:''};
  const sync = () => {
    o.querySelectorAll('.oc-types button').forEach(b => b.classList.toggle('on', b.dataset.t===type));
    $('ocTiL').hidden = ['assessment','reassessment','visit'].includes(type);
    $('ocCl').options[0].textContent = ['assessment','reassessment','visit'].includes(type) ? 'Choose a client…' : 'No client (optional)';
    $('ocCgL').hidden = type!=='visit';
    $('ocByL').hidden = !['assessment','reassessment'].includes(type);
    $('ocAddHint').textContent = hints[type];
  };
  o.querySelectorAll('.oc-types button').forEach(b => b.onclick = () => { type=b.dataset.t; sync(); });
  o.querySelector('.oc-scrim').onclick=close; o.querySelectorAll('.oc-x,[data-c]').forEach(b=>b.onclick=close);
  $('ocSave').onclick = async () => {
    $('ocAddErr').textContent='';
    const body = {type, title:$('ocTi').value||null, client_id:$('ocCl').value||null, employee_id:$('ocCg').value||null, date:$('ocD').value, start:$('ocS').value||null, end:$('ocE').value||null, done_by:$('ocBy').value||null, notes:$('ocN').value||null};
    if (['assessment','reassessment','visit'].includes(type) && !body.client_id) { $('ocAddErr').textContent='Pick a client.'; return; }
    if (type==='visit' && (!body.employee_id || !body.start || !body.end)) { $('ocAddErr').textContent='A visit needs a caregiver and a start and end time.'; return; }
    if (!body.date) { $('ocAddErr').textContent='Pick a date.'; return; }
    $('ocSave').disabled=true;
    try { const j = await post(STORE_URL, body); refresh(j.message); } catch(err){ $('ocAddErr').textContent=err.message; $('ocSave').disabled=false; }
  };
  sync();
}

document.getElementById('oc').addEventListener('click', ev => {
  if (ev.target.closest('#ocOverlay')) return;
  const ad = ev.target.closest('[data-addday]'); if (ad){ openAdd(ad.dataset.addday); return; }
  const b = ev.target.closest('[data-id]'); if (b){ openEv(b.dataset.id); return; }
  const l = ev.target.closest('.oc-lay'); if (l){ LAYERS[l.dataset.k].on = !LAYERS[l.dataset.k].on; persist(); render(); return; }
  const v = ev.target.closest('#ocViews button'); if (v){ view=v.dataset.v; persist(); render(); return; }
  const mo = ev.target.closest('.oc-more'); if (mo){ wk=sow(pd(mo.dataset.day)); view='week'; persist(); render(); }
});
document.getElementById('oc').addEventListener('keydown', ev => { if (ev.key==='Enter' && ev.target.classList.contains('oc-row')) openEv(ev.target.dataset.id); });
$('ocPrev').onclick = () => { if (view==='month') cur=new Date(cur.getFullYear(), cur.getMonth()-1, 1); else if (view==='week') wk=add(wk,-7); render(); };
$('ocNext').onclick = () => { if (view==='month') cur=new Date(cur.getFullYear(), cur.getMonth()+1, 1); else if (view==='week') wk=add(wk,7); render(); };
$('ocToday').onclick = () => { cur=new Date(TODAY.getFullYear(), TODAY.getMonth(), 1); wk=sow(TODAY); render(); };
$('ocQ').oninput = e => { q=e.target.value.toLowerCase().trim(); render(); };
$('ocAdd')?.addEventListener('click', () => openAdd());
document.addEventListener('keydown', e => { if (e.key==='Escape') close(); });
render();
})();
</script>
@endsection
