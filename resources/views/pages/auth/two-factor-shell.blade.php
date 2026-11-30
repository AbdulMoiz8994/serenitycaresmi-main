{{-- Shared frame for authenticator screens (Serenity Cares). Expects $slot content via @section('tf') --}}
<style>
.tf{min-height:100vh;display:grid;place-items:center;background:#F8F9FB;padding:24px 16px;font-family:Onest,system-ui,sans-serif;color:#1e293b}
.tf-card{width:100%;max-width:440px;background:#fff;border:1px solid #e5e7eb;border-radius:16px;padding:28px 26px;box-shadow:0 10px 30px rgba(15,23,42,.06)}
.tf-brand{display:flex;align-items:center;gap:10px;margin-bottom:18px}
.tf-brand img{height:36px;width:36px;border-radius:9999px;object-fit:cover;background:#fff;box-shadow:0 2px 8px rgba(15,23,42,.08)}
.tf-brand span{font-size:11px;letter-spacing:.12em;text-transform:uppercase;color:#E569B6;font-weight:700}
.tf h1{font-size:21px;font-weight:800;margin:0 0 6px;letter-spacing:-.01em}
.tf p{font-size:13.5px;color:#64748b;margin:0 0 14px;line-height:1.5}
.tf-code{width:100%;font-size:26px;letter-spacing:.35em;text-align:center;font-weight:700;border:1px solid #e2e8f0;border-radius:10px;padding:12px;font-variant-numeric:tabular-nums;color:#1e293b}
.tf-code:focus{outline:2px solid #E569B6;outline-offset:-1px}
.tf-btn{width:100%;margin-top:12px;background:#E569B6;color:#fff;border:0;border-radius:10px;padding:12px;font-weight:700;font-size:14px;cursor:pointer}
.tf-btn:hover{background:#C94A9A}
.tf-err{background:#fef3f2;color:#d92d20;border-radius:9px;padding:9px 11px;font-size:13px;margin-bottom:12px}
.tf-ok{background:#ecfdf3;color:#067647;border-radius:9px;padding:9px 11px;font-size:13px;margin-bottom:12px}
.tf-steps{margin:0 0 14px;padding-left:18px;font-size:13.5px;color:#64748b;line-height:1.6}
.tf-qr{display:grid;place-items:center;padding:14px;border:1px solid #f1f5f9;border-radius:12px;margin:6px 0 10px}
.tf-key{font-family:ui-monospace,Menlo,monospace;font-size:13px;background:#F8F9FB;border-radius:8px;padding:8px 10px;text-align:center;letter-spacing:.06em;word-break:break-all;color:#1e293b}
.tf-foot{display:flex;justify-content:space-between;gap:10px;margin-top:16px;font-size:12.5px}
.tf-foot a,.tf-foot button{color:#E569B6;font-weight:600;text-decoration:none;background:none;border:0;padding:0;cursor:pointer;font-size:12.5px}
.tf-codes{display:grid;grid-template-columns:1fr 1fr;gap:6px 18px;font-family:ui-monospace,Menlo,monospace;font-size:14px;background:#F8F9FB;border-radius:10px;padding:14px 16px;margin:6px 0 12px}
</style>
