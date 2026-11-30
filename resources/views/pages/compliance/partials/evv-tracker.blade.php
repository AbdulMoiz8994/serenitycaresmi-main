{{-- Compliance › EVV tracker (Serenity Cares, Sep 28 2026). Data: App\Services\Evv\EvvTrackerService::build(). --}}
<style>
.et{--ink:#122420;--muted:#54655F;--faint:#849790;--line:#E3EAE6;--line2:#D3DED8;--p2:#F5F8F6;--sink:#EEF3F0;--brand:#C94A9A;--brand2:#E569B6;--brand3:#E569B6;--soft:#FCE8F5;--amber:#6ECED9;--amberSoft:#F7ECD4;--warn:#B4761A;--warnSoft:#F6EAD3;--crit:#BC443B;--critSoft:#F8E4E2;--good:#C94A9A;--goodSoft:#DCEEE6;--mich:#1F5A92;--michSoft:#E2EEF8;--hosp:#E1E6E3;--hospInk:#46534F;--disp:"Sora","Instrument Sans",system-ui,sans-serif;color:var(--ink);font-family:"Instrument Sans",system-ui,sans-serif;font-size:14px}
.et *{box-sizing:border-box}
.et button,.et select,.et input{font-family:inherit;color:inherit}
.et button{cursor:pointer}
.et :focus-visible{outline:2px solid var(--brand3);outline-offset:2px}
.et .num{font-variant-numeric:tabular-nums}
.et .card{background:#fff;border:1px solid var(--line);border-radius:16px;padding:16px 18px;box-shadow:0 1px 2px rgba(10,30,26,.05),0 4px 12px rgba(10,30,26,.04);min-width:0}
.et .eye{font-size:10.5px;font-weight:800;letter-spacing:.08em;text-transform:uppercase;color:var(--faint)}
.et .period{display:flex;flex-wrap:wrap;gap:8px;align-items:center;background:#fff;border:1px solid var(--line);border-radius:14px;padding:8px 10px;margin:0 0 12px}
.et .period .lbl{font-size:10.5px;font-weight:800;letter-spacing:.08em;text-transform:uppercase;color:var(--faint);margin:0 4px}
.et .period .rng{margin-left:auto;font-size:12.5px;color:var(--muted);white-space:nowrap}
.et .period .rng b{color:var(--ink)}
.et .seg{display:inline-flex;flex-wrap:wrap;background:#fff;border:1px solid var(--line);border-radius:12px;padding:3px;gap:2px}
.et .seg button{border:0;background:transparent;padding:6px 11px;border-radius:9px;font-weight:700;font-size:12.5px;color:var(--muted);display:inline-flex;gap:6px;align-items:center}
.et .seg button[aria-pressed="true"]{background:var(--brand);color:#fff}
.et .seg button[aria-pressed="true"] .c{background:rgba(255,255,255,.2);color:#fff}
.et select,.et input[type=search],.et input[type=text]{border:1px solid var(--line2);border-radius:11px;padding:8px 11px;background:#fff;font-weight:600;font-size:12.5px}
.et input[type=search]{width:min(240px,100%);font-weight:500}
.et .c{font:800 11px/1.5 "Instrument Sans",system-ui;padding:0 7px;border-radius:999px;background:var(--sink);color:var(--muted)}
.et .c.r{background:var(--critSoft);color:var(--crit)}
.et .sum{display:grid;grid-template-columns:1.2fr 1fr .8fr;gap:12px;margin-bottom:12px}
@media (max-width:1000px){.et .sum{grid-template-columns:1fr}}
.et .big{display:flex;align-items:baseline;gap:10px;flex-wrap:wrap;margin:6px 0 8px}
.et .big b{font-family:var(--disp);font-size:40px;line-height:1}
.et .big span{color:var(--muted);font-size:13px}
.et .track{position:relative;height:10px;border-radius:99px;background:var(--sink);margin:6px 0 24px}
.et .track i{position:absolute;left:0;top:0;bottom:0;border-radius:99px}
.et .track .line{position:absolute;top:-5px;bottom:-5px;width:2px;background:var(--ink)}
.et .track .line small{position:absolute;top:22px;left:50%;transform:translateX(-50%);white-space:nowrap;font-size:11px;font-weight:700}
.et .expl{font-size:12.5px;color:var(--muted);margin:0}
.et .expl b{color:var(--ink)}
.et .trend{display:flex;gap:8px;align-items:flex-end;height:70px;margin-top:6px}
.et .trend div{flex:1;display:flex;flex-direction:column;align-items:center;gap:3px;min-width:0}
.et .trend i{display:block;width:100%;max-width:30px;border-radius:6px 6px 2px 2px}
.et .trend small{font-size:10.5px;color:var(--faint);white-space:nowrap}
.et .trend em{font-style:normal;font-size:11px;font-weight:700;color:var(--muted)}
.et .trend .sel small,.et .trend .sel em{color:var(--ink);font-weight:700}
.et .clock b{font-family:var(--disp);font-size:32px;line-height:1.1;display:block;margin-top:6px}
.et .clock p{margin:6px 0 0;font-size:12.5px;color:var(--muted)}
.et .exempt{display:flex;gap:10px;align-items:center;margin-top:12px;padding:10px 12px;border-radius:12px;background:var(--p2);border:1px solid var(--line);font-size:12.5px;color:var(--muted)}
.et .exempt b{color:var(--ink)}
.et .exempt button{margin-left:auto;border:0;background:none;color:var(--brand2);font-weight:700;white-space:nowrap}
.et .rules{background:#fff;border:1px solid var(--line);border-radius:16px;margin:0 0 12px}
.et .rules summary{cursor:pointer;padding:12px 16px;font-weight:700;list-style:none;display:flex;gap:10px;align-items:center}
.et .rules summary::-webkit-details-marker{display:none}
.et .rules summary::after{content:"Show";margin-left:auto;font-size:12px;color:var(--brand2);font-weight:700}
.et .rules[open] summary::after{content:"Hide"}
.et .rg{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;padding:0 16px 16px}
@media (max-width:900px){.et .rg{grid-template-columns:1fr}}
.et .rc{border:1px solid var(--line);border-radius:12px;padding:12px 14px;background:var(--p2);min-width:0}
.et .rc h5{margin:0 0 4px;font-size:13px;display:flex;gap:8px;align-items:center}
.et .rc p{margin:4px 0 0;font-size:12.5px;color:var(--muted)}
.et .rc p b{color:var(--ink)}
.et .rc .ex{margin-top:8px;font-size:12px;background:#fff;border:1px solid var(--line);border-radius:9px;padding:7px 9px}
.et .views{display:flex;gap:6px;border-bottom:1px solid var(--line2);margin:18px 0 12px;flex-wrap:wrap}
.et .views button{border:0;background:transparent;padding:8px 14px 10px 2px;margin-right:14px;border-bottom:3px solid transparent;margin-bottom:-1px;text-align:left;color:var(--muted)}
.et .views button b{display:flex;gap:8px;align-items:center;font-family:var(--disp);font-size:16px}
.et .views button small{font-size:12px;color:var(--faint)}
.et .views button[aria-selected="true"]{color:var(--ink);border-bottom-color:var(--amber)}
.et .bar{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin:0 0 12px}
.et .sp{flex:1}
.et .list{background:#fff;border:1px solid var(--line);border-radius:18px;overflow:hidden;box-shadow:0 1px 2px rgba(10,30,26,.05),0 4px 12px rgba(10,30,26,.04)}
.et .tw{overflow-x:auto}
.et table{width:100%;border-collapse:collapse}
.et .list table{min-width:980px}
.et th{font-size:10.5px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:var(--faint);text-align:left;padding:10px;background:var(--p2);border-bottom:1px solid var(--line);white-space:nowrap}
.et th button{border:0;background:none;padding:0;font:inherit;letter-spacing:inherit;text-transform:inherit;color:inherit;display:inline-flex;gap:4px}
.et th button .ar::after{content:"↕";opacity:.4}
.et th button[aria-sort="ascending"] .ar::after{content:"↑";opacity:1}
.et th button[aria-sort="descending"] .ar::after{content:"↓";opacity:1}
.et td{padding:11px 10px;border-bottom:1px solid var(--line);vertical-align:middle}
.et tbody tr:last-child td{border-bottom:0}
.et th:first-child,.et td:first-child{padding-left:18px}
.et th:last-child,.et td:last-child{padding-right:16px}
.et tr.row{cursor:pointer}
.et tr.row:hover{background:#F8FBF9}
.et .who b{display:block;font-weight:700;white-space:nowrap}
.et .who span{font-size:12px;color:var(--muted);display:flex;gap:6px;align-items:center;white-space:nowrap}
.et .pg{font-style:normal;font-size:10.5px;font-weight:800;padding:1px 7px;border-radius:6px;background:var(--sink);color:var(--muted)}
.et .pg.MICH{background:var(--michSoft);color:var(--mich)} .et .pg.DAAA{background:var(--amberSoft);color:#0F766E}
.et .rule{font-size:12.5px;white-space:nowrap}
.et .rule small{display:block;color:var(--faint);font-size:11.5px}
.et .rule em{display:block;font-style:normal;color:var(--warn);font-size:11px}
.et .days{display:flex;gap:3px}
.et .days i{width:18px;height:18px;border-radius:5px;display:grid;place-items:center;font-style:normal;font-size:9.5px;font-weight:800;background:var(--sink);color:var(--faint)}
.et .days i.ok{background:var(--brand3);color:#fff}
.et .days i.ex{background:var(--amber);color:#3a2a06}
.et .days i.miss{background:#fff;border:1.5px dashed var(--crit);color:var(--crit)}
.et .days i.req{background:#fff;border:1.5px solid var(--line2);color:var(--muted)}
.et .days i.hosp{background:var(--hosp);color:var(--hospInk)}
.et .wk{font-size:11.5px;color:var(--muted);margin-top:4px;white-space:nowrap}
.et .spark{display:flex;gap:3px;align-items:flex-end;height:26px}
.et .spark i{width:9px;border-radius:3px 3px 1px 1px}
.et .pct{font-family:var(--disp);font-weight:700;font-size:17px}
.et .g{color:var(--good)} .et .a{color:var(--warn)} .et .r{color:var(--crit)}
.et .flag{display:inline-block;font-size:10.5px;font-weight:700;padding:2px 7px;border-radius:6px;margin:3px 3px 0 0;white-space:nowrap;background:var(--warnSoft);color:#8A5A08}
.et .flag.crit{background:var(--critSoft);color:var(--crit)}
.et .flag.done{background:var(--goodSoft);color:var(--good)}
.et .ladder{display:flex;gap:3px}
.et .ladder i{font-style:normal;font-size:10.5px;font-weight:700;padding:2px 6px;border-radius:6px;background:var(--sink);color:var(--faint)}
.et .ladder i.done{background:var(--soft);color:var(--brand)}
.et .ladder i.now{background:var(--amberSoft);color:#0F766E}
.et .muted{color:var(--faint)}
.et .empty{padding:34px;text-align:center;color:var(--faint)}
.et .empty b{color:var(--ink);display:block}
.et .fix{display:flex;gap:6px;align-items:center;flex-wrap:wrap;margin-top:4px}
.et .fix select,.et .fix input{padding:5px 8px;font-size:12px}
.et .fix input{width:160px;font-weight:500}
.et .btn{border:1px solid var(--line2);background:#fff;border-radius:10px;padding:6px 11px;font-weight:700;font-size:12px;text-decoration:none;color:var(--ink);display:inline-flex;align-items:center}
.et .btn.pri{background:var(--brand2);border-color:var(--brand2);color:#fff}
.et .btn[disabled]{opacity:.6;cursor:wait}
.et-scrim{position:fixed;inset:0;background:rgba(10,30,26,.28);opacity:0;pointer-events:none;transition:opacity .18s;z-index:80}
.et-scrim.on{opacity:1;pointer-events:auto}
.et-dr{position:fixed;top:0;right:0;bottom:0;width:min(640px,100vw);background:#fff;z-index:81;transform:translateX(102%);transition:transform .22s ease;display:flex;flex-direction:column;box-shadow:-12px 0 32px rgba(10,30,26,.14)}
.et-dr.on{transform:none}
.et-dr .dh{padding:18px 56px 14px 20px;border-bottom:1px solid var(--line)}
.et-dr .dh h3{font-family:var(--disp);font-size:20px;margin:0}
.et-dr .dh p{margin:3px 0 0;color:var(--muted);font-size:13px}
.et-dr .x{position:absolute;right:14px;top:14px;width:34px;height:34px;border-radius:10px;border:1px solid var(--line2);background:#fff;font-size:18px;line-height:1}
.et-dr .db{padding:16px 20px 24px;overflow-y:auto;flex:1;display:flex;flex-direction:column;gap:16px}
.et-dr .kv{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px}
.et-dr .kv div{background:var(--p2);border:1px solid var(--line);border-radius:12px;padding:10px 12px;min-width:0}
.et-dr .kv span{display:block;font-size:10.5px;font-weight:800;letter-spacing:.07em;text-transform:uppercase;color:var(--faint)}
.et-dr .kv b{display:block;font-family:var(--disp);font-size:18px;margin-top:2px}
.et-dr .kv small{font-size:11.5px;color:var(--muted)}
.et-dr h4{margin:0 0 8px;font-size:12px;font-weight:800;letter-spacing:.07em;text-transform:uppercase;color:var(--faint)}
.et-dr .grid{display:grid;grid-template-columns:118px repeat(7,1fr) 52px;gap:4px;align-items:center;font-size:12px}
.et-dr .grid .h{font-size:10.5px;font-weight:800;color:var(--faint);text-align:center}
.et-dr .grid .l{color:var(--muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.et-dr .grid .l small{display:block;font-size:10px;color:var(--faint)}
.et-dr .grid .p{text-align:right;font-weight:700}
.et-dr .cell{height:26px;border-radius:6px;background:var(--sink);display:grid;place-items:center;font-size:10px;font-weight:800;color:var(--faint)}
.et-dr .cell.ok{background:var(--brand3);color:#fff}
.et-dr .cell.ex{background:var(--amber);color:#3a2a06}
.et-dr .cell.miss{background:#fff;border:1.5px dashed var(--crit);color:var(--crit)}
.et-dr .cell.req{background:#fff;border:1.5px solid var(--line2)}
.et-dr .cell.hosp{background:var(--hosp);color:var(--hospInk)}
.et-dr .cell.cap{box-shadow:inset 0 0 0 2px var(--crit)}
.et-dr .legend{display:flex;gap:12px;flex-wrap:wrap;margin-top:8px;font-size:11.5px;color:var(--muted)}
.et-dr .legend i{display:inline-block;width:11px;height:11px;border-radius:3px;margin-right:5px;vertical-align:-1px}
.et-dr .vt{width:100%;font-size:12.5px}
.et-dr .vt th,.et-dr .vt td{padding:8px}
.et-dr .calc{width:100%;font-size:12.5px;border:1px solid var(--line);border-radius:10px;overflow:hidden;border-collapse:collapse}
.et-dr .calc td{padding:7px 10px;border-bottom:1px solid var(--line)}
.et-dr .calc tr:last-child td{border-bottom:0;font-weight:800;background:var(--p2)}
.et-dr .calc td:last-child{text-align:right;font-variant-numeric:tabular-nums}
.et-dr .calc .neg{color:var(--crit)}
.et-dr .tl div{display:flex;gap:10px;font-size:12.5px;padding:6px 0 6px 12px;border-left:2px solid var(--line);margin-left:5px;position:relative}
.et-dr .tl div::before{content:"";position:absolute;left:-6px;top:10px;width:10px;height:10px;border-radius:50%;background:var(--line2)}
.et-dr .tl div.on::before{background:var(--brand3)}
.et-dr .tl div.nx::before{background:var(--amber)}
.et-dr .tl b{min-width:110px}
.et-dr .tl span{color:var(--muted)}
.et-dr .acts{display:flex;gap:8px;flex-wrap:wrap}
.et-toast{position:fixed;left:50%;bottom:20px;transform:translateX(-50%) translateY(20px);background:#122420;color:#fff;padding:10px 16px;border-radius:12px;font-weight:600;font-size:13px;opacity:0;transition:.2s;z-index:90;pointer-events:none;max-width:90vw}
.et-toast.on{opacity:1;transform:translateX(-50%)}
@media (prefers-reduced-motion:reduce){.et-dr,.et-scrim,.et-toast{transition:none}}
</style>

<div class="et" id="et">
  <div class="period" role="group" aria-label="Period">
    <span class="lbl">Period</span>
    <div class="seg" data-et="per">
      <button type="button" data-p="thisweek" aria-pressed="false">This week</button>
      <button type="button" data-p="lastweek" aria-pressed="true">Last week</button>
      <button type="button" data-p="last4" aria-pressed="false">Last 4 weeks</button>
      <button type="button" data-p="month" aria-pressed="false">{{ $evvTracker['month']['label'] }}</button>
      <button type="button" data-p="quarter" aria-pressed="false">{{ $evvTracker['quarter']['short'] }}</button>
    </div>
    <select data-et="week" aria-label="Pick a week"><option value="">Pick a week…</option></select>
    <span class="rng" data-et="rng"></span>
  </div>

  <div class="sum">
    <div class="card">
      <div class="eye" data-et="stateEye">State measure · HHAeXchange</div>
      <div class="big"><b class="num" data-et="stateBig">—</b><span data-et="stateTxt"></span></div>
      <div class="track"><i data-et="stateBar"></i><span class="line" style="left:85%"><small>85% line</small></span></div>
      <p class="expl">Visits with <b>no manual fix</b> ÷ all visits. Michigan judges it <b>per payer, per quarter</b>; shorter periods are for catching problems early. A missed clock-in or clock-out, a visit never clocked, a visit not on EVV, or a time entered by hand all count against it.</p>
    </div>
    <div class="card">
      <div class="eye" data-et="weekEye">Our measure · required clock-ins done</div>
      <div class="big"><b class="num" data-et="weekBig">—</b><span data-et="weekTxt"></span></div>
      <div class="trend" data-et="trend" aria-label="Weekly rate"></div>
    </div>
    <div class="card clock">
      <div class="eye">{{ $evvTracker['quarter']['short'] }} closes</div>
      <b>{{ \Carbon\Carbon::parse($evvTracker['quarter']['to'])->format('M j') }}</b>
      @php $etLeft = (int) now()->startOfDay()->diffInDays(\Carbon\Carbon::parse($evvTracker['quarter']['to']), false); @endphp
      <p><span class="num">{{ max(0, $etLeft) }}</span> day{{ $etLeft === 1 ? '' : 's' }} left to fix {{ $evvTracker['quarter']['short'] }} visits. Michigan reviews each quarter the month after it closes; after that the result is final.</p>
      <div class="exempt"><span><b>{{ count($evvTracker['exempt']) }}</b> approved live-in pair{{ count($evvTracker['exempt']) === 1 ? '' : 's' }} not counted</span><button type="button" @click="go('livein')">View</button></div>
    </div>
  </div>

  <details class="rules">
    <summary>How each program is measured <span class="c">set on each client's authorization</span></summary>
    <div class="rg">
      <div class="rc"><h5><em class="pg">DHS</em> Days a week, any days</h5><p>From the Time &amp; Task sheet. The week counts as met when the caregiver clocks in on the required number of days. <b>Days the compliance call marks as hospital or not served come off the requirement.</b></p><div class="ex">5 days a week · 3 hospital days → 4 days left, so 4 is required</div></div>
      <div class="rc"><h5><em class="pg MICH">MICH</em> Hours a week</h5><p>Weekly hours = weekly units ÷ 4. No set days: the plan is <b>3–5 days, never more than 8 hours a day</b> unless you approve an override on the visit.</p><div class="ex">160 units a week = 40 hrs → Mon–Fri, 8 hrs a day</div></div>
      <div class="rc"><h5><em class="pg MICH">UHC</em> Total for the period</h5><p>When the authorization gives one total for the whole period, it's divided by the weeks it covers to get the weekly target.</p><div class="ex">1,344 units over 26 weeks = 51.7 units ≈ 12.9 hrs a week</div></div>
      <div class="rc"><h5><em class="pg DAAA">DAAA</em> Units on set days</h5><p>The Compass authorization names the days and units (e.g. Mon 5, Thu 5). Each named day is required. <b>A hospital day or a day with no service is taken off and not billed.</b></p><div class="ex">Enter the units per day under the client's Authorization › EVV rule</div></div>
      <div class="rc"><h5>Set days (any program)</h5><p>Some clients must be seen on specific weekdays. Each set day is required; a hospital day on a set day is excused.</p></div>
      <div class="rc"><h5>Not counted</h5><p>Caregivers with an <b>approved</b> live-in exemption (ASW for DHS, case coordinator for MICH). Pending ones are counted and must clock in.</p></div>
    </div>
  </details>

  <div class="views" role="tablist">
    <button type="button" role="tab" data-v="pairs" aria-selected="true"><b>Caregivers <span class="c" data-et="vPairs">0</span></b><small>Who's meeting their clock-in rule</small></button>
    <button type="button" role="tab" data-v="fix" aria-selected="false"><b>Visits to fix <span class="c r" data-et="vFix">0</span></b><small>Missed clock-in/out, never clocked, by hand</small></button>
    <button type="button" role="tab" data-v="payer" aria-selected="false"><b>By payer</b><small>The 85% the state checks, one per payer</small></button>
  </div>

  <div class="bar">
    <div class="seg" data-et="status" role="group" aria-label="Status">
      <button type="button" data-s="low" aria-pressed="false">Below 70% <span class="c" data-et="cLow">0</span></button>
      <button type="button" data-s="watch" aria-pressed="false">70–84% <span class="c" data-et="cWatch">0</span></button>
      <button type="button" data-s="good" aria-pressed="false">85%+ <span class="c" data-et="cGood">0</span></button>
      <button type="button" data-s="all" aria-pressed="true">All <span class="c" data-et="cAll">0</span></button>
    </div>
    <select data-et="prog" aria-label="Program"><option value="all">All programs</option><option value="DHS">DHS</option><option value="MICH">MICH / ICO</option><option value="DAAA">DAAA</option></select>
    <select data-et="payer" aria-label="Payer"><option value="all">All payers</option></select>
    <select data-et="rule" aria-label="Rule"><option value="all">Any rule</option><option value="days">Days a week</option><option value="weekly">Hours a week</option><option value="set">Set days</option><option value="daaa">Units on set days</option></select>
    <span class="sp"></span>
    <input type="search" data-et="q" placeholder="Search caregiver or client…" aria-label="Search">
  </div>

  <div class="list"><div class="tw"><table data-et="tbl"></table></div></div>

  <div class="et-scrim" data-et="scrim"></div>
  <aside class="et-dr" data-et="dr" role="dialog" aria-modal="true" aria-label="Caregiver EVV detail">
    <div class="dh"><h3 data-et="drT"></h3><p data-et="drS"></p><button type="button" class="x" data-et="drX" aria-label="Close">×</button></div>
    <div class="db" data-et="drB"></div>
  </aside>
  <div class="et-toast" data-et="toast" role="status"></div>
  <script type="application/json" data-et="data">{!! json_encode($evvTracker, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
  <script type="application/json" data-et="csrf">{!! json_encode(csrf_token()) !!}</script>
</div>

@verbatim
<script>
(function () {
  const root = document.getElementById('et'); if (!root) return;
  const $ = k => root.querySelector('[data-et="' + k + '"]');
  const D = JSON.parse($('data').textContent), CSRF = JSON.parse($('csrf').textContent);
  const PAIRS = D.pairs, TODAY = D.today, WEEKS = D.weeks, CUR = WEEKS[WEEKS.length - 1], CAP = D.cap || 8;
  const DN = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
  const addD = (s, n) => { const d = new Date(s + 'T12:00:00'); d.setDate(d.getDate() + n); return d.toISOString().slice(0, 10); };
  const fmtD = s => new Date(s + 'T12:00:00').toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
  const dowOf = s => (new Date(s + 'T12:00:00').getDay() + 6) % 7;
  const r1 = x => Math.round(x * 10) / 10;
  const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  PAIRS.forEach(p => { p.exc = new Set(p.excused || []); p.req = (p.rule.t === 'set' || p.rule.t === 'daaa') ? (p.rule.d || []) : null; });
  const S = { view: 'pairs', status: 'all', prog: 'all', payer: 'all', rule: 'all', q: '', sort: ['rate', 'asc'], sel: null, per: 'lastweek', week: '' };

  function range() {
    const i = WEEKS.length - 1;
    if (S.week) return { weeks: [S.week], from: S.week, to: addD(S.week, 6), label: 'Week of ' + fmtD(S.week), short: 'Wk of ' + fmtD(S.week) };
    switch (S.per) {
      case 'thisweek': return { weeks: [CUR], from: CUR, to: addD(CUR, 6), label: 'This week', short: 'This week' };
      case 'last4': { const ws = WEEKS.slice(Math.max(0, i - 4), i); return { weeks: ws, from: ws[0], to: addD(ws[ws.length - 1], 6), label: 'Last 4 weeks', short: '4 wks' }; }
      case 'month': return { weeks: WEEKS.filter(w => addD(w, 6) >= D.month.from && w <= D.month.to), from: D.month.from, to: D.month.to, label: D.month.label, short: D.month.label.slice(0, 3) };
      case 'quarter': return { weeks: WEEKS.filter(w => addD(w, 6) >= D.quarter.from), from: D.quarter.from, to: D.quarter.to, label: D.quarter.label, short: D.quarter.short };
      default: return { weeks: [WEEKS[Math.max(0, i - 1)]], from: WEEKS[Math.max(0, i - 1)], to: addD(WEEKS[Math.max(0, i - 1)], 6), label: 'Last week', short: 'Last wk' };
    }
  }
  const inR = (v, R) => v.date >= R.from && v.date <= R.to;
  const isExc = (p, x) => p.exc.has(x);
  const notYet = (p, x) => p.since && x < p.since;
  const weekVisits = (p, w) => p.visits.filter(v => v.date >= w && v.date <= addD(w, 6));
  const clocked = v => v.ex !== 'nin' && v.ex !== 'none';
  const countHrs = v => v.cap_ok ? v.hrs : Math.min(v.hrs, CAP);

  function weekReq(p, w) {
    const days = DN.map((_, d) => addD(w, d));
    const open = days.filter(x => x < TODAY && !isExc(p, x) && !notYet(p, x));
    const excN = days.filter(x => isExc(p, x)).length;
    const elapsed = days.filter(x => x < TODAY && !notYet(p, x)).length;
    if (p.req) { const need = p.req.filter(d => days[d] < TODAY && !isExc(p, days[d]) && !notYet(p, days[d])); return { kind: 'days', need, count: need.length, excN }; }
    if (p.rule.t === 'days') { const n = Math.min(p.rule.n || 0, 7 - excN); return { kind: 'count', count: Math.max(0, Math.round(n * elapsed / 7)), excN }; }
    if (!p.rule.wk) return { kind: 'none', excN };
    return { kind: 'hours', hrs: p.rule.wk * (open.length / 7), excN };
  }
  function weekRate(p, w) {
    const R = weekReq(p, w), vs = weekVisits(p, w).filter(clocked), done = new Set(vs.map(v => v.dow));
    if (R.kind === 'days') return R.count ? R.need.filter(d => done.has(d)).length / R.count : null;
    if (R.kind === 'count') return R.count ? Math.min(done.size, R.count) / R.count : null;
    if (R.kind === 'hours') return R.hrs >= .5 ? Math.min(vs.reduce((s, v) => s + countHrs(v), 0) / R.hrs, 1) : null;
    return null;
  }
  function weekLabel(p, w) {
    const R = weekReq(p, w), vs = weekVisits(p, w).filter(clocked), done = new Set(vs.map(v => v.dow));
    const h = R.excN ? ` · ${R.excN} day${R.excN > 1 ? 's' : ''} excused` : '';
    if (R.kind === 'days') return R.count ? `${R.need.filter(d => done.has(d)).length} of ${R.count} required days${h}` : 'no required days yet';
    if (R.kind === 'count') return R.count ? `${Math.min(done.size, R.count)} of ${R.count} days${h}` : 'week just started';
    if (R.kind === 'hours') return R.hrs >= .5 ? `${r1(vs.reduce((s, v) => s + countHrs(v), 0))} of ${r1(R.hrs)} hrs${h}` : 'week just started';
    return 'no hours on the authorization';
  }
  function rangePct(p, R) { const xs = R.weeks.map(w => weekRate(p, w)).filter(x => x !== null); return xs.length ? Math.round(xs.reduce((a, b) => a + b, 0) / xs.length * 100) : null; }
  const rv = (p, R) => p.visits.filter(v => inR(v, R));
  const stateOf = (p, R) => { const vs = rv(p, R); return vs.length ? Math.round(vs.filter(v => !v.ex).length / vs.length * 100) : null; };
  const openEx = (p, R) => rv(p, R).filter(v => v.ex && !v.fix);
  const band = v => v === null ? 'm' : v >= 85 ? 'g' : v >= 70 ? 'a' : 'r';
  const bandKey = v => v === null ? 'none' : v >= 85 ? 'good' : v >= 70 ? 'watch' : 'low';
  const color = v => v === null ? 'var(--sink)' : v >= 85 ? 'var(--brand3)' : v >= 70 ? 'var(--amber)' : '#DC6B60';
  function ruleTxt(p) {
    const r = p.rule;
    if (r.t === 'days') return [`${r.n} days a week`, 'any days · Time & Task'];
    if (r.t === 'set') return ['Set days', (r.d || []).map(d => DN[d]).join(' · ')];
    if (r.t === 'daaa') return ['Units on set days', Object.entries(r.du || {}).map(([d, u]) => `${DN[d]} ${u}u`).join(' · ')];
    if (!r.wk) return ['Hours a week', 'not on the authorization yet'];
    return [`${r1(r.wk)} hrs a week`, r.plan ? `plan ${r.plan.days} days × ${r.plan.per_day} hrs` : 'from the authorization'];
  }
  const issue = code => D.issues[code] || ['Needs a fix', ''];
  const timeTxt = v => `${v.in ? 'in ' + v.in : '<b class="r">in —</b>'} · ${v.out ? 'out ' + v.out : '<b class="r">out —</b>'}`;

  // ---------- filters ----------
  WEEKS.slice().reverse().forEach(w => { const o = document.createElement('option'); o.value = w; o.textContent = `Week of ${fmtD(w)} – ${fmtD(addD(w, 6))}` + (w === CUR ? ' (this week)' : ''); $('week').append(o); });
  [...new Set(PAIRS.map(p => p.payer))].sort().forEach(x => { const o = document.createElement('option'); o.value = x; o.textContent = x; $('payer').append(o); });
  const filtered = () => PAIRS.filter(p => (S.prog === 'all' || p.prog === S.prog) && (S.payer === 'all' || p.payer === S.payer) && (S.rule === 'all' || p.rule.t === S.rule) && (!S.q || (p.cg + ' ' + p.cl).toLowerCase().includes(S.q.toLowerCase())));

  // ---------- summary ----------
  function summary(R) {
    const all = PAIRS.flatMap(p => rv(p, R)), clean = all.filter(v => !v.ex).length, st = all.length ? Math.round(clean / all.length * 100) : null;
    $('stateEye').textContent = 'State measure · HHAeXchange · ' + R.label;
    $('stateBig').textContent = st === null ? '—' : st + '%'; $('stateBig').className = 'num ' + (st === null ? '' : band(st));
    $('stateTxt').textContent = st === null ? 'No visits in this period' : `${clean} of ${all.length} visits with no fix · ${st >= 85 ? 'above the line' : (85 - st) + ' pts short'}`;
    $('stateBar').style.width = (st || 0) + '%'; $('stateBar').style.background = color(st);
    const wr = w => { const xs = PAIRS.map(p => weekRate(p, w)).filter(x => x !== null); return xs.length ? Math.round(xs.reduce((a, b) => a + b, 0) / xs.length * 100) : null; };
    const xs = PAIRS.map(p => rangePct(p, R)).filter(x => x !== null), avg = xs.length ? Math.round(xs.reduce((a, b) => a + b, 0) / xs.length) : null;
    $('weekEye').textContent = 'Our measure · required clock-ins done · ' + R.label;
    $('weekBig').textContent = avg === null ? '—' : avg + '%'; $('weekBig').className = 'num ' + (avg === null ? '' : band(avg));
    $('weekTxt').textContent = avg === null ? (R.weeks.includes(CUR) ? 'week just started' : 'nothing required in this period') : R.weeks.length > 1 ? `average of ${R.weeks.length} weeks` : `week of ${fmtD(R.weeks[0])}`;
    const end = WEEKS.indexOf(R.weeks[R.weeks.length - 1]), show = WEEKS.slice(Math.max(0, end - 5), end + 1);
    $('trend').innerHTML = show.map(w => { const v = wr(w), sel = R.weeks.includes(w); return `<div class="${sel ? 'sel' : ''}" title="Week of ${fmtD(w)}"><em>${v === null ? '…' : v + '%'}</em><i style="height:${v === null ? 4 : Math.max(6, v * .46)}px;background:${color(v)};opacity:${sel ? 1 : .45}"></i><small>${w === CUR ? 'This wk' : fmtD(w)}</small></div>`; }).join('');
    $('rng').innerHTML = `<b>${esc(R.label)}</b> · ${fmtD(R.from)} – ${fmtD(R.to > TODAY ? TODAY : R.to)}${R.to > TODAY ? ' (to date)' : ''}`;
  }

  // ---------- views ----------
  function strip(p, w) {
    const vs = weekVisits(p, w);
    return '<div class="days">' + DN.map((n, d) => {
      const date = addD(w, d), v = vs.find(x => x.dow === d && clocked(x)) || vs.find(x => x.dow === d), need = p.req ? p.req.includes(d) : false;
      let c = '', t = n[0], tip = `${n} ${fmtD(date)}`;
      if (isExc(p, date)) { c = 'hosp'; t = 'H'; tip += ' · excused (hospital / not served per compliance call)'; }
      else if (v && clocked(v)) { c = v.ex && !v.fix ? 'ex' : 'ok'; tip += v.ex && !v.fix ? ' · needs a fix' : ` · ${r1(v.hrs)}h`; }
      else if (need && date < TODAY && !notYet(p, date)) { c = 'miss'; tip += ' · required, not clocked'; }
      else if (need && date >= TODAY) { c = 'req'; tip += ' · required'; }
      return `<i class="${c}" title="${esc(tip)}">${t}</i>`;
    }).join('') + '</div>';
  }
  function spark(p, R) { const end = WEEKS.indexOf(R.weeks[R.weeks.length - 1]); return '<div class="spark" aria-hidden="true">' + WEEKS.slice(Math.max(0, end - 5), end + 1).map(w => { const x = weekRate(p, w), v = x === null ? null : Math.round(x * 100); return `<i style="height:${v === null ? 3 : Math.max(4, v * .26)}px;background:${color(v)};opacity:${R.weeks.includes(w) ? 1 : .45}"></i>`; }).join('') + '</div>'; }
  function ladder(p) { const s = p.stage || 0; if (!s) return '<span class="muted">—</span>'; return '<div class="ladder">' + ['App', 'Text', 'Call'].map((l, i) => `<i class="${i + 1 < s ? 'done' : i + 1 === s ? 'now' : ''}">${l}</i>`).join('') + '</div>'; }
  function renderPairs(R) {
    const focus = R.weeks[R.weeks.length - 1];
    let rows = filtered(); const cnt = { low: 0, watch: 0, good: 0, none: 0 }; rows.forEach(p => cnt[bandKey(rangePct(p, R))]++);
    $('cLow').textContent = cnt.low; $('cWatch').textContent = cnt.watch; $('cGood').textContent = cnt.good; $('cAll').textContent = rows.length;
    if (S.status !== 'all') rows = rows.filter(p => bandKey(rangePct(p, R)) === S.status);
    const [k, dir] = S.sort, key = { rate: p => rangePct(p, R) ?? 101, state: p => stateOf(p, R) ?? 101, name: p => p.cg.toLowerCase(), fix: p => openEx(p, R).length }[k];
    rows.sort((a, b) => { const x = key(a), y = key(b); return (x > y ? 1 : x < y ? -1 : 0) * (dir === 'asc' ? 1 : -1); });
    const th = (k2, l) => `<th><button type="button" data-sort="${k2}" aria-sort="${S.sort[0] === k2 ? (S.sort[1] === 'asc' ? 'ascending' : 'descending') : 'none'}">${l}<span class="ar"></span></button></th>`;
    $('tbl').innerHTML = `<thead><tr>${th('name', 'Caregiver · client')}<th>Rule (from the authorization)</th><th>${focus === CUR ? 'This week' : 'Week of ' + fmtD(focus)}</th><th>6 weeks</th>${th('rate', 'Rule met · ' + esc(R.short))}${th('state', 'No-fix · ' + esc(R.short))}${th('fix', 'To fix')}<th>Reminder</th></tr></thead><tbody>` +
      (rows.length ? rows.map(p => { const m = rangePct(p, R), st = stateOf(p, R), fx = openEx(p, R).length, [a, b] = ruleTxt(p); return `
      <tr class="row" tabindex="0" data-id="${p.id}">
        <td><div class="who"><b>${esc(p.cg)}</b><span>with ${esc(p.cl)} <em class="pg ${p.prog}">${p.prog}</em></span>${p.live === 'pending' ? '<span class="flag crit" title="Lives with the client but the exemption is not approved yet, so EVV is required">Live-in · exemption pending</span>' : ''}</div></td>
        <td><div class="rule">${esc(a)}<small>${esc(b)}</small>${p.rule.note ? `<em>${esc(p.rule.note)}</em>` : ''}</div></td>
        <td>${strip(p, focus)}<div class="wk">${esc(weekLabel(p, focus))}</div></td>
        <td>${spark(p, R)}</td>
        <td>${m === null ? '<span class="muted">—</span>' : `<span class="pct num ${band(m)}">${m}%</span>`}</td>
        <td>${st === null ? '<span class="muted">—</span>' : `<span class="num ${band(st)}" style="font-weight:700">${st}%</span>`}</td>
        <td>${fx ? `<span class="c r">${fx}</span>` : '<span class="muted">0</span>'}</td>
        <td>${ladder(p)}</td></tr>`; }).join('') : `<tr><td colspan="8"><div class="empty"><b>No one here.</b>Try another filter or period.</div></td></tr>`) + '</tbody>';
  }
  function fixCtl(v) { return `<div class="fix"><select aria-label="Reason" data-reason="${v.id}"><option value="">Pick a reason…</option>${D.reasons.map(r => `<option>${esc(r)}</option>`).join('')}</select><input type="text" aria-label="Note" placeholder="Note (required)" data-note="${v.id}" maxlength="500"><button type="button" class="btn" data-fixv="${v.id}">Save fix</button></div>`; }
  function renderFix(R) {
    const rows = filtered().flatMap(p => openEx(p, R).map(v => ({ p, v }))).sort((a, b) => a.v.date < b.v.date ? 1 : -1);
    $('tbl').innerHTML = `<thead><tr><th>Visit</th><th>Caregiver · client</th><th>Payer</th><th>What's wrong</th><th>Fix it the way HHAeXchange requires</th></tr></thead><tbody>` +
      (rows.length ? rows.map(({ p, v }) => { const e = issue(v.ex); return `<tr>
        <td><b class="num">${fmtD(v.date)}</b><div class="wk">${DN[v.dow]} · ${timeTxt(v)}</div></td>
        <td><div class="who"><b>${esc(p.cg)}</b><span>with ${esc(p.cl)} <em class="pg ${p.prog}">${p.prog}</em></span></div></td>
        <td>${esc(p.payer)}</td><td><span class="flag ${e[1]}">${esc(e[0])}</span></td><td>${fixCtl(v)}</td></tr>`; }).join('') : `<tr><td colspan="5"><div class="empty"><b>Nothing to fix in ${esc(R.label.toLowerCase())}.</b>Every visit has a clean clock-in and clock-out on EVV.</div></td></tr>`) + '</tbody>';
  }
  function renderPayer(R) {
    const by = {}; filtered().forEach(p => { (by[p.payer] = by[p.payer] || { prog: p.prog, vs: [] }).vs.push(...rv(p, R)); });
    const rows = Object.entries(by).filter(([, o]) => o.vs.length).map(([k, o]) => { const c = o.vs.filter(v => !v.ex).length; return { k, prog: o.prog, n: o.vs.length, c, pct: Math.round(c / o.vs.length * 100) }; }).sort((a, b) => a.pct - b.pct);
    $('tbl').innerHTML = `<thead><tr><th>Payer</th><th>Program</th><th>Visits · ${esc(R.short)}</th><th>No fix needed</th><th style="min-width:260px">Rate vs 85%</th><th>Visits to fix</th></tr></thead><tbody>` + (rows.length ? rows.map(r => `<tr>
      <td><b>${esc(r.k)}</b></td><td><em class="pg ${r.prog}">${r.prog}</em></td><td class="num">${r.n}</td><td class="num">${r.c}</td>
      <td><div style="display:flex;gap:10px;align-items:center"><div class="track" style="flex:1;margin:0"><i style="width:${r.pct}%;background:${color(r.pct)}"></i><span class="line" style="left:85%"></span></div><b class="num ${band(r.pct)}" style="width:42px;text-align:right">${r.pct}%</b></div></td>
      <td>${r.n - r.c ? `<button type="button" class="btn" data-payer="${esc(r.k)}">${r.n - r.c} to fix</button>` : '<span class="muted">0</span>'}</td></tr>`).join('') : `<tr><td colspan="6"><div class="empty"><b>No visits in this period.</b></div></td></tr>`) + '</tbody>';
  }
  function render() {
    const R = range();
    root.querySelectorAll('.views button').forEach(b => b.setAttribute('aria-selected', b.dataset.v === S.view));
    $('status').style.display = S.view === 'pairs' ? '' : 'none';
    $('per').querySelectorAll('button').forEach(b => b.setAttribute('aria-pressed', !S.week && b.dataset.p === S.per));
    $('week').value = S.week;
    $('vPairs').textContent = PAIRS.length; $('vFix').textContent = PAIRS.reduce((s, p) => s + openEx(p, R).length, 0);
    ({ pairs: renderPairs, fix: renderFix, payer: renderPayer })[S.view](R); summary(R);
    if ($('dr').classList.contains('on') && S.sel !== null) drawer(S.sel, R);
  }

  // ---------- drawer ----------
  function monthUnits(p) {
    const du = p.rule.du || {}, from = D.month.from, to = D.month.to; let total = 0, off = 0; const rows = [], offs = [];
    const counts = {}; for (let x = from; x <= to; x = addD(x, 1)) { if (notYet(p, x)) continue; const d = dowOf(x); if (du[d]) counts[d] = (counts[d] || 0) + 1; }
    Object.entries(counts).forEach(([d, n]) => { rows.push([`${DN[d]} × ${n} × ${du[d]} units`, n * du[d]]); total += n * du[d]; });
    for (let x = from; x <= to && x < TODAY; x = addD(x, 1)) { const u = du[dowOf(x)]; if (!u || notYet(p, x)) continue;
      if (isExc(p, x)) { offs.push([`${DN[dowOf(x)]} ${fmtD(x)} — hospital / not served`, -u]); off += u; }
      else if (!p.visits.some(v => v.date === x && clocked(v))) { offs.push([`${DN[dowOf(x)]} ${fmtD(x)} — no clock-in (confirm on the compliance call)`, null]); } }
    return `<table class="calc">${rows.map(r => `<tr><td>${r[0]}</td><td>${r1(r[1])} u</td></tr>`).join('')}<tr><td>Authorized in ${esc(D.month.label)}</td><td>${r1(total)} u</td></tr></table>
      <table class="calc" style="margin-top:8px">${offs.map(r => `<tr><td>${esc(r[0])}</td>${r[1] === null ? '<td class="muted">follow up</td>' : `<td class="neg">${r1(r[1])} u</td>`}</tr>`).join('') || '<tr><td>No days taken off so far</td><td>0 u</td></tr>'}<tr><td>Billable so far (hospital / not-served days removed)</td><td>${r1(total - off)} u</td></tr></table>
      <p class="expl" style="margin-top:6px">Days with no clock-in are listed for follow-up. Billing comes off only when the compliance call confirms the day wasn't served.</p>`;
  }
  function drawer(id, R) {
    const p = PAIRS.find(x => x.id === id); if (!p) return; const [a, b] = ruleTxt(p), m = rangePct(p, R), st = stateOf(p, R), fx = openEx(p, R);
    $('drT').textContent = `${p.cg} with ${p.cl}`;
    $('drS').innerHTML = `<em class="pg ${p.prog}">${p.prog}</em> ${esc(p.payer)} · ${esc(a)}, ${esc(b)}${p.live === 'pending' ? ' · <b class="r">Live-in, exemption not approved yet — must clock in</b>' : ''}`;
    const s = p.stage || 0, wks = R.weeks.slice().reverse(), hoursRule = p.rule.t === 'weekly';
    const cap = hoursRule ? rv(p, R).filter(v => v.hrs > CAP && !v.cap_ok) : [];
    const excIn = rv(p, R).length >= 0 ? [...p.exc].filter(x => x >= R.from && x <= R.to).sort() : [];
    $('drB').innerHTML = `
      <div class="kv">
        <div><span>Rule met · ${esc(R.short)}</span><b class="num ${band(m)}">${m === null ? '—' : m + '%'}</b><small>required clock-ins</small></div>
        <div><span>No-fix · ${esc(R.short)}</span><b class="num ${band(st)}">${st === null ? '—' : st + '%'}</b><small>what the state counts</small></div>
        <div><span>Visits to fix</span><b class="num ${fx.length ? 'r' : ''}">${fx.length}</b><small>in ${esc(R.label.toLowerCase())}</small></div>
      </div>
      ${p.rule.note ? `<p class="expl"><b class="a">${esc(p.rule.note)}.</b> <a href="${p.urls.auth}">Set it on the authorization</a>.</p>` : ''}
      ${excIn.length ? `<div><h4>Excused days (compliance call)</h4><p class="expl">${excIn.map(fmtD).join(', ')}. Hospital or not-served days are taken off what's required and aren't billed.</p></div>` : ''}
      <div><h4>Week by week · ${esc(R.label)}</h4>
        <div class="grid"><span></span>${DN.map((d, i) => `<span class="h">${d}${p.req && p.req.includes(i) ? ' •' : ''}</span>`).join('')}<span class="h" style="text-align:right">Met</span>
        ${wks.map(w => { const vs = weekVisits(p, w), r = weekRate(p, w); return `<span class="l">${fmtD(w)}<small>${esc(weekLabel(p, w).replace(/ ·.*/, ''))}</small></span>` + DN.map((n, d) => {
          const date = addD(w, d), v = vs.find(x => x.dow === d && clocked(x)) || vs.find(x => x.dow === d), need = p.req ? p.req.includes(d) : false; let c = '', t = '';
          if (isExc(p, date)) { c = 'hosp'; t = 'H'; } else if (v && clocked(v)) { c = (v.ex && !v.fix ? 'ex' : 'ok') + (hoursRule && v.hrs > CAP && !v.cap_ok ? ' cap' : ''); t = r1(v.hrs) + 'h'; } else if (date >= TODAY) { c = need ? 'req' : ''; } else if (need && !notYet(p, date)) { c = 'miss'; t = '✕'; }
          return `<span class="cell ${c}" title="${fmtD(date)}">${t}</span>`; }).join('') + `<span class="p num ${r === null ? 'muted' : band(Math.round(r * 100))}">${r === null ? '…' : Math.round(r * 100) + '%'}</span>`; }).join('')}
        </div>
        <div class="legend"><span><i style="background:var(--brand3)"></i>Clocked</span><span><i style="background:var(--amber)"></i>Needs a fix</span><span><i style="border:1.5px dashed var(--crit);background:#fff"></i>Required, not clocked</span><span><i style="background:var(--hosp)"></i>Excused</span>${p.req ? '<span>• required day</span>' : ''}${hoursRule ? '<span><i style="box-shadow:inset 0 0 0 2px var(--crit);background:var(--brand3)"></i>Over 8 hrs</span>' : ''}</div>
      </div>
      ${cap.length ? `<div><h4>Over 8 hours in a day</h4><p class="expl">Only 8 hours a day count toward the plan unless you approve the visit.</p><table class="vt"><tbody>${cap.map(v => `<tr><td><b>${fmtD(v.date)}</b> · ${r1(v.hrs)} hrs</td><td style="text-align:right"><button type="button" class="btn" data-capv="${v.id}">Approve override</button></td></tr>`).join('')}</tbody></table></div>` : ''}
      ${p.rule.t === 'daaa' ? `<div><h4>${esc(D.month.label)} units · Compass authorization</h4>${monthUnits(p)}</div>` : ''}
      <div><h4>Visits needing a fix</h4>${fx.length ? `<table class="vt"><thead><tr><th>Visit</th><th>Problem · fix</th></tr></thead><tbody>${fx.map(v => { const e = issue(v.ex); return `<tr><td><b>${fmtD(v.date)}</b><div class="wk">${timeTxt(v)}</div></td><td><span class="flag ${e[1]}">${esc(e[0])}</span>${fixCtl(v)}</td></tr>`; }).join('')}</tbody></table>` : '<p class="expl">None in this period.</p>'}</div>
      <div><h4>Reminders</h4><div class="tl">
        <div class="${s >= 1 ? 'on' : ''}"><b>App notice</b><span>${s >= 1 ? 'Sent' : 'Goes out when a required clock-in is missed'}</span></div>
        <div class="${s >= 2 ? 'on' : s === 1 ? 'nx' : ''}"><b>Text</b><span>${s >= 2 ? 'Sent' : s === 1 ? 'Next, if it\'s still open tomorrow' : 'After the app notice'}</span></div>
        <div class="${s >= 3 ? 'on' : s === 2 ? 'nx' : ''}"><b>AI check-in call</b><span>${s >= 3 ? 'Placed' : s === 2 ? 'Next, 3–4 days in (one a week at most)' : 'Last step'}</span></div>
      </div><p class="expl" style="margin-top:8px">Pay and billing are never affected. The compliance call still sets the hours.</p></div>
      <div class="acts"><button type="button" class="btn pri" data-remind="${p.id}">Send reminder now</button><a class="btn" href="${p.urls.auth}">Change EVV rule</a><a class="btn" href="${p.urls.caregiver}">Open caregiver</a><a class="btn" href="${p.urls.client}">Open client</a></div>`;
  }
  function openPair(id) { S.sel = id; drawer(id, range()); $('dr').classList.add('on'); $('scrim').classList.add('on'); $('drX').focus(); }
  function closeDr() { $('dr').classList.remove('on'); $('scrim').classList.remove('on'); S.sel = null; }
  let tt; function toast(t) { const el = $('toast'); el.textContent = t; el.classList.add('on'); clearTimeout(tt); tt = setTimeout(() => el.classList.remove('on'), 2800); }
  async function post(url, body, btn) {
    if (btn) btn.disabled = true;
    try {
      const r = await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF, 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify(body || {}) });
      const j = await r.json().catch(() => ({}));
      if (!r.ok) { toast(j.message || (j.errors ? Object.values(j.errors)[0][0] : 'Could not save. Try again.')); return null; }
      return j;
    } catch (e) { toast('Could not reach the server. Try again.'); return null; } finally { if (btn) btn.disabled = false; }
  }
  const findVisit = id => { for (const p of PAIRS) { const v = p.visits.find(x => x.id === id); if (v) return v; } return null; };

  // ---------- wiring ----------
  root.addEventListener('click', async e => {
    const t = e.target;
    const vb = t.closest('.views button'); if (vb) { S.view = vb.dataset.v; render(); return; }
    const pb = t.closest('[data-et="per"] button'); if (pb) { S.per = pb.dataset.p; S.week = ''; render(); return; }
    const sb = t.closest('[data-et="status"] button'); if (sb) { S.status = sb.dataset.s; $('status').querySelectorAll('button').forEach(x => x.setAttribute('aria-pressed', x === sb)); render(); return; }
    const so = t.closest('[data-sort]'); if (so) { S.sort = [so.dataset.sort, S.sort[0] === so.dataset.sort && S.sort[1] === 'asc' ? 'desc' : 'asc']; render(); return; }
    const py = t.closest('[data-payer]'); if (py) { S.view = 'fix'; S.payer = py.dataset.payer; $('payer').value = S.payer; render(); return; }
    const fb = t.closest('[data-fixv]'); if (fb) {
      const id = +fb.dataset.fixv, box = fb.closest('.fix'), reason = box.querySelector('[data-reason]').value, note = box.querySelector('[data-note]').value.trim();
      if (!reason) { toast('Pick a reason first'); box.querySelector('[data-reason]').focus(); return; }
      if (!note) { toast('Add a short note. HHAeXchange requires one.'); box.querySelector('[data-note]').focus(); return; }
      const j = await post(D.fix_url.replace('/0/', '/' + id + '/'), { reason, note }, fb); if (j) { const v = findVisit(id); if (v) v.fix = { reason, note }; toast(j.message); render(); } return;
    }
    const cb = t.closest('[data-capv]'); if (cb) { const id = +cb.dataset.capv; const j = await post(D.cap_url.replace('/0/', '/' + id + '/'), {}, cb); if (j) { const v = findVisit(id); if (v) v.cap_ok = true; toast(j.message); render(); } return; }
    const rb = t.closest('[data-remind]'); if (rb) { const p = PAIRS.find(x => x.id === +rb.dataset.remind); const j = await post(p.urls.remind, {}, rb); if (j) toast(j.message); return; }
    if (t.closest('[data-et="drX"]') || t.closest('[data-et="scrim"]')) { closeDr(); render(); return; }
    if (t.closest('select,input,button,a')) return;
    const tr = t.closest('tr.row'); if (tr) openPair(+tr.dataset.id);
  });
  root.addEventListener('keydown', e => { const tr = e.target.closest('tr.row'); if (tr && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); openPair(+tr.dataset.id); } });
  document.addEventListener('keydown', e => { if (e.key === 'Escape' && $('dr').classList.contains('on')) { closeDr(); render(); } });
  $('week').addEventListener('change', e => { S.week = e.target.value; render(); });
  $('prog').addEventListener('change', e => { S.prog = e.target.value; render(); });
  $('payer').addEventListener('change', e => { S.payer = e.target.value; render(); });
  $('rule').addEventListener('change', e => { S.rule = e.target.value; render(); });
  $('q').addEventListener('input', e => { S.q = e.target.value; render(); });
  render();
  const deep = +(new URLSearchParams(location.search)).get('pair');
  if (deep && PAIRS.some(p => p.id === deep)) openPair(deep);
})();
</script>
@endverbatim
