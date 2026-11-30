{{-- Keep settings input utilities discoverable by Tailwind (classes are composed in AppServiceProvider). --}}
<div class="hidden" aria-hidden="true">
    <span class="w-full px-3.5 py-2.5 text-sm bg-white border border-[#e2e8f0] rounded-[10px] text-[#0F172A] focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/15 outline-none transition-all font-semibold"></span>
</div>
<style>
/* Settings shell + Global Settings shared chrome (Figma pink / navy) */
.st-wrap{max-width:1320px;margin:0 auto;padding:4px 4px 64px;font-family:Onest,'Instrument Sans',ui-sans-serif,system-ui,sans-serif;color:#0F172A}
.st-head{display:flex;flex-wrap:wrap;align-items:flex-end;gap:14px;margin-bottom:18px}
.st-head h1{font-size:28px;font-weight:800;letter-spacing:-.01em;margin:0;line-height:1.1}
.st-head p{margin:6px 0 0;color:#64748b;font-size:14px;max-width:70ch}
.st-head-r{margin-left:auto;display:flex;align-items:center;gap:8px}
.st-grid{display:grid;grid-template-columns:240px minmax(0,1fr);gap:20px;align-items:start}
@media (max-width:1024px){.st-grid{grid-template-columns:1fr}.st-rail{position:static!important;max-height:none!important}}
.st-rail{background:#fff;border:1px solid #e5e7eb;border-radius:16px;padding:10px;position:sticky;top:84px;max-height:calc(100vh - 110px);overflow:auto}
.st-find{width:100%;border:1px solid #e5e7eb;border-radius:9px;padding:7px 10px;margin-bottom:4px;background:#F8F9FB;font-size:13px;outline:none}
.st-find:focus{border-color:#E569B6;background:#fff;box-shadow:0 0 0 3px rgba(229,105,182,.12)}
.st-g{font-size:10.5px;font-weight:800;letter-spacing:.12em;text-transform:uppercase;color:#94a3b8;padding:12px 10px 4px}
.st-item{display:flex;align-items:center;gap:8px;padding:7px 10px;border-radius:9px;color:#334155;font-weight:600;font-size:13.5px;text-decoration:none}
.st-item:hover{background:#F8F9FB;color:#0F172A}
.st-item.on{background:#E569B6;color:#fff}
.st-ic{width:13px;height:13px;margin-left:auto;opacity:.55;flex:none}
.st-item.on .st-ic{opacity:.9}
.st-panel{min-width:0;background:#fff;border:1px solid #e5e7eb;border-radius:18px;padding:18px 22px 24px}
.st-panel-top{display:flex;flex-wrap:wrap;align-items:center;gap:10px;margin-bottom:12px}
.st-crumb{font-size:12.5px;color:#94a3b8;font-weight:600}
.st-crumb span{margin:0 4px;color:#cbd5e1}
.st-crumb b{color:#0F172A}
.st-panel-top .st-chip{margin-left:auto}
.st-chip{display:inline-flex;align-items:center;gap:5px;font-size:11.5px;font-weight:700;border-radius:999px;padding:3px 10px;background:#F8F9FB;color:#334155;white-space:nowrap}
.st-chip.lock{background:#fbf1dc;color:#7a520a}
.st-chip.ok{background:#FCE8F5;color:#C94A9A}
.st-chip.bad{background:#fbe9e5;color:#a8321f}
.st-tabs{display:flex;flex-wrap:wrap;gap:6px;margin:0 0 16px;padding-bottom:12px;border-bottom:1px solid #eef2f7}
.st-tabs a{padding:6px 12px;border-radius:999px;font-size:13px;font-weight:700;color:#64748b;text-decoration:none;border:1px solid #e5e7eb}
.st-tabs a.on{background:#E569B6;border-color:#E569B6;color:#fff}
.st-btn{border:1px solid #e5e7eb;background:#fff;border-radius:9px;padding:7px 13px;font-weight:700;font-size:13px;cursor:pointer;color:#0F172A;font-family:inherit}
.st-btn.sm{padding:4px 10px;font-size:12px}
.st-btn.pri{background:#E569B6;border-color:#E569B6;color:#fff}
.st-btn.pri:hover{background:#C94A9A;border-color:#C94A9A}
.st-btn.amb{background:#6ECED9;border-color:#6ECED9;color:#0F172A}
.st-btn:disabled{opacity:.45;cursor:not-allowed}
.st-card{border:1px solid #e5e7eb;border-radius:14px;padding:18px;background:#fff}
.st-card+.st-card{margin-top:14px}
.st-card h2{font-size:16px;font-weight:800;margin:0 0 2px;color:#0F172A}
.st-card .d{color:#64748b;font-size:13px;margin:0 0 12px}
.st-row{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.25fr);gap:14px;padding:11px 0;border-top:1px solid #F8F9FB;align-items:center;font-size:13.5px}
.st-card h2+.d+.st-row,.st-card .st-row:first-of-type{border-top:0}
.st-row b{font-weight:700;color:#0F172A}.st-row small{display:block;color:#94a3b8;font-size:12.5px;font-weight:500;margin-top:1px}
@media (max-width:700px){.st-row{grid-template-columns:1fr}}
.st-table{width:100%;border-collapse:collapse;font-size:13.5px;font-variant-numeric:tabular-nums}
.st-table th{font-size:10.5px;letter-spacing:.08em;text-transform:uppercase;color:#94a3b8;text-align:left;padding:8px 10px;border-bottom:1px solid #e5e7eb;font-weight:800}
.st-table td{padding:10px;border-bottom:1px solid #F8F9FB;vertical-align:top;color:#334155}
.st-tw{overflow-x:auto}

/* Form controls — readable borders + pink focus (shell + global settings) */
.st-body input:not([type=checkbox]):not([type=radio]):not([type=file]):not([type=hidden]):not([type=submit]):not([type=button]),
.st-body select,
.st-body textarea,
.gs-scope input:not([type=checkbox]):not([type=radio]):not([type=file]):not([type=hidden]):not([type=submit]):not([type=button]),
.gs-scope select,
.gs-scope textarea{
    appearance:auto;
    -webkit-appearance:auto;
    box-sizing:border-box;
    border:1px solid #e2e8f0!important;
    background:#fff!important;
    border-radius:10px;
    padding:9px 12px;
    font-size:13.5px;
    font-weight:600;
    color:#0F172A;
    line-height:1.4;
    min-height:40px;
    outline:none;
    box-shadow:none;
    font-family:inherit;
}
.st-body textarea,
.gs-scope textarea{min-height:96px;resize:vertical;font-weight:500;line-height:1.55}
.st-body select,
.gs-scope select{cursor:pointer}
.st-body input:focus,
.st-body select:focus,
.st-body textarea:focus,
.gs-scope input:focus,
.gs-scope select:focus,
.gs-scope textarea:focus{
    border-color:#E569B6!important;
    box-shadow:0 0 0 3px rgba(229,105,182,.14)!important;
    background:#fff!important;
}
.st-body input::placeholder,
.st-body textarea::placeholder,
.gs-scope input::placeholder,
.gs-scope textarea::placeholder{color:#94a3b8!important;font-weight:500!important}
.st-body input[type=checkbox],
.st-body input[type=radio],
.gs-scope input[type=checkbox],
.gs-scope input[type=radio]{width:16px!important;height:16px!important;min-height:0!important;padding:0!important;accent-color:#E569B6;border-radius:4px}
.st-body label,
.gs-scope label{color:#334155}
.st-body .max-w-3xl,.st-body .max-w-4xl{max-width:none!important;margin-left:0!important;margin-right:0!important}

/* Soften nested page titles inside the shell (crumb already names the section) */
.st-body > div > h1.text-2xl,
.st-body > div > div > h1.text-2xl{font-size:1.25rem!important;margin-top:0}

/* Remap leftover TailAdmin blues → Figma pink (not viridian) */
.st-body .bg-blue-50,.st-body .bg-\[\#f3f8ff\],.st-body .bg-\[\#eff4ff\],.st-body .bg-\[\#FDF5FA\],.st-body .bg-indigo-50,.st-body .bg-cyan-50,
.gs-scope .bg-blue-50,.gs-scope .bg-\[\#f3f8ff\],.gs-scope .bg-\[\#eff4ff\],.gs-scope .bg-indigo-50,.gs-scope .bg-cyan-50{background-color:#FDF5FA!important}
.st-body .border-blue-100,.st-body .border-\[\#dbe6ff\],.st-body .border-blue-100\/50,.st-body .border-\[\#c7d7ee\],
.gs-scope .border-blue-100,.gs-scope .border-\[\#dbe6ff\],.gs-scope .border-\[\#c7d7ee\]{border-color:#F5C6E4!important}
.st-body .border-2.border-\[\#dbe6ff\],.gs-scope .border-2.border-\[\#dbe6ff\]{border-color:#F5C6E4!important}
.st-body .text-blue-500,.st-body .text-blue-600,.st-body .text-blue-700,.st-body .text-indigo-600,.st-body .text-cyan-600,
.gs-scope .text-blue-500,.gs-scope .text-blue-600,.gs-scope .text-blue-700{color:#E569B6!important}
.st-body .bg-purple-50,.gs-scope .bg-purple-50{background-color:#FCE8F5!important}
.st-body .text-purple-700,.gs-scope .text-purple-700{color:#C94A9A!important}
.st-body .border-purple-100,.gs-scope .border-purple-100{border-color:#F5C6E4!important}
.st-body .hover\:bg-\[\#dbe6ff\]:hover,.st-body .hover\:bg-blue-50:hover,.st-body .bg-\[\#eff4ff\],
.gs-scope .hover\:bg-\[\#dbe6ff\]:hover,.gs-scope .bg-\[\#eff4ff\]{background-color:#FCE8F5!important}
.st-body .hover\:bg-blue-600:hover,.gs-scope .hover\:bg-blue-600:hover{background-color:#E569B6!important;color:#fff!important}
.st-body .hover\:text-blue-600:hover,.gs-scope .hover\:text-blue-600:hover{color:#C94A9A!important}
.st-body [class*="shadow-[0_8px_20px_rgba(37,99,235"],.st-body [class*="shadow-[0_2px_8px_rgba(37,99,235"],.st-body [class*="shadow-[0_8px_18px_rgba(37,99,235"],
.gs-scope [class*="shadow-[0_8px_20px_rgba(37,99,235"]{box-shadow:0 4px 14px rgba(229,105,182,.18)!important}
.st-body input[type=checkbox],.gs-scope input[type=checkbox]{accent-color:#E569B6}
.st-body .text-\[\#1e293b\],.st-body .text-\[\#0f172a\],.gs-scope .text-\[\#1e293b\]{color:#0F172A!important}

/* Secondary “add” buttons that still use blue wash classes */
.st-body .bg-\[\#eff4ff\],.gs-scope .bg-\[\#eff4ff\]{background-color:#FCE8F5!important;color:#E569B6!important}
</style>
