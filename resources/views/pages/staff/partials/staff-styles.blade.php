@once
<style>
.sp{--ink:#0F172A;--ink2:#46615c;--mute:#7b8f8b;--line:#e5e7eb;--line2:#F8F9FB;--vir:#E569B6;--deep:#3f1830;--virbg:#FDF5FA;--amb:#b45309;--ambbg:#fdf3e2;--red:#b42318;--redbg:#fdecea;color:var(--ink)}
:where(.sp) button{font-family:inherit}
.sp [x-cloak]{display:none!important}
.sp-card{background:#fff;border:1px solid var(--line);border-radius:12px;padding:16px 18px;min-width:0}
.sp-h2{font-size:16px;font-weight:700;margin:0 0 3px;letter-spacing:-.005em}
.sp-sub{font-size:13px;color:var(--ink2)}
.sp-sech{display:flex;justify-content:space-between;align-items:flex-end;gap:10px;flex-wrap:wrap;margin-bottom:10px}
.sp-btn{display:inline-flex;align-items:center;gap:6px;border:1px solid var(--deep);background:var(--deep);color:#fff;border-radius:9px;padding:8px 14px;font-size:13px;font-weight:600;text-decoration:none;cursor:pointer}
.sp-btn:hover{background:#C94A9A}
.sp-btn.ghost{background:#fff;color:var(--deep);border-color:var(--line)}
.sp-btn.warn{background:#fff;color:var(--red);border-color:#efc9c4}
.sp-btn.sm{padding:5px 10px;font-size:12px}
.sp-lnk{color:var(--vir);font-weight:600;font-size:12.5px;text-decoration:none;background:none;border:0;padding:0;cursor:pointer;white-space:nowrap}
.sp-tw{overflow-x:auto;border:1px solid var(--line);border-radius:12px;background:#fff}
.sp table{border-collapse:collapse;width:100%;font-size:13px}
.sp th{font-size:11px;text-transform:uppercase;letter-spacing:.05em;color:var(--mute);text-align:left;padding:8px 12px;border-bottom:1px solid var(--line2);background:#fafcfb;font-weight:600}
.sp td{padding:10px 12px;border-bottom:1px solid var(--line2);vertical-align:middle}
.sp tr:last-child td{border-bottom:0}
.sp-av{display:inline-grid;place-items:center;width:32px;height:32px;border-radius:9px;background:var(--virbg);color:var(--deep);font-weight:700;font-size:12px;margin-right:10px;flex:none}
.sp-who{display:flex;align-items:center}.sp-who small{display:block;color:var(--mute);font-size:11.5px}
.sp-pill{font-size:11px;font-weight:600;border-radius:999px;padding:2px 9px;white-space:nowrap;background:var(--line2);color:var(--ink2);display:inline-block}
.sp-pill.on{background:var(--virbg);color:var(--vir)}.sp-pill.w{background:var(--ambbg);color:var(--amb)}.sp-pill.r{background:var(--redbg);color:var(--red)}
.sp-sec{margin-top:18px}
.sp-typebar{display:flex;gap:6px;flex-wrap:wrap;margin:10px 0}
.sp-typebar button{border:1px solid var(--line);background:#fff;border-radius:999px;padding:6px 12px;font-size:12.5px;font-weight:600;color:var(--ink2);cursor:pointer}
.sp-typebar button.on{background:var(--deep);border-color:var(--deep);color:#fff}
.sp-pgrid{display:grid;grid-template-columns:repeat(auto-fill,minmax(250px,1fr));gap:12px}
.sp-pgroup{border:1px solid var(--line);border-radius:11px;padding:10px 12px;background:#fff}
.sp-pgroup h4{margin:0 0 6px;font-size:11.5px;text-transform:uppercase;letter-spacing:.07em;color:var(--deep);display:flex;justify-content:space-between;align-items:center;font-weight:700}
.sp-pgroup h4 span{font-size:11px;color:var(--mute);letter-spacing:0;text-transform:none;font-weight:500}
.sp-cb{display:flex;gap:9px;align-items:flex-start;padding:5px 0;font-size:13px;cursor:pointer}
.sp-cb input{margin-top:2px;width:15px;height:15px;accent-color:var(--vir);flex:none}
.sp-cb small{display:block;color:var(--mute);font-size:11.5px}
.sp-cb.is-locked{opacity:.6;cursor:not-allowed}
.sp-chg{font-style:normal;font-size:10.5px;color:var(--amb);font-weight:700;margin-left:6px}
.sp-two{display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:14px}
.sp-set{display:flex;justify-content:space-between;align-items:center;gap:12px;padding:11px 0;border-bottom:1px solid var(--line2)}
.sp-set:last-of-type{border-bottom:0}
.sp-set b{font-size:13.5px}.sp-set small{display:block;color:var(--ink2);font-size:12px;font-weight:400}
.sp-sw{position:relative;width:40px;height:22px;flex:none;display:inline-block}
.sp-sw input{opacity:0;width:0;height:0;position:absolute}
.sp-sw span{position:absolute;inset:0;border-radius:999px;background:#cfd9d6;transition:background .15s;cursor:pointer}
.sp-sw span::after{content:"";position:absolute;top:3px;left:3px;width:16px;height:16px;border-radius:50%;background:#fff;transition:left .15s}
.sp-sw input:checked+span{background:var(--vir)}.sp-sw input:checked+span::after{left:21px}
.sp-sw input:disabled+span{opacity:.55;cursor:not-allowed}
.sp-field{display:grid;gap:4px;font-size:12px;color:var(--ink2);font-weight:600}
.sp-field input,.sp-field select{font:inherit;font-size:13.5px;border:1px solid var(--line);border-radius:8px;padding:8px 10px;color:var(--ink);font-weight:400;background:#fff}
.sp-f2{display:grid;grid-template-columns:1fr 1fr;gap:12px}
@media(max-width:640px){.sp-f2{grid-template-columns:1fr}}
.sp-radio{display:grid;gap:6px;margin-top:6px}
.sp-radio label{display:flex;gap:10px;align-items:flex-start;border:1px solid var(--line);border-radius:10px;padding:9px 11px;cursor:pointer;font-size:13px}
.sp-radio input{margin-top:2px;accent-color:var(--vir)}
.sp-radio small{display:block;color:var(--ink2);font-size:12px}
.sp-alert{border-radius:10px;padding:10px 12px;font-size:13px;margin-bottom:12px}
.sp-alert.ok{background:var(--virbg);color:#C94A9A}.sp-alert.err{background:var(--redbg);color:var(--red)}.sp-alert.w{background:var(--ambbg);color:#7a4a0c}
.sp-steps{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:10px;margin-top:10px}
.sp-step{border:1px solid var(--line);border-radius:12px;padding:12px;font-size:12.5px;color:var(--ink2)}
.sp-step b{display:block;color:var(--ink);font-size:13px;margin-bottom:2px}
.sp-num{display:inline-grid;place-items:center;width:20px;height:20px;border-radius:50%;background:var(--deep);color:#fff;font-size:11px;font-weight:700;margin-bottom:6px}
</style>
@endonce
