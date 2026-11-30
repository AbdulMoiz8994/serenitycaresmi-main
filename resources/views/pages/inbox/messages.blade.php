@extends('layouts.app')

@section('content')
@php
    $n9 = 999999999;
    $vmUrls = [
        'data' => route('msgs.data'), 'show' => route('msgs.show', $n9), 'send' => route('msgs.send', $n9), 'status' => route('msgs.status', $n9),
        'start' => route('msgs.start'), 'people' => route('msgs.people'), 'link' => route('msgs.link', $n9), 'draftDiscard' => route('msgs.draft-discard', $n9), 'rules' => route('msgs.rules'),
        'logCall' => route('msgs.calls.log'), 'note' => route('msgs.note', $n9),
    ];
@endphp
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Sora:wght@300..800&family=Instrument+Sans:wght@400..700&display=swap">
<style>
.vm{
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
.vm *{box-sizing:border-box}
.vm button,.vm input,.vm select,.vm textarea{font:inherit;color:inherit}
.vm input,.vm select,.vm textarea{background-color:var(--card);color:var(--ink);color-scheme:light}
.vm button{cursor:pointer}
.vm :focus-visible{outline:2px solid var(--brand3);outline-offset:2px}
.vm .num{font-variant-numeric:tabular-nums}
.vm .main{min-width:0;padding:16px 18px 18px;display:flex;flex-direction:column;gap:12px}
.vm .top{display:flex;align-items:center;gap:12px;flex-wrap:wrap}
.vm .top h1{font-family:var(--disp);font-size:24px;margin:0;letter-spacing:-.02em}
.vm .search{flex:1;min-width:220px;display:flex;align-items:center;gap:8px;background:var(--card);border:1px solid var(--line);border-radius:12px;padding:0 12px;height:40px}
.vm .search input{border:0;outline:0;flex:1;min-width:0;background:transparent}
.vm .search .chip{font-size:11.5px;background:var(--sink);border-radius:999px;padding:2px 8px;color:var(--muted);white-space:nowrap}
.vm .sync{display:flex;align-items:center;gap:8px;font-size:12px;color:var(--muted);background:var(--card);border:1px solid var(--line);border-radius:999px;padding:5px 10px 5px 8px;white-space:nowrap}
.vm .dot{width:8px;height:8px;border-radius:50%;background:var(--good);flex:none}
.vm .dot.w{background:var(--warn)}
.vm .who{display:flex;align-items:center;gap:8px;font-size:12px;color:var(--muted)}
.vm .who select{border:1px solid var(--line);border-radius:10px;padding:6px 8px;background:var(--card);font-weight:600;color:var(--ink)}
.vm .iconbtn{width:36px;height:36px;border-radius:10px;border:1px solid var(--line);background:var(--card);display:grid;place-items:center}
.vm .mail{flex:1;display:grid;grid-template-columns:232px minmax(300px,420px) minmax(0,1fr);gap:12px;min-height:640px}
.vm .pane{background:var(--card);border:1px solid var(--line);border-radius:16px;min-width:0;display:flex;flex-direction:column;overflow:hidden}
.vm .rail{padding:12px 10px;overflow:auto;gap:2px}
.vm .compose{display:flex;align-items:center;gap:10px;background:var(--brand);color:#fff;border:0;border-radius:14px;padding:12px 16px;font-weight:700;font-size:14px;margin-bottom:10px;box-shadow:0 2px 6px #C94A9A30}
.vm .compose:hover{background:var(--brand2)}
.vm .grp{font-size:10.5px;letter-spacing:.09em;text-transform:uppercase;color:var(--faint);font-weight:700;padding:12px 10px 4px;display:flex;justify-content:space-between;align-items:center}
.vm .grp small{letter-spacing:0;text-transform:none;font-weight:500;font-size:11px}
.vm .fl{display:flex;align-items:center;gap:10px;width:100%;border:0;background:none;border-radius:0 999px 999px 0;padding:6px 10px;text-align:left;color:var(--muted);font-weight:500}
.vm .fl:hover{background:var(--p2)}
.vm .fl.on{background:var(--soft);color:var(--brand);font-weight:700}
.vm .fl .n{margin-left:auto;font-size:12px;font-variant-numeric:tabular-nums}
.vm .fl.on .n,.vm .fl .n.b{font-weight:700;color:var(--ink)}
.vm .fl svg{flex:none}
.vm .sw{width:10px;height:10px;border-radius:3px;flex:none}
.vm .fl.sub{padding-left:28px}
.vm .ag{font-size:10px;font-weight:700;background:var(--amberSoft);color:var(--amberInk);border-radius:6px;padding:1px 6px;margin-left:auto}
.vm .railnote{font-size:11.5px;color:var(--faint);padding:10px;border-top:1px solid var(--line);margin-top:10px}
.vm .lhead{display:flex;align-items:center;gap:8px;padding:10px 12px;border-bottom:1px solid var(--line);min-height:52px}
.vm .lhead h2{font-family:var(--disp);font-size:16px;margin:0}
.vm .lhead .c{font-size:12px;color:var(--faint)}
.vm .bulk{display:flex;gap:4px;margin-left:auto}
.vm .tb{border:1px solid var(--line);background:var(--card);border-radius:8px;padding:4px 9px;font-size:12px;font-weight:600;color:var(--muted)}
.vm .tb:hover{border-color:var(--line2);color:var(--ink)}
.vm .tabs{display:flex;gap:2px;padding:0 8px;border-bottom:1px solid var(--line)}
.vm .tabs button{border:0;background:none;padding:9px 10px;font-weight:600;color:var(--faint);border-bottom:2px solid transparent;font-size:12.5px}
.vm .tabs button.on{color:var(--brand);border-color:var(--brand)}
.vm .list{overflow:auto;flex:1}
.vm .row{display:grid;grid-template-columns:20px 20px minmax(0,1fr) auto;gap:8px;align-items:start;padding:10px 12px;border-bottom:1px solid var(--line);cursor:pointer;position:relative;background:var(--p2)}
.vm .row.unread{background:var(--card)}
.vm .row.unread .snd,.vm .row.unread .sub1{font-weight:700;color:var(--ink)}
.vm .row:hover{box-shadow:inset 0 0 0 1px var(--line2)}
.vm .row.sel{background:var(--soft)}
.vm .row.sel::before{content:"";position:absolute;left:0;top:0;bottom:0;width:3px;background:var(--brand)}
.vm .row input{margin:3px 0 0}
.vm .star{border:0;background:none;padding:0;color:var(--line2);line-height:1}
.vm .star.on{color:var(--amber)}
.vm .snd{font-weight:500;color:var(--muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.vm .sub1{color:var(--muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.vm .snip{color:var(--faint);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;font-size:12.5px}
.vm .tm{font-size:11.5px;color:var(--faint);white-space:nowrap;text-align:right}
.vm .row.unread .tm{color:var(--ink);font-weight:700}
.vm .chips{display:flex;gap:4px;flex-wrap:wrap;margin-top:4px}
.vm .lb{font-size:10.5px;font-weight:700;border-radius:5px;padding:1px 6px;white-space:nowrap}
.vm .pill{display:inline-flex;align-items:center;gap:4px;font-size:10.5px;font-weight:700;border-radius:999px;padding:1px 7px;white-space:nowrap}
.vm .p-ag{background:var(--amberSoft);color:var(--amberInk)}
.vm .p-good{background:var(--goodSoft);color:var(--good)}
.vm .p-warn{background:var(--warnSoft);color:var(--warn)}
.vm .p-crit{background:var(--critSoft);color:var(--crit)}
.vm .p-soft{background:var(--sink);color:var(--muted)}
.vm .clip{color:var(--faint);font-size:11px}
.vm .empty{padding:40px 20px;text-align:center;color:var(--faint)}
.vm .empty b{display:block;color:var(--muted);font-size:14px;margin-bottom:4px}
.vm .read{overflow:auto}
.vm .rhead{padding:16px 22px 10px;border-bottom:1px solid var(--line);display:flex;flex-direction:column;gap:8px}
.vm .rtools{display:flex;gap:6px;flex-wrap:wrap;align-items:center}
.vm .rtools .sp{flex:1}
.vm .rhead h2{font-family:var(--disp);font-size:20px;margin:0;letter-spacing:-.01em;text-wrap:balance}
.vm .linkbar{display:flex;gap:8px;flex-wrap:wrap;align-items:center;font-size:12px}
.vm .linkbar a{color:var(--brand2);font-weight:600;text-decoration:none}
.vm .ai{margin:14px 22px 0;border:1px solid #e9d7ad;background:#FBF6EA;border-radius:12px;padding:10px 12px;font-size:12.5px;display:grid;gap:6px}
.vm .ai .h{display:flex;gap:8px;align-items:center;font-weight:700;color:var(--amberInk);font-size:12px}
.vm .ai ul{margin:0;padding-left:18px;color:var(--ink)}
.vm .ai .acts{display:flex;gap:6px;flex-wrap:wrap}
.vm .msg{margin:12px 22px 0;border:1px solid var(--line);border-radius:12px;overflow:hidden}
.vm .mh{display:flex;gap:10px;align-items:center;padding:10px 12px;cursor:pointer}
.vm .av{width:34px;height:34px;border-radius:50%;display:grid;place-items:center;font-weight:700;font-size:12px;background:var(--soft);color:var(--brand);flex:none}
.vm .av.ag{background:var(--amberSoft);color:var(--amberInk)}
.vm .mh .who2{min-width:0;flex:1}
.vm .mh .who2 b{display:block}
.vm .mh .who2 span{font-size:12px;color:var(--faint);display:block;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.vm .mb{padding:0 14px 14px 56px;white-space:pre-wrap;font-size:13.5px;line-height:1.6;max-width:72ch}
.vm .msg.col .mb,.vm .msg.col .atts{display:none}
.vm .msg.col .mh .who2 span.pv{display:block}
.vm .atts{display:flex;gap:8px;flex-wrap:wrap;padding:0 14px 14px 56px}
.vm .att{display:flex;gap:8px;align-items:center;border:1px solid var(--line);border-radius:10px;padding:7px 10px;font-size:12px;background:var(--p2)}
.vm .att .ic{width:26px;height:30px;border-radius:4px;background:var(--critSoft);color:var(--crit);font-size:9px;font-weight:800;display:grid;place-items:center}
.vm .att b{display:block;font-size:12px}
.vm .att span{color:var(--faint);font-size:11px}
.vm .sig{color:var(--muted);font-size:12.5px;border-top:1px dashed var(--line2);margin-top:10px;padding-top:8px}
.vm .foot{font-size:10.5px;color:var(--faint);margin-top:6px}
.vm .replybox{margin:14px 22px 22px;border:1px solid var(--line2);border-radius:14px;box-shadow:0 4px 16px #C94A9A12}
.vm .rb-from{padding:8px 12px;border-bottom:1px solid var(--line);font-size:12px;color:var(--muted);display:flex;gap:8px;flex-wrap:wrap;align-items:center}
.vm .rb-from b{color:var(--ink)}
.vm .replybox textarea{width:100%;border:0;outline:0;resize:vertical;min-height:110px;padding:10px 12px;background:transparent}
.vm .rb-sig{padding:0 12px 10px;font-size:12.5px;color:var(--muted);white-space:pre-line}
.vm .rb-bar{display:flex;gap:6px;align-items:center;padding:8px 10px;border-top:1px solid var(--line);flex-wrap:wrap}
.vm .btn{border:1px solid var(--line2);background:var(--card);border-radius:10px;padding:7px 12px;font-weight:600;font-size:12.5px;display:inline-flex;align-items:center;gap:6px;color:var(--ink)}
.vm .btn:hover{border-color:var(--faint)}
.vm .btn.pri{background:var(--brand);color:#fff;border-color:var(--brand)}
.vm .btn.pri:hover{background:var(--brand2)}
.vm .btn.amb{background:var(--amber);color:var(--amberInk);border-color:var(--amber)}
.vm .btn.sm{padding:4px 9px;font-size:12px;border-radius:8px}
.vm .btn.ghost{border-color:transparent;background:none;color:var(--muted)}
.vm .btn.ghost:hover{background:var(--p2)}
.vm .draft{margin:14px 22px 0;border:1.5px solid var(--amber);border-radius:14px;background:#FFFCF4;overflow:hidden}
.vm .draft .dh{display:flex;gap:8px;align-items:center;padding:10px 12px;background:var(--amberSoft);font-size:12.5px;color:var(--amberInk);flex-wrap:wrap}
.vm .draft .db{padding:12px 14px;white-space:pre-wrap;font-size:13.5px;line-height:1.6}
.vm .draft textarea{width:100%;border:1px solid var(--line2);border-radius:10px;padding:10px;min-height:150px;background:var(--card)}
.vm .draft .dbar{display:flex;gap:6px;padding:10px 12px;border-top:1px solid #efe0b8;flex-wrap:wrap;align-items:center}
.vm .draft .why{font-size:11.5px;color:var(--muted);margin-left:auto}
.vm .chat{padding:16px 22px;display:flex;flex-direction:column;gap:10px;flex:1}
.vm .bub{max-width:min(78%,560px);padding:9px 12px;border-radius:14px;font-size:13.5px;line-height:1.5}
.vm .bub.them{background:var(--sink);border-top-left-radius:4px;align-self:flex-start}
.vm .bub.me{background:var(--brand);color:#fff;border-top-right-radius:4px;align-self:flex-end}
.vm .bub small{display:block;font-size:10.5px;opacity:.7;margin-top:3px}
.vm .day{align-self:center;font-size:11px;color:var(--faint);background:var(--p2);border-radius:999px;padding:2px 10px}
.vm .chatin{display:flex;gap:8px;padding:12px 22px 18px;border-top:1px solid var(--line);flex-wrap:wrap}
.vm .chatin input{flex:1;min-width:180px;border:1px solid var(--line2);border-radius:12px;padding:9px 12px;outline:0}
.vm .quick{display:flex;gap:6px;flex-wrap:wrap;padding:0 22px 4px}
.vm .cw{position:fixed;right:24px;bottom:0;width:min(560px,calc(100% - 32px));background:var(--card);border-radius:14px 14px 0 0;box-shadow:0 12px 40px #0f201c40;border:1px solid var(--line2);display:flex;flex-direction:column;z-index:30;max-height:88vh}
.vm .cw .ch{background:var(--brand);color:#fff;padding:10px 14px;border-radius:14px 14px 0 0;display:flex;align-items:center;font-weight:700}
.vm .cw .ch button{margin-left:auto;background:none;border:0;color:#fff;font-size:18px;line-height:1}
.vm .cf{display:flex;align-items:center;gap:8px;border-bottom:1px solid var(--line);padding:6px 14px;font-size:13px}
.vm .cf label{color:var(--faint);width:54px;flex:none}
.vm .cf input,.vm .cf select{border:0;outline:0;flex:1;min-width:0;padding:4px 0;background:transparent}
.vm .cw textarea{border:0;outline:0;resize:none;min-height:170px;padding:12px 14px;flex:1}
.vm .cw .rb-sig{padding:0 14px 10px}
.vm .scrim{position:fixed;inset:0;background:#0f201c55;z-index:40}
.vm .drawer{position:fixed;top:0;right:0;bottom:0;width:min(560px,100%);background:var(--card);z-index:41;display:flex;flex-direction:column;box-shadow:-12px 0 40px #0f201c30}
.vm .dhd{padding:18px 20px;border-bottom:1px solid var(--line);display:flex;align-items:center;gap:10px}
.vm .dhd h3{font-family:var(--disp);font-size:18px;margin:0}
.vm .dhd button{margin-left:auto}
.vm .dbd{padding:16px 20px;overflow:auto;display:grid;gap:14px}
.vm .box{border:1px solid var(--line);border-radius:12px;padding:12px 14px;display:grid;gap:8px}
.vm .box h4{margin:0;font-size:13px}
.vm .box p{margin:0;color:var(--muted);font-size:12.5px}
.vm .box textarea{border:1px solid var(--line2);border-radius:10px;padding:8px 10px;min-height:110px;width:100%}
.vm .kv{display:grid;grid-template-columns:140px 1fr;gap:6px 12px;font-size:12.5px}
.vm .kv span{color:var(--faint)}
.vm .tgl{display:flex;justify-content:space-between;align-items:center;gap:10px;font-size:12.5px}
.vm .sw2{width:36px;height:20px;border-radius:999px;background:var(--brand);position:relative;flex:none;border:0}
.vm .sw2::after{content:"";position:absolute;top:2px;right:2px;width:16px;height:16px;border-radius:50%;background:#fff}
.vm .sw2.off{background:var(--line2)}
.vm .sw2.off::after{right:auto;left:2px}
.vm .toast{position:fixed;left:50%;bottom:24px;transform:translateX(-50%);background:var(--ink);color:#fff;padding:10px 16px;border-radius:10px;font-size:13px;z-index:60;box-shadow:0 8px 24px #0005}
.vm .menu{position:absolute;z-index:20;background:var(--card);border:1px solid var(--line2);border-radius:12px;box-shadow:0 10px 30px #0f201c26;padding:6px;min-width:220px}
.vm .menu label{display:flex;gap:8px;align-items:center;padding:6px 8px;border-radius:8px;font-size:13px;cursor:pointer}
.vm .menu label:hover{background:var(--p2)}
.vm .menu .mf{border-top:1px solid var(--line);margin-top:6px;padding-top:6px;display:flex;justify-content:flex-end}
@media (max-width:1180px){.vm .mail{grid-template-columns:200px minmax(280px,360px) minmax(0,1fr)}
}
@media (max-width:980px){.vm .app{grid-template-columns:1fr}
.vm .mail{grid-template-columns:1fr;min-height:0}
.vm .rail{flex-direction:row;overflow-x:auto;padding:8px;gap:4px;align-items:center}
.vm .rail .grp,.vm .railnote{display:none}
.vm .compose{margin:0;padding:8px 12px;white-space:nowrap}
.vm .fl{white-space:nowrap;width:auto;border-radius:999px;border:1px solid var(--line)}
.vm .fl.sub{padding-left:10px}
.vm .mail.reading .lpane{display:none}
.vm .mail:not(.reading) .rpane{display:none}
.vm .back{display:inline-flex!important}

}
@media (max-width:560px){.vm .main{padding:12px 16px}
.vm .mb,.vm .atts{padding-left:14px}
.vm .rhead,.vm .msg,.vm .ai,.vm .draft,.vm .replybox{margin-left:12px;margin-right:12px}
.vm .chat,.vm .chatin,.vm .quick{padding-left:12px;padding-right:12px}
.vm .sync span.t{display:none}
.vm .search .chip{display:none}
}
@media (prefers-reduced-motion:no-preference){.vm .row,.vm .fl,.vm .btn{transition:background .12s,border-color .12s}
}
.vm .back{display:none}
.vm .modes{display:grid;grid-template-columns:1fr 1fr;gap:10px}
.vm .mode{display:flex;align-items:center;gap:12px;text-align:left;background:var(--card);border:1px solid var(--line);border-radius:14px;padding:12px 16px;color:var(--muted)}
.vm .mode b{display:block;font-family:var(--disp);font-size:16px;color:var(--ink)}
.vm .mode small{font-size:12px;color:var(--faint)}
.vm .mode .mc{margin-left:auto;font-size:12px;font-weight:700;background:var(--sink);color:var(--muted);border-radius:999px;padding:4px 10px;white-space:nowrap}
.vm .mode.on{border-color:var(--brand);box-shadow:inset 0 -3px var(--brand);color:var(--brand)}
.vm .mode.on .mc{background:var(--brand);color:#fff}
.vm .mode .mc.crit,.vm .mode.on .mc.crit{background:var(--crit);color:#fff}
.vm .row.urg{background:var(--critSoft)}
.vm .av.unk{background:var(--warnSoft);color:var(--warn)}
.vm .cht{display:inline-block;font-size:10px;font-weight:700;border-radius:4px;padding:0 5px;margin-right:2px;vertical-align:1px}
.vm .ch-app{background:var(--soft);color:var(--brand)}
.vm .ch-sms{background:var(--amberSoft);color:var(--amberInk)}
.vm .ch-vm{background:var(--sink);color:var(--muted)}
.vm .bub.me .cht{background:#ffffff2a;color:#fff}
.vm .bub.agent{background:#FBF1D9;color:var(--ink);border:1px solid #efdcaa}
.vm .bub.agent .cht{background:var(--amberSoft);color:var(--amberInk)}
.vm .bt{display:flex;align-items:center;gap:5px;font-size:11px;font-weight:700;color:var(--amberInk);margin-bottom:3px}
.vm .bt svg{width:13px;height:13px}
.vm .bf{display:flex;align-items:center;gap:5px;font-size:11.5px;margin-top:6px;font-weight:600;opacity:.85}
.vm .bf svg{width:13px;height:13px}
.vm .urgbar{margin:14px 22px 0;display:flex;gap:10px;align-items:center;background:var(--critSoft);color:var(--crit);border:1px solid #efc6c2;border-radius:12px;padding:10px 12px;font-size:12.5px;flex-wrap:wrap}
.vm .urgbar div{flex:1;min-width:200px;color:var(--ink)}
.vm .urgbar b{color:var(--crit)}
.vm .chsel{border:1px solid var(--line2);border-radius:12px;padding:8px;background:var(--card);font-weight:600}
.vm .smsnote{font-size:11.5px;color:var(--faint);padding:0 22px 16px;margin-top:-8px}
.vm .asg{display:flex;align-items:center;gap:5px;font-size:11.5px;color:var(--faint)}
.vm .asg select{border:1px solid var(--line);border-radius:8px;padding:3px 5px;font-size:12px;font-weight:600;color:var(--ink);background:var(--card)}
.vm .modal{position:fixed;top:50%;left:50%;transform:translate(-50%,-50%);width:min(560px,calc(100% - 32px));max-height:90vh;overflow:auto;background:var(--card);border-radius:16px;z-index:41;box-shadow:0 20px 60px #0f201c40}
.vm .fg{display:grid;grid-template-columns:130px 1fr;gap:10px;align-items:center;font-size:13px}
.vm .fg label{color:var(--muted);font-weight:600}
.vm .fg input,.vm .fg select{border:1px solid var(--line2);border-radius:10px;padding:8px 10px;background:var(--card);min-width:0}
.vm .fnbox{border:1.5px dashed var(--brand3);background:var(--soft);border-radius:12px;padding:10px 12px;display:grid;gap:2px}
.vm .fnbox span{font-size:11px;text-transform:uppercase;letter-spacing:.08em;color:var(--brand2);font-weight:700}
.vm .fnbox b{font-size:14px;word-break:break-word}
.vm .fnbox small{color:var(--muted);font-size:11.5px}
.vm .note-ok{display:flex;gap:8px;align-items:center;font-size:12px;color:var(--good);background:var(--goodSoft);border-radius:10px;padding:8px 10px}
.vm .muted{color:var(--muted)}
.vm .rule{display:grid;gap:4px;border-top:1px solid var(--line);padding-top:8px}
.vm .rule b{font-size:12.5px}
.vm .rule .tgl{color:var(--muted)}
@media (max-width:980px){.vm .modes{grid-template-columns:1fr 1fr}
.vm .mode small{display:none}
.vm .mode{padding:10px 12px;flex-wrap:wrap}
.vm .mode .mc{margin-left:0}
.vm .fg{grid-template-columns:1fr}
}
.vm .subtabs{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px}
.vm .stats{display:flex;gap:8px;flex-wrap:wrap}
.vm .stat{background:var(--card);border:1px solid var(--line);border-radius:12px;padding:8px 12px;display:flex;flex-direction:column;min-width:128px}
.vm .stat b{font-family:var(--disp);font-size:18px}
.vm .stat span{font-size:11.5px;color:var(--faint)}
.vm .stat.crit b{color:var(--crit)}
.vm .stat.warn b{color:var(--warn)}
.vm .statusbar{display:flex;gap:6px;flex-wrap:wrap;align-items:center;padding:10px 12px;border-bottom:1px solid var(--line)}
.vm .sc{border:1px solid var(--line);background:var(--card);border-radius:999px;padding:5px 11px;font-weight:600;font-size:12.5px;color:var(--muted);display:inline-flex;gap:6px;align-items:center}
.vm .sc i{font-style:normal;font-size:11px;font-weight:700;border-radius:999px;padding:0 6px;background:var(--sink)}
.vm .sc.on{background:var(--brand);border-color:var(--brand);color:#fff}
.vm .sc.on i{background:#ffffff30;color:#fff}
.vm .sc .d{width:8px;height:8px;border-radius:50%}
.vm .filters{display:flex;gap:6px;flex-wrap:wrap;padding:8px 12px;border-bottom:1px solid var(--line);font-size:12px;color:var(--faint);align-items:center}
.vm .filters select{border:1px solid var(--line);border-radius:8px;padding:3px 6px;font-size:12px;font-weight:600;background:var(--card);color:var(--ink)}
.vm .msgs{flex:1;display:grid;grid-template-columns:minmax(320px,440px) minmax(0,1fr);gap:12px;min-height:640px}
.vm .st{display:inline-flex;align-items:center;gap:5px;font-size:11px;font-weight:700;border-radius:999px;padding:2px 8px;white-space:nowrap}
.vm .st .d{width:7px;height:7px;border-radius:50%;background:currentColor}
.vm .st-need{background:var(--warnSoft);color:var(--warn)}
.vm .st-wait{background:var(--soft);color:var(--brand2)}
.vm .st-done{background:var(--goodSoft);color:var(--good)}
.vm .st-urg{background:var(--critSoft);color:var(--crit)}
.vm .age{font-size:11px;color:var(--faint);white-space:nowrap}
.vm .age.late{color:var(--crit);font-weight:700}
.vm .seg{display:inline-flex;border:1px solid var(--line2);border-radius:10px;overflow:hidden}
.vm .seg button{border:0;background:var(--card);padding:6px 10px;font-size:12px;font-weight:600;color:var(--muted);border-right:1px solid var(--line2)}
.vm .seg button:last-child{border-right:0}
.vm .seg button.on{background:var(--brand);color:#fff}
.vm .seg button.on.need{background:var(--warn)}
.vm .seg button.on.done{background:var(--good)}
.vm .statusline{display:flex;gap:10px;align-items:center;flex-wrap:wrap;font-size:12px;color:var(--muted)}
.vm .outbound{align-self:center;font-size:11.5px;color:var(--muted);background:var(--p2);border:1px dashed var(--line2);border-radius:10px;padding:6px 10px;max-width:90%;text-align:center}
.vm .expect{display:flex;align-items:center;gap:6px;font-size:12px;color:var(--muted);padding:0 22px 8px}
.vm .nfrom{display:flex;gap:8px;align-items:center;font-size:12px;color:var(--muted);flex-wrap:wrap}
.vm .nfrom b{color:var(--ink)}
.vm .also{font-size:12px;color:var(--brand2);font-weight:600;text-decoration:none}
.vm .bub.sys{align-self:flex-end;background:#FBF1D9;border:1px solid #efdcaa;color:var(--ink)}
@media (max-width:980px){.vm .msgs{grid-template-columns:1fr;min-height:0}
.vm .msgs.reading .lpane{display:none}
.vm .msgs:not(.reading) .rpane{display:none}
.vm .subtabs .mode small{display:none}
}
.vm .statusbar{justify-content:space-between;gap:8px}
.vm .seg.big{display:flex;flex:1 1 100%;min-width:0}
.vm .statusbar{flex-wrap:wrap;padding-bottom:6px}
.vm .statusbar .quiet{margin-left:auto}
.vm .seg.big button{flex:1;padding:8px 6px;font-size:12.5px;display:flex;gap:6px;justify-content:center;align-items:center;white-space:nowrap}
.vm .seg.big i{font-style:normal;font-size:11px;font-weight:700;background:var(--sink);color:var(--muted);border-radius:999px;padding:0 6px}
.vm .seg.big button.on i{background:#ffffff33;color:#fff}
.vm .seg button.on.need{background:var(--warn);color:#fff}
.vm .seg button.on.wait{background:var(--brand2);color:#fff}
.vm .seg button.on.done{background:var(--good);color:#fff}
.vm .quiet{border:0;background:transparent;font-size:12px;font-weight:600;color:var(--muted);padding:4px}
.vm .meta{font-size:11.5px;color:var(--faint);margin-top:2px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.vm .urgt{color:var(--crit)}
.vm .drt{color:var(--warn)}
.vm .mode .mc{padding:3px 10px}
.vm .mode .mc+.mc{margin-left:6px}
.vm .rhead2{display:flex;align-items:center;gap:12px;padding:14px 20px;border-bottom:1px solid var(--line);flex-wrap:wrap}
.vm .rh-t{flex:1;min-width:180px}
.vm .rh-t h2{font-family:var(--disp);font-size:19px;margin:0;letter-spacing:-.01em}
.vm .rh-m{font-size:12px;color:var(--faint)}
.vm .rh-a{display:flex;gap:8px;align-items:center;flex-wrap:wrap}
.vm .rh-a .seg button{padding:5px 9px}
.vm .waitline{margin:10px 20px 0;font-size:12px;color:var(--brand2);background:var(--soft);border-radius:10px;padding:7px 10px}
.vm .waitline.ok{color:var(--good);background:var(--goodSoft)}
.vm .composer{margin:0 20px 18px;border:1px solid var(--line2);border-radius:14px;padding:8px 10px;display:grid;gap:6px;box-shadow:0 4px 14px #C94A9A0f}
.vm .composer textarea{border:0;outline:0;resize:none;width:100%;padding:4px 2px;background:transparent}
.vm .composer .quick{padding:0;gap:4px}
.vm .qr{border:1px solid var(--line);background:var(--p2);border-radius:999px;padding:3px 10px;font-size:12px;color:var(--muted)}
.vm .qr:hover{color:var(--ink);border-color:var(--line2)}
.vm .cbar{display:flex;gap:6px;align-items:center;flex-wrap:wrap}
.vm .hint{font-size:11.5px;color:var(--faint);margin-right:auto}
.vm .chat{padding:16px 20px}
.vm .urgbar,.vm .draft,.vm .ai{margin-left:20px;margin-right:20px}
@media (max-width:560px){.vm .seg.big button{font-size:11.5px;padding:7px 4px}
.vm .rhead2,.vm .chat{padding-left:12px;padding-right:12px}
.vm .composer,.vm .waitline,.vm .urgbar,.vm .draft,.vm .ai{margin-left:12px;margin-right:12px}
}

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

.vm{position:relative;background:transparent;color:var(--ink);font:13.5px/1.5 var(--body)}
.vm .main{padding:0}


.vx .read>*,.vx .list>*,.vx .rail>*,.vm .read>*,.vm .list>*{flex-shrink:0}
.vx .read .chat,.vm .read .chat{flex:1 0 auto}
.vm .callc{align-self:stretch;max-width:760px;border:1px solid var(--line);border-left:4px solid var(--brand3);border-radius:12px;background:var(--card);padding:10px 14px;font-size:13.5px;line-height:1.5}
.vm .callc.in{border-left-color:var(--muted)}
.vm .callc.fu{border-left-color:var(--amber);background:#FFFCF4}
.vm .callc.cc{border-left-color:var(--crit);background:#FFF8F7}
.vm .callc.note{border-left-color:var(--amber);background:var(--amberSoft)}
.vm .callc .chd{display:flex;align-items:center;gap:8px;flex-wrap:wrap;color:var(--ink)}
.vm .callc .chd i{font-style:normal;font-size:12px;color:var(--muted);background:var(--sink);border-radius:6px;padding:1px 7px}
.vm .callc .chd span{margin-left:auto;font-size:11.5px;color:var(--faint)}
.vm .callc .cflag{display:flex;gap:6px;align-items:center;margin-top:6px;font-weight:700;font-size:12.5px;color:var(--crit)}
.vm .callc .cx{margin-top:6px;white-space:pre-wrap}
.vm .callc .cx em{display:block;font-style:normal;font-size:11px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:var(--amberInk)}
.vm .callc .cnotes{margin-top:6px;font-size:12.5px;color:var(--muted);white-space:pre-wrap}
.vm .callc .cfoot span{display:inline-flex;align-items:center;gap:4px}
.vm .callc .cfoot{display:flex;gap:12px;align-items:center;flex-wrap:wrap;margin-top:8px;font-size:12px;color:var(--muted)}
.vm .callc .cfoot a,.vm .callc .cfoot .lnk{color:var(--brand2);font-weight:600;background:none;border:0;padding:0;cursor:pointer;font-size:12px}
.vm .callc .trs{margin:8px 0 0;max-height:260px;overflow:auto;background:var(--sink);border-radius:8px;padding:10px;font:12px/1.5 ui-monospace,Menlo,monospace;white-space:pre-wrap}
.vm .composer .callbar{margin:0 0 8px;justify-content:flex-start;flex-wrap:wrap}
</style>
<div class="vm" id="vm">
  <div class="main">
    <div class="top">
      <h1>Messages</h1>
      <label class="search" for="q"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg><input id="q" placeholder="Search name, phone number, client or message" autocomplete="off"></label>
      @can('send', \App\Models\Communication::class)<button class="compose" id="vmNew" style="margin:0;padding:9px 14px">New message</button>@endcan
      <button class="iconbtn" id="vmSettings" title="How statuses work · agent rules" aria-label="Messages settings"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M4.2 4.2l2.1 2.1M17.7 17.7l2.1 2.1M2 12h3M19 12h3M4.2 19.8l2.1-2.1M17.7 6.3l2.1-2.1"/></svg></button>
    </div>
    <div id="vmBanner"></div>
    <div class="subtabs" id="subtabs"></div>
    <div class="msgs" id="msgs">
      <section class="pane lpane" aria-label="Conversations"><div class="statusbar" id="statusbar"></div><div class="list" id="list"></div></section>
      <section class="pane read rpane" id="read" aria-label="Conversation"></section>
    </div>
  </div>
  <div id="layer"></div>
</div>
<script type="application/json" id="vmData">{!! json_encode(['b' => $boot, 'u' => $vmUrls, 'csrf' => csrf_token()], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
@verbatim
<script>
(function(){
const BOOT = JSON.parse(document.getElementById('vmData').textContent);
const B = BOOT.b, U = BOOT.u, CSRF = BOOT.csrf, N = '999999999';
const root = document.getElementById('vm');
const $ = s => root.querySelector(s);
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const url = (k,id) => U[k].replace(N,id);
const ICO = {
  agent:'<rect x="4" y="7" width="16" height="12" rx="3"/><path d="M12 3v4M9 12h.01M15 12h.01M9 16h6"/>',
  app:'<rect x="6" y="2" width="12" height="20" rx="3"/><path d="M11 18h2"/>',
  sms:'<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
  warn:'<path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/><path d="M12 9v4M12 17h.01"/>',
  phone:'<path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.4 1.8.7 2.7a2 2 0 0 1-.5 2.1L8 9.8a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.7.7a2 2 0 0 1 1.7 2z"/>',
};
const ic = (k,sz=17) => `<svg width="${sz}" height="${sz}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${ICO[k]}</svg>`;
const ini = n => String(n||'?').replace(/[()'"]/g,'').split(' ').filter(Boolean).map(x=>x[0]).join('').slice(0,2).toUpperCase();
const LABEL0 = {need:'Needs a reply', wait:'Waiting on them', done:'Addressed', all:'All'}, LABELC = {need:'Needs follow-up', wait:'Waiting', done:'Addressed', all:'All'};
const LBL = ch => ch==='call' ? LABELC : LABEL0;
const KIND = {cg:'Caregiver', client:'Client', contact:'Contact', unknown:'Unknown number'};

let S = {ch:B.tab||'app', status:'need', kind:'', when:'', from:'', to:'', q:'', rows:[], open:null, conv:null, edit:false, rules:B.rules};

function toast(m){ root.querySelectorAll('.toast').forEach(t=>t.remove()); const d=document.createElement('div'); d.className='toast'; d.textContent=m; root.appendChild(d); setTimeout(()=>d.remove(),3200); }
async function api(u,opt={}){ const o=Object.assign({headers:{'X-CSRF-TOKEN':CSRF,'Accept':'application/json','X-Requested-With':'XMLHttpRequest'}},opt);
  if(opt.json){ o.method=o.method||'POST'; o.headers['Content-Type']='application/json'; o.body=JSON.stringify(opt.json); }
  const r=await fetch(u,o); let j={}; try{ j=await r.json(); }catch(e){} if(!r.ok) throw new Error(j.message||(j.errors?Object.values(j.errors).flat().join(' '):'Something went wrong ('+r.status+')')); return j; }
const post=(u,json)=>api(u,{method:'POST',json:json||{}});

// Date filter ("When"): rows carry c.date = YYYY-MM-DD of their last message.
const ymd = d => d.getFullYear()+'-'+String(d.getMonth()+1).padStart(2,'0')+'-'+String(d.getDate()).padStart(2,'0');
const daysAgo = k => { const d=new Date(); d.setDate(d.getDate()-k); return ymd(d); };
function inWhen(c){ if(!S.when) return true; const d=c.date||''; if(!d) return false;
  if(S.when==='today') return d===ymd(new Date());
  if(['7','30','90'].includes(S.when)) return d>=daysAgo(+S.when);
  if(S.when==='older') return d<daysAgo(90);
  if(S.when==='custom') return (!S.from||d>=S.from)&&(!S.to||d<=S.to);
  return true; }
const n = (ch, st) => S.rows.filter(c=>c.ch===ch && inWhen(c) && (st==='all' ? true : st==='urgent'? c.urgent : c.status===st)).length;
function filtered(){ const q=S.q.toLowerCase();
  return S.rows.filter(c=>c.ch===S.ch && (S.status==='all' || c.status===S.status) && inWhen(c)).filter(c=>!S.kind||c.kind===S.kind)
    .filter(c=>!q||[c.who,c.phone,c.client,c.last?.x].join(' ').toLowerCase().includes(q))
    .sort((a,b)=>(b.urgent?1:0)-(a.urgent?1:0)); }

async function load(keep, force){
  try{ const j=await api(U.data+(force?'?force=1':'')); S.rows=j.rows; }catch(e){ toast(e.message); }
  if(!keep){ const L=filtered(); S.open = window.innerWidth>980 && L[0] ? L[0].id : null; }
  all(); if(S.open) openConv(S.open, true);
}
async function openConv(id, quiet){
  S.open=id; S.edit=false; if(!quiet) list();
  try{ S.conv=await api(url('show',id)); const r=S.rows.find(x=>x.id===id); if(r) r.unread=0; }catch(e){ S.conv=null; toast(e.message); }
  list(); read();
}
function banner(){
  let h='';
  if(!B.live) h+=`<div class="bn warn">${ic('warn',16)}<div><b>Test mode.</b> App messages go to the caregiver's app. Texts are saved in Serenity Cares but not sent.</div></div>`;
  if(!B.rc && S.ch!=='app') h+=`<div class="bn">${ic(S.ch==='call'?'phone':'sms',16)}<div><b>RingCentral isn't connected.</b> ${S.ch==='call'?'Missed calls and voicemail from '+esc(B.sms_number)+' show here once the RingCentral login is in. AI wellness calls and calls you log already show.':'Texts from '+esc(B.sms_number)+' show here once the RingCentral login and business-texting registration are in.'}</div></div>`;
  $('#vmBanner').innerHTML=h;
}
function subtabs(){
  const T=[['app','Caregiver app','Messages from the Serenity Cares caregiver app','app'],['sms','Text messages','RingCentral · '+B.sms_number+' · texts','sms'],['call','Calls','Voicemail, missed & wellness calls','phone']];
  $('#subtabs').innerHTML = T.map(([k,t,sub,i])=>{ const need=n(k,'need'), urg=n(k,'urgent');
    return `<button class="mode ${S.ch===k?'on':''}" data-ch="${k}">${ic(i)}<span><b>${t}</b><small>${esc(sub)}</small></span>${urg?`<span class="mc crit">${urg} ${k==='call'?'concern':'urgent'}</span>`:''}<span class="mc">${need}</span></button>`; }).join('');
}
function statusbar(){
  $('#statusbar').innerHTML = `<div class="seg big" role="tablist">${['need','wait','done','all'].map(k=>`<button role="tab" class="${S.status===k?'on':''}" data-st="${k}">${LBL(S.ch)[k]}<i>${n(S.ch,k)}</i></button>`).join('')}</div>
    <label for="fWhen" hidden>When</label><select id="fWhen" class="quiet" title="Show history by date"><option value="">Any time</option>${[['today','Today'],['7','Last 7 days'],['30','Last 30 days'],['90','Last 90 days'],['older','Older than 90 days'],['custom','Pick dates…']].map(([v,t])=>`<option value="${v}" ${S.when===v?'selected':''}>${t}</option>`).join('')}</select>${S.when==='custom'?`<input type="date" id="fFrom" class="quiet" value="${esc(S.from)}" aria-label="From date"><input type="date" id="fTo" class="quiet" value="${esc(S.to)}" aria-label="To date">`:''}
    <label for="fKind" hidden>Show</label><select id="fKind" class="quiet"><option value="">Everyone</option><option value="cg" ${S.kind==='cg'?'selected':''}>Caregivers</option>${S.ch!=='app'?`<option value="client" ${S.kind==='client'?'selected':''}>Clients &amp; families</option><option value="contact" ${S.kind==='contact'?'selected':''}>Contacts</option><option value="unknown" ${S.kind==='unknown'?'selected':''}>Unknown numbers</option>`:''}</select>`;
}
function list(){
  const L=filtered();
  $('#list').innerHTML = L.length ? L.map(c=>{ const meta=[KIND[c.kind]||'', c.client].filter(Boolean).join(' · ');
    return `<div class="row ${c.unread?'unread':''} ${S.open===c.id?'sel':''} ${c.urgent?'urg':''}" data-id="${c.id}" style="grid-template-columns:36px minmax(0,1fr) auto">
     <span class="av ${c.kind==='unknown'?'unk':''}">${c.kind==='unknown'?'?':esc(ini(c.who))}</span>
     <div style="min-width:0"><div class="snd">${esc(c.who)}</div><div class="snip">${c.ch==='call'?(c.last?.who==='agent'?'AI: ':''):(c.last?.who==='agent'?'Agent: ':c.last?.who==='you'?'You: ':'')}${esc(c.last?.x||'')}</div>
      <div class="meta">${c.urgent?`<b class="urgt">${c.ch==='call'?'Concern · call back':'Urgent · call now'}</b> · `:c.draft?'<b class="drt">Draft ready</b> · ':''}${c.status==='need'&&c.expect?'<b class="drt">'+esc(c.expect)+'</b> · ':''}${S.status==='all'?esc(LBL(c.ch)[c.status])+' · ':''}${esc(meta)}</div></div>
     <div class="tm">${esc(c.time)}<div>${c.status!=='done'&&c.age?`<span class="age ${c.late?'late':''}">${esc(c.age)}</span>`:''}</div></div></div>`; }).join('')
   : `<div class="empty"><b>${{need:'All caught up',wait:'Not waiting on anyone',done:'Nothing addressed yet',all:'Nothing found'}[S.status]}</b>${S.when?'Nothing in this date range — try a wider one, or "All".':''}${S.status==='need'?(S.ch==='call'?'No missed calls, voicemail or concerns waiting.':'Everyone who wrote in has an answer.'):''}</div>`;
}
function read(){
  $('#msgs').classList.toggle('reading', !!S.open);
  const c=S.rows.find(x=>x.id===S.open), v=S.conv;
  if(!c||!v){ $('#read').innerHTML=`<div class="empty" style="margin:auto"><b>No conversation open</b>Pick one on the left.</div>`; return; }
  const meta=[KIND[c.kind], c.client?'client '+c.client:null, c.phone].filter(Boolean).join(' · ');
  let h=`<div class="rhead2"><button class="btn sm ghost back" data-back>←</button><span class="av ${c.kind==='unknown'?'unk':''}">${c.kind==='unknown'?'?':esc(ini(c.who))}</span>
    <div class="rh-t"><h2>${esc(c.who)}</h2><div class="rh-m">${esc(meta)}${(v.others||[]).map(o=>` · <a href="#" class="also" data-goto="${o.id}">${{app:'app chat',sms:'texts',call:'calls'}[o.ch]||o.ch}</a>`).join('')}${v.chart?` · <a class="also" href="${esc(v.chart)}" target="_blank">Open chart</a>`:''}</div></div>
    <div class="rh-a">${c.phone?`<a class="btn sm" href="tel:${esc(c.phone.replace(/\D/g,''))}" title="Call ${esc(c.phone)}">${ic('phone',14)} ${esc(c.phone)}</a>`:''}${c.kind==='unknown'?'<button class="btn sm" data-link>Link to a person</button>':''}
     <div class="seg" role="group" aria-label="Status">${[['need',c.ch==='call'?'Needs follow-up':'Needs a reply'],['wait','Waiting'],['done','Addressed']].map(([k,l])=>`<button class="${c.status===k?'on '+k:''}" data-set="${k}">${l}</button>`).join('')}</div></div></div>
    ${c.status==='done'?`<div class="waitline ok">Addressed${c.addressed_by?' by <b>'+esc(c.addressed_by)+'</b>':''} · ${c.ch==='call'?'a new missed call, voicemail or concern reopens it':'a new message from them reopens it'}</div>`:''}${c.status==='wait'?`<div class="waitline">Waiting for: <b>${esc(c.expect||'their answer')}</b>${c.age?' · no reply '+esc(c.age):''} · if nothing comes back in ${Math.round(B.followup/24)} days it moves back to ${c.ch==='call'?'Needs follow-up':'Needs a reply'}</div>`:''}`;
  if(c.urgent && c.ch==='call') h+=`<div class="urgbar">${ic('warn')}<div><b>Concern flagged on a call.</b> Read the summary below and call ${esc(c.who.split(' ')[0])} back. Add a follow-up note when it's handled.</div>${c.phone?`<a class="btn sm" href="tel:${esc(c.phone.replace(/\D/g,''))}">Call back</a>`:''}</div>`;
  else if(c.urgent) h+=`<div class="urgbar">${ic('warn')}<div><b>Urgent.</b> This message mentions a possible injury, emergency or safety issue. Agents never answer these — call ${esc(c.who.split(' ')[0])} now.</div>${c.phone?`<a class="btn sm" href="tel:${esc(c.phone.replace(/\D/g,''))}">Call now</a>`:''}</div>`;
  if(c.ch==='call'){ h+=`<div class="chat">${v.messages.length?'':'<span class="day">No calls yet</span>'}${v.messages.map(callCard).join('')}</div>`; }
  else h+=`<div class="chat">${v.messages.length?'':'<span class="day">No messages yet</span>'}${v.messages.map(m=>`<div class="bub ${m.in?'them':m.agent?'me agent':'me'}">${m.agent?`<span class="bt">${ic('agent',13)} ${esc(m.agent_name)} · sent automatically</span>`:''}${m.ch==='vm'?`<span class="bt" style="color:var(--muted)">${ic('phone',13)} Voicemail</span>`:''}${esc(m.x)}<small>${m.by?esc(m.by)+' · ':''}${esc(m.t||'')}${m.why?' · '+esc(m.why):''}${m.test?' · test mode, not sent':''}${m.failed?' · not delivered':''}</small></div>`).join('')}</div>`;
  if(v.draft){ h+=`<div class="draft"><div class="dh">${ic('agent')} <b>${esc(v.draft.agent)} drafted a reply</b>${v.draft.reason?' · '+esc(v.draft.reason):''}</div><div class="db">${S.edit?`<textarea id="dEdit" rows="5">${esc(v.draft.body)}</textarea>`:esc(v.draft.body)}</div>
    ${B.can_send?`<div class="dbar"><button class="btn amb" data-dsend>Approve &amp; send</button><button class="btn" data-dedit>${S.edit?'Done editing':'Edit'}</button><button class="btn ghost" data-ddiscard>Discard</button><span class="why">Logged with your name</span></div>`:''}</div>`; }
  if(B.can_send && c.ch==='call'){
    const tel=c.phone?c.phone.replace(/\D/g,''):'';
    h+=`<div class="composer"><div class="cbar callbar">${tel?`<a class="btn" href="tel:${esc(tel)}">${ic('phone',14)} Call back ${esc(c.phone)}</a>`:''}<button class="btn" data-logcall="here">Log a call</button><span class="hint">Calling from your phone? Log it so it lands on the chart.</span></div>
     <label for="txt" hidden>Follow-up note</label><textarea id="txt" rows="2" placeholder="Follow-up note — what you did and what happens next"></textarea>
     <div class="cbar"><span class="hint">${c.kind==='client'||c.kind==='cg'?'Saved to '+esc(c.who.split(' ')[0])+'’s chart · Activity':'Saved with this call history'}</span><button class="btn" data-note="wait" title="Save and wait for their call back">Save · waiting</button><button class="btn pri" data-note="done" title="Save and move to Addressed">Save &amp; address</button></div></div>`;
  } else if(B.can_send){
    h+=`<div class="composer"><div class="quick">${['I\'ll check and get back to you today.','Please call the office at '+B.sms_number+'.','Thank you — got it.'].map(q=>`<button class="qr" data-quick="${esc(q)}">${esc(q)}</button>`).join('')}</div>
     <label for="txt" hidden>Message</label><textarea id="txt" rows="2" placeholder="${c.ch==='app'?'Message '+esc(c.who.split(' ')[0])+' in the app':'Text '+esc(c.phone||'')}"></textarea>
     <div class="cbar"><span class="hint">${c.ch==='sms'?'From '+esc(B.sms_number)+' · keep health details out of texts':'Goes to their app as a notification'}</span><button class="btn" data-send="done" title="Send and move to Addressed">Send &amp; address</button><button class="btn pri" data-send="wait" title="Send and wait for their answer">Send</button></div></div>`;
  }
  $('#read').innerHTML=h;
  const ch=$('#read .chat'); if(ch) ch.scrollTop=ch.scrollHeight;
}
function callCard(m){
  if(m.ch==='note') return `<div class="callc note"><div class="chd"><b>Follow-up note</b><span>${m.by?esc(m.by)+' · ':''}${esc(m.t||'')}</span></div><div class="cx">${esc(m.x)}</div></div>`;
  const k=m.call||{};
  return `<div class="callc ${m.in?'in':'out'} ${k.concern?'cc':''} ${k.follow&&!k.concern?'fu':''}"><div class="chd">${ic('phone',14)}<b>${esc(k.title||'Call')}</b>${k.dur?'<i>'+esc(k.dur)+'</i>':''}<span>${esc(m.t||'')}</span></div>
   ${k.concern?`<div class="cflag">${ic('warn',14)} ${esc(k.concern)}</div>`:''}
   <div class="cx">${k.summary?'<em>AI summary</em>':''}${esc(m.x)}</div>${k.notes?`<div class="cnotes">${esc(k.notes)}</div>`:''}
   <div class="cfoot">${m.agent?`<span>${ic('agent',13)} ${esc(m.agent_name)}</span>`:m.by?`<span>Logged by ${esc(m.by)}</span>`:`<span>${m.in?'They called':'We called'}</span>`}${k.wellness?'<span class="pill p-good">Wellness</span>':''}
    ${k.rec?`<a href="${esc(k.rec)}" target="_blank" rel="noopener">Recording</a>`:''}${k.transcript?`<button type="button" class="lnk" data-tr="${m.cid}">Transcript</button>`:''}<a href="${esc(k.log)}" target="_blank" rel="noopener">Open in log</a></div>
   ${k.transcript?`<pre class="trs" id="tr${m.cid}" hidden>${esc(k.transcript)}</pre>`:''}</div>`;
}
function logCall(pre){
  const st={p:pre||null};
  $('#layer').innerHTML=`<div class="scrim" data-close></div><div class="modal" role="dialog" aria-label="Log a call"><div class="dhd"><h3>Log a call</h3><button class="btn sm" data-close>Close</button></div><div class="dbd">
   <div class="fg" style="position:relative"><label for="lcTo">With</label><input id="lcTo" autocomplete="off" value="${pre?esc(pre.name):''}" placeholder="Type a name on file — or a phone number"><div class="ac" id="acC" hidden></div></div>
   <div class="fg"><label for="lcDir">Who called</label><select id="lcDir"><option value="outbound">We called them</option><option value="inbound">They called us</option></select></div>
   <div class="fg"><label for="lcOut">Outcome</label><select id="lcOut"><option value="reached">Reached them</option><option value="voicemail">Left a voicemail</option><option value="no_answer">No answer</option></select></div>
   <div class="fg" id="lcWellRow" ${pre&&pre.type==='client'?'':'hidden'}><label for="lcWell">Wellness call</label><span><input type="checkbox" id="lcWell" style="width:auto;vertical-align:middle"> Counts as this month’s wellness / compliance call</span></div>
   <label for="lcNotes" hidden>Notes</label><textarea id="lcNotes" rows="4" placeholder="What was said, anything to follow up" style="border:1px solid var(--line2);border-radius:10px;padding:10px;width:100%"></textarea>
   <div style="display:flex;gap:8px;flex-wrap:wrap"><button class="btn pri" data-lsave="auto">Save</button><button class="btn" data-lsave="done">Save &amp; address</button><button class="btn ghost" data-close>Cancel</button></div>
   <p class="muted" id="lcHint" style="font-size:12px;margin:0">Reached → Addressed. Voicemail or no answer → Waiting for their call back.</p></div></div>`;
  let t=null; const inp=$('#lcTo'), box=$('#acC');
  inp.addEventListener('input',()=>{ st.p=null; $('#lcWellRow').hidden=true; clearTimeout(t); const q=inp.value.trim(); if(q.length<2||/^[\d()\s+-]+$/.test(q)){ box.hidden=true; return; }
    t=setTimeout(async()=>{ try{ const L=await api(U.people+'?'+new URLSearchParams({q})); box.innerHTML=L.length?L.map((p,i)=>`<button type="button" data-pick="${i}"><b>${esc(p.name)}</b><span>${esc(p.kind)} · ${p.phone?esc(p.phone):'no phone on file'}</span></button>`).join(''):'<div class="acn">No one on file matches. You can type a phone number.</div>';
      box.hidden=false; box.querySelectorAll('[data-pick]').forEach(b=>b.onclick=()=>{ const p=L[+b.dataset.pick]; st.p=p; inp.value=p.name; box.hidden=true; $('#lcWellRow').hidden=p.type!=='client'; }); }catch(e){} },200); });
  inp.addEventListener('blur',()=>setTimeout(()=>box.hidden=true,200));
  $('#lcDir').addEventListener('change',e=>{ const inb=e.target.value==='inbound', o=$('#lcOut').options; o[0].text=inb?'We answered':'Reached them'; o[1].text=inb?'They left a voicemail':'Left a voicemail'; o[2].text=inb?'We missed it':'No answer';
    $('#lcHint').textContent = inb?'Answered → Addressed. Voicemail or missed → Needs follow-up.':'Reached → Addressed. Voicemail or no answer → Waiting for their call back.'; });
  S.lcSt=st; inp.focus();
}
function all(){ banner(); subtabs(); statusbar(); list(); read(); const nb=document.getElementById('vmNew'); if(nb) nb.textContent = S.ch==='call'?'Log a call':'New message'; }

// new message
function newMsg(){
  const st={p:null};
  $('#layer').innerHTML=`<div class="scrim" data-close></div><div class="modal" role="dialog" aria-label="New message"><div class="dhd"><h3>New message</h3><button class="btn sm" data-close>Close</button></div><div class="dbd">
   <div class="fg" style="position:relative"><label for="nTo">To</label><input id="nTo" autocomplete="off" placeholder="Type a name — caregivers, clients, contacts on file — or a phone number"><div class="ac" id="acN" hidden></div></div>
   <div class="fg"><label for="nCh">Send by</label><select id="nCh"><option value="app" ${S.ch==='app'?'selected':''}>Caregiver app</option><option value="sms" ${S.ch==='sms'?'selected':''}>Text · ${esc(B.sms_number)}</option></select></div>
   <div class="fg"><label>Phone</label><span id="nPh" class="muted">Uses the number on their chart.</span></div>
   <div class="fg"><label for="nTpl">Template</label><select id="nTpl"><option value="">None</option><option>Upload a document</option><option>Schedule change confirmed</option><option>Reassessment visit time</option><option>Compliance call reminder</option></select></div>
   <label for="nBody" hidden>Message</label><textarea id="nBody" rows="5" style="border:1px solid var(--line2);border-radius:10px;padding:10px;width:100%"></textarea>
   <div style="display:flex;gap:8px;flex-wrap:wrap"><button class="btn pri" data-nsend="wait">Send</button><button class="btn" data-nsend="done">Send &amp; address</button><button class="btn ghost" data-close>Cancel</button></div></div></div>`;
  let t=null; const inp=$('#nTo'), box=$('#acN');
  inp.addEventListener('input',()=>{ st.p=null; $('#nPh').textContent = /\d{7,}/.test(inp.value.replace(/\D/g,''))?'Texting the number you typed.':'Uses the number on their chart.'; clearTimeout(t); const q=inp.value.trim(); if(q.length<2||/^[\d()\s+-]+$/.test(q)){ box.hidden=true; return; }
    t=setTimeout(async()=>{ try{ const L=await api(U.people+'?'+new URLSearchParams({q})); box.innerHTML=L.length?L.map((p,i)=>`<button type="button" data-pick="${i}"><b>${esc(p.name)}</b><span>${esc(p.kind)} · ${p.phone?esc(p.phone):'no phone on file'}${p.app?' · uses the app':''}</span></button>`).join(''):'<div class="acn">No one on file matches. You can type a phone number.</div>';
      box.hidden=false; box.querySelectorAll('[data-pick]').forEach(b=>b.onclick=()=>{ const p=L[+b.dataset.pick]; st.p=p; inp.value=p.name; box.hidden=true;
        $('#nPh').innerHTML = p.phone?esc(p.phone)+' <span class="muted">(on their chart)</span>':'<b style="color:var(--crit)">No phone on file</b> — add one to their chart';
        $('#nCh').value = p.app?(S.ch==='sms'?'sms':'app'):'sms'; $('#nCh').querySelector('[value=app]').disabled=!p.app; }); }catch(e){} },200); });
  inp.addEventListener('blur',()=>setTimeout(()=>box.hidden=true,200));
  $('#nTpl').addEventListener('change',e=>{ const m={'Upload a document':'Hi, please upload your [document] in the app under Documents. Thank you!','Schedule change confirmed':'Your visit on [day] is now at [time]. Please clock in when you arrive.','Reassessment visit time':'Hi, this is Supportive Solutions. The Adult Services worker needs to visit on [day] at [time]. Does that work?','Compliance call reminder':'Reminder: please finish your monthly compliance call by [date] so your pay goes out on time.'}; if(m[e.target.value]) $('#nBody').value=m[e.target.value]; });
  S.newSt=st; inp.focus();
}
function settings(){
  const r=S.rules, trial = r.trial_until && new Date(r.trial_until+'T23:59:59') > new Date();
  $('#layer').innerHTML=`<div class="scrim" data-close></div><aside class="drawer" role="dialog" aria-label="Messages settings"><div class="dhd"><h3>Messages settings</h3><button class="btn sm" data-close>Close</button></div><div class="dbd">
   <div class="box"><h4>How statuses work</h4><p><b>Needs a reply</b> — they wrote last. <b>Waiting on them</b> — we asked something and are waiting. <b>Addressed</b> — nothing left to do. In <b>Calls</b>, a missed call, voicemail or a concern from an AI wellness call puts it in <b>Needs follow-up</b>. A new message from them always moves it back to Needs a reply. Rows turn red after ${Math.round(B.late/60)} hours, and "Waiting" moves back after ${Math.round(B.followup/24)} days with no answer.</p></div>
   <div class="box"><h4>Agent replies</h4><p>Agents answer on their own only when the answer comes straight from Serenity Cares and changes nothing. Everything else waits for your OK. Emergencies are never answered by an agent.</p>
    ${trial?`<div class="waitline" style="margin:0">Trial until <b>${esc(r.trial_until)}</b>: every agent reply waits for your OK. <button class="btn sm" data-endtrial>End trial now</button></div>`:''}
    <div class="rule"><b>Answer automatically${trial?' (after the trial)':''}</b>${Object.entries(B.autoCats).map(([k,l])=>`<div class="tgl">${esc(l)}<button class="sw2 ${r.auto?.[k]?'':'off'}" data-tg="${k}" aria-label="${esc(l)}"></button></div>`).join('')}</div>
    <div class="rule"><b>Draft, then wait for your OK</b>${['Schedule changes','Direct deposit, pay or hours changes','Anything about a client\'s health or care','Complaints, or anything the agent isn\'t sure about'].map(x=>`<div class="tgl">${x}<span class="pill p-ag">Always OK first</span></div>`).join('')}</div>
    <div class="rule"><b>Never answer — alert right away</b>${['Fall, injury or ER visit','Abuse, neglect or unsafe home','Caregiver no-show or quitting mid-shift'].map(x=>`<div class="tgl">${x}<span class="pill p-crit">Alert</span></div>`).join('')}</div></div>
   <div class="box"><h4>RingCentral</h4><div class="kv"><span>Number</span><b>${esc(B.sms_number)}</b><span>Connection</span><span>${B.rc?'<span class="pill p-good">Connected</span>':'<span class="pill p-warn">Needs login + 10DLC registration</span>'}</span><span>Sending</span><span>${B.live?'<span class="pill p-good">Live</span>':'<span class="pill p-warn">Test mode</span>'}</span></div></div>
  </div></aside>`;
}

root.addEventListener('click', async e=>{
  const el=e.target.closest('button,[data-id],a'); if(!el) return; const d=el.dataset;
  try{
  if(d.ch){ S.ch=d.ch; S.status='need'; S.kind=''; S.open=null; S.conv=null; const L=filtered(); S.open=window.innerWidth>980&&L[0]?L[0].id:null; all(); if(S.open) openConv(S.open,true); return; }
  if(d.st){ S.status=d.st; S.open=null; S.conv=null; const L=filtered(); S.open=window.innerWidth>980&&L[0]?L[0].id:null; all(); if(S.open) openConv(S.open,true); return; }
  if(d.id){ openConv(+d.id); return; }
  if(d.goto){ e.preventDefault(); const c=S.rows.find(x=>x.id==d.goto); if(c){ S.ch=c.ch; S.status=c.status; } all(); openConv(+d.goto); return; }
  if(d.back!==undefined){ S.open=null; S.conv=null; all(); return; }
  if(d.new!==undefined || el.id==='vmNew'){ if(S.ch==='call') logCall(); else newMsg(); return; }
  if(d.logcall){ const c=S.rows.find(x=>x.id===S.open); const T={cg:'employee',client:'client',contact:'contact'}; logCall(c&&c.person_id&&T[c.kind]?{type:T[c.kind],id:c.person_id,name:c.who}:null); if(c&&!c.person_id&&c.phone) $('#lcTo').value=c.phone; return; }
  if(d.tr){ const p=document.getElementById('tr'+d.tr); if(p) p.hidden=!p.hidden; return; }
  if(d.note){ const v=$('#txt').value.trim(); if(!v){ toast('Write a note first'); $('#txt').focus(); return; } el.disabled=true; const j=await post(url('note',S.open),{body:v,then:d.note}); toast(j.message); await load(true,true); return; }
  if(d.lsave){ const st=S.lcSt||{}; const typed=$('#lcTo').value.trim(); const out=$('#lcOut').value;
    const payload={direction:$('#lcDir').value, outcome:out, notes:$('#lcNotes').value.trim(), wellness:!!($('#lcWell')&&$('#lcWell').checked&&!$('#lcWellRow').hidden)};
    if(d.lsave==='done') payload.then='done';
    if(st.p){ payload.person_type=st.p.type; payload.person_id=st.p.id; } else if(/\d{10}/.test(typed.replace(/\D/g,''))){ payload.phone=typed; } else { toast('Pick someone on file or type a 10-digit number'); return; }
    el.disabled=true; const j=await post(U.logCall,payload); $('#layer').innerHTML=''; toast(j.message); S.ch='call'; S.status=j.status; await load(true,true); openConv(j.id); return; }
  if(el.id==='vmSettings' || el.closest('#vmSettings')){ settings(); return; }
  if(d.close!==undefined){ $('#layer').innerHTML=''; return; }
  if(d.tg){ el.classList.toggle('off'); const auto={}; root.querySelectorAll('[data-tg]').forEach(b=>auto[b.dataset.tg]=!b.classList.contains('off')); const j=await post(U.rules,{auto}); S.rules=j.rules; toast(j.message); return; }
  if(d.endtrial!==undefined){ const auto=S.rules.auto; const j=await post(U.rules,{auto, end_trial:true}); S.rules=j.rules; toast('Trial ended · agents now answer the allowed categories on their own'); settings(); return; }
  if(d.set){ const j=await post(url('status',S.open),{status:d.set}); toast(j.message); await load(true,true); return; }
  if(d.quick){ $('#txt').value=d.quick; $('#txt').focus(); return; }
  if(d.send){ const v=$('#txt').value.trim(); if(!v){ toast('Write a message first'); $('#txt').focus(); return; } el.disabled=true; const j=await post(url('send',S.open),{body:v,then:d.send}); toast(j.message); await load(true,true); return; }
  if(d.dedit!==undefined){ if(S.edit) S.conv.draft.body=$('#dEdit').value; S.edit=!S.edit; read(); return; }
  if(d.ddiscard!==undefined){ const j=await post(url('draftDiscard',S.conv.draft.id)); toast(j.message); openConv(S.open,true); return; }
  if(d.dsend!==undefined){ const body=S.edit?$('#dEdit').value:S.conv.draft.body; const j=await post(url('send',S.open),{body,then:'done',draft_id:S.conv.draft.id}); S.edit=false; toast(j.message); await load(true,true); return; }
  if(d.link!==undefined){ linkDlg(); return; }
  if(d.nsend){ const st=S.newSt||{}; const body=$('#nBody').value.trim(); const typed=$('#nTo').value.trim(); if(!body){ toast('Write a message first'); return; }
    const payload={channel:$('#nCh').value, body, then:d.nsend};
    if(st.p){ payload.person_type=st.p.type; payload.person_id=st.p.id; } else if(/\d{10}/.test(typed.replace(/\D/g,''))){ payload.phone=typed; } else { toast('Pick someone on file or type a 10-digit number'); return; }
    const j=await post(U.start,payload); $('#layer').innerHTML=''; toast(j.message); S.ch=j.ch; S.status=j.status; await load(true,true); openConv(j.id); return; }
  }catch(err){ toast(err.message); if(el.dataset.send||el.dataset.note||el.dataset.lsave) el.disabled=false; }
});
function linkDlg(){
  $('#layer').innerHTML=`<div class="scrim" data-close></div><div class="modal" role="dialog" aria-label="Link"><div class="dhd"><h3>Link this number to a person</h3><button class="btn sm" data-close>Close</button></div><div class="dbd">
   <div class="fg" style="position:relative"><label for="lkP">Person</label><input id="lkP" autocomplete="off" placeholder="Caregiver, client or contact"><div class="ac" id="acL" hidden></div></div></div></div>`;
  let t=null; const inp=$('#lkP'), box=$('#acL');
  inp.addEventListener('input',()=>{ clearTimeout(t); const q=inp.value.trim(); if(q.length<2){ box.hidden=true; return; } t=setTimeout(async()=>{ const L=await api(U.people+'?'+new URLSearchParams({q}));
    box.innerHTML=L.map((p,i)=>`<button type="button" data-pick="${i}"><b>${esc(p.name)}</b><span>${esc(p.kind)}</span></button>`).join('')||'<div class="acn">No match.</div>'; box.hidden=false;
    box.querySelectorAll('[data-pick]').forEach(b=>b.onclick=async()=>{ const p=L[+b.dataset.pick]; try{ const j=await post(url('link',S.open),{type:p.type,id:p.id}); $('#layer').innerHTML=''; toast(j.message); await load(true,true); }catch(e){ toast(e.message); } }); },200); });
  inp.focus();
}
root.addEventListener('change', e=>{ if(e.target.id==='fKind'){ S.kind=e.target.value; S.open=null; S.conv=null; all(); }
  if(['fWhen','fFrom','fTo'].includes(e.target.id)){ if(e.target.id==='fWhen') S.when=e.target.value; if(e.target.id==='fFrom') S.from=e.target.value; if(e.target.id==='fTo') S.to=e.target.value; S.open=null; S.conv=null; all(); } });
document.addEventListener('keydown', e=>{ if(e.key==='Enter' && !e.shiftKey && e.target.id==='txt'){ const b=root.querySelector('[data-send="wait"]'); if(b){ e.preventDefault(); b.click(); } } if(e.key==='Escape') $('#layer').innerHTML=''; });
$('#q').addEventListener('input', e=>{ S.q=e.target.value; list(); });
setInterval(()=>{ if(!document.hidden && !$('#layer').innerHTML) load(true); }, 45000);
load().then(()=>{ if(B.log && B.can_send){ S.ch='call'; all(); logCall(B.log==='new'?null:B.log); const w=$('#lcWell'); if(w && B.log.type==='client') w.checked=true; } });
})();

</script>
@endverbatim
@endsection
