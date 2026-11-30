@extends('layouts.app')

@section('content')
@php
    $u9 = 999999999;
    $deskUrls = [
        'data' => route('payroll.desk.data'),
        'month' => route('payroll.desk.month', '0000-00'),
        'batch' => route('payroll.desk.batch', $u9),
        'file' => route('payroll.desk.file', $u9),
        'cg' => route('payroll.desk.caregiver', $u9),
        'build' => route('payroll.desk.build'),
        'step' => route('payroll.desk.step', $u9),
        'undo' => route('payroll.desk.undo', $u9),
        'register' => route('payroll.desk.register', $u9),
        'stubs' => route('payroll.desk.stubs', $u9),
        'reason' => route('payroll.desk.reason', $u9),
        'override' => route('payroll.desk.override', $u9),
        'takeout' => route('payroll.desk.takeout', $u9),
        'release' => route('payroll.desk.release', $u9),
        'stub' => route('payroll.desk.stub', $u9),
        'ded' => route('payroll.desk.deduction', $u9),
        'settle' => route('payroll.desk.settle', $u9),
        'email' => route('payroll.desk.email', $u9),
        'setupStep' => route('payroll.desk.setup-step', $u9),
        'setupDone' => route('payroll.desk.setup-done', $u9),
        'setupAgent' => route('payroll.desk.setup-agent', $u9),
        'record' => route('payroll.show', $u9),
        'caregiverChart' => url('/caregivers/'.$u9).'?tab=pay',
        'classic' => route('payroll.classic'),
        'export' => route('payroll.export'),
        'portal' => config('payroll.accountants_world_url') ?: 'https://www.payrollrelief.com',
    ];
@endphp
<style>
.pd{--ink:#0F172A;--muted:#64748b;--faint:#94a3b8;--line:#e2e8f0;--line2:#e2e8f0;--p2:#F8F9FB;--sink:#FDF5FA;--brand:#C94A9A;--brand2:#E569B6;--brand3:#E569B6;--soft:#FCE8F5;--amber:#6ECED9;--amberInk:#0F766E;--amberSoft:#e0f7fa;--good:#12B76A;--goodSoft:#ecfdf3;--warn:#B4761A;--warnSoft:#F6EAD3;--crit:#BC443B;--critSoft:#F8E4E2;--disp:Onest,"Instrument Sans",system-ui,sans-serif;color:var(--ink);font-family:Onest,"Instrument Sans",system-ui,sans-serif;font-size:13.5px;line-height:1.5}
.pd *{box-sizing:border-box}
.pd h1,.pd h2,.pd h3{font-family:var(--disp);margin:0;font-weight:700;letter-spacing:-.02em}
.pd .num{font-variant-numeric:tabular-nums;white-space:nowrap}
.pd .muted{color:var(--faint)}
.pd .eyebrow{font-size:10.5px;font-weight:700;letter-spacing:.1em;text-transform:uppercase;color:var(--faint)}
.pd .btn{display:inline-flex;align-items:center;gap:7px;font-size:13px;font-weight:600;padding:9px 15px;border-radius:999px;border:1px solid var(--line2);background:#fff;color:var(--ink);cursor:pointer;white-space:nowrap;text-decoration:none;font-family:inherit}
.pd .btn.pri,.pd .btn-pri{background:var(--brand2);border-color:var(--brand2);color:#fff;box-shadow:0 2px 8px rgba(229,105,182,.28)}
.pd .btn.pri:hover,.pd .btn-pri:hover{background:var(--brand)}
.pd .btn:hover{box-shadow:0 1px 2px rgba(10,30,26,.05),0 4px 12px rgba(10,30,26,.06)}
.pd .btn.pri{background:var(--brand2);border-color:var(--brand2);color:#fff}
.pd .btn.amb{background:var(--amber);border-color:var(--amber);color:var(--amberInk)}
.pd .btn.sm{font-size:12px;padding:6px 11px;border-radius:9px}
.pd .btn:disabled{opacity:.45;cursor:default;box-shadow:none}
.pd .card{background:#fff;border:1px solid var(--line);border-radius:18px;box-shadow:0 1px 2px rgba(10,30,26,.05),0 4px 12px rgba(10,30,26,.04)}
.pd .pill{font-size:11px;font-weight:700;padding:3px 9px;border-radius:999px;white-space:nowrap;display:inline-flex;align-items:center;gap:5px}
.pd .p-good{color:var(--good);background:var(--goodSoft)} .pd .p-warn{color:var(--warn);background:var(--warnSoft)} .pd .p-crit{color:var(--crit);background:var(--critSoft)} .pd .p-info{color:var(--brand2);background:var(--soft)} .pd .p-mute{color:var(--muted);background:var(--sink)} .pd .p-dup{color:#fff;background:var(--crit)}
.pd .lhead{display:flex;align-items:flex-end;gap:14px;flex-wrap:wrap;margin:2px 0 18px}
.pd .lhead h1{font-size:30px;display:flex;align-items:center;gap:10px}
.pd .lhead p{margin:3px 0 0;color:var(--muted)}
.pd .lhead .acts{margin-left:auto;display:flex;gap:8px;flex-wrap:wrap}
.pd .info{width:22px;height:22px;padding:0;border-radius:50%;border:1px solid var(--line2);background:#fff;color:var(--muted);font-weight:700;font-size:12px;line-height:1;font-family:inherit;cursor:pointer;display:inline-grid;place-items:center}
.pd .infopop{position:absolute;top:46px;left:0;z-index:40;width:min(430px,calc(100vw - 32px));background:#fff;border:1px solid var(--line2);border-radius:14px;box-shadow:0 12px 32px rgba(10,30,26,.12);padding:14px 16px;font-size:12.5px;color:var(--muted)}
.pd .infopop b.t{display:block;font-family:var(--disp);font-size:14.5px;color:var(--ink);margin-bottom:6px}
.pd .infopop ul{margin:0;padding-left:16px;display:flex;flex-direction:column;gap:5px}
.pd .infopop li b{color:var(--ink)}
.pd .cyc{display:grid;grid-template-columns:1.35fr 1fr;overflow:hidden;margin-bottom:16px}
.pd .cyc .l{padding:18px 20px;background:radial-gradient(60% 120% at 100% 0,rgba(110,240,207,.2),rgba(110,240,207,0) 60%),radial-gradient(50% 110% at 0 100%,rgba(44,115,184,.18),rgba(44,115,184,0) 60%),linear-gradient(135deg,#C94A9A 0%,#072A25 78%);color:#fff}
.pd .cyc .l .eyebrow{color:rgba(233,245,241,.8)}
.pd .cyc .l h2{font-size:24px;margin:4px 0 2px;color:#fff}
.pd .cyc .l p{margin:0;font-size:13px;color:rgba(233,245,241,.88)}
.pd .steps5{display:grid;grid-template-columns:repeat(5,1fr);gap:6px;margin-top:16px}
.pd .st5{display:flex;flex-direction:column;gap:6px;min-width:0}
.pd .st5 i{height:6px;border-radius:99px;background:rgba(255,255,255,.2)}
.pd .st5.done i{background:#8FD3BF} .pd .st5.now i{background:var(--amber)}
.pd .st5 b{font-size:12px;line-height:1.25} .pd .st5 span{font-size:11.5px;color:rgba(233,245,241,.75);line-height:1.3} .pd .st5.now b{color:#F7D58A}
.pd .cyc .l .btn{margin-top:14px}
.pd .cyc .r{padding:14px 18px;display:flex;flex-direction:column}
.pd .sepbox{padding:6px 8px 12px;border-bottom:1px solid var(--line);margin-bottom:6px}
.pd .sepbox b{font-size:13.5px} .pd .sepbox span{display:block;font-size:12px;color:var(--muted)}
.pd .minibar{height:6px;border-radius:99px;background:var(--sink);overflow:hidden;margin-top:6px} .pd .minibar i{display:block;height:100%;background:var(--brand3);border-radius:99px}
.pd .needs{display:flex;flex-direction:column;gap:2px}
.pd .needs button{display:flex;align-items:center;gap:12px;width:100%;text-align:left;background:none;border:0;border-radius:12px;padding:8px;font:inherit;color:var(--ink);cursor:pointer}
.pd .needs button:hover{background:var(--p2)}
.pd .gi{width:30px;height:30px;border-radius:9px;display:grid;place-items:center;flex-shrink:0;font-family:var(--disp);font-weight:800;font-size:13px}
.pd .gi.r{background:var(--critSoft);color:var(--crit)} .pd .gi.a{background:var(--warnSoft);color:var(--warn)} .pd .gi.b{background:var(--soft);color:var(--brand2)} .pd .gi.g{background:var(--goodSoft);color:var(--good)}
.pd .needs b{display:block;font-size:13.5px} .pd .needs span span{font-size:12px;color:var(--muted)} .pd .needs em{margin-left:auto;font-style:normal;font-size:16px;color:var(--faint)}
.pd .clear{padding:8px;font-size:12.5px;color:var(--good);font-weight:600}
.pd .views{display:flex;gap:4px;margin:0 0 14px;border-bottom:1px solid var(--line2);overflow-x:auto}
.pd .views button{display:flex;flex-direction:column;align-items:flex-start;gap:1px;background:none;border:0;border-bottom:3px solid transparent;margin-bottom:-1px;padding:8px 14px 10px 2px;margin-right:10px;cursor:pointer;font:inherit;color:var(--muted);text-align:left;white-space:nowrap}
.pd .views button b{font-family:var(--disp);font-size:15.5px;display:flex;align-items:center;gap:7px}
.pd .views button small{font-size:12px;color:var(--faint)}
.pd .views button.on{color:var(--ink);border-bottom-color:var(--amber)}
.pd .c{font-size:11px;font-weight:800;padding:1px 7px;border-radius:999px;background:var(--sink);color:var(--muted)} .pd .c.r{background:var(--crit);color:#fff} .pd .c.a{background:var(--warnSoft);color:var(--warn)}
.pd .filters{display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin-bottom:12px}
.pd .seg{display:inline-flex;background:#fff;border:1px solid var(--line2);border-radius:999px;padding:3px;gap:2px;flex-wrap:wrap}
.pd .seg button{font-size:12.5px;font-weight:600;color:var(--muted);background:none;border:0;padding:6px 13px;border-radius:999px;cursor:pointer;white-space:nowrap;font-family:inherit}
.pd .seg button[aria-pressed="true"]{background:var(--brand);color:#fff}
.pd .sel{border:1px solid var(--line2);border-radius:999px;padding:7px 12px;font:inherit;font-size:12.5px;font-weight:600;background:#fff;color:var(--ink)}
.pd .search{display:flex;align-items:center;background:#fff;border:1px solid var(--line2);border-radius:11px;padding:0 12px;flex:1;max-width:360px}
.pd .search input{border:0;outline:0;background:transparent;font-size:13.5px;padding:9px 0;width:100%;color:var(--ink)}
.pd .rnote{margin-left:auto;font-size:12.5px;color:var(--muted)}
.pd .listcard{overflow:hidden}
.pd .tw{overflow-x:auto}
.pd table{width:100%;border-collapse:collapse}
.pd th{font-size:10.5px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:var(--faint);text-align:left;padding:10px;background:var(--p2);border-bottom:1px solid var(--line);white-space:nowrap}
.pd th.r,.pd td.r{text-align:right}
.pd td{padding:11px 10px;border-bottom:1px solid var(--line);vertical-align:middle}
.pd th:first-child,.pd td:first-child{padding-left:18px} .pd th:last-child,.pd td:last-child{padding-right:16px}
.pd tr.grp td{background:var(--p2);padding:9px 18px;font-size:12px;font-weight:700;color:var(--muted)}
.pd tr.grp td i{display:inline-block;width:9px;height:9px;border-radius:3px;margin-right:8px;vertical-align:-1px}
.pd tr.grp td span{color:var(--faint);font-weight:600;margin-left:6px}
.pd tr.row{cursor:pointer} .pd tr.row:hover{background:#F8FBF9}
.pd tr.dup{background:#FDF1EF} .pd tr.dup td:first-child{box-shadow:inset 4px 0 0 var(--crit)}
.pd tr.dup2 td:first-child{box-shadow:inset 4px 0 0 var(--amber)}
.pd tr.blk td:first-child{box-shadow:inset 4px 0 0 var(--amber)}
.pd tr.wait td{color:var(--muted)}
.pd .who b{display:block;font-weight:600;white-space:nowrap}
.pd .who span{font-size:12px;color:var(--muted);white-space:nowrap;display:flex;gap:6px;align-items:center}
.pd .prog{font-size:10px;font-weight:800;letter-spacing:.04em;padding:1px 6px;border-radius:5px;background:var(--sink);color:var(--muted);font-style:normal}
.pd .prog.MICH{background:#E2EEF8;color:#1F5A92} .pd .prog.DAAA{background:#EEF0E2;color:#5E6423}
.pd .typ{font-size:11px;font-weight:700;padding:2px 8px;border-radius:6px;white-space:nowrap}
.pd .typ.reg{background:var(--soft);color:var(--brand2)} .pd .typ.late{background:var(--sink);color:var(--muted)} .pd .typ.top{background:var(--goodSoft);color:var(--good)} .pd .typ.first{background:#EEF0E2;color:#5E6423} .pd .typ.final{background:#F3E9E7;color:#8A3B33}
.pd .sub{display:block;font-size:12px;color:var(--faint);white-space:nowrap}
.pd .adj{display:block;font-size:12px;font-weight:700;color:var(--warn);white-space:nowrap}
.pd .box{margin-top:8px;display:flex;gap:8px;align-items:center;flex-wrap:wrap;padding:8px 10px;border-radius:10px;background:#fff;border:1px solid #F0CCC7;font-size:12.5px;color:#7A2620;white-space:normal;max-width:620px}
.pd .box b{color:var(--crit)} .pd .box select{border:1px solid #F0CCC7;border-radius:8px;padding:5px 8px;font:inherit;font-size:12.5px;background:#fff;color:var(--ink)}
.pd .box.ok{border-color:#C9E4D8;color:#C94A9A} .pd .box.ok b{color:var(--good)}
.pd .box.ded{background:var(--amberSoft);border-color:#EDD6A3;color:#6B4A0A} .pd .box.ded b{color:#6B4A0A}
.pd .ovr{font-size:11px;font-weight:700;color:var(--brand2);background:var(--soft);padding:2px 7px;border-radius:6px;margin-left:6px;white-space:nowrap}
.pd .empty{text-align:center;padding:36px 14px!important;color:var(--faint)} .pd .empty b{display:block;color:var(--ink);font-size:14px}
.pd .foot{display:flex;gap:12px;align-items:center;flex-wrap:wrap;padding:12px 18px;border-top:1px solid var(--line);background:var(--p2);font-size:13px;color:var(--muted)}
.pd .foot b{color:var(--ink)} .pd .foot .btn{margin-left:auto}
.pd .stepchips{display:flex;gap:3px} .pd .stepchips i{width:18px;height:6px;border-radius:99px;background:var(--sink)} .pd .stepchips i.d{background:var(--brand3)} .pd .stepchips i.n{background:var(--amber)}
.pd .bal{font-family:var(--disp);font-weight:700;white-space:nowrap} .pd .bal.owe{color:var(--warn)} .pd .bal.due{color:var(--brand2)}
.pd .chartcard{padding:16px 18px;margin-bottom:14px}
.pd .hd2{display:flex;align-items:flex-start;gap:16px;flex-wrap:wrap}
.pd .big3{display:flex;gap:34px;flex-wrap:wrap}
.pd .big3 span{display:block;font-size:12px;font-weight:600;color:var(--muted)}
.pd .big3 b{font-family:var(--disp);font-size:26px;letter-spacing:-.02em;white-space:nowrap}
.pd .big3 small{display:block;font-size:11.5px;color:var(--faint)}
.pd .sw{margin-left:auto;display:inline-flex;align-items:center;gap:9px;border:1px solid var(--line2);background:#fff;border-radius:999px;padding:6px 12px 6px 6px;font:inherit;font-size:12.5px;font-weight:600;color:var(--ink);cursor:pointer}
.pd .sw i{width:32px;height:18px;border-radius:99px;background:var(--line2);position:relative}
.pd .sw i::after{content:"";position:absolute;top:2px;left:2px;width:14px;height:14px;border-radius:50%;background:#fff;transition:left .15s;box-shadow:0 1px 2px rgba(0,0,0,.2)}
.pd .sw[aria-checked="true"] i{background:var(--brand2)} .pd .sw[aria-checked="true"] i::after{left:16px}
.pd .lg{display:flex;gap:14px;font-size:12px;color:var(--muted);margin:10px 0 4px}
.pd .lg i{display:inline-block;width:9px;height:9px;border-radius:3px;margin-right:6px;vertical-align:-1px}
.pd .chartwrap{overflow-x:auto}
.pd #pdChart{display:block;margin-top:4px}
.pd #pdChart text{font-size:11px;fill:var(--faint)}
.pd .note{padding:11px 13px;border-radius:12px;font-size:12.5px;line-height:1.5}
.pd .note.warn{background:var(--warnSoft);color:#6B4A0A} .pd .note.crit{background:var(--critSoft);color:#7A2620} .pd .note.inf{background:var(--soft);color:#C94A9A} .pd .note.good{background:var(--goodSoft);color:#C94A9A}
.pd-scrim{position:fixed;inset:0;background:rgba(10,30,26,.35);z-index:9990;display:none}
.pd-dr{position:fixed;top:0;right:0;bottom:0;width:min(640px,100vw);background:#fff;z-index:9991;box-shadow:-20px 0 40px rgba(10,30,26,.15);display:none;flex-direction:column}
.pd-open .pd-scrim{display:block} .pd-open .pd-dr{display:flex}
.pd-dr .dh{padding:18px 20px;border-bottom:1px solid var(--line);display:flex;gap:12px;align-items:flex-start}
.pd-dr .dh h3{font-size:18px} .pd-dr .dh p{margin:3px 0 0;font-size:12.5px;color:var(--muted)}
.pd-dr .dx{margin-left:auto;border:0;background:var(--sink);width:32px;height:32px;border-radius:9px;font-size:18px;cursor:pointer;color:var(--muted)}
.pd-dr .db{padding:18px 20px;overflow-y:auto;flex:1;display:flex;flex-direction:column;gap:14px}
.pd-dr .df{padding:14px 20px;border-top:1px solid var(--line);display:flex;gap:8px;flex-wrap:wrap;justify-content:flex-end}
.pd-dr h4{margin:0;font-size:11px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:var(--faint)}
.pd .kvs{display:grid;grid-template-columns:repeat(3,1fr);gap:10px}
.pd .kvs div{padding:11px 12px;border:1px solid var(--line);border-radius:12px;background:var(--p2)}
.pd .kvs span{display:block;font-size:10.5px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:var(--faint)}
.pd .kvs b{font-family:var(--disp);font-size:18px}
.pd .mini{width:100%;border-collapse:collapse;font-size:12.5px}
.pd .mini td,.pd .mini th{padding:7px 8px;border-bottom:1px solid var(--line);background:none}
.pd .mini td:first-child,.pd .mini th:first-child{padding-left:0} .pd .mini td:last-child,.pd .mini th:last-child{padding-right:0}
.pd .vsteps{margin:0;padding:0;list-style:none;display:flex;flex-direction:column;gap:10px}
.pd .vsteps li{display:flex;gap:10px;align-items:center;font-size:13px;flex-wrap:wrap}
.pd .vsteps li i{width:22px;height:22px;border-radius:50%;display:grid;place-items:center;font-style:normal;font-weight:800;font-size:11px;flex-shrink:0;background:var(--sink);color:var(--muted)}
.pd .vsteps li.d i{background:var(--goodSoft);color:var(--good)} .pd .vsteps li.n i{background:var(--amberSoft);color:var(--warn)}
.pd .vsteps small{display:block;color:var(--faint);font-size:12px}
.pd .vsteps li > div{flex:1;min-width:180px}
.pd .fld{display:flex;flex-direction:column;gap:5px;font-size:12px;font-weight:700;color:var(--muted)}
.pd .fld input,.pd .fld select,.pd .fld textarea{border:1px solid var(--line2);border-radius:10px;padding:8px 10px;font:inherit;font-size:13px;font-weight:400;color:var(--ink);background:#fff}
.pd .fld textarea{min-height:150px;resize:vertical;line-height:1.5}
.pd .chk3{display:flex;flex-direction:column;gap:8px}
.pd .chk3 label{display:flex;gap:10px;align-items:center;font-size:13px;padding:10px 12px;border:1px solid var(--line);border-radius:12px;cursor:pointer}
.pd .cb{width:15px;height:15px;accent-color:var(--brand2);cursor:pointer}
.pd .att{display:flex;flex-wrap:wrap;gap:6px} .pd .att span{font-size:12px;font-weight:600;padding:4px 10px;border-radius:999px;background:var(--soft);color:var(--brand2)}
.pd .drop{border:2px dashed var(--line2);border-radius:14px;padding:16px;text-align:center;color:var(--muted);font-size:13px;background:var(--p2);cursor:pointer;display:block}
.pd .drop b{display:block;color:var(--ink);margin-bottom:2px}
.pd .stub{border:1px solid var(--line);border-radius:12px;background:var(--p2);padding:12px 14px;font-size:12.5px}
.pd .stub table td{padding:4px 0;border:0;background:none} .pd .stub td:last-child{text-align:right}
.pd .stub tr.t td{border-top:1px solid var(--line2);font-weight:700;padding-top:6px}
.pd tr.sel td{background:#F2F8F5}
.pd-toast{position:fixed;left:50%;bottom:24px;transform:translateX(-50%) translateY(20px);background:#122420;color:#fff;padding:10px 16px;border-radius:12px;font-size:13px;font-weight:600;box-shadow:0 12px 32px rgba(10,30,26,.2);opacity:0;transition:.2s;z-index:9999;pointer-events:none;max-width:calc(100% - 32px)}
.pd-toast.on{opacity:1;transform:translateX(-50%) translateY(0)}
.pd-tip{position:fixed;z-index:9998;pointer-events:none;background:#0F2C27;color:#fff;border-radius:10px;padding:7px 10px;font-size:12px;opacity:0;line-height:1.45}
.pd-tip.on{opacity:1}
@media (max-width:980px){.pd .cyc{grid-template-columns:1fr}}
@media (max-width:560px){.pd .steps5{grid-template-columns:repeat(2,1fr)}.pd .kvs{grid-template-columns:repeat(2,1fr)}.pd .lhead h1{font-size:26px}.pd .views button small{display:none}}
</style>

<div class="pd" id="pd">
  <div class="lhead">
    <div style="position:relative">
      <h1>Payroll <button type="button" class="info" data-pd="info" aria-expanded="false" title="How payroll runs">i</button></h1>
      <p>Pay is monthly. One batch goes to Payroll Relief every Wednesday. Today is <span data-pd="today"></span>.</p>
      <div class="infopop" data-pd="infopop" hidden>
        <b class="t">How payroll runs</b>
        <ul>
          <li><b>Main run:</b> a month is paid on the 2nd Friday of the next month. That week's Wednesday batch is the main run; calls done after it go into the next Wednesday batch.</li>
          <li><b>One batch a week</b>, every Wednesday. Catch-up batches can mix months (late calls, backdated approvals, top-ups).</li>
          <li><b>A done compliance call is not enough.</b> A line is held if the caregiver is on hold, no authorization covers the month, the assignment ended before the month, or the caregiver isn't set up in Payroll Relief. An admin can override with a reason.</li>
          <li><b>Hours</b> come from the compliance call, in decimal hours (36.50), capped at the authorization unless an admin approves all hours.</li>
          <li><b>Duplicates:</b> a second payment for the same caregiver and month is flagged and needs a reason. It is never blocked.</li>
          <li><b>Deductions</b> (overpaid, caregiver owes it) wait for an OK every time.</li>
          <li><b>Payroll Relief:</b> build the batch file here → upload it in Payroll Relief → ProACTS approves → import the payroll register and stubs here. Every line is matched.</li>
        </ul>
      </div>
    </div>
    <div class="acts">
      <a class="btn" href="{{ $deskUrls['classic'] }}">Classic view</a>
            <a class="btn" href="{{ route('payroll.history') }}">Past payroll</a>      <a class="btn" href="{{ $deskUrls['portal'] }}" target="_blank" rel="noopener">Open Payroll Relief</a>
    </div>
  </div>

  <section class="card cyc" aria-label="This week">
    <div class="l" data-pd="hero"></div>
    <div class="r">
      <div class="sepbox" data-pd="main"></div>
      <span class="eyebrow" style="padding:4px 8px">Needs you</span>
      <div class="needs" data-pd="needs"></div>
    </div>
  </section>

  <div class="views" role="tablist" data-pd="views"></div>
  <div data-pd="view"></div>

  <div class="pd-scrim" data-pd="scrim"></div>
  <aside class="pd-dr" data-pd="dr" role="dialog" aria-modal="true" aria-label="Details">
    <div class="dh"><div><h3 data-pd="dT"></h3><p data-pd="dS"></p></div><button type="button" class="dx" data-pd-close aria-label="Close">×</button></div>
    <div class="db" data-pd="dB"></div>
    <div class="df" data-pd="dF"></div>
  </aside>
  <div class="pd-toast" data-pd="toast" role="status"></div>
  <div class="pd-tip" data-pd="tip"></div>
</div>

<script type="application/json" id="pdData">{!! json_encode(['d' => $desk, 'u' => $deskUrls, 'can' => $can, 'csrf' => csrf_token()], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
@verbatim
<script>
(() => {
  const BOOT = JSON.parse(document.getElementById('pdData').textContent);
  let D = BOOT.d; const U = BOOT.u, CAN = BOOT.can, CSRF = BOOT.csrf, N9 = '999999999';
  const root = document.getElementById('pd');
  const $ = k => root.querySelector('[data-pd="' + k + '"]');
  const url = (k, id) => U[k].replace(N9, String(id));
  const money = (n, d = 2) => (n < 0 ? '−$' : '$') + Math.abs(+n || 0).toLocaleString('en-US', { minimumFractionDigits: d, maximumFractionDigits: d });
  const hrs = n => (+n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const hm = n => { const t = Math.round((+n || 0) * 60); return Math.floor(t / 60) + ':' + String(t % 60).padStart(2, '0'); };
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const TYPES = { reg: 'Main run', late: 'Late / catch-up', top: 'Top-up', first: 'First pay', final: 'Final pay' };
  const SEV = { exact: ['Exact duplicate', 'p-dup'], same: ['Same client · review', 'p-crit'], other: ['Second client · review', 'p-warn'], outside: ['Paid outside Serenity Cares', 'p-dup'], overpaid: ['Paid too much', 'p-crit'], short: ['Paid short', 'p-info'], owes: ['Caregiver owes it', 'p-warn'], duplicate: ['Duplicate payment', 'p-crit'] };
  const IST = { reason: ['Needs a reason', 'p-crit'], explained: ['Explained', 'p-good'], outside: ['Needs a decision', 'p-warn'], decide: ['Needs a decision', 'p-warn'], ok: ['Waiting for your OK', 'p-warn'], deduct: ['Deducting from pay', 'p-info'], repay: ['Waiting on repayment', 'p-mute'], writeoff: ['Written off', 'p-mute'], recovered: ['Recovered', 'p-good'], cancelled: ['Cancelled', 'p-mute'], topup: ['Top-up queued', 'p-info'], batched: ['In a batch', 'p-info'] };
  const STEPS = [['Build batch', 'Serenity Cares checks every line'], ['Upload to Payroll Relief', 'The timesheet file'], ['ProACTS approves', 'In Payroll Relief'], ['Import register', 'Matched line by line'], ['Stubs saved', 'To each caregiver chart']];
  const S = { view: 'batch', iss: 'open', q: '', cgf: 'all', rng: '6', month: '', prog: 'all', er: true, cg: null, pays: [], sel: new Set(), open: null, compose: false, mb: null };
  try { const h = location.hash.replace('#', ''); if (['batch', 'runs', 'issues', 'periods', 'cgs'].includes(h)) S.view = h; } catch (e) {}
  const deep = new URLSearchParams(location.search).get('cg');

  let tt; function toast(t) { const el = $('toast'); el.textContent = t; el.classList.add('on'); clearTimeout(tt); tt = setTimeout(() => el.classList.remove('on'), 3200); }
  async function req(u, body, isForm) {
    try {
      const r = await fetch(u, { method: 'POST', headers: Object.assign({ 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF, 'X-Requested-With': 'XMLHttpRequest' }, isForm ? {} : { 'Content-Type': 'application/json' }), body: isForm ? body : JSON.stringify(body || {}) });
      const j = await r.json().catch(() => ({}));
      if (!r.ok || j.ok === false) { toast(j.message || (j.errors ? Object.values(j.errors)[0][0] : 'Could not save. Try again.')); return null; }
      return j;
    } catch (e) { toast('Could not reach the server. Try again.'); return null; }
  }
  async function reload() { try { const r = await fetch(U.data, { headers: { 'Accept': 'application/json' } }); if (r.ok) { D = await r.json(); render(); } } catch (e) {} }
  async function act(u, body, btn, after) { if (btn) btn.disabled = true; const j = await req(u, body); if (btn) btn.disabled = false; if (j) { toast(j.message); if (after) await after(j); else await reload(); } return j; }

  // ---------- derived ----------
  const needReason = () => D.ready.filter(l => l.dup && !l.dup.reason).length;
  const needOk = () => D.ready.reduce((s, l) => s + l.deds.filter(x => x.status === 'proposed').length, 0);
  const setupOpen = () => D.setup.filter(s => !s.done).length;
  const decide = () => D.issues.filter(i => ['decide', 'outside'].includes(i.st)).length;
  const stubsMissing = () => D.batches.filter(b => b.steps[3] && b.stubs[0] < b.stubs[1]).reduce((s, b) => s + b.stubs[1] - b.stubs[0], 0);
  const openIssues = () => D.issues.filter(i => ['reason', 'decide', 'outside', 'ok', 'repay', 'topup'].includes(i.st));
  const tot = () => ({ n: D.ready.length, h: D.ready.reduce((s, l) => s + l.hours, 0), g: D.ready.reduce((s, l) => s + l.pay, 0) });

  function header() {
    $('today').textContent = D.today;
    const t = tot(), W = D.week, nr = needReason(), no = needOk();
    const blocked = nr ? nr + ' possible duplicate' + (nr > 1 ? 's need' : ' needs') + ' a reason' : no ? no + ' deduction' + (no > 1 ? 's need' : ' needs') + ' your OK' : '';
    const done = !!W.exists;
    $('hero').innerHTML = `<span class="eyebrow">This week · ${W.kind === 'main' ? esc(W.main_label) + ' main run' : 'catch-up batch'}</span>
      <h2>${esc(W.build)} → pays ${esc(W.pay)}</h2>
      <p>${done ? 'This week\'s batch is built (B-' + W.exists + '). Open it in Batches to upload, import the register and save stubs.' : `${t.n} line${t.n === 1 ? '' : 's'} ready · ${hrs(t.h)} h · ${money(t.g)}${D.held.length ? ' · ' + D.held.length + ' held' : ''}${D.waiting.length ? ' · ' + D.waiting.length + ' waiting on a call' : ''}`}</p>
      <div class="steps5">${STEPS.map((s, i) => { const bs = done ? ((D.batches.find(x => x.id === W.exists) || {}).steps || [true]) : []; const cur = done ? bs.findIndex(x => !x) : 0; const cls = done ? (bs[i] ? 'done' : i === cur ? 'now' : '') : (i === 0 ? 'now' : ''); return `<div class="st5 ${cls}"><i></i><b>${i + 1}. ${s[0]}</b><span>${s[1]}</span></div>`; }).join('')}</div>
      ${done ? `<button type="button" class="btn amb" data-run="${W.exists}">Open B-${W.exists}</button>` : (CAN.run ? `<button type="button" class="btn amb" data-pd-build ${blocked || !t.n ? 'disabled' : ''}>Build batch file</button>${blocked ? `<span style="margin-left:10px;font-size:12.5px;color:#F7D58A">${esc(blocked)} first</span>` : ''}` : '')}`;
    const M = D.main, pct = M.total ? Math.round(M.done / M.total * 100) : 0;
    $('main').innerHTML = `<b>${esc(M.label)} main run · ${esc(M.build)} → ${esc(M.pay)}</b><span>${M.done} of ${M.total} compliance calls verified · after ${esc(M.build.replace(/^\w+ /, ''))} they go into the ${esc(M.next_build)} batch</span><div class="minibar"><i style="width:${pct}%"></i></div>`;
    const needs = [];
    if (nr) needs.push(['r', '!', `${nr} possible duplicate${nr > 1 ? 's need' : ' needs'} a reason`, 'Paid before for the same month', 'batch']);
    if (no) needs.push(['a', '$', `${no} deduction${no > 1 ? 's' : ''} waiting for your OK`, 'Nothing comes off a paycheck without it', 'batch']);
    if (D.held.length) needs.push(['a', 'H', `${D.held.length} held line${D.held.length > 1 ? 's' : ''} · override or leave held`, 'Call done, but something else stops pay', 'batch']);
    if (decide()) needs.push(['r', '?', `${decide()} overpayment${decide() > 1 ? 's' : ''} to settle`, 'Deduct, ask back or write off', 'issues']);
    if (setupOpen()) needs.push(['b', '+', `${setupOpen()} caregiver${setupOpen() > 1 ? 's' : ''} to set up in Payroll Relief`, 'Assigned to a client · needed before their first pay', 'cgs:setup']);
    if (stubsMissing()) needs.push(['b', String(stubsMissing()), `${stubsMissing()} pay stub${stubsMissing() > 1 ? 's' : ''} missing`, 'Import them from the batch', 'runs']);
    $('needs').innerHTML = needs.length ? needs.map(n => `<button type="button" data-go="${n[4]}"><span class="gi ${n[0]}">${esc(n[1])}</span><span><b>${esc(n[2])}</b><span>${esc(n[3])}</span></span><em>›</em></button>`).join('') : '<div class="clear">Nothing needs you right now.</div>';
    const io = openIssues().length;
    const V = [['batch', 'This week\'s batch', esc(W.build) + ' · ' + (W.kind === 'main' ? 'main run' : 'catch-up'), nr + no + D.held.length ? `<span class="c r">${nr + no + D.held.length}</span>` : ''], ['runs', 'Batches', 'Runs · Payroll Relief match', ''], ['issues', 'Duplicates & owed', 'Paid twice, owed back, top-ups', io ? `<span class="c r">${io}</span>` : ''], ['periods', 'Pay periods & cost', 'Paid vs billed', ''], ['cgs', 'Caregivers', 'Pay history · stubs · setup', setupOpen() ? `<span class="c a">${setupOpen()}</span>` : '']];
    $('views').innerHTML = V.map(v => `<button type="button" role="tab" aria-selected="${S.view === v[0]}" class="${S.view === v[0] ? 'on' : ''}" data-v="${v[0]}"><b>${v[1]} ${v[3]}</b><small>${v[2]}</small></button>`).join('');
  }
  const who = (cg, cl, prog) => `<div class="who"><b>${esc(cg)}</b><span>${cl ? 'for ' + esc(cl) : ''} ${prog ? `<em class="prog ${esc(prog)}">${esc(prog)}</em>` : ''}</span></div>`;

  // ---------- this week's batch ----------
  function vBatch() {
    if (D.week.exists) { $('view').innerHTML = `<div class="card"><div class="empty"><b>This week's batch is built (B-${D.week.exists}).</b>Anything that becomes ready now goes into next Wednesday's batch. <br><br><button type="button" class="btn pri" data-run="${D.week.exists}">Open B-${D.week.exists}</button></div></div>`; return; }
    const dups = D.ready.filter(l => l.dup), ready = D.ready.filter(l => !l.dup), t = tot(), nr = needReason(), no = needOk();
    const row = l => {
      const d = l.dup, reasonBox = d ? `<div class="box ${d.reason ? 'ok' : ''}">${d.reason ? `<b>Reason: ${esc(d.reason)}</b><span>· stays flagged in Duplicates &amp; owed</span>${CAN.edit ? `<button type="button" class="btn sm" data-unreason="${l.id}">Change</button>` : ''}` : `<b>${d.sev === 'exact' ? 'Possible duplicate' : 'Second payment this month'}</b><span>Already paid: ${esc(d.prior)}</span>${CAN.edit ? `<select aria-label="Reason" data-reason="${l.id}"><option value="">Pick a reason…</option>${D.reasons.map(r => `<option>${esc(r)}</option>`).join('')}</select><button type="button" class="btn sm" data-takeout="${l.id}">Take out of batch</button>` : ''}`}</div>` : '';
      const dd = l.deds.map(x => `<div class="box ${x.status === 'approved' ? 'ok' : x.status === 'declined' ? '' : 'ded'}">${x.status === 'proposed' ? `<b>Deduct ${hrs(x.hours)} h (${money(x.amount)})?</b><span>${esc(x.why)}</span>${CAN.edit ? `<button type="button" class="btn sm amb" data-ded="${x.id}:approved">Approve</button><button type="button" class="btn sm" data-ded="${x.id}:declined">Not this time</button>` : ''}` : x.status === 'approved' ? `<b>Deduction approved</b><span>${hrs(x.hours)} h off this pay</span>${CAN.edit ? `<button type="button" class="btn sm" data-ded="${x.id}:proposed">Undo</button>` : ''}` : `<b style="color:var(--muted)">Not deducted this time</b><span>Balance stays open</span>${CAN.edit ? `<button type="button" class="btn sm" data-ded="${x.id}:proposed">Undo</button>` : ''}`}</div>`).join('');
      const cap = l.cap ? `<span class="adj">paying ${hrs(l.cap)} h (auth)</span>` : l.over_ok ? '<span class="ovr" style="margin:2px 0 0;display:inline-block">all hours approved</span>' : '';
      return `<tr class="${d ? (d.sev === 'other' ? 'dup dup2' : 'dup') : ''}">
        <td>${who(l.cg, l.cl, l.prog)}${l.ovr ? `<span class="ovr">Override · ${esc(l.ovr)}</span>` : ''}${reasonBox}${dd}</td>
        <td><b>${esc(l.per)}</b></td>
        <td><span class="typ ${l.type}">${TYPES[l.type] || l.type}</span><span class="sub">${esc(l.note)}</span></td>
        <td class="r num" title="${hm(l.base)} (h:mm)">${hrs(l.base)}${cap}${l.ded ? `<span class="adj">−${hrs(l.ded)} h owed</span>` : ''}</td>
        <td class="r num"><b>${money(l.pay)}</b><span class="sub">${l.type === 'top' ? 'difference only' : money(l.rate) + ' / h'}</span></td>
        <td class="r">${d ? `<span class="pill ${SEV[d.sev][1]}">${SEV[d.sev][0]}</span>` : l.cap && CAN.edit ? `<button type="button" class="btn sm" data-allhours="${l.id}">Pay all ${hrs(l.base)} h</button>` : '<span class="pill p-good">Ready</span>'}</td></tr>`;
    };
    const gh = (c, t2, n, s) => `<tr class="grp"><td colspan="6"><i style="background:${c}"></i>${t2}<span>${n} · ${s}</span></td></tr>`;
    const blocked = nr ? nr + ' possible duplicate' + (nr > 1 ? 's need' : ' needs') + ' a reason' : no ? no + ' deduction' + (no > 1 ? 's need' : ' needs') + ' your OK' : '';
    const held = D.held.map(h => `<tr class="blk"><td>${who(h.cg, h.cl, h.prog)}</td><td><b>${esc(h.per)}</b></td><td colspan="2"><b style="color:var(--warn)">${esc(h.hold.why)}</b><span class="sub">${esc(h.note)}${h.base ? ' · ' + hrs(h.base) + ' h' : ''}</span></td><td class="r num">${h.pay ? money(h.pay) : '<span class="muted">—</span>'}</td><td class="r">${CAN.edit ? (h.hold.kind === 'manual' ? `<button type="button" class="btn sm" data-release="${h.id}">Release hold</button>` : `<button type="button" class="btn sm" data-ovr="${h.id}">Override</button>`) : ''}</td></tr>`).join('');
    $('view').innerHTML = `<div class="card listcard"><div class="tw"><table>
      <thead><tr><th>Caregiver · client</th><th>Month worked</th><th>Why it's in this batch</th><th class="r">Hours</th><th class="r">Pay</th><th class="r">Check</th></tr></thead><tbody>
      ${dups.length ? gh('#BC443B', 'Paid before for the same month', dups.length, 'a reason is required, nothing is blocked') + dups.map(row).join('') : ''}
      ${gh('#2BA88F', 'Ready', ready.length, 'compliance call verified, authorization covers the month')}
      ${ready.length ? ready.map(row).join('') : '<tr><td colspan="6" class="empty"><b>Nothing ready yet.</b>Lines show here as compliance calls are verified.</td></tr>'}
      ${D.held.length ? gh('#6ECED9', 'Held · call is done but something else stops pay', D.held.length, 'an admin can override with a reason') + held : ''}
      ${D.waiting.length ? gh('#C9D5D0', 'Waiting on the compliance call', D.waiting.length, 'goes into the Wednesday batch after it\'s verified') + D.waiting.map(w => `<tr class="wait"><td>${who(w.cg, w.cl, w.prog)}</td><td>${esc(w.per)}</td><td colspan="3">${esc(w.why)}</td><td class="r"><span class="pill p-mute">Waiting</span></td></tr>`).join('') : ''}
      </tbody></table></div>
      <div class="foot"><span><b>${t.n} lines</b> · ${hrs(t.h)} h · <b>${money(t.g)}</b></span><span>${blocked ? `<b style="color:var(--crit)">${esc(blocked)}</b> first` : t.n ? 'Every line is checked' : ''}</span>${CAN.run ? `<button type="button" class="btn pri" data-pd-build ${blocked || !t.n ? 'disabled' : ''}>Build batch file for Payroll Relief</button>` : ''}</div></div>`;
  }

  // ---------- batches ----------
  function vRuns() {
    const B = D.batches;
    $('view').innerHTML = `<div class="card listcard"><div class="tw"><table>
      <thead><tr><th>Batch</th><th>Built · pays</th><th>Months worked</th><th class="r">Lines</th><th class="r">Hours</th><th class="r">Gross</th><th>Steps</th><th>Payroll Relief match</th><th>Stubs</th></tr></thead><tbody>
      ${B.length ? B.map(b => { const m = b.match; let mt = '<span class="pill p-mute">Not imported yet</span>'; if (m) { const bad = (m.diff || []).length + (m.missing || []).length + (m.extra || []).length; mt = bad ? `<span class="pill p-crit">${bad} to check</span>` : `<span class="pill p-good">All ${m.ok} matched</span>`; }
        const cur = b.steps.findIndex(s => !s);
        return `<tr class="row" data-run="${b.id}"><td><b>${b.label}</b><span class="sub">${b.kind === 'main' ? 'Main run' : 'Catch-up'}</span></td><td>${esc(b.built)}<span class="sub">pays ${esc(b.pay)}</span></td><td>${esc(b.months || '—')}</td><td class="r num">${b.lines}</td><td class="r num">${hrs(b.hours)}</td><td class="r num"><b>${money(b.gross)}</b></td><td><div class="stepchips">${b.steps.map((s, i) => `<i class="${s ? 'd' : i === cur ? 'n' : ''}"></i>`).join('')}</div></td><td>${mt}</td><td><span class="pill ${b.stubs[0] < b.stubs[1] ? 'p-warn' : 'p-good'}">${b.stubs[0]} of ${b.stubs[1]}</span></td></tr>`; }).join('') : '<tr><td colspan="9" class="empty"><b>No batches built here yet.</b>Build this week\'s batch from the first tab. Earlier payroll runs show under Pay periods.</td></tr>'}
      </tbody></table></div><div class="foot"><span>Each batch's payroll register is imported from Payroll Relief and matched against what Serenity Cares built. Payments not in the batch, paid differently, or missing are flagged.</span></div></div>`;
  }

  // ---------- duplicates & owed ----------
  function vIssues() {
    const all = D.issues, f = S.iss;
    const sets = { open: openIssues(), dup: all.filter(i => i.k === 'dup'), owe: all.filter(i => i.k === 'owe'), due: all.filter(i => i.k === 'due'), done: all.filter(i => i.k === 'done' || (i.k === 'dup' && i.st === 'explained')) };
    const owed = sets.owe.reduce((s, i) => s + (+i.amount || 0), 0), due = sets.due.reduce((s, i) => s + (+i.amount || 0), 0);
    const actBtn = i => { if (!CAN.edit) return ''; if (i.st === 'reason') return '<button type="button" class="btn sm" data-v="batch">Open batch</button>'; if (i.st === 'ok') return '<button type="button" class="btn sm" data-v="batch">Approve in batch</button>'; if (i.ded && ['decide', 'deduct', 'repay'].includes(i.st)) return `<button type="button" class="btn sm ${i.st === 'decide' ? 'amb' : ''}" data-settle="${i.ded}">${i.st === 'repay' ? 'Update' : 'Settle'}</button>`; return ''; };
    const rows = sets[f];
    $('view').innerHTML = `<div class="filters"><div class="seg">${[['open', `Needs action (${sets.open.length})`], ['dup', 'Duplicates'], ['owe', `Owed back · ${money(owed, 0)}`], ['due', `Owed to caregivers · ${money(due, 0)}`], ['done', 'Resolved & written off']].map(s => `<button type="button" data-iss="${s[0]}" aria-pressed="${f === s[0]}">${s[1]}</button>`).join('')}</div></div>
      <div class="card listcard"><div class="tw"><table><thead><tr><th>Month</th><th>Caregiver</th><th>What happened</th><th class="r">Amount</th><th>Type</th><th>Status</th><th></th></tr></thead><tbody>
      ${rows.length ? rows.map(i => `<tr class="${['exact', 'outside', 'same', 'overpaid'].includes(i.sev) && !['explained', 'recovered', 'writeoff', 'cancelled'].includes(i.st) ? 'dup' : ''}"><td><b>${esc(i.per)}</b></td><td><a href="#" data-cg="${i.cg_id}" style="color:var(--ink);font-weight:700;text-decoration:none">${esc(i.cg)}</a></td><td style="white-space:normal;max-width:420px;font-size:12.5px">${esc(i.what)}</td><td class="r num"><b>${money(i.amount)}</b>${i.hours ? `<span class="sub">${hrs(i.hours)} h</span>` : ''}</td><td><span class="pill ${(SEV[i.sev] || ['', 'p-mute'])[1]}">${(SEV[i.sev] || [i.sev])[0]}</span></td><td><span class="pill ${(IST[i.st] || ['', 'p-mute'])[1]}">${(IST[i.st] || [i.st])[0]}</span><span class="sub" style="white-space:normal">${esc(i.note)}</span></td><td class="r">${actBtn(i)}</td></tr>`).join('') : '<tr><td colspan="7" class="empty"><b>Nothing here.</b></td></tr>'}
      </tbody></table></div><div class="foot"><span><b>Exact duplicate</b> = same month, client and hours. <b>Same client</b> = paid twice for that client, different hours. <b>Second client</b> is usually fine but still gets a reason. Deductions never happen without an OK.</span></div></div>`;
  }

  // ---------- pay periods & cost ----------
  const PROGS = ['DHS', 'MICH', 'DAAA'];
  function mSum(m, prog) { const ps = prog === 'all' ? PROGS : [prog]; const o = { h: 0, g: 0, ee: 0, er: 0, n: 0, taxed: 0, billed: 0 }; ps.forEach(p => { const x = m.paid[p]; if (x) { o.h += x.h; o.g += x.g; o.ee += x.ee; o.er += x.er; o.n += x.n; o.taxed += x.taxed; } o.billed += +(m.billed[p] || 0); }); return o; }
  function vPeriods() {
    const months = D.months.filter(m => m.pk < new Date().toISOString().slice(0, 7) || Object.keys(m.paid).length);
    let sel;
    if (S.month) sel = months.filter(m => m.pk === S.month);
    else sel = S.rng === 'all' ? months : months.slice(0, +S.rng);
    const M = sel.map(m => ({ m, x: mSum(m, S.prog) }));
    const cost = x => S.er ? x.g + x.er : x.g;
    const tC = M.reduce((s, r) => s + cost(r.x), 0), tB = M.reduce((s, r) => s + r.x.billed, 0), untaxed = M.reduce((s, r) => s + (r.x.n - r.x.taxed), 0);
    const k = v => '$' + (v >= 1e6 ? (v / 1e6).toFixed(2) + 'M' : Math.round(v / 1000) + 'k');
    const C = M.slice().reverse(), n = C.length || 1, W = Math.max(900, n * 78 + 60), H = 260, L = 48, B = 28, T = 22;
    const top = Math.max(1, ...C.map(r => Math.max(r.x.billed, cost(r.x)))), step = top > 200000 ? 100000 : top > 40000 ? 50000 : 10000, nice = Math.ceil(top / step) * step;
    const y = v => T + (H - T - B) * (1 - v / nice), bw = (W - L - 10) / n, w = Math.min(26, bw * .32);
    let svg = `<svg id="pdChart" viewBox="0 0 ${W} ${H}" style="width:100%;max-width:${W}px;height:auto" role="img" aria-label="Payroll cost and billed by month">`;
    for (let v = 0; v <= nice; v += step) svg += `<line x1="${L}" x2="${W - 6}" y1="${y(v)}" y2="${y(v)}" stroke="#E3EAE6"/><text x="${L - 8}" y="${y(v) + 4}" text-anchor="end">${k(v)}</text>`;
    C.forEach(({ m, x }, i) => { const cx = L + i * bw + bw / 2, c = cost(x), tip = `${m.label}|Payroll cost ${money(c, 0)}${S.er ? ' (with employer taxes)' : ''}|Billed ${money(x.billed, 0)} · difference ${money(x.billed - c, 0)}`;
      svg += `<rect data-tip="${esc(tip)}" x="${cx - w - 2}" y="${y(c)}" width="${w}" height="${Math.max(0, y(0) - y(c))}" rx="4" fill="#7FB5A6"/><rect data-tip="${esc(tip)}" x="${cx + 2}" y="${y(x.billed)}" width="${w}" height="${Math.max(0, y(0) - y(x.billed))}" rx="4" fill="#C94A9A"/>`;
      if (n <= 6) svg += `<text x="${cx - w / 2 - 2}" y="${y(c) - 6}" text-anchor="middle" style="font-size:10.5px;fill:#54655F">${k(c)}</text><text x="${cx + w / 2 + 2}" y="${y(x.billed) - 6}" text-anchor="middle" style="font-size:10.5px;fill:#122420;font-weight:700">${k(x.billed)}</text>`;
      svg += `<text x="${cx}" y="${H - 8}" text-anchor="middle">${esc(m.label)}</text>`; });
    svg += '</svg>';
    const rng = [['1', 'Last month'], ['3', '3 months'], ['6', '6 months'], ['12', '12 months'], ['all', 'All']], progs = [['all', 'All programs'], ['DHS', 'DHS'], ['MICH', 'MICH / ICO'], ['DAAA', 'DAAA']];
    $('view').innerHTML = `<div class="filters"><div class="seg">${rng.map(r => `<button type="button" data-rng="${r[0]}" aria-pressed="${!S.month && S.rng === r[0]}">${r[1]}</button>`).join('')}</div>
      <select class="sel" data-pd="month" aria-label="Pick a month"><option value="">Pick a month…</option>${months.map(m => `<option value="${m.pk}" ${S.month === m.pk ? 'selected' : ''}>${esc(m.label)}</option>`).join('')}</select>
      <div class="seg">${progs.map(r => `<button type="button" data-prg="${r[0]}" aria-pressed="${S.prog === r[0]}">${r[1]}</button>`).join('')}</div></div>
      <section class="card chartcard"><div class="hd2"><div class="big3"><div><span>Payroll cost</span><b>${money(tC, 0)}</b>${S.er && untaxed ? `<small>employer taxes on ${M.reduce((s, r) => s + r.x.taxed, 0)} of ${M.reduce((s, r) => s + r.x.n, 0)} payments</small>` : ''}</div><div><span>Billed</span><b>${money(tB, 0)}</b></div><div><span>Difference</span><b style="color:${tB - tC >= 0 ? 'var(--good)' : 'var(--crit)'}">${money(tB - tC, 0)}</b></div></div>
        <button type="button" class="sw" role="switch" aria-checked="${S.er}" data-er><i></i>Include employer taxes</button></div>
        <div class="lg"><span><i style="background:#7FB5A6"></i>Payroll cost</span><span><i style="background:#C94A9A"></i>Billed</span></div><div class="chartwrap">${M.length ? svg : '<div class="empty"><b>No payroll for this period yet.</b></div>'}</div></section>
      ${S.month ? '<div data-pd="mb"></div>' : ''}
      <div class="card listcard"><div class="tw"><table><thead><tr><th>Month worked</th><th class="r">Hours</th><th class="r">Payroll cost</th><th class="r">Billed</th><th class="r">Difference</th><th>Status</th></tr></thead><tbody>
      ${M.map(({ m, x }) => { const c = cost(x); return `<tr class="row" data-month="${m.pk}"><td><b>${esc(m.label)}</b><span class="sub">${x.n} payments</span></td><td class="r num">${hrs(x.h)}</td><td class="r num"><b>${money(c, 0)}</b>${S.er ? `<span class="sub">${money(x.g, 0)} paid + ${x.taxed ? money(x.er, 0) + ' taxes' : 'taxes after register import'}</span>` : ''}</td><td class="r num">${money(x.billed, 0)}</td><td class="r num" style="color:${x.billed - c >= 0 ? 'var(--good)' : 'var(--crit)'};font-weight:700">${money(x.billed - c, 0)}</td><td>${m.open ? `<span class="pill p-warn">${m.open} still to pay</span>` : '<span class="pill p-good">All paid</span>'}</td></tr>`; }).join('') || '<tr><td colspan="6" class="empty"><b>Nothing in this period.</b></td></tr>'}
      </tbody></table></div><div class="foot"><span>Click a month to see every batch that paid it. Payroll cost comes from the Payroll Relief register; billed comes from Billing &amp; Claims for the same month.</span></div></div>`;
    if (S.month) loadMonth(S.month);
  }
  async function loadMonth(pk) {
    const box = $('mb'); if (!box) return;
    box.innerHTML = '<div class="card" style="padding:14px 18px;margin-bottom:14px;color:var(--faint)">Loading batches…</div>';
    try { const r = await fetch(U.month.replace('0000-00', pk), { headers: { Accept: 'application/json' } }); S.mb = await r.json(); } catch (e) { S.mb = []; }
    const bx = $('mb'); if (!bx) return;
    const ps = S.prog === 'all' ? PROGS : [S.prog];
    const rows = (S.mb || []).map(b => { const o = { n: 0, h: 0, g: 0, er: 0 }; ps.forEach(p => { const x = b.prog[p]; if (x) { o.n += x.n; o.h += x.h; o.g += x.g; o.er += x.er; } }); return { b, o }; }).filter(r => r.o.n);
    bx.innerHTML = `<div class="card listcard" style="margin-bottom:14px"><div style="padding:14px 18px;border-bottom:1px solid var(--line)"><h2 style="font-size:16px">Batches that paid ${esc((D.months.find(m => m.pk === pk) || {}).label || pk)}</h2></div><div class="tw"><table><thead><tr><th>Batch</th><th>Paid</th><th class="r">Payments</th><th class="r">Hours</th><th class="r">Paid (gross)</th><th class="r">Employer taxes</th><th class="r">Batch cost</th></tr></thead><tbody>
      ${rows.length ? rows.map(({ b, o }) => `<tr class="${b.id ? 'row' : ''}" ${b.id ? `data-run="${b.id}"` : ''}><td><b>${esc(b.label)}</b>${b.kind ? `<span class="sub">${b.kind === 'main' ? 'Main run' : 'Catch-up'}</span>` : ''}</td><td>${esc(b.pay || '—')}</td><td class="r num">${o.n}</td><td class="r num">${hrs(o.h)}</td><td class="r num">${money(o.g)}</td><td class="r num">${o.er ? money(o.er) : '—'}</td><td class="r num"><b>${money(o.g + o.er)}</b></td></tr>`).join('') + (rows.length > 1 ? `<tr><td colspan="2"><b>Total</b></td><td class="r num"><b>${rows.reduce((s, r) => s + r.o.n, 0)}</b></td><td class="r num"><b>${hrs(rows.reduce((s, r) => s + r.o.h, 0))}</b></td><td class="r num"><b>${money(rows.reduce((s, r) => s + r.o.g, 0))}</b></td><td class="r num"><b>${money(rows.reduce((s, r) => s + r.o.er, 0))}</b></td><td class="r num"><b>${money(rows.reduce((s, r) => s + r.o.g + r.o.er, 0))}</b></td></tr>` : '') : '<tr><td colspan="7" class="empty"><b>No payments for this month yet.</b></td></tr>'}
      </tbody></table></div></div>`;
  }

  // ---------- caregivers ----------
  function vCgs() {
    const segs = `<div class="seg"><button type="button" data-cgf="all" aria-pressed="${S.cgf === 'all'}">All caregivers</button><button type="button" data-cgf="setup" aria-pressed="${S.cgf === 'setup'}">Payroll Relief setup${setupOpen() ? ' (' + setupOpen() + ')' : ''}</button></div>`;
    if (S.cgf === 'setup') {
      $('view').innerHTML = `<div class="filters">${segs}<span class="rnote">Starts when a caregiver is assigned to a client and has never been paid</span></div>
        <div class="card listcard"><div class="tw"><table><thead><tr><th>Caregiver</th><th>Assigned</th><th>Setup</th><th>Status</th><th></th></tr></thead><tbody>
        ${D.setup.length ? D.setup.map(x => `<tr><td>${who(x.cg, x.cl, '')}</td><td>${esc(x.since)}</td><td><div class="stepchips">${x.steps.map(s => `<i class="${s ? 'd' : ''}"></i>`).join('')}</div><span class="sub">${x.steps.filter(Boolean).length} of 3${x.agent ? ' · agent asked ' + esc(x.agent) : ''}</span></td><td>${x.done ? '<span class="pill p-good">Set up</span>' : '<span class="pill p-warn">Pay held until done</span>'}</td><td class="r">${CAN.edit ? `<button type="button" class="btn sm ${x.done ? '' : 'pri'}" data-setup="${x.id}">${x.done ? 'View' : 'Open setup'}</button>` : ''}</td></tr>`).join('') : '<tr><td colspan="5" class="empty"><b>No one to set up.</b>New caregivers show here when they are assigned to a client.</td></tr>'}
        </tbody></table></div><div class="foot"><span>Payroll Relief has no API, so the employee is added there by the payroll agent (browser) or a person, then each step is checked off here.</span></div></div>`;
      return;
    }
    const q = S.q.toLowerCase(), rows = D.caregivers.filter(c => !q || (c.cg + ' ' + c.emp).toLowerCase().includes(q));
    $('view').innerHTML = `<div class="filters">${segs}<label class="search"><input data-pd="q" placeholder="Search by name or employee #" value="${esc(S.q)}" aria-label="Search caregivers"></label><span class="rnote">${rows.length} caregivers · open one for every pay and stub</span></div>
      <div class="card listcard"><div class="tw"><table><thead><tr><th>Caregiver</th><th class="r">Emp #</th><th class="r">Payments</th><th class="r">Months</th><th class="r">Hours</th><th class="r">Gross</th><th class="r">Flagged</th><th class="r">Balance</th></tr></thead><tbody>
      ${rows.length ? rows.slice(0, 300).map(c => `<tr class="row" data-cg="${c.id}"><td><b>${esc(c.cg)}</b>${c.active ? '' : '<span class="sub">no active client</span>'}</td><td class="r num">${esc(c.emp)}</td><td class="r num">${c.pay}</td><td class="r num">${c.months}</td><td class="r num">${hrs(c.h)}</td><td class="r num"><b>${money(c.g)}</b></td><td class="r">${c.fl ? `<span class="pill p-crit">${c.fl}</span>` : '<span class="muted">0</span>'}</td><td class="r">${c.owe ? `<span class="bal owe">owes ${money(c.owe)}</span>` : c.due ? `<span class="bal due">due ${money(c.due)}</span>` : '<span class="muted">—</span>'}</td></tr>`).join('') : '<tr><td colspan="8" class="empty"><b>No caregiver matches.</b></td></tr>'}
      </tbody></table></div></div>`;
    const qi = $('q'); if (qi) qi.addEventListener('input', e => { S.q = e.target.value; const p = e.target.selectionStart; vCgs(); const n = $('q'); n.focus(); n.setSelectionRange(p, p); });
  }

  function render() { header(); ({ batch: vBatch, runs: vRuns, issues: vIssues, periods: vPeriods, cgs: vCgs })[S.view](); }

  // ---------- drawers ----------
  function openDr(t, s, body, foot) { $('dT').textContent = t; $('dS').innerHTML = s; $('dB').innerHTML = body; $('dF').innerHTML = foot || '<button type="button" class="btn" data-pd-close>Close</button>'; document.body.classList.add('pd-open'); root.classList.add('pd-open'); }
  function closeDr() { document.body.classList.remove('pd-open'); root.classList.remove('pd-open'); S.cg = null; S.compose = false; }
  const findLine = id => D.ready.concat(D.held).find(l => l.id === id);

  function drBuild() {
    const t = tot(), flagged = D.ready.filter(l => l.dup), ded = D.ready.filter(l => l.ded), ovr = D.ready.filter(l => l.ovr);
    openDr('Build this week\'s batch', `${esc(D.week.build)} → pays ${esc(D.week.pay)} · ${D.week.kind === 'main' ? esc(D.week.main_label) + ' main run' : 'catch-up'}`, `
      <div class="kvs"><div><span>Lines</span><b>${t.n}</b></div><div><span>Hours</span><b>${hrs(t.h)}</b></div><div><span>Gross</span><b>${money(t.g, 0)}</b></div></div>
      <div class="note inf">Serenity Cares makes the Payroll Relief timesheet file. <b>This does not pay anyone.</b> Payroll is submitted in Payroll Relief and ProACTS approves it there. The lines lock so they can't be batched twice.</div>
      ${flagged.length ? `<div class="note crit"><b>Going out flagged:</b> ${flagged.map(l => esc(l.cg) + ' (' + esc(l.dup.reason) + ')').join(', ')}.</div>` : ''}
      ${ovr.length ? `<div class="note warn"><b>Admin overrides:</b> ${ovr.map(l => esc(l.cg) + ' (' + esc(l.ovr) + ')').join(', ')}.</div>` : ''}
      ${ded.length ? `<div class="note warn"><b>Approved deductions:</b> ${ded.map(l => esc(l.cg) + ' −' + hrs(l.ded) + ' h').join(', ')}.</div>` : ''}
      <h4>What happens next</h4>
      <ol class="vsteps"><li class="n"><i>1</i><div>Build the file (this step)</div></li><li><i>2</i><div>Upload it in Payroll Relief<small>Payroll Entry → Additional (or Current for the main run) → Excel timesheet</small></div></li><li><i>3</i><div>ProACTS approves</div></li><li><i>4</i><div>Import the payroll register here<small>Paid lines are marked paid; anything different or missing is flagged</small></div></li><li><i>5</i><div>Import pay stubs<small>Saved to each caregiver chart and the caregiver app</small></div></li></ol>`,
      `<button type="button" class="btn" data-pd-close>Cancel</button><button type="button" class="btn pri" data-pd-buildgo>Build file</button>`);
  }
  function drOvr(id) {
    const l = findLine(id); if (!l) return;
    openDr('Override hold · ' + l.cg, `${esc(l.per)} · ${esc(l.cl)} · ${hrs(l.base)} h · ${money(l.pay)}`, `
      <div class="note warn"><b>Held because:</b> ${esc(l.hold.why)}</div>
      <label class="fld">Reason<select data-pd="ovrR">${D.overrides.map(r => `<option>${esc(r)}</option>`).join('')}</select></label>
      <label class="fld">Note<input data-pd="ovrN" maxlength="150" placeholder="e.g. Case coordinator confirmed renewal by phone Sep 25"></label>
      <div class="note inf">The line joins this batch with an "Override" tag. Your name and the time are saved to the payroll audit log.</div>`,
      `<button type="button" class="btn" data-pd-close>Cancel</button><button type="button" class="btn amb" data-ovrgo="${id}">Override and add to batch</button>`);
  }
  async function drRun(id) {
    const b = D.batches.find(x => x.id === id);
    if (!b) { toast('That batch isn\'t available.'); return; }
    openDr(`${b.label} · ${b.kind === 'main' ? 'Main run' : 'Catch-up'}`, `Built ${esc(b.built)} · pays ${esc(b.pay)} · months worked: ${esc(b.months || '—')}`, '<div class="muted">Loading lines…</div>', '');
    let lines = [];
    try { const r = await fetch(url('batch', id), { headers: { Accept: 'application/json' } }); lines = (await r.json()).lines || []; } catch (e) {}
    const m = b.match, st = b.steps;
    const probs = m ? [...(m.diff || []).map(x => `${esc(x.cg)}: sent ${money(x.sent)}, paid ${money(x.paid)}`), ...(m.missing || []).map(x => `${esc(x.cg)}: not in the register · back in next week's batch`), ...(m.extra || []).map(x => `${esc(x.name)}: paid ${money(x.gross)} but not in this batch`)] : [];
    openDr(`${b.label} · ${b.kind === 'main' ? 'Main run' : 'Catch-up'}`, `Built ${esc(b.built)} · pays ${esc(b.pay)} · months worked: ${esc(b.months || '—')}`, `
      <div class="kvs"><div><span>Lines</span><b>${b.lines}</b></div><div><span>Gross</span><b>${money(b.gross, 0)}</b></div><div><span>Employer taxes</span><b>${b.er !== null ? money(b.er, 0) : '—'}</b></div></div>
      ${probs.length ? `<div class="note crit"><b>From the register:</b><br>${probs.join('<br>')}<br>Short payments became top-ups in the next batch; overpayments are in Duplicates &amp; owed.</div>` : m ? '<div class="note good">Every line matched the Payroll Relief register.</div>' : ''}
      <h4>Steps</h4>
      <ol class="vsteps">
        <li class="d"><i>✓</i><div>Batch file built<small>${esc(b.built)}</small></div>${b.file ? `<a class="btn sm" href="${url('file', id)}">Download file</a>` : ''}</li>
        <li class="${st[1] ? 'd' : 'n'}"><i>${st[1] ? '✓' : 2}</i><div>Uploaded to Payroll Relief<small>Check this off after you upload the file</small></div>${CAN.run ? `<button type="button" class="btn sm" data-step="${id}:uploaded">${st[1] ? 'Undo' : 'Mark uploaded'}</button>` : ''}</li>
        <li class="${st[2] ? 'd' : st[1] ? 'n' : ''}"><i>${st[2] ? '✓' : 3}</i><div>ProACTS approved<small>They approve it in Payroll Relief</small></div>${CAN.run ? `<button type="button" class="btn sm" data-step="${id}:approved">${st[2] ? 'Undo' : 'Mark approved'}</button>` : ''}</li>
        <li class="${st[3] ? 'd' : st[2] ? 'n' : ''}"><i>${st[3] ? '✓' : 4}</i><div>Payroll register imported<small>Payroll Relief → Reports → Payroll Register → Excel/CSV</small></div>${CAN.run ? `<label class="btn sm" style="cursor:pointer">${st[3] ? 'Import again' : 'Import register'}<input type="file" accept=".csv,.xlsx,.xls,.txt" hidden data-register="${id}" ${st[3] ? 'data-again="1"' : ''}></label>` : ''}</li>
        <li class="${st[4] ? 'd' : st[3] ? 'n' : ''}"><i>${st[4] ? '✓' : 5}</i><div>Pay stubs saved (${b.stubs[0]} of ${b.stubs[1]})<small>PDFs named with the caregiver's name (or L + line id)</small></div>${CAN.run ? `<label class="btn sm" style="cursor:pointer">Import stubs<input type="file" accept=".pdf,.png,.jpg,.jpeg" multiple hidden data-stubs="${id}"></label>` : ''}</li>
      </ol>
      <h4>Lines</h4>
      <div class="tw"><table class="mini"><thead><tr><th>Caregiver · client</th><th>Month</th><th class="r">Hours</th><th class="r">Gross</th><th class="r">Net</th><th>Register</th><th>Stub</th></tr></thead><tbody>
      ${lines.map(l => `<tr><td><b>${esc(l.cg)}</b><span class="sub">${esc(l.cl)}${l.dup ? ' · <span style="color:var(--crit)">' + esc((SEV[l.dup] || [l.dup])[0]) + '</span>' : ''}</span></td><td>${esc(l.per)}</td><td class="r num">${hrs(l.hours)}</td><td class="r num">${money(l.gross)}</td><td class="r num">${l.net !== null ? money(l.net) : '—'}</td><td>${l.reg ? `<span class="pill ${l.reg === 'matched' ? 'p-good' : l.reg === 'extra' ? 'p-dup' : 'p-crit'}">${esc(l.reg)}</span>` : '<span class="muted">—</span>'}</td><td>${l.stub ? `<a href="${esc(l.stub_url)}" class="pill p-good" style="text-decoration:none">Saved</a>` : (CAN.run ? `<label class="pill p-warn" style="cursor:pointer">Upload<input type="file" hidden accept=".pdf,.png,.jpg,.jpeg" data-stub="${l.id}" data-batch="${id}"></label>` : '<span class="pill p-warn">Missing</span>')}</td></tr>`).join('')}
      </tbody></table></div>`,
      `<button type="button" class="btn" data-pd-close>Close</button>${!st[1] && !st[3] && CAN.run ? `<button type="button" class="btn" data-undo="${id}">Undo batch</button>` : ''}${b.file ? `<a class="btn pri" href="${url('file', id)}">Download file</a>` : ''}`);
  }
  function drSettle(id) {
    const i = D.issues.find(x => x.ded === id); if (!i) return;
    openDr('Settle · ' + i.cg, `${esc(i.per)} · ${money(i.amount)} owed back`, `
      <div class="note warn">${esc(i.what)}</div>
      <label class="fld">Note (optional)<input data-pd="setN" maxlength="300"></label>
      <ol class="vsteps"><li><i>1</i><div>Deduct from pay<small>Proposed on their next batch line. You approve it there each time.</small></div></li><li><i>2</i><div>Ask for it back<small>Check or transfer. Someone marks it repaid when it arrives.</small></div></li><li><i>3</i><div>Write it off<small>Recorded as a loss.</small></div></li></ol>`,
      `<button type="button" class="btn" data-pd-close>Cancel</button>${i.st === 'repay' ? `<button type="button" class="btn pri" data-settlego="${id}:repaid">Mark repaid</button>` : ''}<button type="button" class="btn" data-settlego="${id}:writeoff">Write off</button>${i.st !== 'repay' ? `<button type="button" class="btn" data-settlego="${id}:askback">Ask for it back</button>` : ''}${i.st !== 'deduct' ? `<button type="button" class="btn amb" data-settlego="${id}:propose">Deduct from pay</button>` : ''}`);
  }
  function drSetup(id) {
    const x = D.setup.find(s => s.id === id); if (!x) return;
    const keys = ['employee', 'w4', 'dd'];
    openDr('Set up in Payroll Relief · ' + x.cg, `Assigned ${esc(x.since)} · client ${esc(x.cl)}`, `
      <div class="note inf">Payroll Relief has no API, so the system can't create the employee by itself. It opens this setup when the caregiver is assigned; the payroll agent (working in the browser) or a person adds them in Payroll Relief, then checks each step off here. Pay stays held until all three are checked.</div>
      <div class="chk3">${D.steps.map((s, k) => `<label><input type="checkbox" class="cb" data-sstep="${id}:${keys[k]}" ${x.steps[k] ? 'checked' : ''}><span>${esc(s)}${k === 2 && x.dd4 ? ` <span class="sub">account ···${esc(x.dd4)}</span>` : ''}</span></label>`).join('')}</div>
      ${x.agent ? `<div class="note good">Payroll agent asked on ${esc(x.agent)}.</div>` : ''}`,
      `<button type="button" class="btn" data-pd-close>Close</button>${x.done ? '' : `<button type="button" class="btn" data-sagent="${id}">Ask the payroll agent</button><button type="button" class="btn pri" data-sdone="${id}" ${x.steps.every(Boolean) ? '' : 'disabled'}>Mark set up</button>`}`);
  }
  async function drCg(id, keep) {
    S.cg = id; if (!keep) { S.sel = new Set(); S.open = null; S.compose = false; }
    const c = D.caregivers.find(x => x.id === id) || { id, cg: 'Caregiver', emp: id, pay: 0, months: 0, h: 0, g: 0, owe: 0, due: 0, fl: 0 };
    if (!keep || !S.pays.length) {
      openDr(c.cg, 'Loading pay history…', '<div class="muted">Loading…</div>', '');
      try { const r = await fetch(url('cg', id), { headers: { Accept: 'application/json' } }); const j = await r.json(); S.pays = j.pays || []; S.email = j.email || ''; } catch (e) { S.pays = []; }
      if (S.cg !== id) return;
    }
    const P = S.pays, n = S.sel.size;
    if (S.compose) {
      const picked = P.filter(p => S.sel.has(p.id));
      const first = (c.cg || '').split(' ')[0];
      openDr('Email pay stubs · ' + c.cg, `${picked.length} stub${picked.length === 1 ? '' : 's'} attached`, `
        <label class="fld">To<input data-pd="mTo" type="email" value="${esc(S.email)}"></label>
        <label class="fld">Template<select data-pd="mTpl"><option value="req">Pay stubs you asked for</option><option value="inc">Proof of income</option></select></label>
        <label class="fld">Subject<input data-pd="mSub" value="Your pay stubs from Supportive Solutions Home Care"></label>
        <label class="fld">Message<textarea data-pd="mBody">Hi ${esc(first)},

As you asked, your pay ${picked.length === 1 ? 'stub' : 'stubs'} for ${esc(picked.map(p => p.per + (p.date ? ' (paid ' + p.date + ')' : '')).join(', '))} ${picked.length === 1 ? 'is' : 'are'} attached.

If anything looks wrong, reply to this email or call the office.

Supportive Solutions Home Care · Payroll</textarea></label>
        <div class="att">${picked.map(p => `<span>Stub · ${esc(p.per)} · ${esc(p.batch)}.pdf</span>`).join('')}</div>
        <div class="note inf">The email is logged on each pay record's history.</div>`,
        `<button type="button" class="btn" data-back>Back</button><button type="button" class="btn pri" data-send="${id}">Send email</button>`);
      return;
    }
    const rows = P.map(p => `<tr class="row ${S.sel.has(p.id) ? 'sel' : ''}" data-pay="${p.id}"><td><input type="checkbox" class="cb" data-selpay="${p.id}" ${S.sel.has(p.id) ? 'checked' : ''} ${p.stub ? '' : 'disabled'} aria-label="Select stub"></td><td>${esc(p.per)}<span class="sub">${esc(p.cl)}</span></td><td>${esc(p.batch)}<span class="sub">${esc(p.date || '—')}${p.method ? ' · ' + esc(p.method) : ''}</span></td><td class="r num">${hrs(p.hours)}</td><td class="r num">${money(p.gross)}</td><td class="r num"><b>${p.net !== null ? money(p.net) : '—'}</b></td><td>${p.stub ? '<span class="pill p-good">Saved</span>' : '<span class="pill p-warn">Missing</span>'}</td></tr>
      ${S.open === p.id ? `<tr><td colspan="7" style="padding:8px 0 12px">${p.stub ? `<div class="stub"><div style="display:flex;justify-content:space-between;gap:10px;margin-bottom:8px"><div><b style="font-family:var(--disp);font-size:15px">Pay stub · ${esc(p.per)}</b><span class="sub">${esc(p.batch)} · paid ${esc(p.date || '—')}${p.method ? ' · ' + esc(p.method) : ''}${p.emailed ? ' · emailed ' + esc(p.emailed) : ''}</span></div><a class="btn sm" href="${esc(p.stub_url)}">Open PDF</a></div><table style="width:100%"><tr><td>${hrs(p.hours)} h × ${money(p.rate)}</td><td>${money(p.gross)}</td></tr>${p.ee !== null ? `<tr><td>Employee taxes withheld</td><td>−${money(p.ee)}</td></tr>` : ''}<tr class="t"><td>Net pay</td><td>${p.net !== null ? money(p.net) : '—'}</td></tr>${p.er !== null ? `<tr><td class="muted">Employer taxes (not on the stub)</td><td class="muted">${money(p.er)}</td></tr>` : ''}</table></div>` : `<div class="note warn">This stub hasn't come back from Payroll Relief yet.${CAN.edit ? ` <label class="btn sm" style="cursor:pointer;margin-left:6px">Upload stub<input type="file" hidden accept=".pdf,.png,.jpg,.jpeg" data-stub="${p.id}"></label>` : ''}</div>`}</td></tr>` : ''}`).join('');
    openDr(c.cg, `Emp #${esc(c.emp)} · ${c.pay} payments across ${c.months} months${S.email ? ' · ' + esc(S.email) : ''}`, `
      <div class="kvs"><div><span>Hours paid</span><b>${hrs(c.h)}</b></div><div><span>Gross paid</span><b>${money(c.g, 0)}</b></div><div><span>Balance</span><b style="color:${c.owe ? 'var(--warn)' : c.due ? 'var(--brand2)' : 'inherit'}">${c.owe ? 'owes ' + money(c.owe, 0) : c.due ? 'due ' + money(c.due, 0) : '$0'}</b></div></div>
      ${c.fl ? `<div class="note crit">${c.fl} payment${c.fl > 1 ? 's' : ''} flagged as a possible duplicate. <a href="#" data-v="issues">See Duplicates &amp; owed</a></div>` : ''}
      <h4>Every pay · newest first · click one for its stub</h4>
      <div class="tw"><table class="mini"><thead><tr><th></th><th>Month</th><th>Batch · paid</th><th class="r">Hours</th><th class="r">Gross</th><th class="r">Net</th><th>Stub</th></tr></thead><tbody>${rows || '<tr><td colspan="7" class="empty"><b>No pays yet.</b></td></tr>'}</tbody></table></div>
      <div class="note inf">The same pays and stubs are on the caregiver chart's Pay tab, and caregivers see their stubs in the caregiver app.</div>`,
      `<a class="btn" href="${url('caregiverChart', id)}">Open caregiver chart</a><button type="button" class="btn pri" data-compose ${n ? '' : 'disabled'}>Email ${n ? n + ' ' : ''}stub${n === 1 ? '' : 's'}</button>`);
  }

  // ---------- events ----------
  root.addEventListener('click', async e => {
    const t = e.target;
    if (t.closest('[data-pd-close]') || t === $('scrim')) { closeDr(); return; }
    if (t.closest('[data-pd="info"]')) { const p = $('infopop'); p.hidden = !p.hidden; t.closest('[data-pd="info"]').setAttribute('aria-expanded', String(!p.hidden)); return; }
    if (!t.closest('[data-pd="infopop"]') && !$('infopop').hidden) { $('infopop').hidden = true; }
    const go = t.closest('[data-go]'); if (go) { const [v, f] = go.dataset.go.split(':'); S.view = v; if (f) S.cgf = f; render(); return; }
    const v = t.closest('[data-v]'); if (v) { e.preventDefault(); S.view = v.dataset.v; closeDr(); try { history.replaceState(null, '', '#' + S.view); } catch (x) {} render(); return; }
    const is = t.closest('[data-iss]'); if (is) { S.iss = is.dataset.iss; render(); return; }
    const rg = t.closest('[data-rng]'); if (rg) { S.rng = rg.dataset.rng; S.month = ''; render(); return; }
    const pg = t.closest('[data-prg]'); if (pg) { S.prog = pg.dataset.prg; render(); return; }
    if (t.closest('[data-er]')) { S.er = !S.er; render(); return; }
    const cf = t.closest('[data-cgf]'); if (cf) { S.cgf = cf.dataset.cgf; render(); return; }
    const mo = t.closest('[data-month]'); if (mo && !t.closest('a,button')) { S.month = mo.dataset.month; render(); window.scrollTo({ top: root.querySelector('.chartcard').getBoundingClientRect().top + window.scrollY - 80, behavior: 'smooth' }); return; }
    if (t.closest('[data-pd-build]')) { drBuild(); return; }
    const bg = t.closest('[data-pd-buildgo]'); if (bg) { const j = await act(U.build, {}, bg); if (j) { closeDr(); if (j.batch) { await reload(); drRun(j.batch); } } return; }
    const un = t.closest('[data-unreason]'); if (un) { await act(url('reason', un.dataset.unreason), { reason: null }, un); return; }
    const to = t.closest('[data-takeout]'); if (to) { await act(url('takeout', to.dataset.takeout), {}, to); return; }
    const rl = t.closest('[data-release]'); if (rl) { await act(url('release', rl.dataset.release), {}, rl); return; }
    const dd = t.closest('[data-ded]'); if (dd) { const [id, dec] = dd.dataset.ded.split(':'); await act(url('ded', id), { decision: dec }, dd); return; }
    const ah = t.closest('[data-allhours]'); if (ah) { await act(url('override', ah.dataset.allhours), { reason: 'Pay all hours (over authorization)' }, ah); return; }
    const ov = t.closest('[data-ovr]'); if (ov) { drOvr(+ov.dataset.ovr); return; }
    const og = t.closest('[data-ovrgo]'); if (og) { const j = await act(url('override', og.dataset.ovrgo), { reason: $('ovrR').value, note: $('ovrN').value }, og); if (j) closeDr(); return; }
    const run = t.closest('[data-run]'); if (run) { e.preventDefault(); drRun(+run.dataset.run); return; }
    const sp = t.closest('[data-step]'); if (sp) { const [id, s] = sp.dataset.step.split(':'); await act(url('step', id), { step: s }, sp, async () => { await reload(); drRun(+id); }); return; }
    const ud = t.closest('[data-undo]'); if (ud) { if (ud.dataset.sure !== '1') { ud.dataset.sure = '1'; ud.textContent = 'Click again to undo'; return; } const j = await act(url('undo', ud.dataset.undo), {}, ud); if (j) closeDr(); return; }
    const se = t.closest('[data-settle]'); if (se) { drSettle(+se.dataset.settle); return; }
    const sg = t.closest('[data-settlego]'); if (sg) { const [id, a] = sg.dataset.settlego.split(':'); const n = $('setN'); const j = await act(url('settle', id), { action: a, note: n ? n.value : null }, sg); if (j) closeDr(); return; }
    const su = t.closest('[data-setup]'); if (su) { drSetup(+su.dataset.setup); return; }
    const sd = t.closest('[data-sdone]'); if (sd) { const j = await act(url('setupDone', sd.dataset.sdone), {}, sd); if (j) closeDr(); return; }
    const sa = t.closest('[data-sagent]'); if (sa) { const id = +sa.dataset.sagent; await act(url('setupAgent', id), {}, sa, async () => { await reload(); drSetup(id); }); return; }
    const cg = t.closest('[data-cg]'); if (cg) { e.preventDefault(); drCg(+cg.dataset.cg); return; }
    if (t.closest('[data-compose]')) { S.compose = true; drCg(S.cg, true); return; }
    if (t.closest('[data-back]')) { S.compose = false; drCg(S.cg, true); return; }
    const sn = t.closest('[data-send]'); if (sn) { const j = await req(url('email', sn.dataset.send), { ids: [...S.sel], to: $('mTo').value, subject: $('mSub').value, body: $('mBody').value }); if (j) { toast(j.message); S.compose = false; S.sel = new Set(); S.pays = []; drCg(S.cg); } return; }
    const sl = t.closest('[data-selpay]'); if (sl) { const id = +sl.dataset.selpay; S.sel.has(id) ? S.sel.delete(id) : S.sel.add(id); drCg(S.cg, true); return; }
    if (t.closest('input,select,label,textarea,a')) return;
    const py = t.closest('[data-pay]'); if (py) { const id = +py.dataset.pay; S.open = S.open === id ? null : id; drCg(S.cg, true); return; }
  });
  root.addEventListener('change', async e => {
    const t = e.target;
    if (t.matches('[data-reason]') && t.value) { await act(url('reason', t.dataset.reason), { reason: t.value }, t); return; }
    if (t.matches('[data-pd="month"]')) { S.month = t.value; if (!S.month && S.rng === '1') S.rng = '6'; render(); return; }
    if (t.matches('[data-pd="mTpl"]')) { const c = D.caregivers.find(x => x.id === S.cg) || { cg: '' }; const first = (c.cg || '').split(' ')[0]; const picked = S.pays.filter(p => S.sel.has(p.id)); const list = picked.map(p => p.per + (p.date ? ' (paid ' + p.date + ')' : '')).join(', '); const one = picked.length === 1;
      $('mSub').value = t.value === 'inc' ? 'Proof of income · Supportive Solutions Home Care' : 'Your pay stubs from Supportive Solutions Home Care';
      $('mBody').value = t.value === 'inc' ? `Hi ${first},\n\nAttached ${one ? 'is your pay stub' : 'are your pay stubs'} for ${list} as proof of income from Supportive Solutions Home Care.\n\nIf you need a letter as well, reply to this email.\n\nSupportive Solutions Home Care · Payroll` : `Hi ${first},\n\nAs you asked, your pay ${one ? 'stub' : 'stubs'} for ${list} ${one ? 'is' : 'are'} attached.\n\nIf anything looks wrong, reply to this email or call the office.\n\nSupportive Solutions Home Care · Payroll`; return; }
    if (t.matches('[data-sstep]')) { const [id, k] = t.dataset.sstep.split(':'); const j = await req(url('setupStep', id), { step: k, on: t.checked }); if (j) { await reload(); drSetup(+id); } else t.checked = !t.checked; return; }
    if (t.matches('[data-register]') && t.files.length) { const fd = new FormData(); fd.append('file', t.files[0]); if (t.dataset.again) fd.append('again', '1'); toast('Importing the register…'); const j = await req(url('register', t.dataset.register), fd, true); if (j) { toast(j.message); await reload(); drRun(+t.dataset.register); } return; }
    if (t.matches('[data-stubs]') && t.files.length) { const fd = new FormData(); [...t.files].forEach(f => fd.append('files[]', f)); toast('Saving stubs…'); const j = await req(url('stubs', t.dataset.stubs), fd, true); if (j) { toast(j.message); await reload(); drRun(+t.dataset.stubs); } return; }
    if (t.matches('[data-stub]') && t.files.length) { const fd = new FormData(); fd.append('file', t.files[0]); const j = await req(url('stub', t.dataset.stub), fd, true); if (j) { toast(j.message); await reload(); if (t.dataset.batch) drRun(+t.dataset.batch); else { S.pays = []; drCg(S.cg); } } return; }
  });
  document.addEventListener('keydown', e => { if (e.key === 'Escape' && root.classList.contains('pd-open')) closeDr(); });
  root.addEventListener('mousemove', e => { const b = e.target.closest && e.target.closest('[data-tip]'); const tip = $('tip'); if (b) { const [a, c, d] = b.getAttribute('data-tip').split('|'); tip.innerHTML = `<b>${esc(a)}</b><br>${esc(c)}<br>${esc(d)}`; tip.style.left = Math.min(e.clientX + 12, innerWidth - 240) + 'px'; tip.style.top = (e.clientY + 12) + 'px'; tip.classList.add('on'); } else tip.classList.remove('on'); });
  render();
  if (deep) drCg(+deep);
})();
</script>
@endverbatim
@endsection