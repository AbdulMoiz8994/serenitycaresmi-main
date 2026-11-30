@extends('layouts.app')

@section('content')
@php
    $n9 = 999999999;
    $vxUrls = [
        'data' => route('inbox.data'), 'thread' => route('inbox.thread', $n9), 'change' => route('inbox.change', $n9), 'bulk' => route('inbox.bulk'),
        'meta' => route('inbox.meta', $n9), 'send' => route('inbox.send'), 'draftDiscard' => route('inbox.draft-discard', $n9),
        'att' => route('inbox.attachment', $n9), 'file' => route('inbox.attachment-file', $n9), 'people' => route('inbox.people'), 'docs' => route('inbox.person-docs'),
        'label' => route('inbox.label'), 'sync' => route('inbox.sync'), 'sig' => route('inbox.signature'),
        'faxData' => route('inbox.fax.data'), 'faxOpen' => route('inbox.fax.open', $n9), 'faxPdf' => route('inbox.fax.pdf', $n9), 'faxFile' => route('inbox.fax.file', $n9),
        'faxArchive' => route('inbox.fax.archive', $n9), 'faxSend' => route('inbox.fax.send'), 'faxRetry' => route('inbox.fax.retry', $n9),
    ];
@endphp
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Sora:wght@300..800&family=Instrument+Sans:wght@400..700&display=swap">
<style>
.vx{
  color-scheme:light;
  --ink:#122420;--muted:#54655F;--faint:#849790;--line:#E3EAE6;--line2:#D3DED8;
  --page:#EEF3F0;--card:#FFFFFF;--p2:#F5F8F6;--sink:#EEF3F0;
  --brand:#C94A9A;--brand2:#E569B6;--brand3:#E569B6;--soft:#FCE8F5;
  --amber:#6ECED9;--amberInk:#3a2a06;--amberSoft:#F7ECD4;
  --good:#C94A9A;--goodSoft:#DCEEE6;--warn:#B4761A;--warnSoft:#F6EAD3;--crit:#BC443B;--critSoft:#F8E4E2;
  --side:#3f1830;
  --disp:"Sora","Instrument Sans",system-ui,sans-serif;
  --body:"Instrument Sans",system-ui,-apple-system,"Segoe UI",sans-serif;
}
.vx *{box-sizing:border-box}
.vx button,.vx input,.vx select,.vx textarea{font:inherit;color:inherit}
.vx input,.vx select,.vx textarea{background-color:var(--card);color:var(--ink);color-scheme:light}
.vx button{cursor:pointer}
.vx :focus-visible{outline:2px solid var(--brand3);outline-offset:2px}
.vx .num{font-variant-numeric:tabular-nums}
.vx .main{min-width:0;padding:16px 18px 18px;display:flex;flex-direction:column;gap:12px}
.vx .top{display:flex;align-items:center;gap:12px;flex-wrap:wrap}
.vx .top h1{font-family:var(--disp);font-size:24px;margin:0;letter-spacing:-.02em}
.vx .search{flex:1;min-width:220px;display:flex;align-items:center;gap:8px;background:var(--card);border:1px solid var(--line);border-radius:12px;padding:0 12px;height:40px}
.vx .search input{border:0;outline:0;flex:1;min-width:0;background:transparent}
.vx .search .chip{font-size:11.5px;background:var(--sink);border-radius:999px;padding:2px 8px;color:var(--muted);white-space:nowrap}
.vx .sync{display:flex;align-items:center;gap:8px;font-size:12px;color:var(--muted);background:var(--card);border:1px solid var(--line);border-radius:999px;padding:5px 10px 5px 8px;white-space:nowrap}
.vx .dot{width:8px;height:8px;border-radius:50%;background:var(--good);flex:none}
.vx .dot.w{background:var(--warn)}
.vx .who{display:flex;align-items:center;gap:8px;font-size:12px;color:var(--muted)}
.vx .who select{border:1px solid var(--line);border-radius:10px;padding:6px 8px;background:var(--card);font-weight:600;color:var(--ink)}
.vx .iconbtn{width:36px;height:36px;border-radius:10px;border:1px solid var(--line);background:var(--card);display:grid;place-items:center}
.vx .mail{flex:1;display:grid;grid-template-columns:232px minmax(300px,420px) minmax(0,1fr);gap:12px;min-height:640px}
.vx .pane{background:var(--card);border:1px solid var(--line);border-radius:16px;min-width:0;display:flex;flex-direction:column;overflow:hidden}
.vx .rail{padding:12px 10px;overflow:auto;gap:2px}
.vx .compose{display:flex;align-items:center;gap:10px;background:var(--brand);color:#fff;border:0;border-radius:14px;padding:12px 16px;font-weight:700;font-size:14px;margin-bottom:10px;box-shadow:0 2px 6px #C94A9A30}
.vx .compose:hover{background:var(--brand2)}
.vx .grp{font-size:10.5px;letter-spacing:.09em;text-transform:uppercase;color:var(--faint);font-weight:700;padding:12px 10px 4px;display:flex;justify-content:space-between;align-items:center}
.vx .grp small{letter-spacing:0;text-transform:none;font-weight:500;font-size:11px}
.vx .fl{display:flex;align-items:center;gap:10px;width:100%;border:0;background:none;border-radius:0 999px 999px 0;padding:6px 10px;text-align:left;color:var(--muted);font-weight:500}
.vx .fl:hover{background:var(--p2)}
.vx .fl.on{background:var(--soft);color:var(--brand);font-weight:700}
.vx .fl .n{margin-left:auto;font-size:12px;font-variant-numeric:tabular-nums}
.vx .fl.on .n,.vx .fl .n.b{font-weight:700;color:var(--ink)}
.vx .fl svg{flex:none}
.vx .sw{width:10px;height:10px;border-radius:3px;flex:none}
.vx .fl.sub{padding-left:28px}
.vx .ag{font-size:10px;font-weight:700;background:var(--amberSoft);color:var(--amberInk);border-radius:6px;padding:1px 6px;margin-left:auto}
.vx .railnote{font-size:11.5px;color:var(--faint);padding:10px;border-top:1px solid var(--line);margin-top:10px}
.vx .lhead{display:flex;align-items:center;gap:8px;padding:10px 12px;border-bottom:1px solid var(--line);min-height:52px}
.vx .lhead h2{font-family:var(--disp);font-size:16px;margin:0}
.vx .lhead .c{font-size:12px;color:var(--faint)}
.vx .bulk{display:flex;gap:4px;margin-left:auto}
.vx .tb{border:1px solid var(--line);background:var(--card);border-radius:8px;padding:4px 9px;font-size:12px;font-weight:600;color:var(--muted)}
.vx .tb:hover{border-color:var(--line2);color:var(--ink)}
.vx .tabs{display:flex;gap:2px;padding:0 8px;border-bottom:1px solid var(--line)}
.vx .tabs button{border:0;background:none;padding:9px 10px;font-weight:600;color:var(--faint);border-bottom:2px solid transparent;font-size:12.5px}
.vx .tabs button.on{color:var(--brand);border-color:var(--brand)}
.vx .list{overflow:auto;flex:1}
.vx .row{display:grid;grid-template-columns:20px 20px minmax(0,1fr) auto;gap:8px;align-items:start;padding:10px 12px;border-bottom:1px solid var(--line);cursor:pointer;position:relative;background:var(--p2)}
.vx .row.unread{background:var(--card)}
.vx .row.unread .snd,.vx .row.unread .sub1{font-weight:700;color:var(--ink)}
.vx .row:hover{box-shadow:inset 0 0 0 1px var(--line2)}
.vx .row.sel{background:var(--soft)}
.vx .row.sel::before{content:"";position:absolute;left:0;top:0;bottom:0;width:3px;background:var(--brand)}
.vx .row input{margin:3px 0 0}
.vx .star{border:0;background:none;padding:0;color:var(--line2);line-height:1}
.vx .star.on{color:var(--amber)}
.vx .snd{font-weight:500;color:var(--muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.vx .sub1{color:var(--muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.vx .snip{color:var(--faint);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;font-size:12.5px}
.vx .tm{font-size:11.5px;color:var(--faint);white-space:nowrap;text-align:right}
.vx .row.unread .tm{color:var(--ink);font-weight:700}
.vx .chips{display:flex;gap:4px;flex-wrap:wrap;margin-top:4px}
.vx .lb{font-size:10.5px;font-weight:700;border-radius:5px;padding:1px 6px;white-space:nowrap}
.vx .pill{display:inline-flex;align-items:center;gap:4px;font-size:10.5px;font-weight:700;border-radius:999px;padding:1px 7px;white-space:nowrap}
.vx .p-ag{background:var(--amberSoft);color:var(--amberInk)}
.vx .p-good{background:var(--goodSoft);color:var(--good)}
.vx .p-warn{background:var(--warnSoft);color:var(--warn)}
.vx .p-crit{background:var(--critSoft);color:var(--crit)}
.vx .p-soft{background:var(--sink);color:var(--muted)}
.vx .clip{color:var(--faint);font-size:11px}
.vx .empty{padding:40px 20px;text-align:center;color:var(--faint)}
.vx .empty b{display:block;color:var(--muted);font-size:14px;margin-bottom:4px}
.vx .read{overflow:auto}
.vx .rhead{padding:16px 22px 10px;border-bottom:1px solid var(--line);display:flex;flex-direction:column;gap:8px}
.vx .rtools{display:flex;gap:6px;flex-wrap:wrap;align-items:center}
.vx .rtools .sp{flex:1}
.vx .rhead h2{font-family:var(--disp);font-size:20px;margin:0;letter-spacing:-.01em;text-wrap:balance}
.vx .linkbar{display:flex;gap:8px;flex-wrap:wrap;align-items:center;font-size:12px}
.vx .linkbar a{color:var(--brand2);font-weight:600;text-decoration:none}
.vx .ai{margin:14px 22px 0;border:1px solid #e9d7ad;background:#FBF6EA;border-radius:12px;padding:10px 12px;font-size:12.5px;display:grid;gap:6px}
.vx .ai .h{display:flex;gap:8px;align-items:center;font-weight:700;color:var(--amberInk);font-size:12px}
.vx .ai ul{margin:0;padding-left:18px;color:var(--ink)}
.vx .ai .acts{display:flex;gap:6px;flex-wrap:wrap}
.vx .msg{margin:12px 22px 0;border:1px solid var(--line);border-radius:12px;overflow:hidden}
.vx .mh{display:flex;gap:10px;align-items:center;padding:10px 12px;cursor:pointer}
.vx .av{width:34px;height:34px;border-radius:50%;display:grid;place-items:center;font-weight:700;font-size:12px;background:var(--soft);color:var(--brand);flex:none}
.vx .av.ag{background:var(--amberSoft);color:var(--amberInk)}
.vx .mh .who2{min-width:0;flex:1}
.vx .mh .who2 b{display:block}
.vx .mh .who2 span{font-size:12px;color:var(--faint);display:block;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.vx .mb{padding:0 14px 14px 56px;white-space:pre-wrap;font-size:13.5px;line-height:1.6;max-width:72ch}
.vx .msg.col .mb,.vx .msg.col .atts{display:none}
.vx .msg.col .mh .who2 span.pv{display:block}
.vx .atts{display:flex;gap:8px;flex-wrap:wrap;padding:0 14px 14px 56px}
.vx .att{display:flex;gap:8px;align-items:center;border:1px solid var(--line);border-radius:10px;padding:7px 10px;font-size:12px;background:var(--p2)}
.vx .att .ic{width:26px;height:30px;border-radius:4px;background:var(--critSoft);color:var(--crit);font-size:9px;font-weight:800;display:grid;place-items:center}
.vx .att b{display:block;font-size:12px}
.vx .att span{color:var(--faint);font-size:11px}
.vx .sig{color:var(--muted);font-size:12.5px;border-top:1px dashed var(--line2);margin-top:10px;padding-top:8px}
.vx .foot{font-size:10.5px;color:var(--faint);margin-top:6px}
.vx .replybox{margin:14px 22px 22px;border:1px solid var(--line2);border-radius:14px;box-shadow:0 4px 16px #C94A9A12}
.vx .rb-from{padding:8px 12px;border-bottom:1px solid var(--line);font-size:12px;color:var(--muted);display:flex;gap:8px;flex-wrap:wrap;align-items:center}
.vx .rb-from b{color:var(--ink)}
.vx .replybox textarea{width:100%;border:0;outline:0;resize:vertical;min-height:110px;padding:10px 12px;background:transparent}
.vx .rb-sig{padding:0 12px 10px;font-size:12.5px;color:var(--muted);white-space:pre-line}
.vx .rb-bar{display:flex;gap:6px;align-items:center;padding:8px 10px;border-top:1px solid var(--line);flex-wrap:wrap}
.vx .btn{border:1px solid var(--line2);background:var(--card);border-radius:10px;padding:7px 12px;font-weight:600;font-size:12.5px;display:inline-flex;align-items:center;gap:6px;color:var(--ink)}
.vx .btn:hover{border-color:var(--faint)}
.vx .btn.pri{background:var(--brand);color:#fff;border-color:var(--brand)}
.vx .btn.pri:hover{background:var(--brand2)}
.vx .btn.amb{background:var(--amber);color:var(--amberInk);border-color:var(--amber)}
.vx .btn.sm{padding:4px 9px;font-size:12px;border-radius:8px}
.vx .btn.ghost{border-color:transparent;background:none;color:var(--muted)}
.vx .btn.ghost:hover{background:var(--p2)}
.vx .draft{margin:14px 22px 0;border:1.5px solid var(--amber);border-radius:14px;background:#FFFCF4;overflow:hidden}
.vx .draft .dh{display:flex;gap:8px;align-items:center;padding:10px 12px;background:var(--amberSoft);font-size:12.5px;color:var(--amberInk);flex-wrap:wrap}
.vx .draft .db{padding:12px 14px;white-space:pre-wrap;font-size:13.5px;line-height:1.6}
.vx .draft textarea{width:100%;border:1px solid var(--line2);border-radius:10px;padding:10px;min-height:150px;background:var(--card)}
.vx .draft .dbar{display:flex;gap:6px;padding:10px 12px;border-top:1px solid #efe0b8;flex-wrap:wrap;align-items:center}
.vx .draft .why{font-size:11.5px;color:var(--muted);margin-left:auto}
.vx .chat{padding:16px 22px;display:flex;flex-direction:column;gap:10px;flex:1}
.vx .bub{max-width:min(78%,560px);padding:9px 12px;border-radius:14px;font-size:13.5px;line-height:1.5}
.vx .bub.them{background:var(--sink);border-top-left-radius:4px;align-self:flex-start}
.vx .bub.me{background:var(--brand);color:#fff;border-top-right-radius:4px;align-self:flex-end}
.vx .bub small{display:block;font-size:10.5px;opacity:.7;margin-top:3px}
.vx .day{align-self:center;font-size:11px;color:var(--faint);background:var(--p2);border-radius:999px;padding:2px 10px}
.vx .chatin{display:flex;gap:8px;padding:12px 22px 18px;border-top:1px solid var(--line);flex-wrap:wrap}
.vx .chatin input{flex:1;min-width:180px;border:1px solid var(--line2);border-radius:12px;padding:9px 12px;outline:0}
.vx .quick{display:flex;gap:6px;flex-wrap:wrap;padding:0 22px 4px}
.vx .cw{position:fixed;right:24px;bottom:0;width:min(560px,calc(100% - 32px));background:var(--card);border-radius:14px 14px 0 0;box-shadow:0 12px 40px #0f201c40;border:1px solid var(--line2);display:flex;flex-direction:column;z-index:30;max-height:88vh}
.vx .cw .ch{background:var(--brand);color:#fff;padding:10px 14px;border-radius:14px 14px 0 0;display:flex;align-items:center;font-weight:700}
.vx .cw .ch button{margin-left:auto;background:none;border:0;color:#fff;font-size:18px;line-height:1}
.vx .cf{display:flex;align-items:center;gap:8px;border-bottom:1px solid var(--line);padding:6px 14px;font-size:13px}
.vx .cf label{color:var(--faint);width:54px;flex:none}
.vx .cf input,.vx .cf select{border:0;outline:0;flex:1;min-width:0;padding:4px 0;background:transparent}
.vx .cw textarea{border:0;outline:0;resize:none;min-height:170px;padding:12px 14px;flex:1}
.vx .cw .rb-sig{padding:0 14px 10px}
.vx .scrim{position:fixed;inset:0;background:#0f201c55;z-index:40}
.vx .drawer{position:fixed;top:0;right:0;bottom:0;width:min(560px,100%);background:var(--card);z-index:41;display:flex;flex-direction:column;box-shadow:-12px 0 40px #0f201c30}
.vx .dhd{padding:18px 20px;border-bottom:1px solid var(--line);display:flex;align-items:center;gap:10px}
.vx .dhd h3{font-family:var(--disp);font-size:18px;margin:0}
.vx .dhd button{margin-left:auto}
.vx .dbd{padding:16px 20px;overflow:auto;display:grid;gap:14px}
.vx .box{border:1px solid var(--line);border-radius:12px;padding:12px 14px;display:grid;gap:8px}
.vx .box h4{margin:0;font-size:13px}
.vx .box p{margin:0;color:var(--muted);font-size:12.5px}
.vx .box textarea{border:1px solid var(--line2);border-radius:10px;padding:8px 10px;min-height:110px;width:100%}
.vx .kv{display:grid;grid-template-columns:140px 1fr;gap:6px 12px;font-size:12.5px}
.vx .kv span{color:var(--faint)}
.vx .tgl{display:flex;justify-content:space-between;align-items:center;gap:10px;font-size:12.5px}
.vx .sw2{width:36px;height:20px;border-radius:999px;background:var(--brand);position:relative;flex:none;border:0}
.vx .sw2::after{content:"";position:absolute;top:2px;right:2px;width:16px;height:16px;border-radius:50%;background:#fff}
.vx .sw2.off{background:var(--line2)}
.vx .sw2.off::after{right:auto;left:2px}
.vx .toast{position:fixed;left:50%;bottom:24px;transform:translateX(-50%);background:var(--ink);color:#fff;padding:10px 16px;border-radius:10px;font-size:13px;z-index:60;box-shadow:0 8px 24px #0005}
.vx .menu{position:absolute;z-index:20;background:var(--card);border:1px solid var(--line2);border-radius:12px;box-shadow:0 10px 30px #0f201c26;padding:6px;min-width:220px}
.vx .menu label{display:flex;gap:8px;align-items:center;padding:6px 8px;border-radius:8px;font-size:13px;cursor:pointer}
.vx .menu label:hover{background:var(--p2)}
.vx .menu .mf{border-top:1px solid var(--line);margin-top:6px;padding-top:6px;display:flex;justify-content:flex-end}
@media (max-width:1180px){.vx .mail{grid-template-columns:200px minmax(280px,360px) minmax(0,1fr)}
}
@media (max-width:980px){.vx .app{grid-template-columns:1fr}
.vx .mail{grid-template-columns:1fr;min-height:0}
.vx .rail{flex-direction:row;overflow-x:auto;padding:8px;gap:4px;align-items:center}
.vx .rail .grp,.vx .railnote{display:none}
.vx .compose{margin:0;padding:8px 12px;white-space:nowrap}
.vx .fl{white-space:nowrap;width:auto;border-radius:999px;border:1px solid var(--line)}
.vx .fl.sub{padding-left:10px}
.vx .mail.reading .lpane{display:none}
.vx .mail:not(.reading) .rpane{display:none}
.vx .back{display:inline-flex!important}

}
@media (max-width:560px){.vx .main{padding:12px 16px}
.vx .mb,.vx .atts{padding-left:14px}
.vx .rhead,.vx .msg,.vx .ai,.vx .draft,.vx .replybox{margin-left:12px;margin-right:12px}
.vx .chat,.vx .chatin,.vx .quick{padding-left:12px;padding-right:12px}
.vx .sync span.t{display:none}
.vx .search .chip{display:none}
}
@media (prefers-reduced-motion:no-preference){.vx .row,.vx .fl,.vx .btn{transition:background .12s,border-color .12s}
}
.vx .back{display:none}
.vx .modes{display:grid;grid-template-columns:1fr 1fr;gap:10px}
.vx .mode{display:flex;align-items:center;gap:12px;text-align:left;background:var(--card);border:1px solid var(--line);border-radius:14px;padding:12px 16px;color:var(--muted)}
.vx .mode b{display:block;font-family:var(--disp);font-size:16px;color:var(--ink)}
.vx .mode small{font-size:12px;color:var(--faint)}
.vx .mode .mc{margin-left:auto;font-size:12px;font-weight:700;background:var(--sink);color:var(--muted);border-radius:999px;padding:4px 10px;white-space:nowrap}
.vx .mode.on{border-color:var(--brand);box-shadow:inset 0 -3px var(--brand);color:var(--brand)}
.vx .mode.on .mc{background:var(--brand);color:#fff}
.vx .mode .mc.crit,.vx .mode.on .mc.crit{background:var(--crit);color:#fff}
.vx .row.urg{background:var(--critSoft)}
.vx .av.unk{background:var(--warnSoft);color:var(--warn)}
.vx .cht{display:inline-block;font-size:10px;font-weight:700;border-radius:4px;padding:0 5px;margin-right:2px;vertical-align:1px}
.vx .ch-app{background:var(--soft);color:var(--brand)}
.vx .ch-sms{background:var(--amberSoft);color:var(--amberInk)}
.vx .ch-vm{background:var(--sink);color:var(--muted)}
.vx .bub.me .cht{background:#ffffff2a;color:#fff}
.vx .bub.agent{background:#FBF1D9;color:var(--ink);border:1px solid #efdcaa}
.vx .bub.agent .cht{background:var(--amberSoft);color:var(--amberInk)}
.vx .bt{display:flex;align-items:center;gap:5px;font-size:11px;font-weight:700;color:var(--amberInk);margin-bottom:3px}
.vx .bt svg{width:13px;height:13px}
.vx .bf{display:flex;align-items:center;gap:5px;font-size:11.5px;margin-top:6px;font-weight:600;opacity:.85}
.vx .bf svg{width:13px;height:13px}
.vx .urgbar{margin:14px 22px 0;display:flex;gap:10px;align-items:center;background:var(--critSoft);color:var(--crit);border:1px solid #efc6c2;border-radius:12px;padding:10px 12px;font-size:12.5px;flex-wrap:wrap}
.vx .urgbar div{flex:1;min-width:200px;color:var(--ink)}
.vx .urgbar b{color:var(--crit)}
.vx .chsel{border:1px solid var(--line2);border-radius:12px;padding:8px;background:var(--card);font-weight:600}
.vx .smsnote{font-size:11.5px;color:var(--faint);padding:0 22px 16px;margin-top:-8px}
.vx .asg{display:flex;align-items:center;gap:5px;font-size:11.5px;color:var(--faint)}
.vx .asg select{border:1px solid var(--line);border-radius:8px;padding:3px 5px;font-size:12px;font-weight:600;color:var(--ink);background:var(--card)}
.vx .modal{position:fixed;top:50%;left:50%;transform:translate(-50%,-50%);width:min(560px,calc(100% - 32px));max-height:90vh;overflow:auto;background:var(--card);border-radius:16px;z-index:41;box-shadow:0 20px 60px #0f201c40}
.vx .fg{display:grid;grid-template-columns:130px 1fr;gap:10px;align-items:center;font-size:13px}
.vx .fg label{color:var(--muted);font-weight:600}
.vx .fg input,.vx .fg select{border:1px solid var(--line2);border-radius:10px;padding:8px 10px;background:var(--card);min-width:0}
.vx .fnbox{border:1.5px dashed var(--brand3);background:var(--soft);border-radius:12px;padding:10px 12px;display:grid;gap:2px}
.vx .fnbox span{font-size:11px;text-transform:uppercase;letter-spacing:.08em;color:var(--brand2);font-weight:700}
.vx .fnbox b{font-size:14px;word-break:break-word}
.vx .fnbox small{color:var(--muted);font-size:11.5px}
.vx .note-ok{display:flex;gap:8px;align-items:center;font-size:12px;color:var(--good);background:var(--goodSoft);border-radius:10px;padding:8px 10px}
.vx .muted{color:var(--muted)}
.vx .rule{display:grid;gap:4px;border-top:1px solid var(--line);padding-top:8px}
.vx .rule b{font-size:12.5px}
.vx .rule .tgl{color:var(--muted)}
@media (max-width:980px){.vx .modes{grid-template-columns:1fr 1fr}
.vx .mode small{display:none}
.vx .mode{padding:10px 12px;flex-wrap:wrap}
.vx .mode .mc{margin-left:0}
.vx .fg{grid-template-columns:1fr}
}
.vx .pages{display:flex;gap:12px;flex-wrap:wrap;padding:16px 22px}
.vx .pg{width:120px;aspect-ratio:8.5/11;max-width:100%;background:#fff;border:1px solid var(--line2);border-radius:4px;box-shadow:0 2px 6px #0f201c14;padding:12px 10px;display:flex;flex-direction:column;gap:6px;position:relative}
.vx .pgl{height:5px;border-radius:2px;background:var(--line)}
.vx .w70{width:70%}
.vx .w40{width:40%}
.vx .w85{width:85%}
.vx .w60{width:60%}
.vx .w30{width:30%}
.vx .pg span{position:absolute;bottom:6px;right:8px;font-size:10px;color:var(--faint)}
.vx .pg.more{display:grid;place-items:center;color:var(--muted);font-weight:700;background:var(--p2)}
.vx .emailcopy{margin:0 22px 20px;font-size:12px;color:var(--muted);display:flex;gap:8px;align-items:center;background:var(--p2);border-radius:10px;padding:8px 10px;flex-wrap:wrap}
.vx .emailcopy a{color:var(--brand2);font-weight:600}
.vx .docpick{display:grid;gap:4px;font-size:13px}
.vx .waitline{margin:12px 22px 0;font-size:12.5px;color:var(--brand2);background:var(--soft);border-radius:10px;padding:8px 10px}
.vx .waitline.ok{color:var(--good);background:var(--goodSoft)}
.vx .docpick label{display:flex;gap:6px;align-items:center;color:var(--ink);font-weight:500}

.vx{position:relative;background:transparent;color:var(--ink);font:13.5px/1.5 var(--body);margin:0}
.vx .main{padding:0}
.vx .mail,.vm .msgs{min-height:calc(100vh - 250px)}
.vx .pane.rail,.vx .lpane .list,.vx .read,.vm .lpane .list,.vm .read{max-height:calc(100vh - 230px)}
.vx .bn,.vm .bn{display:flex;gap:10px;align-items:flex-start;background:var(--card);border:1px solid var(--line);border-radius:12px;padding:9px 12px;font-size:12.5px;color:var(--muted)}
.vx .bn.warn,.vm .bn.warn{background:var(--amberSoft);border-color:#ecd9a8;color:var(--amberInk)}
.vx .bn b,.vm .bn b{color:var(--ink)}
.vx .bn a,.vm .bn a{color:var(--brand2);font-weight:600}
.vx #vxBanner,.vm #vmBanner{display:grid;gap:8px}
.vx .ac,.vm .ac{position:absolute;left:0;right:0;top:100%;z-index:60;background:var(--card);border:1px solid var(--line2);border-radius:12px;box-shadow:0 12px 30px #0f201c26;max-height:280px;overflow:auto;padding:4px}
.vx .cf .ac{left:70px;right:14px}
.vx .fg .ac,.vm .fg .ac{left:auto;right:0;width:calc(100% - 140px)}
.vx .ac button,.vm .ac button{display:block;width:100%;text-align:left;border:0;background:none;padding:7px 10px;border-radius:8px}
.vx .ac button:hover,.vm .ac button:hover{background:var(--soft)}
.vx .ac b,.vm .ac b{display:block;font-size:13px}
.vx .ac span,.vm .ac span{font-size:11.5px;color:var(--faint)}
.vx .acn,.vm .acn{padding:8px 10px;font-size:12px;color:var(--faint)}
.vx .docrow{display:block;width:100%;text-align:left;border:1px solid var(--line);background:var(--card);border-radius:10px;padding:8px 10px;margin-bottom:6px}
.vx .docrow:hover{border-color:var(--brand3);background:var(--soft)}
.vx .docrow b{display:block;font-size:13px}.vx .docrow span{font-size:11.5px;color:var(--faint)}
.vx .attrow{display:flex;gap:6px;flex-wrap:wrap;padding:0 14px}
.vx .attrow span{display:inline-flex;gap:5px;align-items:center;font-size:12px;background:var(--p2);border:1px solid var(--line);border-radius:8px;padding:3px 8px}
.vx .attrow button{border:0;background:none;color:var(--faint);font-size:14px;line-height:1;padding:0 2px}
.vx .scrim,.vm .scrim{z-index:1000}.vx .drawer,.vx .modal,.vm .drawer,.vm .modal{z-index:1001}.vx .cw{z-index:1000}.vx .toast,.vm .toast{z-index:1100;display:flex;align-items:center}.vx .menu{z-index:1050}
.vx .sublayer .scrim{z-index:1010}.vx .sublayer .modal{z-index:1011}
.vx .lb{max-width:160px;overflow:hidden;text-overflow:ellipsis}
.vx .mb{overflow-wrap:anywhere}
.vx input,.vx select,.vx textarea,.vm input,.vm select,.vm textarea{background-color:var(--card);color:var(--ink);color-scheme:light}
.vx .search input,.vx .cf input,.vx .cf select,.vx .replybox textarea,.vx .cw textarea,.vm .search input,.vm .composer textarea{background-color:transparent}
.vx .mail .pane{box-shadow:0 1px 2px rgba(10,30,26,.04)}
.vx h1,.vm h1{font-family:var(--disp)}


@media (max-width:1440px){.vx .mail{grid-template-columns:200px minmax(260px,340px) minmax(0,1fr)}}
@media (max-width:1320px) and (min-width:981px){
 .vx .mail{grid-template-columns:minmax(260px,330px) minmax(0,1fr);grid-template-rows:auto 1fr}
 .vx .rail{grid-column:1/-1;flex-direction:row;flex-wrap:nowrap;overflow-x:auto;align-items:center;max-height:none;padding:8px;gap:4px}
 .vx .rail .grp,.vx .rail .railnote{display:none}
 .vx .rail .compose{margin:0;padding:8px 12px;white-space:nowrap}
 .vx .rail .fl{width:auto;white-space:nowrap;border-radius:999px;border:1px solid var(--line);flex:none}
 .vx .rail .fl.sub{padding-left:10px}
}
.vx .rtools .asg select{max-width:160px}

.vx .read>*,.vx .list>*,.vx .rail>*,.vm .read>*,.vm .list>*{flex-shrink:0}
.vx .read .chat,.vm .read .chat{flex:1 0 auto}
</style>
<div class="vx" id="vx">
  <div class="main">
    <div class="top">
      <h1>Inbox</h1>
      <label class="search" for="q"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg><input id="q" placeholder="Search mail, people, attachments" autocomplete="off"></label>
      <button class="iconbtn" id="vxSettings" title="Inbox settings: your signature, Gmail connection" aria-label="Inbox settings"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M4.2 4.2l2.1 2.1M17.7 17.7l2.1 2.1M2 12h3M19 12h3M4.2 19.8l2.1-2.1M17.7 6.3l2.1-2.1"/></svg></button>
    </div>
    <div id="vxBanner"></div>
    <div class="modes" id="itabs"></div>
    <div class="mail" id="mail">
      <aside class="pane rail" id="rail" aria-label="Folders and labels"></aside>
      <section class="pane lpane" aria-label="Messages"><div class="lhead" id="lhead"></div><div class="tabs" id="tabs"></div><div class="list" id="list"></div></section>
      <section class="pane read rpane" id="read" aria-label="Reading pane"></section>
    </div>
  </div>
  <div id="layer"></div>
</div>
<script type="application/json" id="vxData">{!! json_encode(['b' => $boot, 'u' => $vxUrls, 'csrf' => csrf_token()], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
@verbatim
<script>
(function(){
const BOOT = JSON.parse(document.getElementById('vxData').textContent);
const B = BOOT.b, U = BOOT.u, CSRF = BOOT.csrf, N = '999999999';
const $ = s => document.querySelector(s);
const root = document.getElementById('vx');
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const url = (k, id) => U[k].replace(N, id);
const ICO = {
  inbox:'<path d="M22 12h-6l-2 3h-4l-2-3H2"/><path d="M5.45 5.11 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z"/>',
  star:'<path d="m12 2 3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21l1.2-6.8-5-4.9 6.9-1z"/>',
  agent:'<rect x="4" y="7" width="16" height="12" rx="3"/><path d="M12 3v4M9 12h.01M15 12h.01M9 16h6"/>',
  sent:'<path d="m22 2-7 20-4-9-9-4z"/><path d="M22 2 11 13"/>',
  drafts:'<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/>',
  all:'<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 10h18"/>',
  spam:'<path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/><path d="M12 9v4M12 17h.01"/>',
  trash:'<path d="M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6"/>',
  clip:'<path d="m21.4 11.1-9.2 9.2a6 6 0 0 1-8.5-8.5l9.2-9.2a4 4 0 0 1 5.7 5.7l-9.2 9.2a2 2 0 0 1-2.8-2.8l8.5-8.5"/>',
  fax:'<path d="M6 9V3h12v6"/><rect x="3" y="9" width="18" height="9" rx="2"/><path d="M6 14h12v7H6z"/>',
  gear:'<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M4.2 4.2l2.1 2.1M17.7 17.7l2.1 2.1M2 12h3M19 12h3M4.2 19.8l2.1-2.1M17.7 6.3l2.1-2.1"/>',
  refresh:'<path d="M21 12a9 9 0 1 1-2.6-6.4L21 8"/><path d="M21 3v5h-5"/>',
};
ICO.starred = ICO.star;
const ic = (k, sz=17) => `<svg width="${sz}" height="${sz}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${ICO[k]||''}</svg>`;
const ini = n => String(n||'?').replace(/[<>()"']/g,'').split(/[\s@.]+/).filter(Boolean).map(x=>x[0]).join('').slice(0,2).toUpperCase();

let S = {tab: B.tab||'email', view:'inbox', ftab:'all', open:null, sel:new Set(), q:'', rows:[], counts:{}, labels:[], status:B.status, thread:null, edit:false,
  fview:'new', frows:[], fopen:null, loading:false};

function toast(m, undo){
  root.querySelectorAll('.toast').forEach(t=>t.remove());
  const d=document.createElement('div'); d.className='toast'; d.innerHTML=esc(m)+(undo?' <button class="btn sm" style="margin-left:10px;background:#fff" data-undo>Undo</button>':'');
  root.appendChild(d); if(undo) d.querySelector('[data-undo]').onclick=()=>{undo(); d.remove();};
  setTimeout(()=>d.remove(), undo?10500:3200);
}
async function api(u, opt={}){
  const o = Object.assign({headers:{'X-CSRF-TOKEN':CSRF,'Accept':'application/json','X-Requested-With':'XMLHttpRequest'}}, opt);
  if (opt.json){ o.method=o.method||'POST'; o.headers['Content-Type']='application/json'; o.body=JSON.stringify(opt.json); }
  const r = await fetch(u, o); let j={}; try{ j=await r.json(); }catch(e){}
  if(!r.ok){ const m = j.message || (j.errors? Object.values(j.errors).flat().join(' ') : 'Something went wrong ('+r.status+')'); throw new Error(m); }
  return j;
}
const post = (u, json) => api(u, {method:'POST', json:json||{}});

// ---------------------------------------------------------------- email
async function loadList(keepOpen){
  const qs = new URLSearchParams({view:S.view, q:S.q});
  try{ const j = await api(U.data+'?'+qs); S.rows=j.rows; S.counts=j.counts; S.labels=j.labels; S.status=j.status; }catch(e){ toast(e.message); }
  if(!keepOpen && window.innerWidth>980){ const L=listRows(); S.open = L[0]?.id || null; }
  all(); if(S.open && S.tab==='email') openThread(S.open, true);
}
function listRows(){
  let L = S.rows;
  if(S.view==='inbox' && S.ftab==='agent') L = L.filter(t=>t.agent && !t.person && !t.draft);
  if(S.view==='inbox' && S.ftab==='me') L = L.filter(t=>!t.agent || t.person || t.draft);
  return L;
}
async function openThread(id, quiet){
  S.open=id; S.edit=false;
  if(!quiet) renderList();
  try{ S.thread = await api(url('thread', id)); const r=S.rows.find(x=>x.id===id); if(r) r.unread=false; }catch(e){ S.thread=null; toast(e.message); }
  renderList(); renderRead(); banner();
}
const lab = id => S.labels.find(l=>l.id===id);
const lbStyle = c => `background:${c}1f;color:${c}`;
function viewName(){ const v=S.view; if(v.startsWith('label:')) return (lab(+v.slice(6))?.name||'Label').replace(/\//g,' / '); return {inbox:'Inbox',starred:'Starred',agent:'Agent drafts',sent:'Sent',drafts:'Drafts',all:'All mail',spam:'Spam',trash:'Trash'}[v]; }

function banner(){
  const st=S.status||{}; let h='';
  const t=[...(st.email_live?[]:['email']),...(st.live_send?[]:['texts','faxes'])];
  if(t.length) h+=`<div class="bn warn">${ic('spam',16)}<div><b>Test mode.</b> ${esc(t.join(', ').replace(/, ([^,]*)$/,' and $1').replace(/^./,c=>c.toUpperCase()))} ${t.length>1?'are':'is'} saved in Serenity Cares but not sent.${st.gmail_write?'':' Gmail is read-only.'}</div></div>`;
  if(!st.connected) h+=`<div class="bn">${ic('inbox',16)}<div><b>Gmail isn't connected.</b> Showing email already logged in Serenity Cares. ${esc(st.error||'')} <a href="#" data-settings>How to reconnect</a></div></div>`;
  $('#vxBanner').innerHTML=h;
}
function itabs(){
  const c=S.counts||{};
  $('#itabs').innerHTML = `<button class="mode ${S.tab==='email'?'on':''}" data-itab="email">${ic('inbox')}<span><b>Email</b><small>${esc(S.status?.mailbox||'info@')}</small></span><span class="mc">${c.to_handle??''}</span></button>
   <button class="mode ${S.tab==='fax'?'on':''}" data-itab="fax">${ic('fax')}<span><b>Fax</b><small>RingCentral · ${esc(B.fax_number)}</small></span>${c.fax_failed?`<span class="mc crit">${c.fax_failed} failed</span>`:''}<span class="mc">${c.fax_new??''}</span></button>`;
}
function rail(){
  if(S.tab==='fax') return faxRail();
  const c=S.counts||{};
  const F=[['inbox','Inbox',c.inbox_unread,true],['starred','Starred',c.starred],['agent','Agent drafts',c.agent],['sent','Sent'],['drafts','Drafts',c.drafts],['all','All mail'],['spam','Spam',c.spam],['trash','Trash']];
  let h = B.can_send ? `<button class="compose" data-compose>${ic('drafts')} Compose</button>` : '';
  h += F.map(([k,n,cnt,b]) => `<button class="fl ${S.view===k?'on':''}" data-v="${k}">${ic(k)}<span>${n}</span>${k==='agent'&&cnt?`<span class="ag">${cnt} to OK</span>`:`<span class="n ${b&&cnt?'b':''}">${cnt||''}</span>`}</button>`).join('');
  h += `<div class="grp">Labels <small>${S.status?.connected?'from Gmail':'in Serenity Cares'}</small></div>`;
  h += S.labels.length ? S.labels.map(l => { const sub=l.name.includes('/'); const nm=sub?l.name.split('/').pop():l.name;
    return `<button class="fl ${sub?'sub':''} ${S.view==='label:'+l.id?'on':''}" data-v="label:${l.id}"><span class="sw" style="background:${esc(l.color)}"></span><span>${esc(nm)}</span><span class="n ${l.unread?'b':''}">${l.unread||''}</span></button>`; }).join('')
    : `<div class="railnote" style="border:0;margin:0;padding-top:2px">Your Gmail labels show here once Gmail is connected.</div>`;
  h += B.can_send ? `<button class="fl" data-newlabel><span style="width:17px;text-align:center">+</span><span>New label</span></button>` : '';
  h += `<div class="railnote">${S.status?.gmail_write?'Labels, stars, read/unread, archive and trash sync both ways with Gmail.':'Two-way Gmail sync turns on with live mode. Until then changes stay in Serenity Cares.'}</div>`;
  $('#rail').innerHTML = h;
}
function renderList(){
  if(S.tab==='fax') return faxList();
  const L = listRows(), n=S.sel.size;
  $('#lhead').innerHTML = `<input type="checkbox" id="selAll" aria-label="Select all" ${n&&n===L.length?'checked':''}><h2>${esc(viewName())}</h2><span class="c">${L.length}</span>
    <div class="bulk">${n ? `<button class="tb" data-bulk="archive">Archive</button><button class="tb" data-bulk="label">Label</button><button class="tb" data-bulk="read">Mark read</button><button class="tb" data-bulk="trash">Trash</button>` : `<button class="tb" data-sync title="Check Gmail now">${ic('refresh',14)}</button>`}</div>`;
  $('#tabs').innerHTML = S.view==='inbox' ? [['all','All'],['agent','Handled by agents'],['me','Needs a person']].map(([k,t])=>`<button class="${S.ftab===k?'on':''}" data-ftab="${k}">${t}</button>`).join('') : '';
  $('#list').innerHTML = L.length ? L.map(t => `<div class="row ${t.unread?'unread':''} ${S.open===t.id?'sel':''}" data-id="${t.id}">
      <input type="checkbox" data-sel="${t.id}" ${S.sel.has(t.id)?'checked':''} aria-label="Select">
      <button class="star ${t.star?'on':''}" data-star="${t.id}" aria-label="${t.star?'Unstar':'Star'}">${t.star?'★':'☆'}</button>
      <div style="min-width:0"><div class="snd">${esc(t.party)}${t.n>1?` <span class="clip">${t.n}</span>`:''}</div><div class="sub1">${esc(t.subject)}</div><div class="snip">${esc(t.snip)}</div>
        <div class="chips">${t.labels.map(id=>{const l=lab(id); return l?`<span class="lb" style="${lbStyle(l.color)}">${esc(l.name.split('/').pop())}</span>`:''}).join('')}
        ${t.draft?'<span class="pill p-ag">Draft waiting for OK</span>':t.agent?`<span class="pill p-soft">${esc(t.agent)}</span>`:''}${t.owner?`<span class="pill p-good">${esc(t.owner.split(' ')[0])}'s</span>`:''}${t.follow?'<span class="pill p-warn">Follow-up set</span>':''}${t.fax_copy?'<span class="pill p-soft">Fax copy · in the Fax tab</span>':''}</div></div>
      <div class="tm">${esc(t.time)}${t.att?`<div class="clip" style="margin-top:4px" title="Has attachment">${ic('clip',14)}</div>`:''}</div></div>`).join('')
    : `<div class="empty"><b>Nothing in ${esc(viewName())}</b>${S.q?'No match for your search.':(S.status?.connected?'New mail shows up here within a minute.':'New mail shows up here once Gmail is connected.')}</div>`;
}
function sigBlock(sig){ return sig?`<div class="sig">${esc(sig)}<div class="foot">${esc(B.confidentiality)}</div></div>`:''; }
function renderRead(){
  if(S.tab==='fax') return faxRead();
  $('#mail').classList.toggle('reading', !!S.open);
  const t = S.thread;
  if(!S.open || !t){ $('#read').innerHTML = `<div class="empty" style="margin:auto"><b>No message open</b>Pick a conversation on the left.</div>`; return; }
  const users = B.users;
  let h = `<div class="rhead"><div class="rtools"><button class="btn sm ghost back" data-back>← Back</button>
     ${t.folder!=='archive'?'<button class="btn sm" data-fold="archive">Archive</button>':'<button class="btn sm" data-fold="inbox">Move to Inbox</button>'}<button class="btn sm" data-labelmenu>Label ▾</button><button class="btn sm" data-unread>Mark unread</button>${t.folder==='trash'?'<button class="btn sm" data-fold="inbox">Restore</button>':'<button class="btn sm" data-fold="trash">Trash</button>'}<span class="sp"></span>
     <label class="asg" for="asg">Owner <select id="asg"><option value="">Anyone</option>${users.map(u=>`<option value="${u.id}" ${t.owner===u.id?'selected':''}>${esc(u.name)}</option>`).join('')}</select></label>
     <label class="asg" for="fup">Follow up <select id="fup"><option value="off">Off</option>${[['2d','If no reply in 2 days'],['3d','If no reply in 3 days'],['7d','If no reply in 1 week']].map(([k,l])=>`<option value="${k}" ${t.follow===k?'selected':''}>${l}</option>`).join('')}</select></label></div>
     <h2>${esc(t.subject)}</h2>
     <div class="linkbar">${t.labels.map(id=>{const l=lab(id);return l?`<span class="lb" style="${lbStyle(l.color)}">${esc(l.name)}</span>`:''}).join('')}
       ${t.link?`<span class="pill p-good">${esc(t.link.type==='caregiver'?'Caregiver':t.link.type==='client'?'Client':'Contact')} · ${t.link.url?`<a href="${esc(t.link.url)}" target="_blank">${esc(t.link.name)}</a>`:esc(t.link.name)}</span><button class="btn sm ghost" data-link>Change</button>`:`<button class="btn sm ghost" data-link>+ Link to a client or caregiver</button>`}
       ${t.viewing?`<span class="pill p-warn"><span class="dot w"></span>${esc(t.viewing)} is looking at this now</span>`:''}</div></div>`;
  if(t.fax_copy) h += `<div class="waitline">This is RingCentral's email copy of a fax. The fax itself is in the <a href="#" data-gofax="${t.fax_id||''}">Fax tab</a>, where you file it.</div>`;
  if(t.agent) h += `<div class="ai"><div class="h">${ic('agent')} ${esc(t.agent.name)}${t.agent.did?' · '+esc(t.agent.did):''}</div>${t.agent.summary&&t.agent.summary.length?`<ul>${t.agent.summary.map(x=>`<li>${esc(x)}</li>`).join('')}</ul>`:''}</div>`;
  const M=t.messages;
  h += M.map((m,i) => { const col = i < M.length-1 && M.length>2; const isAgent=/agent/i.test(m.from||'');
    return `<div class="msg ${col?'col':''}"><div class="mh" data-toggle><span class="av ${isAgent?'ag':''}">${esc(ini(m.from))}</span>
      <div class="who2"><b>${esc(m.from)}</b><span>&lt;${esc(m.email)}&gt; to ${esc(m.to||'')}${m.cc?' · cc '+esc(m.cc):''}</span></div><span class="tm">${esc(m.t)}${m.status==='test'?'<div><span class="pill p-warn">Test mode · not sent</span></div>':m.status==='failed'?`<div><span class="pill p-crit" title="${esc(m.error)}">Not sent</span></div>`:''}</span></div>
      <div class="mb">${esc(m.body)}${m.in?'':sigBlock(m.sig)}</div>
      ${m.atts.length?`<div class="atts">${m.atts.map(a=>`<div class="att"><span class="ic">${esc((a.name.split('.').pop()||'').toUpperCase().slice(0,3))}</span><div><b>${esc(a.name)}</b><span>${a.size?Math.max(1,Math.round(a.size/1024))+' KB':''}${a.filed?' · filed as “'+esc(a.filed)+'”':''}</span></div><a class="btn sm" href="${url('att',a.id)}" target="_blank">Open</a>${m.in||a.filed?`<button class="btn sm ${a.filed?'':'pri'}" data-save="${a.id}">${a.filed?'Filed ✓':'Save to chart'}</button>`:''}</div>`).join('')}</div>`:''}</div>`; }).join('');
  if(t.draft){
    h += `<div class="draft"><div class="dh">${ic('agent')} <b>${esc(t.draft.agent)} drafted a reply</b>${t.draft.reason?' · '+esc(t.draft.reason):''} · nothing is sent until someone OKs it</div>
      <div class="db">${S.edit?`<textarea id="draftEdit" rows="8">${esc(t.draft.body)}</textarea>`:esc(t.draft.body)}<div class="sig">${esc(B.me.signature)}</div></div>
      ${B.can_send?`<div class="dbar"><button class="btn amb" data-dsend>Approve &amp; send as ${esc(B.me.name)}</button><button class="btn" data-dedit>${S.edit?'Done editing':'Edit'}</button><button class="btn ghost" data-ddiscard>Discard</button><span class="why">Sends from ${esc(S.status?.mailbox)} with your signature</span></div>`:''}</div>`;
  }
  if(B.can_send && !['spam','trash'].includes(t.folder) && !t.fax_copy){
    const to = t.email && t.email!==S.status?.mailbox ? t.email : '';
    h += `<div class="replybox"><div class="rb-from">From <b>${esc(B.me.name)} · ${esc(B.agency)}</b> &lt;${esc(S.status?.mailbox)}&gt; <span style="margin-left:auto;display:flex;gap:6px;align-items:center">To <input id="rTo" value="${esc(to)}" style="border:1px solid var(--line);border-radius:8px;padding:3px 7px;min-width:200px"></span></div>
      <label for="replyTxt" hidden>Reply</label><textarea id="replyTxt" placeholder="Reply…"></textarea>
      <div class="rb-sig">${esc(B.me.signature)}</div>
      <div class="rb-bar"><button class="btn pri" data-reply>Send</button><button class="btn" data-replyfull>Open in full compose</button><span style="margin-left:auto;font-size:11.5px;color:var(--faint)">Your signature is added · 10 seconds to undo</span></div></div>`;
  }
  $('#read').innerHTML = h;
}
function all(){ itabs(); rail(); renderList(); renderRead(); banner(); }

// ---------------------------------------------------------------- compose + send
let pending = null;
function queueSend(fd, doneMsg){
  if(pending){ clearTimeout(pending.t); }
  const go = async () => { pending=null; try{ const j = await api(U.send, {method:'POST', body:fd}); toast(j.message); if(j.thread){ S.open=j.thread; } loadList(true); }catch(e){ toast(e.message); } };
  pending = {t: setTimeout(go, 10000)};
  toast('Sending in 10 seconds…', () => { clearTimeout(pending.t); pending=null; toast('Not sent'); });
}
function composeWin(pre){
  pre = pre||{};
  $('#layer').innerHTML = `<div class="cw" role="dialog" aria-label="New message"><div class="ch">${pre.thread?'Reply':'New message'}<button data-cclose aria-label="Close">×</button></div>
    <div class="cf"><label>From</label><span style="flex:1"><b>${esc(B.me.name)} · ${esc(B.agency)}</b> <span style="color:var(--faint)">&lt;${esc(S.status?.mailbox)}&gt;</span></span></div>
    <div class="cf" style="position:relative"><label for="cTo">To</label><input id="cTo" autocomplete="off" placeholder="Type a name — clients, caregivers, contacts on file — or an email" value="${esc(pre.to||'')}"><div class="ac" id="acTo" hidden></div></div>
    <div class="cf"><label for="cCc">Cc</label><input id="cCc" autocomplete="off"></div>
    <div class="cf"><label for="cSub">Subject</label><input id="cSub" value="${esc(pre.sub||'')}"></div>
    <div class="cf"><label for="cLab">Label</label><select id="cLab"><option value="">No label</option>${S.labels.map(l=>`<option value="${l.id}">${esc(l.name)}</option>`).join('')}</select></div>
    <label for="cBody" hidden>Message</label><textarea id="cBody">${esc(pre.body||'')}</textarea>
    <div class="rb-sig">${esc(B.me.signature)}</div>
    <div class="attrow" id="cAtt"></div>
    <div class="rb-bar"><button class="btn pri" data-csend>Send</button><button class="btn" data-attach>Attach from chart</button><label class="btn" style="cursor:pointer">Upload<input type="file" id="cFiles" multiple hidden></label><span style="margin-left:auto;font-size:11.5px;color:var(--faint)">10 seconds to undo</span></div></div>`;
  S.compose = {thread: pre.thread||null, docs: [], draft: pre.draft||null};
  bindAc($('#cTo'), $('#acTo'), 'email', p => { $('#cTo').value = p.email; });
  $('#cFiles').addEventListener('change', drawAtt);
  (pre.to? $('#cBody') : $('#cTo')).focus();
}
function drawAtt(){
  const f=[...($('#cFiles')?.files||[])].map(x=>`<span>${ic('clip',12)} ${esc(x.name)}</span>`);
  const d=(S.compose?.docs||[]).map(x=>`<span>${ic('clip',12)} ${esc(x.name)} <button data-rmdoc="${x.id}" aria-label="Remove">×</button></span>`);
  $('#cAtt').innerHTML = f.concat(d).join('');
}
function sendCompose(){
  const to=$('#cTo').value.trim(); if(!to){ toast('Add who it goes to'); $('#cTo').focus(); return; }
  const body=$('#cBody').value.trim(); if(!body){ toast('Write a message first'); $('#cBody').focus(); return; }
  const fd=new FormData(); fd.append('to',to); fd.append('cc',$('#cCc').value); fd.append('subject',$('#cSub').value); fd.append('body',body);
  if($('#cLab').value) fd.append('label',$('#cLab').value);
  if(S.compose.thread) fd.append('thread_id',S.compose.thread);
  if(S.compose.draft) fd.append('draft_id',S.compose.draft);
  S.compose.docs.forEach(d=>fd.append('docs[]',d.id)); [...$('#cFiles').files].forEach(f=>fd.append('files[]',f));
  $('#layer').innerHTML=''; queueSend(fd);
}
// people autocomplete (shared)
function bindAc(input, box, mode, pick){
  let t=null;
  input.addEventListener('input', () => { clearTimeout(t); const q=input.value.trim(); if(q.length<2||q.includes('@')&&mode==='email'){ box.hidden=true; return; }
    t=setTimeout(async()=>{ try{ const L = await api(U.people+'?'+new URLSearchParams({q, mode})); box.innerHTML = L.length? L.map((p,i)=>`<button type="button" data-pick="${i}"><b>${esc(p.name)}</b><span>${esc(p.kind)}${p.email&&mode==='email'?' · '+esc(p.email):''}${p.fax&&mode==='fax'?' · fax '+esc(p.fax):''}</span></button>`).join('') : '<div class="acn">No one on file matches. Type the full address.</div>';
      box.hidden=false; box.querySelectorAll('[data-pick]').forEach(b=>b.onclick=()=>{ pick(L[+b.dataset.pick]); box.hidden=true; }); }catch(e){} }, 220); });
  input.addEventListener('blur', ()=>setTimeout(()=>box.hidden=true, 200));
}
// chart document picker
function docPicker(onPick, typeFilter){
  const layer=document.createElement('div'); layer.className='sublayer';
  layer.innerHTML = `<div class="scrim" data-subclose></div><div class="modal" role="dialog" aria-label="Attach from chart"><div class="dhd"><h3>Attach from a chart</h3><button class="btn sm" data-subclose>Close</button></div><div class="dbd">
   <div class="fg" style="position:relative"><label for="dpP">Person</label><input id="dpP" autocomplete="off" placeholder="Type a client or caregiver name"><div class="ac" id="acDp" hidden></div></div>
   <div id="dpList" class="docpick"><span class="muted">Pick a person to see their documents.</span></div></div></div>`;
  root.appendChild(layer);
  layer.addEventListener('click', e=>{ if(e.target.closest('[data-subclose]')) layer.remove(); });
  bindAc(layer.querySelector('#dpP'), layer.querySelector('#acDp'), typeFilter||'file', async p => {
    layer.querySelector('#dpP').value=p.name;
    const docs = await api(U.docs+'?'+new URLSearchParams({type:p.type, id:p.id}));
    layer.querySelector('#dpList').innerHTML = docs.length ? docs.map(d=>`<button type="button" class="docrow" data-doc="${d.id}"><b>${esc(d.name)}</b><span>${esc(d.category||'')} · ${esc(d.date||'')}</span></button>`).join('') : '<span class="muted">No documents on this chart yet.</span>';
    layer.querySelectorAll('[data-doc]').forEach(b=>b.onclick=()=>{ const d=docs.find(x=>x.id==b.dataset.doc); onPick(d, p); layer.remove(); });
  });
  layer.querySelector('#dpP').focus();
}

// ---------------------------------------------------------------- save to chart
function fileName(p, type, period, ext){ const parts=String(p||'').trim().split(/\s+/); const last=parts.length>1?parts.pop():''; const who=last?`${last}, ${parts.join(' ')}`:parts.join(' ');
  return [who,type,period].filter(x=>String(x||'').trim()).join(' – ').replace(/[\\/:*?"<>|]+/g,'-')+'.'+(ext||'pdf'); }
function saveDialog(meta, origName, endpoint, after){
  const m = Object.assign({person_type:'client', person_id:null, person_name:'', type:'Correspondence', period:'', category:''}, meta||{});
  const ext = (origName.split('.').pop()||'pdf').toLowerCase();
  const cats = () => m.person_type==='caregiver' ? B.cgCats : B.clientCats;
  $('#layer').innerHTML = `<div class="scrim" data-sclose></div><div class="modal" role="dialog" aria-label="Save to chart"><div class="dhd"><h3>Save to chart</h3><button class="btn sm" data-sclose>Close</button></div><div class="dbd">
    <p class="muted" style="margin:0">${m.person_id?'Filled in from the message. Check it, change anything, then save.':'Pick whose chart this belongs on.'}</p>
    <div class="att" style="background:var(--p2)"><span class="ic">${esc(ext.toUpperCase().slice(0,3))}</span><div><b>${esc(origName)}</b><span>original name</span></div></div>
    <div class="fg" style="position:relative"><label for="svP">Person</label><input id="svP" autocomplete="off" value="${esc(m.person_name)}" placeholder="Type a client or caregiver name"><div class="ac" id="acSv" hidden></div></div>
    <div class="fg"><label for="svD">Document type</label><select id="svD">${B.types.map(t=>`<option ${t===m.type?'selected':''}>${esc(t)}</option>`).join('')}</select></div>
    <div class="fg"><label for="svF">Chart folder</label><select id="svF"></select></div>
    <div class="fg"><label for="svPer">Date or period</label><input id="svPer" value="${esc(m.period||'')}" placeholder="2026-09-28 or Aetna 2026-10-01 to 2027-03-31"></div>
    <div class="fnbox"><span>Saved as</span><b id="fnPrev"></b><small>Every file follows: Last, First – Document type – Date or period</small></div>
    <div class="note-ok">The same file is never saved twice — Serenity Cares checks the chart first.</div>
    <div style="display:flex;gap:8px"><button class="btn pri" id="svGo">Save</button><button class="btn ghost" data-sclose>Cancel</button></div></div></div>`;
  const draw = () => { const cs=cats(); const cur=m.category||B.typeCats[$('#svD').value]||cs[0];
    $('#svF').innerHTML = cs.map(c=>`<option ${c===cur?'selected':''}>${esc(c)}</option>`).join('') + (cs.includes(cur)?'':`<option selected>${esc(cur)}</option>`);
    $('#fnPrev').textContent = m.person_name ? fileName(m.person_name, $('#svD').value, $('#svPer').value, ext) : '(pick a person)';
    $('#svGo').textContent = 'Save to '+(m.person_name||'chart'); };
  draw();
  bindAc($('#svP'), $('#acSv'), 'file', p => { m.person_type=p.type; m.person_id=p.id; m.person_name=p.name; $('#svP').value=p.name; m.category=''; draw(); });
  $('#svD').addEventListener('change', ()=>{ m.category=''; draw(); }); $('#svPer').addEventListener('input', draw); $('#svF').addEventListener('change', ()=>{ m.category=$('#svF').value; });
  $('#svGo').addEventListener('click', async () => {
    if(!m.person_id){ toast('Pick the client or caregiver first'); $('#svP').focus(); return; }
    try{ const j = await post(endpoint, {person_type:m.person_type, person_id:m.person_id, type:$('#svD').value, period:$('#svPer').value, category:$('#svF').value}); $('#layer').innerHTML=''; toast(j.message); after&&after(); }catch(e){ toast(e.message); }
  });
}

// ---------------------------------------------------------------- label menu, link
function labelMenu(anchor, ids){
  root.querySelectorAll('.menu').forEach(m=>m.remove());
  const r=anchor.getBoundingClientRect(), rr=root.getBoundingClientRect();
  const one = ids.length===1 ? (S.thread?.id===ids[0] ? S.thread.labels : (S.rows.find(x=>x.id===ids[0])?.labels||[])) : [];
  const m=document.createElement('div'); m.className='menu'; m.style.top=(r.bottom-rr.top+4)+'px'; m.style.left=Math.max(0,Math.min(r.left-rr.left, rr.width-250))+'px';
  m.innerHTML = (S.labels.length? S.labels.map(l=>`<label><input type="checkbox" value="${l.id}" ${one.includes(l.id)?'checked':''}><span class="sw" style="background:${esc(l.color)}"></span>${esc(l.name)}</label>`).join('') : '<div class="acn">No labels yet.</div>')
    + `<div class="mf"><input id="nlName" placeholder="New label" style="flex:1;border:1px solid var(--line2);border-radius:8px;padding:4px 7px;min-width:0"><button class="btn sm pri" data-lapply>Apply</button></div>`;
  root.appendChild(m);
  m.addEventListener('click', async e => { e.stopPropagation(); if(!e.target.closest('[data-lapply]')) return;
    try{
      const nm=m.querySelector('#nlName').value.trim(); let newId=null;
      if(nm){ const j=await post(U.label,{name:nm}); newId=j.id; }
      const on=[...m.querySelectorAll('input[type=checkbox]:checked')].map(i=>+i.value); if(newId) on.push(newId);
      if(ids.length===1){ const add=on.filter(x=>!one.includes(x)), remove=one.filter(x=>!on.includes(x)); await post(url('change',ids[0]),{add,remove}); }
      else { await post(U.bulk,{ids,action:'label',label:on}); }
      m.remove(); S.sel.clear(); toast('Labels updated'); await loadList(true);
    }catch(err){ toast(err.message); } });
  setTimeout(()=>document.addEventListener('click', function h(){ m.remove(); document.removeEventListener('click',h); }),0);
}
function linkDialog(){
  $('#layer').innerHTML = `<div class="scrim" data-sclose></div><div class="modal" role="dialog" aria-label="Link"><div class="dhd"><h3>Link to a person</h3><button class="btn sm" data-sclose>Close</button></div><div class="dbd">
   <div class="fg" style="position:relative"><label for="lkP">Person</label><input id="lkP" autocomplete="off" placeholder="Client, caregiver or contact"><div class="ac" id="acLk" hidden></div></div>
   ${S.thread?.link?'<button class="btn ghost" data-unlink>Remove the link</button>':''}</div></div>`;
  bindAc($('#lkP'), $('#acLk'), 'link', async p => { try{ const j=await post(url('meta',S.open),{link_type:p.type, link_id:p.id}); $('#layer').innerHTML=''; toast(j.message); openThread(S.open,true); }catch(e){ toast(e.message); } });
  $('#lkP').focus();
}
function settings(){
  const st=S.status||{};
  $('#layer').innerHTML = `<div class="scrim" data-sclose></div><aside class="drawer" role="dialog" aria-label="Inbox settings"><div class="dhd"><h3>Inbox settings</h3><button class="btn sm" data-sclose>Close</button></div><div class="dbd">
    <div class="box"><h4>Your signature · ${esc(B.me.name)}</h4><p>Added to everything you send or approve. Everyone signed in has their own.</p><label for="sigEd" hidden>Signature</label><textarea id="sigEd" rows="6">${esc(B.me.signature)}</textarea><div><button class="btn sm pri" data-sigsave>Save signature</button></div></div>
    <div class="box"><h4>Gmail connection</h4><div class="kv"><span>Mailbox</span><b>${esc(st.mailbox)}</b><span>Status</span><span>${st.connected?'<span class="pill p-good">Connected</span>':'<span class="pill p-crit">Not connected</span>'}${st.last_sync?' · last sync '+esc(new Date(st.last_sync).toLocaleString()):''}</span>
      <span>Sending</span><span>${st.email_live?'<span class="pill p-good">Live</span>':'<span class="pill p-warn">Test mode — saved, not sent</span>'}</span><span>Changes to Gmail</span><span>${st.gmail_write?'<span class="pill p-good">Two-way</span>':'<span class="pill p-soft">Read-only</span>'}</span><span>Sent as</span><span>"Your name · ${esc(B.agency)}" &lt;${esc(st.mailbox)}&gt;</span></div>
      ${st.connected?'':`<p><b>To reconnect:</b> in Google Cloud Console, set the Serenity Cares OAuth app to <b>Internal</b> (so the sign-in stops expiring every 7 days), then <a href="/settings/global/google/connect"><b>Connect Gmail</b></a> and sign in to Google as ${esc(st.mailbox)} to allow Gmail access.</p>`}</div>
    <div class="box"><h4>Agents in the Inbox</h4><p>Agents read, label and link mail, suggest where attachments go, and draft replies. A draft only goes out when someone clicks Approve &amp; send. The office signature is used only for routine sends you allow later.</p><div class="rb-sig" style="padding:0">${esc(B.office)}</div></div>
  </div></aside>`;
}

// ---------------------------------------------------------------- fax
async function loadFax(keep){
  try{ const j=await api(U.faxData); S.frows=j.rows; S.counts=Object.assign(S.counts||{}, j.counts); }catch(e){ toast(e.message); }
  if(!keep && window.innerWidth>980){ const L=fxList(); S.fopen=L[0]?.id||null; }
  all();
}
const FXS = {new:['Needs filing','p-warn'], filed:['Filed','p-good'], delivered:['Delivered','p-good'], sending:['Sending','p-soft'], failed:['Failed','p-crit'], test:['Test mode · not sent','p-warn']};
function fxList(){ const v=S.fview, q=S.q.toLowerCase(); return S.frows.filter(f=> v==='in'?f.dir==='in': v==='new'?f.dir==='in'&&f.status==='new': v==='out'?f.dir==='out': v==='failed'?f.status==='failed': true)
  .filter(f=>!q||[f.name,f.number,f.about,f.subject].join(' ').toLowerCase().includes(q)); }
function faxRail(){
  const c=f=>S.frows.filter(f).length;
  const Bt=(k,l,n,i,b)=>`<button class="fl ${S.fview===k?'on':''}" data-fv="${k}">${ic(i)}<span>${l}</span><span class="n ${b&&n?'b':''}">${n||''}</span></button>`;
  const failed=c(f=>f.status==='failed');
  $('#rail').innerHTML = (B.can_send?`<button class="compose" data-sendfax>${ic('fax')} Send fax</button>`:'')
    + Bt('new','Needs filing',c(f=>f.dir==='in'&&f.status==='new'),'inbox',true) + Bt('in','Received',c(f=>f.dir==='in'),'all') + Bt('out','Sent',c(f=>f.dir==='out'),'sent')
    + `<button class="fl ${S.fview==='failed'?'on':''}" data-fv="failed">${ic('spam')}<span>Failed</span>${failed?`<span class="ag" style="background:var(--critSoft);color:var(--crit)">${failed}</span>`:''}</button>`
    + Bt('all','All faxes',S.frows.length,'all')
    + `<div class="railnote">Every fax sent or received on ${esc(B.fax_number)} shows here. RingCentral also emails a copy of each fax; Serenity Cares matches it and keeps it out of your Email list.</div>`;
}
function faxList(){
  const L=fxList(), nm={new:'Needs filing',in:'Received',out:'Sent',failed:'Failed',all:'All faxes'}[S.fview];
  $('#lhead').innerHTML = `<h2>${nm}</h2><span class="c">${L.length}</span><div class="bulk"><button class="tb" data-fxreload title="Refresh">${ic('refresh',14)}</button></div>`; $('#tabs').innerHTML='';
  $('#list').innerHTML = L.length ? L.map(f=>{ const [sl,sc]=FXS[f.status]||['','p-soft']; const who=f.dir==='in'?(f.filed?.person||f.suggest?.person_name||f.about):f.about;
    return `<div class="row ${f.unread?'unread':''} ${S.fopen===f.id?'sel':''} ${f.status==='failed'?'urg':''}" data-fid="${f.id}" style="grid-template-columns:34px minmax(0,1fr) auto">
     <span class="av ${f.dir==='in'?'ag':''}">${f.dir==='in'?'IN':'OUT'}</span>
     <div style="min-width:0"><div class="snd">${esc(f.name)}</div><div class="snip num">${esc(f.number)}${f.pages?' · '+f.pages+' page'+(f.pages>1?'s':''):''}${who?' · '+esc(who):''}</div>
      <div class="chips"><span class="pill ${sc}">${sl}</span>${f.dir==='in'&&f.status==='new'&&f.suggest?.type?`<span class="pill p-ag">Suggested: ${esc(f.suggest.type)}</span>`:''}${f.dir==='in'&&f.status==='new'&&!f.suggest?'<span class="pill p-warn">Needs a person</span>':''}</div></div>
     <div class="tm">${esc(f.time||'')}</div></div>`; }).join('')
   : `<div class="empty"><b>Nothing in ${nm}</b>${S.fview==='new'?'Every received fax is filed.':''}</div>`;
}
function faxRead(){
  const f=S.frows.find(x=>x.id===S.fopen);
  $('#mail').classList.toggle('reading', !!f);
  if(!f){ $('#read').innerHTML = `<div class="empty" style="margin:auto"><b>No fax open</b>Pick one on the left.</div>`; return; }
  const [sl,sc]=FXS[f.status]||['','p-soft'];
  let h = `<div class="rhead"><div class="rtools"><button class="btn sm ghost back" data-back>← Back</button><span class="pill ${sc}">${sl}</span><span class="pill p-soft">${f.dir==='in'?'Received':'Sent'} · ${esc(f.date||'')}</span><span class="sp"></span>
    <a class="btn sm" href="${url('faxPdf',f.id)}" target="_blank">Open PDF</a></div>
    <h2>${f.dir==='in'?'From':'To'} ${esc(f.name)}</h2>
    <div class="linkbar"><span class="pill p-soft num">${esc(f.number)}</span>${f.pages?`<span class="pill p-soft">${f.pages} pages</span>`:''}${f.about?`<span class="pill p-good">${esc(f.about_type==='caregiver'?'Caregiver':'Client')} · ${esc(f.about)}</span>`:''}${f.by?`<span class="pill p-soft">${f.dir==='out'?'Sent by':'Handled by'} ${esc(f.by)}</span>`:''}</div></div>`;
  if(f.status==='failed') h += `<div class="urgbar">${ic('spam')}<div><b>Didn't go through.</b> ${esc(f.failure||'')} Check the number in the Directory or try again.</div>${B.can_send?'<button class="btn sm" data-fxretry>Try again</button>':''}</div>`;
  if(f.dir==='in' && f.status==='new'){
    if(f.suggest?.person_id) h += `<div class="ai"><div class="h">${ic('agent')} ${f.agent_read?'The Document Agent read this fax':'Suggested from the sender'}</div><ul>${f.agent_read?`<li>${esc(f.agent_read)}</li>`:''}<li>File to <b>${esc(f.suggest.person_name)}</b> → ${esc(f.suggest.category)} as “${esc(f.suggest.file_name)}”</li></ul><div class="acts"><button class="btn sm pri" data-fxsave>Review &amp; file</button><button class="btn sm ghost" data-fxsave="other">File somewhere else</button><button class="btn sm ghost" data-fxarchive>Not ours · archive</button></div></div>`;
    else h += `<div class="ai" style="border-color:#efc6c2;background:var(--critSoft)"><div class="h" style="color:var(--crit)">${ic('agent')} Not matched to anyone yet</div>${f.note?`<ul><li>${esc(f.note)}</li></ul>`:''}<div class="acts"><button class="btn sm pri" data-fxsave="other">File to a chart</button><button class="btn sm" data-fxarchive>Not ours · archive</button></div></div>`;
  }
  if(f.status==='filed') h += `<div class="waitline ok">${f.filed?.person?`Filed to <b>${esc(f.filed.person)}</b> → ${esc(f.filed.category)} as “${esc(f.filed.name)}”`:'Archived — not filed to a chart'} by ${esc(f.filed?.by||'staff')}</div>`;
  if(f.dir==='out') h += `<div class="waitline">${esc(f.subject||'')}${f.files.length?' · '+f.files.map(x=>esc(x.name)).join(', '):''}${f.status==='delivered'?' · <b>delivered</b>':''}</div>`;
  if(f.files.length) h += `<div class="atts" style="padding:14px 22px">${f.files.map(x=>`<div class="att"><span class="ic">PDF</span><div><b>${esc(x.name)}</b><span>${x.size?Math.round(x.size/1024)+' KB':''}</span></div><a class="btn sm" href="${url('faxPdf',f.id)}" target="_blank">Open</a></div>`).join('')}</div>`;
  else if(f.dir==='in') h += `<div class="waitline" style="margin-bottom:16px">The fax PDF downloads from RingCentral the first time you open or file it.</div>`;
  if(f.email_copy) h += `<div class="emailcopy">${ic('inbox')} RingCentral's email copy of this fax was matched and kept out of your Email list. <a href="#" data-gothread="${f.email_copy}">See the email</a></div>`;
  $('#read').innerHTML = h;
}
function sendFaxDlg(pre){
  const st={contact:null, client:null, doc:null};
  $('#layer').innerHTML = `<div class="scrim" data-sclose></div><div class="modal" role="dialog" aria-label="Send fax"><div class="dhd"><h3>Send fax</h3><button class="btn sm" data-sclose>Close</button></div><div class="dbd">
   <div class="fg" style="position:relative"><label for="fxTo">To</label><input id="fxTo" autocomplete="off" placeholder="Doctor, DHS office, health plan — or a fax number"><div class="ac" id="acFx" hidden></div></div>
   <div class="fg" style="position:relative"><label for="fxAbout">About client</label><input id="fxAbout" autocomplete="off" placeholder="Optional — the fax is saved to their chart"><div class="ac" id="acFxc" hidden></div></div>
   <div class="fg"><label>Document</label><div class="docpick" id="fxDocs"><span class="muted">Pick the client to choose from their chart, or upload a PDF.</span></div></div>
   <div class="fg"><label for="fxFile">Or upload</label><input type="file" id="fxFile" accept=".pdf,.tif,.tiff,.png,.jpg,.jpeg"></div>
   <div class="fg"><label for="fxNote">Cover note</label><input id="fxNote" placeholder="Please complete Section 3 and fax back to ${esc(B.fax_number)}"></div>
   <p class="muted" style="margin:0;font-size:12px">Sends from ${esc(B.fax_number)} with the Supportive Solutions cover sheet.</p>
   <div style="display:flex;gap:8px"><button class="btn pri" id="fxGo">Send fax</button><button class="btn ghost" data-sclose>Cancel</button></div></div></div>`;
  bindAc($('#fxTo'), $('#acFx'), 'fax', p => { if(p.type==='contact'){ st.contact=p; $('#fxTo').value=p.name+(p.fax?' · '+p.fax:''); } else { toast('Pick a Directory contact with a fax number, or type the number'); } });
  $('#fxTo').addEventListener('input', ()=>{ st.contact=null; });
  if(pre && pre.contact){ st.contact=pre.contact; $('#fxTo').value=pre.contact.name+(pre.contact.fax?' · '+pre.contact.fax:''); }
  bindAc($('#fxAbout'), $('#acFxc'), 'file', async p => { if(p.type!=='client'){ toast('Pick a client'); return; } st.client=p; $('#fxAbout').value=p.name;
    const docs=await api(U.docs+'?'+new URLSearchParams({type:'client', id:p.id}));
    $('#fxDocs').innerHTML = docs.length? docs.map(d=>`<label><input type="radio" name="fxdoc" value="${d.id}"> ${esc(d.name)} <span class="muted">${esc(d.category||'')}</span></label>`).join('') : '<span class="muted">No documents on this chart.</span>'; });
  $('#fxGo').addEventListener('click', async () => {
    const fd=new FormData(); const typed=$('#fxTo').value.trim();
    if(st.contact) fd.append('contact_id', st.contact.id); else if(/\d{7,}/.test(typed.replace(/\D/g,''))) fd.append('recipient_fax', typed); else { toast('Pick a contact with a fax number or type the fax number'); return; }
    if(st.client) fd.append('client_id', st.client.id);
    const doc=root.querySelector('input[name=fxdoc]:checked'); if(doc) fd.append('document_id', doc.value);
    const file=$('#fxFile').files[0]; if(file) fd.append('file', file);
    if(!doc && !file){ toast('Pick a document or upload a PDF'); return; }
    fd.append('cover_note', $('#fxNote').value);
    try{ const j=await api(U.faxSend,{method:'POST', body:fd}); $('#layer').innerHTML=''; toast(j.message); S.fview='out'; await loadFax(true); S.fopen=j.id; all(); }catch(e){ toast(e.message); }
  });
  $('#fxTo').focus();
}

// ---------------------------------------------------------------- events
root.addEventListener('click', async e => {
  const el = e.target.closest('button,[data-id],[data-fid],a,input'); if(!el) return; const d=el.dataset;
  try{
  if(d.itab){ S.tab=d.itab; S.q=''; $('#q').value=''; $('#q').placeholder = S.tab==='fax'?'Search faxes by sender, number or client':'Search mail, people, attachments'; if(S.tab==='fax') await loadFax(); else all(); return; }
  if(d.v){ S.view=d.v; S.sel.clear(); S.ftab='all'; S.open=null; S.thread=null; await loadList(); return; }
  if(d.ftab){ S.ftab=d.ftab; renderList(); return; }
  if(d.compose!==undefined){ composeWin(); return; }
  if(d.cclose!==undefined){ $('#layer').innerHTML=''; return; }
  if(d.csend!==undefined){ sendCompose(); return; }
  if(d.attach!==undefined){ docPicker(doc => { if(!S.compose.docs.find(x=>x.id===doc.id)) S.compose.docs.push(doc); drawAtt(); }); return; }
  if(d.rmdoc){ S.compose.docs=S.compose.docs.filter(x=>x.id!=d.rmdoc); drawAtt(); return; }
  if(d.settings!==undefined || el.closest('#vxSettings')){ e.preventDefault(); settings(); return; }
  if(d.sclose!==undefined){ $('#layer').innerHTML=''; return; }
  if(d.sigsave!==undefined){ const v=$('#sigEd').value; const j=await post(U.sig,{signature:v}); B.me.signature=v; toast(j.message); renderRead(); return; }
  if(d.newlabel!==undefined){ labelMenu(el, S.open?[S.open]:[]); e.stopPropagation(); return; }
  if(d.star){ e.stopPropagation(); const t=S.rows.find(x=>x.id==d.star); t.star=!t.star; renderList(); await post(url('change',t.id),{star:t.star}); return; }
  if(d.sel){ e.stopPropagation(); const id=+d.sel; S.sel.has(id)?S.sel.delete(id):S.sel.add(id); renderList(); return; }
  if(el.id==='selAll'){ if(el.checked) listRows().forEach(t=>S.sel.add(t.id)); else S.sel.clear(); renderList(); return; }
  if(d.bulk){ const ids=[...S.sel]; if(d.bulk==='label'){ e.stopPropagation(); labelMenu(el, ids); return; }
    const j=await post(U.bulk,{ids, action:d.bulk}); if(ids.includes(S.open) && d.bulk!=='read'){ S.open=null; S.thread=null; } S.sel.clear(); toast(j.message); await loadList(true); return; }
  if(d.sync!==undefined){ const j=await post(U.sync); toast(j.message); await loadList(true); return; }
  if(d.id && !e.target.closest('input,button')){ openThread(+d.id); return; }
  if(d.back!==undefined){ if(S.tab==='fax') S.fopen=null; else { S.open=null; S.thread=null; } all(); return; }
  if(d.toggle!==undefined){ el.closest('.msg').classList.toggle('col'); return; }
  if(d.labelmenu!==undefined){ e.stopPropagation(); labelMenu(el,[S.open]); return; }
  if(d.fold){ const j=await post(url('change',S.open),{folder:d.fold}); toast(j.message); if(d.fold!=='inbox'){ S.open=null; S.thread=null; } await loadList(true); return; }
  if(d.unread!==undefined){ await post(url('change',S.open),{unread:true}); toast('Marked unread'); S.open=null; S.thread=null; await loadList(true); return; }
  if(d.link!==undefined){ linkDialog(); return; }
  if(d.unlink!==undefined){ const j=await post(url('meta',S.open),{link_type:'none'}); $('#layer').innerHTML=''; toast(j.message); openThread(S.open,true); return; }
  if(d.save){ const a=S.thread.messages.flatMap(m=>m.atts).find(x=>x.id==d.save); if(a.filed){ toast('Already filed as “'+a.filed+'”'); return; } saveDialog(a.suggest, a.name, url('file',a.id), ()=>openThread(S.open,true)); return; }
  if(d.dedit!==undefined){ if(S.edit){ S.thread.draft.body=$('#draftEdit').value; } S.edit=!S.edit; renderRead(); return; }
  if(d.ddiscard!==undefined){ const j=await post(url('draftDiscard',S.thread.draft.id)); toast(j.message); openThread(S.open,true); loadList(true); return; }
  if(d.dsend!==undefined){ const body=S.edit?$('#draftEdit').value:S.thread.draft.body; const t=S.thread; const to=t.email&&t.email!==S.status?.mailbox?t.email:''; if(!to){ composeWin({to:'',sub:'',body,thread:t.id,draft:t.draft.id}); return; }
    const fd=new FormData(); fd.append('to',to); fd.append('body',body); fd.append('thread_id',t.id); fd.append('draft_id',t.draft.id); S.edit=false; queueSend(fd); return; }
  if(d.reply!==undefined){ const v=$('#replyTxt').value.trim(), to=$('#rTo').value.trim(); if(!v){ toast('Write a reply first'); $('#replyTxt').focus(); return; } if(!to){ toast('Add who it goes to'); $('#rTo').focus(); return; }
    const fd=new FormData(); fd.append('to',to); fd.append('body',v); fd.append('thread_id',S.open); $('#replyTxt').value=''; queueSend(fd); return; }
  if(d.replyfull!==undefined){ composeWin({to:$('#rTo').value, body:$('#replyTxt').value, thread:S.open, sub:''}); return; }
  if(d.gofax!==undefined){ e.preventDefault(); S.tab='fax'; S.fview='all'; await loadFax(true); if(d.gofax) S.fopen=+d.gofax; all(); return; }
  if(d.gothread){ e.preventDefault(); S.tab='email'; S.view='all'; await loadList(true); openThread(+d.gothread); return; }
  // fax
  if(d.fv){ S.fview=d.fv; const L=fxList(); S.fopen = window.innerWidth>980&&L[0]?L[0].id:null; all(); if(S.fopen) post(url('faxOpen',S.fopen)); return; }
  if(d.fid){ S.fopen=+d.fid; const f=S.frows.find(x=>x.id===S.fopen); if(f) f.unread=false; all(); post(url('faxOpen',S.fopen)); return; }
  if(d.fxreload!==undefined){ await loadFax(true); toast('Up to date'); return; }
  if(d.sendfax!==undefined){ sendFaxDlg(); return; }
  if(d.fxsave!==undefined){ const f=S.frows.find(x=>x.id===S.fopen); const meta = d.fxsave==='other' ? {type:'Fax', period:(f.date||'')} : Object.assign({}, f.suggest); saveDialog(meta, 'fax.pdf', url('faxFile',f.id), ()=>loadFax(true)); return; }
  if(d.fxarchive!==undefined){ const j=await post(url('faxArchive',S.fopen)); toast(j.message); await loadFax(true); return; }
  if(d.fxretry!==undefined){ const j=await post(url('faxRetry',S.fopen)); toast(j.message); await loadFax(true); return; }
  }catch(err){ toast(err.message); }
});
root.addEventListener('change', async e => {
  try{
    if(e.target.id==='asg'){ const j=await post(url('meta',S.open),{owner:e.target.value?+e.target.value:null}); toast(j.message); loadList(true); }
    if(e.target.id==='fup'){ const j=await post(url('meta',S.open),{follow:e.target.value}); toast(j.message); loadList(true); }
  }catch(err){ toast(err.message); }
});
document.addEventListener('keydown', e => { if(e.key==='Escape' && $('#layer').innerHTML){ $('#layer').innerHTML=''; } });
let qt=null; $('#q').addEventListener('input', e => { S.q=e.target.value; clearTimeout(qt); if(S.tab==='fax'){ renderList(); return; } qt=setTimeout(()=>loadList(), 300); });
setInterval(()=>{ if(document.hidden || $('#layer').innerHTML) return; if(S.tab==='email') loadList(true); else loadFax(true); }, 90000);

// Deep links: ?thread=ID opens an email · ?tab=fax&compose=1 opens Send fax (old Communications "New eFax" links land here).
if(S.tab==='fax'){ loadFax().then(()=>{ if(B.compose && B.can_send) sendFaxDlg(B.fax_contact ? {contact:B.fax_contact} : null); }); }
else if(B.thread){ S.view='all'; loadList(true).then(()=>openThread(+B.thread)); }
else { loadList(); if(B.compose && B.mail_to && B.can_send) composeWin({to:B.mail_to}); }
})();

</script>
@endverbatim
@endsection
