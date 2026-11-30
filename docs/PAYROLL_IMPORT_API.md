# Valora Payroll Import API

Client-facing reference for importing **historical / past payroll** into Valora (paid payments that pre-date or sit outside the normal Valora batch flow).

All imports write into the existing **`pay_records`** table as **Paid** external payments. There is no separate import table. Matching pay stubs can be attached when a `pdf_path` is provided and the file is available on the Valora server.

---

## Overview

| Item | Detail |
|------|--------|
| Base URL | `https://<your-valora-host>/api` |
| Auth | Laravel Sanctum bearer token |
| Permission required | `run_payroll` (staff/admin with payroll run access) |
| Rate limit | 60 requests per minute per user |
| Recommended flow | Always call with **`preview: true` first**, review `problems`, then import with `preview: false` |

### What this API is for

- Bulk load of Payroll Relief / AccountantsWorld **paystubs** history
- JSON payment payloads from an integration or middleware
- Idempotent re-import using **`paycheck_id`** (same id will not create a duplicate)
- Upload **one or many pay-stub PDFs** (attach to existing payments, or stage a library for `pdf_path`)

### What this API does **not** do

- It does **not** create a Valora payroll batch
- It does **not** invent taxes from `gross − net` (tax fields stay empty)
- It does **not** guess caregivers — unmatched names go into `problems` and are skipped

---

## Authentication

### 1. Obtain a token

**`POST /api/login`**

```http
POST /api/login
Accept: application/json
Content-Type: application/json
```

```json
{
  "email": "staff@example.com",
  "password": "your-password"
}
```

**Success (200)**

```json
{
  "message": "Login successful",
  "token": "1|xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx",
  "user": { "id": 1, "name": "…", "email": "…", "role": "…" }
}
```

### 2. Use the token on every payroll call

```http
Authorization: Bearer 1|xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx
Accept: application/json
```

### 3. Optional: logout / rotate

| Method | Path | Purpose |
|--------|------|---------|
| `POST` | `/api/logout` | Revoke current token |
| `POST` | `/api/refresh` | Issue a new token and revoke the old one |

---

## Endpoints

| Method | Path | Purpose |
|--------|------|---------|
| `POST` | `/api/payroll/import` | Import payments from a **JSON** body |
| `POST` | `/api/payroll/import/file` | Import from an uploaded **CSV / Excel** file |
| `POST` | `/api/payroll/import/stub` | Attach **one** PDF/image to a payment (`paycheck_id` or `pay_record_id`) |
| `POST` | `/api/payroll/import/stubs` | Attach **many** PDFs (by id arrays or filename matching) |
| `POST` | `/api/payroll/import/stub-library` | Stage **one or many** PDFs under the import library for `pdf_path` |

Payment import endpoints accept a **`preview`** flag. Stub upload endpoints always persist the file(s).

| `preview` | Behavior |
|-----------|----------|
| `true` / `1` | Dry run — match & validate only. **Nothing is saved.** |
| `false` / `0` (default if omitted on some clients — **always send explicitly**) | Persist matched payments as Paid `pay_records` |

---

## POST `/api/payroll/import` (JSON)

Import one or more normalized payment objects.

```http
POST /api/payroll/import
Authorization: Bearer <token>
Accept: application/json
Content-Type: application/json
```

### Request body

```json
{
  "preview": true,
  "payments": [
    {
      "paycheck_id": "pc-2025-08-001",
      "payroll_employee_id": "9001001",
      "employee_name": "ABDELRAHIM, REEM",
      "pay_period_start": "2025-08-01",
      "pay_period_end": "2025-08-31",
      "pay_date": "2025-09-12",
      "hours": 57.54,
      "rate": 16,
      "gross": 920.64,
      "net": 772.35,
      "payment_method": "Check",
      "check_number": "60046",
      "earnings_detail": "Regular 57.54h x 16.0",
      "flags": null,
      "notes": null,
      "pdf_path": "data\\paystubs\\ABDELRAHIM, REEM__5670896\\2025-09-12_abc.pdf"
    }
  ]
}
```

### Field reference

| Field | Required | Notes |
|-------|----------|--------|
| `preview` | No | Boolean. Prefer `true` first. |
| `payments` | **Yes** | Array, 1–2000 items |
| `payments[].gross` | **Yes** | Number (may be negative for reversals) |
| `paycheck_id` / `external_paycheck_id` | Recommended | Stable unique id from payroll system — used for **idempotency** |
| `payroll_employee_id` / `aw_employee_id` / `external_employee_id` | Recommended | AccountantsWorld / Payroll Relief employee id |
| `employee_id` | Optional | Valora internal caregiver id (if known) |
| `employee_name` / `caregiver` | Optional | Used only when external/internal id does not match. Must be a **unique** name match |
| `pay_period_end` | Strongly recommended | Used for period month (`YYYY-MM`) |
| `pay_period_start` | Optional | With end, used to flag multi-month periods |
| `period_key` / `month` | Optional | `YYYY-MM` if period dates are not sent |
| `pay_date` / `paid_date` | Optional | Payment date |
| `hours`, `rate`, `net` | Optional | |
| `payment_method` / `pay_method` | Optional | e.g. `Check`, `Direct Deposit`, `None` |
| `check_number` / `check` | Optional | |
| `earnings_detail`, `flags`, `notes` | Optional | Stored on the pay record / lifecycle |
| `pdf_path` | Optional | Relative path from payroll export; resolved on the Valora server (see Pay stubs) |
| `client_id` | Optional | Valora client id when applicable |

**At least one of:** period end, period start, or `period_key` / `month` must allow Valora to determine the work month.

### Caregiver matching order

1. `payroll_employee_id` / AW id  
2. Valora `employee_id`  
3. Unique caregiver name  
4. Otherwise → row listed in `problems` (not imported)

---

## POST `/api/payroll/import/file` (CSV / Excel)

Upload a Payroll Relief **paystubs.csv** (or a simple legacy sheet).

```http
POST /api/payroll/import/file
Authorization: Bearer <token>
Accept: application/json
Content-Type: multipart/form-data
```

### Form fields

| Field | Type | Required | Notes |
|-------|------|----------|--------|
| `file` | File | **Yes** | `.csv`, `.txt`, `.xlsx`, `.xls` — max **20 MB** |
| `preview` | Text | No | `1` / `true` for dry run; `0` / `false` to save |

### Supported file formats

**1. Payroll Relief paystubs.csv** (preferred)

Detected when headers include `paycheck_id` and (`payroll_employee_id` or `employee_name`).

Typical columns:

`paycheck_id`, `payroll_employee_id`, `employee_name`, `pay_date`, `pay_period_start`, `pay_period_end`, `hours`, `rate`, `gross`, `net`, `payment_method`, `check_number`, `earnings_detail`, `flags`, `notes`, `pdf_path`

**2. Simple legacy sheet**

Requires **Caregiver** (or Employee ID), **Month**, **Gross** (optional Client, Hours, Net, Pay date, Check #).

---

## Success response (both endpoints)

**HTTP 200**

```json
{
  "preview": true,
  "format": "paystubs",
  "added": 4,
  "skipped": 0,
  "problems": [
    "Row 6: caregiver \"NOBODY, MATCHES\" not found (or more than one match)"
  ],
  "multi_month": 1,
  "after_start": 0,
  "total": 768.75,
  "rows": 6,
  "message": "Preview only — nothing saved. Unmatched caregivers are listed in problems."
}
```

| Field | Meaning |
|-------|---------|
| `preview` | Whether this call was a dry run |
| `format` | `api`, `paystubs`, or `legacy` |
| `added` | Rows that would be / were saved |
| `skipped` | Already on file (same `paycheck_id` or equivalent duplicate) |
| `problems` | Human-readable rows that need attention (not saved) |
| `multi_month` | Count of pay periods spanning more than one calendar month |
| `after_start` | Rows on/after the configured Valora start month (flagged for awareness) |
| `total` | Sum of gross for added rows |
| `rows` | Payment rows processed |
| `message` | Short summary |

---

## Error responses

| HTTP | When |
|------|------|
| **401** | Missing or invalid bearer token |
| **403** | Authenticated but missing `run_payroll` / import permission |
| **422** | Validation error, unreadable file, or business rule message (`message` in body) |
| **429** | Rate limit exceeded (60/min) |

Example unauthenticated:

```json
{ "message": "Unauthenticated." }
```

---

## Pay stubs

There are **three** ways to get stub PDFs onto payments:

| Approach | When to use |
|----------|-------------|
| A. `pdf_path` on payment import | Files already on the Valora server (or staged via stub-library) |
| B. Attach API (`/stub`, `/stubs`) | Payment rows already exist; you upload PDFs over the API |
| C. Stub library + later import | Upload PDFs first, then import CSV/JSON that references them |

Accepted file types for all stub uploads: **PDF, PNG, JPG, JPEG** — max **10 MB** each (up to **300** files per multi request).

---

### A. Automatic attach via `pdf_path` (on payment import)

When importing **with `preview: false`**:

1. Valora reads `pdf_path` from JSON or CSV (e.g. `data\paystubs\NAME__ID\file.pdf`).
2. It looks for the file under the server folder:

   `storage/app/payroll-imports/paystubs/NAME__ID/file.pdf`

3. If found, the PDF is copied into Valora’s stub storage and linked on the pay record.
4. If missing, the payment is still imported; the stub stays pending until the file is placed and linked.

URL-encoded file names (e.g. `%2B`, `%3D`) are supported.

---

### B1. Attach one stub — `POST /api/payroll/import/stub`

```http
POST /api/payroll/import/stub
Authorization: Bearer <token>
Accept: application/json
Content-Type: multipart/form-data
```

| Field | Type | Required | Notes |
|-------|------|----------|--------|
| `file` | File | **Yes** | PDF / image |
| `paycheck_id` | Text | One of these | External paycheck id from the payroll system |
| `pay_record_id` | Integer | One of these | Valora `pay_records.id` |

**Success (200)**

```json
{
  "ok": true,
  "attached": 1,
  "pay_record_id": 123,
  "paycheck_id": "pc-2025-08-001",
  "stub_path": "payroll/stubs/stub-123-20250912120000.pdf",
  "message": "Pay stub attached."
}
```

**Errors:** `404` if no matching external pay record; `422` if the row is not an external / past-payroll payment.

---

### B2. Attach many stubs — `POST /api/payroll/import/stubs`

```http
POST /api/payroll/import/stubs
Authorization: Bearer <token>
Accept: application/json
Content-Type: multipart/form-data
```

Send **`files[]`** (required). Choose a matching mode:

| Mode | Extra fields | Behavior |
|------|--------------|----------|
| By paycheck id | `paycheck_ids[]` (same length/order as `files[]`) | Attach file *i* to that paycheck |
| By Valora id | `pay_record_ids[]` (same length/order as `files[]`) | Attach file *i* to that pay record |
| By filename | *(omit both id arrays)* | Same rules as Past payroll → Attach stubs (caregiver name + month in the filename, or `L{pay_record_id}`) |

Do **not** send both `paycheck_ids` and `pay_record_ids`.

**Example (explicit paycheck map)**

Form-data:

- `files[0]` = stub for Jane  
- `files[1]` = stub for Reem  
- `paycheck_ids[0]` = `pc-jane-1`  
- `paycheck_ids[1]` = `pc-reem-1`

**Success (200)**

```json
{
  "ok": true,
  "mode": "paycheck_id",
  "attached": 2,
  "saved": [
    {
      "original_name": "jane.pdf",
      "pay_record_id": 10,
      "paycheck_id": "pc-jane-1",
      "stub_path": "payroll/stubs/stub-10-….pdf",
      "label": "Jane Doe · August 2025"
    }
  ],
  "unmatched": [],
  "message": "2 stub(s) attached."
}
```

Unmatched files are listed in `unmatched` (payment rows that were not found). Successfully attached files still count in `attached` / `saved`.

---

### C. Stage stub library — `POST /api/payroll/import/stub-library`

Uploads PDF(s) into `storage/app/payroll-imports/paystubs/…` so a later CSV/JSON import can resolve `pdf_path`.

```http
POST /api/payroll/import/stub-library
Authorization: Bearer <token>
Accept: application/json
Content-Type: multipart/form-data
```

**Single file**

| Field | Required |
|-------|----------|
| `file` | Yes |
| `relative_path` | Yes — path under the library, e.g. `ABDELRAHIM, REEM__5670896/2025-09-12_abc.pdf` |

`relative_path` may also start with `data/paystubs/` or `data\paystubs\` — that prefix is stripped.

**Multiple files**

| Field | Required |
|-------|----------|
| `files[]` | Yes |
| `relative_paths[]` | Yes — same length/order as `files[]` |

**Success (200)**

```json
{
  "ok": true,
  "stored_count": 1,
  "failed_count": 0,
  "stored": [
    {
      "original_name": "abc.pdf",
      "relative_path": "ABDELRAHIM, REEM__5670896/2025-09-12_abc.pdf",
      "csv_pdf_path": "data\\paystubs\\ABDELRAHIM, REEM__5670896\\2025-09-12_abc.pdf",
      "stored": true
    }
  ],
  "failed": [],
  "message": "1 stub file(s) stored in import library."
}
```

Use each item’s **`csv_pdf_path`** as `pdf_path` on the payment (JSON or CSV). Then import with `preview: false` and Valora will attach the stub automatically.

**Typical library workflow**

1. Upload stubs via `/import/stub-library` (single or many).
2. Import payments with matching `pdf_path` values (`preview: false`).
3. Or attach directly with `/import/stub` / `/import/stubs` if payments already exist.

---

## Idempotency & data rules

- Re-sending the same **`paycheck_id`** does **not** create a second payment (`skipped` increases).
- Taxes are **never** calculated as gross − net.
- Multi-month periods are imported and flagged (`multi_month` / lifecycle note).
- Organization scope: non–super-admin users only import for their own organization.

---

## Recommended client workflow

1. `POST /api/login` → store `token`.
2. *(Optional)* Stage PDFs with `/api/payroll/import/stub-library` if you will use `pdf_path`.
3. `POST /api/payroll/import` or `/import/file` with **`preview: true`**.
4. Review `added`, `skipped`, `problems`, `multi_month`.
5. Fix unmatched caregivers in Valora (AW employee id / unique names) as needed.
6. Repeat preview until `problems` are acceptable.
7. Call again with **`preview: false`** to persist (stubs attach if library files exist).
8. *(Optional)* Attach any remaining PDFs with `/import/stub` or `/import/stubs`.
9. Confirm in Valora: **Payroll → Past payroll**, and each caregiver’s **Pay** tab.

---

## Postman quick start

1. **Login**  
   `POST {{baseUrl}}/api/login`  
   Body JSON: `email`, `password`

2. Save `token` from the response (e.g. Postman environment variable).

3. **Preview JSON**  
   `POST {{baseUrl}}/api/payroll/import`  
   Header: `Authorization: Bearer {{token}}`  
   Body: JSON with `"preview": true` and `payments`.

4. **Preview file**  
   `POST {{baseUrl}}/api/payroll/import/file`  
   Auth: Bearer token  
   Body: form-data  
   - `preview` = `1`  
   - `file` = (file) your CSV  

5. **Import** — same requests with `preview: false` / `0`.

6. **Attach one PDF**  
   `POST {{baseUrl}}/api/payroll/import/stub`  
   form-data: `file`, `paycheck_id` (or `pay_record_id`)

7. **Attach many PDFs**  
   `POST {{baseUrl}}/api/payroll/import/stubs`  
   form-data: `files` (File, multi), optional `paycheck_ids` (Text, multi)

8. **Stage library**  
   `POST {{baseUrl}}/api/payroll/import/stub-library`  
   form-data: `file` + `relative_path`, or `files` + `relative_paths`

---

## Example: curl

```bash
# Login
TOKEN=$(curl -s -X POST "https://<host>/api/login" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"email":"staff@example.com","password":"secret"}' \
  | jq -r .token)

# Preview JSON
curl -s -X POST "https://<host>/api/payroll/import" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"preview":true,"payments":[{"paycheck_id":"pc-1","payroll_employee_id":"9001001","gross":640,"pay_period_end":"2025-08-31"}]}'

# Preview CSV
curl -s -X POST "https://<host>/api/payroll/import/file" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN" \
  -F "preview=1" \
  -F "file=@./paystubs.csv;type=text/csv"

# Attach one stub by paycheck_id
curl -s -X POST "https://<host>/api/payroll/import/stub" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN" \
  -F "paycheck_id=pc-1" \
  -F "file=@./jane-august.pdf;type=application/pdf"

# Attach many stubs by paycheck_id map
curl -s -X POST "https://<host>/api/payroll/import/stubs" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN" \
  -F "files[]=@./jane.pdf;type=application/pdf" \
  -F "files[]=@./reem.pdf;type=application/pdf" \
  -F "paycheck_ids[]=pc-jane-1" \
  -F "paycheck_ids[]=pc-reem-1"

# Stage one PDF into the import library
curl -s -X POST "https://<host>/api/payroll/import/stub-library" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN" \
  -F "relative_path=DOE, JANE__9002001/2025-09-12_stub.pdf" \
  -F "file=@./stub.pdf;type=application/pdf"

# Stage many PDFs into the import library
curl -s -X POST "https://<host>/api/payroll/import/stub-library" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN" \
  -F "files[]=@./a.pdf;type=application/pdf" \
  -F "files[]=@./b.pdf;type=application/pdf" \
  -F "relative_paths[]=DOE, JANE__9002001/a.pdf" \
  -F "relative_paths[]=ABDELRAHIM, REEM__9001001/b.pdf"
```

---

## Support notes for Valora staff

- UI equivalent: **Payroll → Past payroll** (interactive upload with preview; Attach stubs for bulk PDFs).
- Imported rows appear as **How: Paystubs** / **API** / **Imported** on Past payroll.
- After a database-only restore to another environment, ensure this API (and Past payroll UI) code is deployed, and copy `storage/app/payroll/stubs` (and optionally `payroll-imports/paystubs`) if stub **View** links must work.

---

*Document version: 1.1 — Payroll Import API (JSON + file + single/multi PDF stubs) via Sanctum.*
