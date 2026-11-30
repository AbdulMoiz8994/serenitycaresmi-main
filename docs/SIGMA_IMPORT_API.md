# Sigma (DHS) Remittance Import API

**Audience:** Developer integrating Wednesday Sigma Checks/EFT remittances into Valora.  
**Product area:** Billing & Claims → DHS Home Help  
**Same behavior as:** UI button **Import Sigma report**

---

## 1. What this API does

Michigan MDHHS **Sigma** posts DHS Home Help payments. Every Wednesday the agency downloads:

| File | Role |
|------|------|
| **CSV / Excel** | Line-level remittance (who was paid, invoice #, amount) — **posts payments** |
| **PDF** | Remittance advice / approval statement — **stored only** (audit / deposits) |

This API lets a staff token or AI agent **push those files into Valora**. Valora matches each CSV line to a bill and updates Billing & Claims (PAID, review queue, EFT reference).

### It does

- Parse Sigma EFT CSV/Excel (or JSON lines)
- Match lines to `billing_claim_audits` and post payments
- Queue unmatched lines to **Payments → Couldn't match**
- Store optional remittance PDFs and allow list/download

### It does **not**

- Log into Sigma or scrape the portal
- Post money from a PDF alone
- Guess ambiguous matches
- Auto-confirm bank deposits

---

## 2. Base URLs & auth

| Audience | Base URL |
|----------|----------|
| Staff / integration | `https://<valora-host>/api/billing/sigma` |
| AI agent | `https://<valora-host>/api/agent/v1/billing/sigma` |

### Important

- These endpoints are **`POST` only** (except list/download which are `GET`). Opening `/import` in a browser address bar is a **GET** and will 404 — use Postman/curl with `POST` + bearer token + multipart/JSON body.
- Use a **single** slash: `https://valoracares.com/api/billing/sigma/import` (not `//api/...`).
- After deploying `routes/api.php` on the server, run:

```bash
php artisan optimize:clear
# or at minimum:
php artisan route:clear
php artisan route:cache
```

If you still see `The route api/billing/sigma/import could not be found`, the Sigma routes are not deployed / route cache is stale.

**Auth:** Laravel Sanctum bearer token

```http
Authorization: Bearer <token>
Accept: application/json
```

**Permission required:** `edit_billing_claims_audit`  
(Super Administrators bypass permission checks.)

**Rate limits:** Staff `60/min` · Agent `240/min`

### Get a staff token

```http
POST /api/login
Content-Type: application/json

{ "email": "billing@example.com", "password": "…" }
```

Response includes `token`. Use it on every Sigma call.

### Agent token

Staff & AI Agents → agent → **Regenerate API token**.  
Agent must include `edit_billing_claims_audit` in permission slugs.  
`403` = not an agent · `423` = paused/disabled.

---

## 3. Endpoints (quick map)

| Method | Path | Purpose |
|--------|------|---------|
| `POST` | `/import` | Upload **CSV/Excel** (+ optional PDF) → post payments |
| `POST` | `/import/lines` | Push **JSON lines** → post payments |
| `POST` | `/statement` | Upload **PDF only** (store; no payments) |
| `GET` | `/statements` | List stored PDFs |
| `GET` | `/statements/{id}/download` | Download a stored PDF |

Prefix with `/api/billing/sigma` or `/api/agent/v1/billing/sigma`.

---

## 4. Recommended Wednesday flow

```
Sigma Portal → Checks/EFT
    ↓ download CSV + PDF
POST /import   (file=CSV, statement=PDF)
    ↓
Matched bills → PAID on Billing & Claims
Unmatched → Payments → Couldn't match
PDF → stored (GET /statements later)
```

Alternative:

1. `POST /import` with CSV only  
2. Later `POST /statement` with PDF + same `document_id`

---

## 5. POST `/import` — CSV / Excel

Posts payments from the remittance spreadsheet.

### Request

```http
POST /api/billing/sigma/import
Authorization: Bearer <token>
Accept: application/json
Content-Type: multipart/form-data
```

| Field | Required | Description |
|-------|----------|-------------|
| `file` | **yes** | `.csv`, `.txt`, `.xlsx`, `.xls` (max 20 MB) |
| `statement` | no | Optional PDF remittance advice |
| `document_id` | no | EFT document id for the PDF (e.g. `EFT 491 260001035963`) |
| `check_eft_no` | no | Check/EFT number |
| `check_eft_date` | no | Date |
| `check_eft_amount` | no | EFT total |

### curl

```bash
curl -X POST "https://<host>/api/billing/sigma/import" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Accept: application/json" \
  -F "file=@./2026-09-29_9246838803_7931.36.csv" \
  -F "statement=@./2026-09-04_9016772973_1734.26.pdf" \
  -F "document_id=EFT 491 260001035963" \
  -F "check_eft_amount=7931.36"
```

### Success `200`

```json
{
  "ok": true,
  "source": "sigma",
  "mode": "CSV",
  "parsed": 8,
  "posted": 8,
  "posted_amount": 7931.36,
  "review": 0,
  "unmatched": [],
  "document_id": "EFT 491 260001035963",
  "check_eft_date": "9/28/2026",
  "check_eft_amount": 7931.36,
  "message": "Sigma import (CSV): 8 payments posted totaling $7,931.36; all matched.",
  "statement": {
    "id": 5,
    "document_id": "EFT 491 260001035963",
    "check_eft_amount": 7931.36,
    "original_name": "….pdf",
    "download_url": "https://<host>/api/billing/sigma/statements/5/download",
    "created_at": "…"
  }
}
```

`statement` is `null` if no PDF was attached.

### Errors

| Status | Meaning |
|--------|---------|
| `401` | Missing/invalid token |
| `403` | Missing `edit_billing_claims_audit` |
| `422` | Validation / unreadable / wrong file type |

**Do not** send a PDF as `file` on `/import` — use CSV/Excel for payments; PDF goes in `statement` or `/statement`.

---

## 6. POST `/import/lines` — JSON

For agents that already parsed Sigma.

```http
POST /api/billing/sigma/import/lines
Authorization: Bearer <token>
Content-Type: application/json
```

```json
{
  "lines": [
    {
      "client_name": "NIDHAL AL IEDANI",
      "invoice_number": "ASHA04728994-01",
      "line_amount": 1596.38,
      "document_id": "EFT 491 260001035963",
      "check_eft_date": "9/28/2026",
      "svc_start": "8/1/2026",
      "svc_end": "8/31/2026"
    }
  ]
}
```

Also accepts canonical keys: `client`, `claim`, `amount`, `reference`, `paid_on`, `period`, `hours`.  
Max **5000** lines per request.

---

## 7. POST `/statement` — PDF only

Stores the remittance PDF. **Does not post payments.**

```http
POST /api/billing/sigma/statement
Authorization: Bearer <token>
Content-Type: multipart/form-data
```

| Field | Required | Description |
|-------|----------|-------------|
| `file` | **yes** | PDF only (max 20 MB) |
| `document_id` | no | e.g. `EFT 491 260000967484` |
| `check_eft_no` | no | e.g. `202609016772973` |
| `check_eft_date` | no | EFT date |
| `check_eft_amount` | no | EFT total |

If metadata is omitted, Valora may fill fields from filename pattern:

```text
YYYY-MM-DD_<digits>_<amount>.pdf
e.g. 2026-09-04_9016772973_1734.26.pdf
```

### Success `201`

```json
{
  "ok": true,
  "message": "Sigma remittance PDF stored. Payments are not posted from the PDF — upload the CSV/lines for that.",
  "statement": { "id": 15, "document_id": "…", "download_url": "…" }
}
```

---

## 8. GET statements / download

```http
GET /api/billing/sigma/statements?per_page=25
GET /api/billing/sigma/statements/{id}/download
```

List returns `{ ok, data: [statement…], meta }`.  
Download streams the PDF (`Content-Disposition: attachment`). Org-scoped (`404` if not yours).

---

## 9. Sigma CSV columns Valora expects

Typical export:

```text
check_eft_no, check_eft_date, document_id, check_eft_amount, vendor_code, vendor_name,
invoice_number, client_name, svc_start, svc_end, line_amount, gross_amount
```

| Sigma column | Used as | Notes |
|--------------|---------|-------|
| `invoice_number` | claim match | Primary match key |
| `client_name` | client | Fallback match |
| `line_amount` / `gross_amount` | amount | **Not** header `check_eft_amount` |
| `document_id` | EFT reference | Saved on bill as `payer_reference` |
| `check_eft_date` | paid date | |
| `svc_start` / `svc_end` | service period | Month matching |

---

## 10. Matching rules (no guessing)

1. Exact **invoice / claim number** (Valora `claim_number`, `invoice_number`, or Claim.MD ref — including Sigma **ASHA…** once saved on the bill)
2. Learned **payment alias** (name on remittance → client)
3. **Client name + service month/range** (uses `billing_period` / `period_start` / `period_end`) **+ amount** (± $5); if several amount hits remain, prefer exact cents then unique date-range overlap  

Zero or multiple matches → **review queue** (Payments → Couldn't match).  
Paid within $5 of bill total → paid in full. Short by more than $5 → underpaid.

After a successful post or staff link, Valora stores the Sigma invoice # on the bill so the next Wednesday remittance can exact-match. To re-process open review rows after deploy: `php artisan billing:retry-sigma-reviews`.

After import, Billing & Claims shows:

- Matched → **PAID**
- Unmatched → review
- EFT reference available for **Deposits** confirmation

---

## 11. Agent route aliases

| Staff | Agent |
|-------|-------|
| `POST /api/billing/sigma/import` | `POST /api/agent/v1/billing/sigma/import` |
| `POST /api/billing/sigma/import/lines` | `POST /api/agent/v1/billing/sigma/import/lines` |
| `POST /api/billing/sigma/statement` | `POST /api/agent/v1/billing/sigma/statement` |
| `GET /api/billing/sigma/statements` | `GET /api/agent/v1/billing/sigma/statements` |
| `GET /api/billing/sigma/statements/{id}/download` | `GET /api/agent/v1/billing/sigma/statements/{id}/download` |

---

## 12. Postman

Collection file: [`docs/postman/02_Sigma_Import_API.postman_collection.json`](./postman/02_Sigma_Import_API.postman_collection.json) (see [`docs/postman/README.md`](./postman/README.md))

1. Import into Postman  
2. Set `baseUrl` = `https://<host>/api`  
3. Run **Login** (saves `token`)  
4. Attach CSV/PDF on form-data fields  
5. Run **Import CSV**, **Upload PDF**, **List**, **Download**

---

## 13. Integration checklist

1. Obtain Sanctum token (staff login or agent regenerate)  
2. Confirm permission `edit_billing_claims_audit`  
3. Ensure Valora already has bills with the same **invoice numbers** as Sigma  
4. Wednesday: download Sigma CSV + PDF  
5. `POST /import` with `file` + optional `statement`  
6. Handle `review > 0` in UI (Couldn't match)  
7. Retrieve PDF later via `GET /statements` / download  

---

## 14. Verified sample (client file)

File: `2026-09-29_9246838803_7931.36.csv`

| Result | Value |
|--------|-------|
| Parsed | 8 |
| Posted | 8 |
| Posted amount | **$7,931.36** |
| Review | 0 |
| Document ID | `EFT 491 260001035963` |

All eight invoice lines (`ASHA04728994-01` … `-08`) marked **paid** when matching bills existed.

---

## 15. Server deploy notes

After uploading code:

```bash
php artisan migrate
```

Required migration: `2026_10_09_000100_create_sigma_statements_table.php`  
(Creates `sigma_statements` for stored PDFs.)

---

## 16. Related UI

- Billing & Claims → **Import Sigma report** (same CSV matcher)  
- Payments → **Couldn't match**  
- Deposits → group by EFT / `payer_reference`  
- Credential Vault → Sigma portal URL (outbound posting only; not remittance download)
