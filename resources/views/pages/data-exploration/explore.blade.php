@extends('layouts.app')

@section('content')
<style>
.dxp{--ink:#12302c;--ink2:#46615c;--mute:#7b8f8b;--line:#dfe7e5;--line2:#eef3f2;--card:#fff;--vir:#E569B6;--vir2:#E569B6;--virbg:#e6f4f1;--amb:#d97706;--ambbg:#fdf3e2;--red:#b42318;color:var(--ink);font-size:14px;line-height:1.45}
:where(.dxp) button{font-family:inherit;cursor:pointer}
.dxp [hidden]{display:none!important}
.dxp .top{display:flex;flex-wrap:wrap;align-items:flex-end;justify-content:space-between;gap:12px;margin-bottom:14px}
.dxp .eyebrow{font-size:11px;letter-spacing:.08em;text-transform:uppercase;color:var(--vir);font-weight:600}
.dxp h1{font-size:24px;font-weight:800;margin:2px 0 0;letter-spacing:-.01em}
.dxp .sub{color:var(--ink2);font-size:13px;margin-top:2px}
.dxp .ask{background:var(--card);border:1px solid var(--line);border-radius:12px;padding:12px;display:grid;gap:10px;margin-bottom:14px}
.dxp .askrow{display:flex;gap:8px;flex-wrap:wrap}
.dxp .askrow input{flex:1 1 260px;min-width:0;border:1px solid var(--line);border-radius:9px;padding:10px 12px;font-size:15px;color:var(--ink);background:#fbfdfc}
.dxp .askrow input:focus{outline:2px solid var(--vir2);outline-offset:-1px}
.dxp .btn{border:1px solid var(--vir);background:var(--vir);color:#fff;border-radius:9px;padding:9px 14px;font-size:13px;font-weight:600}
.dxp .btn.ghost{background:var(--card);color:var(--vir);border-color:var(--line)}
.dxp .btn.sm{padding:5px 10px;font-size:12px;border-radius:7px}
.dxp a.btn{display:inline-block;text-decoration:none}
.dxp .filters{display:flex;flex-wrap:wrap;gap:14px;align-items:center;font-size:12px;color:var(--ink2)}
.dxp .fg{display:flex;align-items:center;gap:6px;flex-wrap:wrap}
.dxp .fg b{font-weight:600;color:var(--mute);text-transform:uppercase;letter-spacing:.06em;font-size:10.5px}
.dxp .chip{border:1px solid var(--line);background:var(--card);color:var(--ink2);border-radius:999px;padding:4px 10px;font-size:12px}
.dxp .chip.on{background:var(--virbg);border-color:#a9d8cf;color:var(--vir);font-weight:600}
.dxp select.chip{padding-right:24px}
.dxp .grid{display:grid;grid-template-columns:230px minmax(0,1fr);gap:14px}
@media (max-width:900px){.dxp .grid{grid-template-columns:1fr}}
.dxp .rail{background:var(--card);border:1px solid var(--line);border-radius:12px;padding:8px;align-self:start;position:sticky;top:12px}
@media (max-width:900px){.dxp .rail{position:static}}
.dxp .desk{font-size:10.5px;text-transform:uppercase;letter-spacing:.08em;color:var(--mute);font-weight:600;padding:10px 8px 4px}
.dxp .ds{display:flex;justify-content:space-between;align-items:center;width:100%;border:0;background:none;text-align:left;padding:6px 8px;border-radius:7px;font-size:13px;color:var(--ink)}
.dxp .ds:hover{background:var(--line2)}
.dxp .ds.on{background:var(--virbg);color:var(--vir);font-weight:600}
.dxp .ds small{font-size:11px;color:var(--mute);font-variant-numeric:tabular-nums}
.dxp .main{display:grid;gap:14px;min-width:0}
.dxp .card{background:var(--card);border:1px solid var(--line);border-radius:12px;padding:14px 16px;min-width:0}
.dxp .card h2{font-size:15px;font-weight:700;margin:0 0 2px}
.dxp .hint{font-size:12px;color:var(--mute)}
.dxp .starters{display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:8px;margin-top:10px}
.dxp .st{border:1px solid var(--line);background:#fbfdfc;border-radius:10px;padding:9px 12px;text-align:left;display:grid;gap:2px;color:var(--ink)}
.dxp .st:hover{border-color:#a9d8cf;background:var(--virbg)}
.dxp .st.on{border-color:var(--vir);background:var(--virbg)}
.dxp .st .q{font-weight:600;font-size:13px}
.dxp .st .src{font-size:11px;color:var(--mute)}
.dxp .res-head{display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;align-items:flex-start}
.dxp .acts{display:flex;gap:6px;flex-wrap:wrap}
.dxp .answer{font-size:14px;margin:8px 0 4px;max-width:80ch}
.dxp .answer b{color:var(--vir)}
.dxp .meta{display:flex;flex-wrap:wrap;gap:6px;margin:6px 0 10px}
.dxp .tag{font-size:11px;border-radius:5px;padding:2px 7px;background:var(--line2);color:var(--ink2)}
.dxp .tag.warn{background:var(--ambbg);color:#92400e}
.dxp .viz{overflow-x:auto}
.dxp .viz svg{display:block;max-width:100%;height:auto}
.dxp .viz svg .hit{cursor:pointer}
.dxp .legend{display:flex;gap:14px;font-size:12px;color:var(--ink2);margin:4px 0 2px}
.dxp .legend i{display:inline-block;width:10px;height:10px;border-radius:3px;margin-right:5px;vertical-align:-1px}
.dxp .tbl{overflow-x:auto;margin-top:12px;border:1px solid var(--line2);border-radius:9px;max-height:520px;overflow-y:auto}
.dxp table{border-collapse:collapse;width:100%;font-size:13px;font-variant-numeric:tabular-nums}
.dxp th{text-align:left;font-size:11px;text-transform:uppercase;letter-spacing:.05em;color:var(--mute);font-weight:600;background:#fafcfb;padding:7px 10px;border-bottom:1px solid var(--line2);position:sticky;top:0}
.dxp td{padding:7px 10px;border-bottom:1px solid var(--line2)}
.dxp tr.pick{cursor:pointer}
.dxp tr.pick:hover td{background:#f5faf9}
.dxp tr.sel td{background:var(--virbg)}
.dxp td.n,.dxp th.n{text-align:right}
.dxp td a{color:var(--vir);text-decoration:none;font-weight:500}
.dxp .drill{display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-top:14px}
.dxp .drill h3{font-size:13px;font-weight:700;margin:0}
.dxp .builder{display:grid;grid-template-columns:repeat(auto-fill,minmax(170px,1fr));gap:10px;margin-top:10px}
.dxp .builder label{display:grid;gap:4px;font-size:11px;color:var(--mute);text-transform:uppercase;letter-spacing:.06em;font-weight:600}
.dxp .builder select{font-size:13px;text-transform:none;letter-spacing:0;color:var(--ink);border:1px solid var(--line);border-radius:8px;padding:7px 8px;background:#fbfdfc}
.dxp details summary{cursor:pointer;font-weight:600;font-size:13px;color:var(--vir);list-style:none}
.dxp details summary::-webkit-details-marker{display:none}
.dxp .saved{display:flex;flex-wrap:wrap;gap:6px;margin-top:8px}
.dxp .saved span{display:inline-flex;align-items:center;border:1px solid var(--line);border-radius:999px;overflow:hidden}
.dxp .saved span button{border:0;background:none;font-size:12px;padding:4px 10px;color:var(--ink2)}
.dxp .saved span button.x{padding:4px 8px;color:var(--mute);border-left:1px solid var(--line)}
.dxp .saved span button.x:hover{color:var(--red)}
.dxp .tip{position:fixed;pointer-events:none;background:var(--ink);color:#fff;font-size:12px;padding:6px 9px;border-radius:7px;opacity:0;z-index:60;white-space:nowrap}
.dxp .loading{opacity:.55;transition:opacity .15s}
.dxp .savebox{display:flex;gap:6px;align-items:center;flex-wrap:wrap;margin-top:8px}
.dxp .savebox input{border:1px solid var(--line);border-radius:8px;padding:6px 9px;font-size:13px;min-width:0;flex:1 1 220px}
</style>

<div class="dxp" id="dxp">
  <div class="top">
    <div>
      <div class="eyebrow">Insights</div>
      <h1>Data Exploration</h1>
      <div class="sub">Ask a question or pick a starter. Save it, export it, or open it in the tab it came from.</div>
    </div>
    <a class="btn sm ghost" href="{{ url('/data-exploration?classic=1') }}">Old view</a>
  </div>

  <div class="ask">
    <form class="askrow" id="askf">
      <input id="q" autocomplete="off" placeholder="Ask in plain words — e.g. “billed vs paid by month”, “clients by county”, “which auths end soon”" value="{{ $init['q'] ?? '' }}">
      <button class="btn" type="submit">Show me</button>
    </form>
    <div class="filters">
      <div class="fg" id="fp"><b>Period</b>
        @foreach($catalog['periods'] as $k => $l)
          <button type="button" class="chip" data-p="{{ $k }}">{{ $l }}</button>
        @endforeach
        <select class="chip" id="pm" aria-label="Pick a month"><option value="">Pick a month…</option>
          @foreach($catalog['months'] as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach
        </select>
      </div>
      <div class="fg" id="fg"><b>Program</b>
        <button type="button" class="chip" data-g="">All</button>
        <button type="button" class="chip" data-g="dhs">DHS Home Help</button>
        <button type="button" class="chip" data-g="mich">MICH</button>
      </div>
      <div class="fg"><b>County</b>
        <select class="chip" id="fc" aria-label="County"><option value="">All counties</option>
          @foreach($catalog['counties'] as $c)<option value="{{ $c }}">{{ $c }}</option>@endforeach
        </select>
      </div>
      <span class="hint" id="pnote"></span>
    </div>
  </div>

  <div class="grid">
    <nav class="rail" id="rail"></nav>
    <div class="main">
      <div class="card">
        <h2 id="deskTitle">Starters</h2>
        <div class="hint" id="deskHint"></div>
        <div class="starters" id="starters"></div>
      </div>

      <div class="card" id="result"><div class="hint">Loading…</div></div>

      <div class="card">
        <details id="bwrap">
          <summary>+ Build your own (source · group by · measure)</summary>
          <div class="builder">
            <label>Source<select id="bDs"></select></label>
            <label>Group by<select id="bGb"></select></label>
            <label>Measure<select id="bM1"></select></label>
            <label>Compare with<select id="bM2"></select></label>
          </div>
          <div style="margin-top:10px"><button type="button" class="btn sm" id="bRun">Run</button></div>
        </details>
      </div>

      <div class="card">
        <h2>Saved views</h2>
        <div class="hint">Your saved questions, with their filters. Click one to run it again.</div>
        <div class="saved" id="saved"></div>
      </div>
    </div>
  </div>
  <div class="tip" id="tip"></div>
</div>

<script>
(function(){
const CAT=@json($catalog), INIT=@json($init);
let VIEWS=@json($views);
const RUN=@json(route('data-exploration.run')), EXP=@json(route('data-exploration.x')), SAVE=@json(route('data-exploration.save-view')), DEL=@json(url('/data-exploration/views')), CSRF=@json(csrf_token());
const A='#E569B6',B='#d97706';
const $=s=>document.querySelector('#dxp '+s);
const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
let cfg={starter:(CAT.starters.billedPaid?'billedPaid':Object.keys(CAT.starters)[0])}, res=null, filt={p:null,program:'',county:''};

function rail(){
  const by={};Object.values(CAT.datasets).forEach(d=>(by[d.desk]=by[d.desk]||[]).push(d));
  $('#rail').innerHTML=Object.entries(CAT.desks).map(([k,l])=>`<div class="desk">${esc(l)}</div>`+(by[k]||[]).map(d=>
    `<button type="button" class="ds ${res&&res.cfg.ds===d.key?'on':''}" data-ds="${d.key}"><span>${esc(d.label)}</span><small>${d.count??''}</small></button>`).join('')).join('');
}
function starters(){
  const ds=res?res.cfg.ds:'billing', desk=CAT.datasets[ds].desk;
  const mine=Object.values(CAT.starters).filter(s=>s.ds===ds), others=Object.values(CAT.starters).filter(s=>s.ds!==ds&&CAT.datasets[s.ds].desk===desk);
  $('#deskTitle').textContent=CAT.datasets[ds].label+' — starters';
  $('#deskHint').textContent='One click runs it. More from '+CAT.desks[desk]+' are listed after.';
  $('#starters').innerHTML=[...mine,...others].map(s=>`<button type="button" class="st ${res&&res.cfg.starter===s.key?'on':''}" data-st="${s.key}"><span class="q">${esc(s.q)}</span><span class="src">${esc(CAT.datasets[s.ds].label)}</span></button>`).join('');
}
function chips(){
  const c=res?res.cfg:{};
  document.querySelectorAll('#dxp [data-p]').forEach(b=>b.classList.toggle('on',b.dataset.p===c.p));
  $('#pm').value=/^\d{4}-\d{2}$/.test(c.p||'')?c.p:'';
  document.querySelectorAll('#dxp [data-g]').forEach(b=>b.classList.toggle('on',b.dataset.g===(c.program||'')));
  $('#fc').value=c.county||'';
  const dated=res&&CAT.datasets[c.ds].dated;
  $('#pnote').textContent=res&&!dated?'Period does not apply: '+CAT.datasets[c.ds].label.toLowerCase()+' are shown as of today.':'';
}
const money=(v,m)=>m?'$'+Math.round(v).toLocaleString():(Math.round(v*10)/10).toLocaleString();
const short=(v,m)=>m?(v>=1000?'$'+(Math.round(v/100)/10)+'k':'$'+Math.round(v)):(v>=1000?(Math.round(v/100)/10)+'k':String(Math.round(v*10)/10));
function nice(max){if(max<=0)return 1;const p=Math.pow(10,Math.floor(Math.log10(max)));for(const m of[1,1.5,2,2.5,3,4,5,6,8,10]){if(m*p>=max)return m*p}return 10*p}
function bars(r){
  const s=r.series[0], g=r.groups, W=760, lw=190, rh=28, H=g.length*rh+8, max=Math.max(...g.map(x=>x.v[0]),1), tot=g.reduce((a,x)=>a+x.v[0],0)||1;
  let o='';g.forEach((x,i)=>{const w=Math.max(2,(W-lw-90)*x.v[0]/max),y=i*rh+4,lab=x.label.length>28?x.label.slice(0,27)+'…':x.label;
    o+=`<text x="${lw-10}" y="${y+15}" text-anchor="end" font-size="12.5" fill="#46615c">${esc(lab)}</text>
    <path d="M${lw},${y+3}h${Math.max(0,w-4)}a4 4 0 0 1 4 4v8a4 4 0 0 1-4 4h-${Math.max(0,w-4)}z" fill="${A}" opacity="${r.cfg.pick===x.key||!r.cfg.pick?1:.45}"/>
    <text x="${lw+w+8}" y="${y+15}" font-size="12.5" fill="#12302c" font-weight="600">${money(x.v[0],s.money)}</text>
    <rect class="hit" x="0" y="${y}" width="${W}" height="${rh}" fill="transparent" data-pick="${esc(x.key)}" data-t="${esc(x.label)}: ${money(x.v[0],s.money)} (${Math.round(x.v[0]/tot*100)}%)"/>`});
  return `<svg viewBox="0 0 ${W} ${H}" style="max-width:${W}px" role="img" aria-label="${esc(r.title)}">${o}</svg>`;
}
function cols(r){
  const W=760,H=250,l=56,b=28,t=12,se=r.series,g=r.groups,n=se.length;
  const max=nice(Math.max(...g.flatMap(x=>x.v),1)),ch=H-b-t,cw=(W-l-10)/Math.max(g.length,1),bw=Math.min(34,(cw-14)/n);
  let o='';for(let i=0;i<=4;i++){const v=max*i/4,y=t+ch-ch*i/4;o+=`<line x1="${l}" x2="${W-6}" y1="${y}" y2="${y}" stroke="#eef3f2"/><text x="${l-8}" y="${y+4}" text-anchor="end" font-size="11" fill="#7b8f8b">${short(v,se[0].money)}</text>`}
  g.forEach((x,i)=>{const x0=l+i*cw+(cw-(bw*n+2*(n-1)))/2;
    se.forEach((s,j)=>{const v=x.v[j]||0,h=ch*v/max,xx=x0+j*(bw+2);
      o+=`<path d="M${xx},${t+ch}v-${Math.max(0,h-4)}a4 4 0 0 1 4-4h${Math.max(0,bw-8)}a4 4 0 0 1 4 4v${Math.max(0,h-4)}z" fill="${j?B:A}"/>`});
    o+=`<rect class="hit" x="${l+i*cw}" y="${t}" width="${cw}" height="${ch}" fill="transparent" data-pick="${esc(x.key)}" data-t="${esc(x.label)} · ${se.map((s,j)=>s.label+' '+money(x.v[j]||0,s.money)).join(' · ')}"/>
    <text x="${l+i*cw+cw/2}" y="${H-8}" text-anchor="middle" font-size="11.5" fill="#46615c">${esc(x.label.replace(/ (\d{2})(\d{2})$/,' ’$2'))}</text>`});
  o+=`<line x1="${l}" x2="${W-6}" y1="${t+ch}" y2="${t+ch}" stroke="#c9d6d3"/>`;
  const leg=n>1?`<div class="legend">${se.map((s,j)=>`<span><i style="background:${j?B:A}"></i>${esc(s.label)}</span>`).join('')}</div>`:'';
  return leg+`<svg viewBox="0 0 ${W} ${H}" role="img" aria-label="${esc(r.title)}">${o}</svg>`;
}
function groupTable(r){
  const tot=r.groups.reduce((a,x)=>a+x.v[0],0)||1, two=r.series.length>1;
  return `<table><thead><tr><th>${esc(r.groupLabel)}</th>${r.series.map(s=>`<th class="n">${esc(s.label)}</th>`).join('')}${two?'<th class="n">Difference</th>':'<th class="n">Share</th>'}</tr></thead><tbody>${
    r.groups.map(x=>`<tr class="pick ${r.cfg.pick===x.key?'sel':''}" data-pick="${esc(x.key)}"><td>${esc(x.label)}</td>${r.series.map((s,j)=>`<td class="n">${money(x.v[j]||0,s.money)}</td>`).join('')}<td class="n">${two?money((x.v[0]||0)-(x.v[1]||0),r.series[0].money):Math.round(x.v[0]/tot*100)+'%'}</td></tr>`).join('')}
    <tr><td><b>Total</b></td>${r.series.map((s,j)=>`<td class="n"><b>${money(r.groups.reduce((a,x)=>a+(x.v[j]||0),0),s.money)}</b></td>`).join('')}<td class="n">${two?'':'100%'}</td></tr></tbody></table>`;
}
function detailTable(r){
  if(!r.detail.length)return '';
  const c=r.detailCols;
  return `<table><thead><tr>${c.map(h=>`<th>${esc(h)}</th>`).join('')}</tr></thead><tbody>${r.detail.map((row,i)=>`<tr>${c.map((h,j)=>{const v=row[h];const txt=typeof v==='number'?(/billed|paid|gross/i.test(h)?'$'+v.toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2}):v.toLocaleString()):esc(v);return `<td class="${typeof v==='number'?'n':''}">${j===0&&r.links[i]?`<a href="${esc(r.links[i])}">${txt}</a>`:txt}</td>`}).join('')}</tr>`).join('')}</tbody></table>`;
}
function qs(extra){const c=Object.assign({},res.cfg,extra||{});const u=new URLSearchParams();['starter','ds','group','p','program','county','status','pick'].forEach(k=>{if(c[k])u.set(k,c[k])});(c.measures||[]).forEach(m=>u.append('measures[]',m));return u.toString()}
function result(){
  const r=res, pickLabel=r.cfg.pick?(r.groups.find(g=>g.key===r.cfg.pick)||{}).label||r.cfg.pick:null;
  $('#result').innerHTML=`<div class="res-head"><h2>${esc(r.title)}</h2>
    <div class="acts"><button type="button" class="btn sm ghost" id="svb">☆ Save view</button>
    <a class="btn sm ghost" href="${EXP}?format=csv&${qs()}">CSV</a><a class="btn sm ghost" href="${EXP}?format=xlsx&${qs()}">Excel</a><a class="btn sm ghost" href="${EXP}?format=pdf&${qs()}">PDF</a>
    <a class="btn sm" href="${esc(r.dataset.open.url)}">Open in ${esc(r.dataset.open.label)} →</a></div></div>
    <div class="savebox" id="svbox" hidden><input id="svn" maxlength="120" value="${esc(r.title)}"><button type="button" class="btn sm" id="svgo">Save</button><button type="button" class="btn sm ghost" id="svx">Cancel</button></div>
    <p class="answer">${r.answer}</p>
    <div class="meta">${r.tags.map(t=>`<span class="tag">${esc(t)}</span>`).join('')}${r.warn?`<span class="tag warn">${esc(r.warn)}</span>`:''}</div>
    ${r.groups.length?`<div class="viz">${r.chart==='columns'?cols(r):bars(r)}</div><div class="tbl">${groupTable(r)}</div>`:''}
    <div class="drill"><h3>${pickLabel?'Rows in “'+esc(pickLabel)+'”':'Rows behind this answer'} <span class="hint">(${r.detailTotal.toLocaleString()}${r.detailTotal>r.detail.length?', first '+r.detail.length+' shown':''})</span></h3>
      <div class="acts">${pickLabel?'<button type="button" class="btn sm ghost" id="unpick">Show all rows</button>':''}<a class="btn sm ghost" href="${EXP}?format=csv&detail=1&${qs()}">Rows CSV</a><a class="btn sm ghost" href="${EXP}?format=xlsx&detail=1&${qs()}">Rows Excel</a></div></div>
    <div class="tbl" id="dtl" ${r.cfg.pick?'':'hidden'}>${detailTable(r)}</div>
    ${r.cfg.pick?'':'<button type="button" class="btn sm ghost" id="showrows" style="margin-top:8px">Show rows</button> <span class="hint">or click a bar / table row to see just that group.</span>'}`;
}
function builder(){
  const ds=res.cfg.ds, d=CAT.datasets[ds];
  $('#bDs').innerHTML=Object.values(CAT.datasets).map(x=>`<option value="${x.key}" ${x.key===ds?'selected':''}>${esc(x.label)}</option>`).join('');
  $('#bGb').innerHTML=Object.entries(d.dims).map(([k,l])=>`<option value="${k}" ${k===res.cfg.group?'selected':''}>${esc(l)}</option>`).join('');
  $('#bM1').innerHTML=Object.entries(d.measures).map(([k,l])=>`<option value="${k}" ${k===res.cfg.measures[0]?'selected':''}>${esc(l)}</option>`).join('');
  $('#bM2').innerHTML='<option value="">— nothing —</option>'+Object.entries(d.measures).map(([k,l])=>`<option value="${k}" ${k===res.cfg.measures[1]?'selected':''}>${esc(l)}</option>`).join('');
}
function saved(){
  $('#saved').innerHTML=VIEWS.length?VIEWS.map(v=>`<span><button type="button" data-view="${v.id}">${esc(v.name)}</button><button type="button" class="x" data-del="${v.id}" title="Delete">×</button></span>`).join(''):'<span class="hint" style="border:0">Nothing saved yet. Run a question and press “Save view”.</span>';
}
function render(){rail();starters();chips();result();builder();saved()}
async function run(body){
  $('#result').classList.add('loading');
  try{
    const r=await fetch(RUN,{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':CSRF},body:JSON.stringify(body)});
    const j=await r.json();
    if(j.nomatch){$('#result').classList.remove('loading');$('#result').innerHTML=`<h2>No match yet</h2><p class="answer">Try words like “billed”, “county”, “background checks”, “auths ending” or “overdue tasks”, or pick a starter.</p>`;return}
    if(!j.ok)throw new Error(j.message||'Error');
    res=j;cfg=j.cfg;render();
    try{history.replaceState(null,'','?'+qs())}catch(e){}
  }catch(e){$('#result').innerHTML='<h2>Something went wrong</h2><p class="answer">'+esc(e.message)+'</p>'}
  $('#result').classList.remove('loading');
}
const again=extra=>run(Object.assign({},res.cfg,{pick:null},extra||{}));
document.getElementById('dxp').addEventListener('click',e=>{
  const t=e.target.closest('[data-ds],[data-st],[data-p],[data-g],[data-pick],[data-view],[data-del],#svb,#svgo,#svx,#unpick,#showrows,#bRun');if(!t)return;
  if(t.dataset.ds){const first=Object.values(CAT.starters).find(s=>s.ds===t.dataset.ds);run(first?{starter:first.key,program:res.cfg.program,county:res.cfg.county}:{ds:t.dataset.ds});return}
  if(t.dataset.st){run({starter:t.dataset.st,program:res.cfg.program,county:res.cfg.county});return}
  if(t.dataset.p!==undefined){again({p:t.dataset.p});return}
  if(t.dataset.g!==undefined){again({program:t.dataset.g});return}
  if(t.dataset.pick!==undefined){run(Object.assign({},res.cfg,{pick:t.dataset.pick==='__other'?null:t.dataset.pick}));return}
  if(t.dataset.view){const v=VIEWS.find(x=>String(x.id)===t.dataset.view);if(v)run(v.config);return}
  if(t.dataset.del){if(t.classList.contains('armed')){fetch(DEL+'/'+t.dataset.del,{method:'DELETE',headers:{'Accept':'application/json','X-CSRF-TOKEN':CSRF}}).then(r=>{if(r.ok){VIEWS=VIEWS.filter(v=>String(v.id)!==t.dataset.del);saved()}})}else{t.classList.add('armed');t.textContent='Delete?';setTimeout(()=>{t.classList.remove('armed');t.textContent='×'},3000)}return}
  if(t.id==='svb'){$('#svbox').hidden=false;$('#svn').focus();return}
  if(t.id==='svx'){$('#svbox').hidden=true;return}
  if(t.id==='svgo'){const name=$('#svn').value.trim();if(!name)return;const config=Object.assign({},res.cfg,{pick:null});
    fetch(SAVE,{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':CSRF},body:JSON.stringify({name,dataset:res.cfg.ds,config})}).then(r=>r.json()).then(j=>{if(j.ok){VIEWS.unshift({id:j.view_id,name,config});saved();$('#svbox').hidden=true}});return}
  if(t.id==='unpick'){again();return}
  if(t.id==='showrows'){$('#dtl').hidden=false;t.remove();return}
  if(t.id==='bRun'){const m=[$('#bM1').value];if($('#bM2').value&&$('#bM2').value!==m[0])m.push($('#bM2').value);run({ds:$('#bDs').value,group:$('#bGb').value,measures:m,p:res.cfg.p,program:res.cfg.program,county:res.cfg.county});return}
});
$('#bDs').addEventListener('change',e=>{const d=CAT.datasets[e.target.value];$('#bGb').innerHTML=Object.entries(d.dims).map(([k,l])=>`<option value="${k}">${esc(l)}</option>`).join('');$('#bM1').innerHTML=Object.entries(d.measures).map(([k,l])=>`<option value="${k}">${esc(l)}</option>`).join('');$('#bM2').innerHTML='<option value="">— nothing —</option>'+Object.entries(d.measures).map(([k,l])=>`<option value="${k}">${esc(l)}</option>`).join('')});
$('#pm').addEventListener('change',e=>{if(e.target.value)again({p:e.target.value})});
$('#fc').addEventListener('change',e=>again({county:e.target.value}));
$('#askf').addEventListener('submit',e=>{e.preventDefault();const q=$('#q').value.trim();if(q)run({q})});
const tip=$('#tip');
document.addEventListener('mousemove',e=>{const r=e.target.closest&&e.target.closest('#dxp [data-t]');if(r){tip.textContent=r.dataset.t;tip.style.opacity=1;tip.style.left=Math.min(e.clientX+12,innerWidth-tip.offsetWidth-8)+'px';tip.style.top=(e.clientY+14)+'px'}else tip.style.opacity=0});
run(INIT.q?{q:INIT.q}:(INIT.cfg||cfg));
})();
</script>
@endsection
