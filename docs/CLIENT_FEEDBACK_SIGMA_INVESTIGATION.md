# Client feedback investigation — Sigma Import + app hang

**Date:** 10 Oct 2026  
**Site:** valoracares.com  
**Reported by:** Client (Urdu/English messages + screenshots)

---

## Summary (verdict)

| # | Client report | Root cause | Status |
|---|---------------|------------|--------|
| 1 | `/api/billing/sigma/import` → 404 | **Sigma API routes not on production** (and browser used GET / double slash) | **Deploy required** + doc clarified |
| 2 | `/api/agent/v1/billing/sigma/import` → 404 | Same — agent routes missing on server | **Deploy required** |
| 3 | “Import Sigma report” button not working | Board had **no success/error banner**; failures looked like nothing happened | **Fixed in code** |
| 4 | `my-active` API runs continuously / app hangs | Document-migration watcher polled **every page every 8s forever** | **Fixed in code** |
| 5 | `badges` runs continuously | Sidebar badge poll + flood from (4) felt continuous | **Fixed in code** (slower + quieter) |

---

## 1 & 2 — Sigma API 404

### Evidence

Production POST probe returned:

```json
{
  "message": "The route api/billing/sigma/import could not be found."
}
```

Agent path:

```json
{
  "ok": false,
  "error": "not_found",
  "message": "The route api/agent/v1/billing/sigma/import could not be found."
}
```

Screenshot also showed `valoracares.com//api/billing/sigma/import` (double slash) loaded as a normal page → HTML **ERROR 404**.

### Why

1. **Deploy gap:** Local codebase has the routes in `routes/api.php`, but **production has not registered them** (file not uploaded and/or `route:cache` not refreshed).
2. **Wrong test method:** Import is **`POST`**, not GET. Opening the URL in Chrome is GET → 404 even when routes exist.
3. **Double slash** `//api/` can confuse some proxies/CDNs.

### What the client / integrator must do

1. Upload all Sigma API files (see upload checklist), especially **`routes/api.php`** and `SigmaImportController` + related classes.
2. On server:

```bash
php artisan migrate
php artisan optimize:clear
```

3. Test with **Postman** (POST + Bearer token + file), not the browser address bar.

Correct URLs:

- `POST https://www.valoracares.com/api/billing/sigma/import`
- `POST https://www.valoracares.com/api/agent/v1/billing/sigma/import`

Full contract: `docs/SIGMA_IMPORT_API.md`

---

## 3 — Import button on Billing & Claims

### Evidence

Modal opens (“Import a Sigma report”). Form posts to web route `billing-claims-audit.bulk-import` (not the JSON API). That path is separate from the API 404.

### Why it felt broken

- Board page (`board.blade.php`) did **not** show `billing_import` / validation flash messages (classic list page did).
- After submit, user returned to the board with **no visible result** → “button doesn’t work”.

### Fix applied

- Show green/red flash banner on the board after import.
- Ensure Import is `type="submit"`.
- Broader `accept` MIME types on the file input.

**Note:** UI import uses the **web** upload route. Agent/API use `/api/billing/sigma/...`. Both share `SigmaBulkImportService`.

---

## 4 — Continuous `my-active` (hang)

### Evidence (Network tab)

Repeated XHR:

`GET /settings/document-migration/my-active`  
Initiator: `app-….js` (document migration watch)

Not related to Sigma import. Global watcher on every authenticated page.

### Why

`initDocumentMigrationWatch()` ran site-wide and used `setInterval(..., 8000)` **forever**, even when no migration was running. On Billing & Claims this flooded the network and made the UI feel hung.

### Fix applied (`resources/js/components/document-migration-watch.js`)

- Singleton (no duplicate timers)
- Skip polling when tab is hidden
- If no active runs: back off, then **stop**
- Only keep polling while migrations are active / tracked
- Default poll interval raised (15s when active)

**Deploy note:** rebuild front-end assets after this JS change:

```bash
npm run build
```

Upload `public/build/*` (or your Vite manifest + hashed assets).

---

## 5 — Continuous `badges`

### Evidence

`GET /sidebar/badges` from Billing & Claims pages.

### Why

Sidebar refreshed every 60s by design. Alongside the `my-active` flood it looked “continuous”. Overlapping refreshes could also stack.

### Fix applied (`resources/views/layouts/sidebar.blade.php`)

- Poll every **120s** instead of 60s
- Skip when tab hidden / request already in flight
- Refresh once when tab becomes visible again

Blade change does **not** require `npm run build`.

---

## Files changed for this fix round

| File | Change |
|------|--------|
| `resources/js/components/document-migration-watch.js` | Stop idle `my-active` flood |
| `resources/views/components/flash-toastr.blade.php` | Poll config 15s; comment |
| `resources/views/layouts/sidebar.blade.php` | Quieter badges poll |
| `resources/views/pages/billing-claims-audit/board.blade.php` | Import flash + submit button |
| `docs/SIGMA_IMPORT_API.md` | POST-only + deploy / route:clear notes |
| `docs/CLIENT_FEEDBACK_SIGMA_INVESTIGATION.md` | This report |

**Still required for API 404 (if not already on server):** full Sigma API upload set (`routes/api.php`, controller, requests, model, service, migration, etc.).

---

## Recommended actions for ops

1. Upload missing Sigma API files → `php artisan migrate` → `php artisan optimize:clear`
2. Upload board + sidebar + flash-toastr blade fixes
3. `npm run build` + upload built assets (for `my-active` JS fix)
4. Re-test Import button on Billing & Claims (CSV) — expect green banner
5. Re-test API with Postman POST (expect 401 without token, 200/422 with token — **not** “route could not be found”)
6. Open Billing page → Network: `my-active` should fire at most once (or briefly), **not** continuously

---

## How to reply to the client (short)

> 1) Sigma API 404: routes were not live on the server yet / need POST with token (not browser GET). Deploying + clearing route cache fixes this.  
> 2) Import button: result banner was missing on the new Billing board — fixed so you see success/error after upload.  
> 3) Hang: Document Migration was calling `my-active` on every page forever; badges also refreshed too often. Both are limited now so the app should stay responsive.
