# Client feedback review — documents, DHS payments, transfer, photos

**Date:** 2026-10-12  
**Site:** valoracares.com  
**Scope:** Staff client queries (Required documents screenshot + billing/transfer/photo follow-ups)  
**Method:** Code + docs review only (no production DB). Marked **verified** vs **assumed**.

---

## Summary (verdict)

| # | Client report | Root cause | Type | Priority |
|---|---------------|------------|------|----------|
| 1 | Still cannot delete anything (Required documents SS) | Checklist shows **View** only; soft-**Remove** exists only under Files → folders. No trash on checklist rows. | UX gap (missing control) | P1 |
| 2 | Why going to no-match payment list? Who uploads bill? | Remittance line didn’t uniquely match an existing bill. Bills = system monthly generation; remittance CSV = staff or Sigma agent. | Expected behavior + process clarity | Clarify now |
| 3 | DNS data already in portal — where from client side? | “DNS” = **DHS**. Bills from Valora monthly claim job, not client/mobile upload, not Sigma CSV. | Process clarity | Clarify now |
| 4 | PDF not working for paid DNS claims (“PDF is not available…”) | DHS paid claims often have **no per-claim PDF**. Sigma statement PDF is stored separately and not wired to claim PDF button. Board always shows PDF. | Expected + UX bug | P1 |
| 5 | Not everything transferred (approved clients) | Drive migration only imports **READY** docs; checklist can stay mostly Missing. | Data/process gap | P1 |
| 6 | Prior Auth “on file” is a Time & Task sheet | Classifier/checklist intentionally map Time & Task → Prior Auth Letter. | Labeling bug / design shortcut | P1 |
| 7 | Chart name/photo not linked to ID (client + caregiver) | Avatar = `photo_path`; ID doc = separate. PDF IDs / migration / OCR never set photo. ui-avatars looks like a real photo. | Incomplete feature + UX trap | **P0** |

---

## 1. Still cannot delete (Required documents)

**Screenshot:** Required documents 1/6; on-file row has **View** only; no trash. Forms card (DHS-4771) has Print / Fill / Blank / Upload — no remove.

### Verified

| Surface | Delete? | Notes |
|---------|---------|--------|
| Required documents (`document-checklist-v3`) | **No** | View only when on file |
| Forms packet | **No** for signed | |
| Files list (same Documents tab) | Soft-archive as **Remove** | `POST documents.archive` → `archived_at` |
| Hard delete of chart docs | **No route** | By design (archive model) |

Key files:
- `resources/views/partials/document-checklist-v3.blade.php`
- `resources/views/pages/clients/tabs/documents.blade.php`
- `DocumentController` archive/restore only

### Why it feels broken

Staff stare at checklist rows and see no Delete. Remove lives lower on the page under **Files**. Archiving a matched file clears the checklist on reload (archived docs filtered out).

### Fix (small)

Add same archive form used in Files onto each on-file checklist row (label **Remove** with confirm). No new backend required. Optional: forms-packet signed badge + caregiver Files parity.

---

## 2. Why “Couldn't match”? Who makes/uploads the bill?

**Verified** in `SigmaBulkImportService`, board UI, `docs/SIGMA_IMPORT_API.md`.

### When a line lands in Payments → Couldn't match

A Sigma (or Claim.MD ERA) remittance line cannot uniquely match **one** open bill:

1. Exact invoice/claim # (`claim_number` / `invoice_number` / `claimmd_reference_id`)
2. Else learned alias or client name
3. Narrow by service month; prefer unpaid
4. Amount within ±$5 of bill total  
   → 0 or >1 candidates → **Couldn't match** (no guessing)

### Ownership (not the caregiver / “client app”)

| Step | Owner |
|------|--------|
| Create monthly DHS **bills** | **System** (`GenerateMonthlyClaimsJob` → claim generation) |
| Submit invoice to ASW | Staff / optional auto-submit |
| Wednesday Sigma **CSV** | **Staff** UI *or* **agent/API** |
| Wednesday Sigma **PDF** statement | Same staff/agent (stored only) |
| Resolve Couldn't match | **Staff** (link / not ours) |

Remittance import **does not create bills**. Bills must already exist with matching identifiers.

### Gap that increases Couldn't match

Auto-generated DHS bills use numbers like `HH-YYYY-MM-XXXX` and often **lack** Sigma `ASHA…` invoice numbers → primary # match fails → more name/amount review queue. (**Verified** generation path; assume live data often hits this.)

### Client-facing answer

> Payments land in Couldn't match when a remittance line doesn’t uniquely match one bill in Valora. Monthly bills are created by the system from client hours/eligibility. Wednesday remittance (CSV) is uploaded by office staff or the Sigma agent — not by caregivers. Staff link unmatched lines under Payments → Couldn't match.

---

## 3. “DNS data already exists — where from the client side?”

**Verified:** No billing term `DNS` in the codebase. Product language = **DHS** (MDHHS Home Help via Sigma). Treat client “DNS” as **DHS**.

### How DHS data enters Valora

| Data | Source |
|------|--------|
| Bill rows | Monthly claim generation inside Valora |
| Paid status | Sigma CSV/lines (or Claim.MD ERA) matched to those bills |
| Remittance PDF | Separate `sigma_statements` store |
| Sigma Portal button | Link only — Valora does **not** scrape Sigma |

**Assumed:** “Client side” = agency / Valora portal, not the Flutter caregiver app.

### Client-facing answer

> That’s DHS (Home Help). Those bills come from Valora’s monthly billing for eligible clients — not from uploading the Sigma file, and not from the mobile app. Sigma CSV only marks existing bills paid when it can match them.

---

## 4. “PDF is not available for this claim yet” on paid DHS claims

**Verified** message from `BillingClaimsAuditController::downloadPdf` when `resolvedPdfPath()` is null.

### Why paid DHS often has no PDF

| Path | Sets claim `pdf_path` / documents? |
|------|-------------------------------------|
| MICH staging | Yes |
| DHS monthly generation | **No** |
| Sigma payment post | **No** |
| Sigma remittance PDF | **No** — goes to `sigma_statements` |

Paid = remittance **line** matched. Claim PDF download is a **different** file. Statement PDF is org-level, not attached to each claim.

**UX bug (verified):** Billing board drawer always renders a **PDF** button (`board.blade.php`), even when `hasDownloadablePdf()` is false → users hit the warning on paid DHS claims.

### Verdict

Not a payment failure. Expected until a per-claim PDF exists. Confusing until the button is gated or statement download is exposed on the claim.

### Fix options

1. Hide/disable PDF when `!hasDownloadablePdf()`; show “No claim PDF” + link to remittance statements if any.
2. Optionally attach/copy statement PDF to matched claims (product decision — one statement covers many claims).

---

## 5–6. Not everything transferred / approved clients / wrong Prior Auth file

**Screenshot pattern:** 5 Missing, 1 on file = “Prior Authorization Letter” but filename is **DHS Time & Task Sheet**.

### Verified migration behavior

Drive migration (`DocumentMigrationService`) only imports **READY** docs (confident person match + certain classification). **AMBIGUOUS** / **SKIPPED** stay out. Status “approved” does not get a fuller import.

Checklist items (Enrollment, Medical Needs, Insurance, Prior Auth, ID, SSN) tick only when an imported/uploaded document matches keywords or folder rules — migration does not invent missing docs.

### Time & Task → Prior Auth (verified labeling bug)

Checklist keywords in `document-checklist-v3` include `time and task` / `task sheet` for `prior-authorization-letter`. Classifier/`ChartFilingService::guessType` also maps Time & Task into the auth family. So the screenshot is **expected by current code**, not a random glitch — but the label is wrong for staff.

### Client-facing answer

> Transfer only brings in files the migration could confidently match and classify. Anything ambiguous stays out, so Required documents can look mostly Missing even when Drive had more files. Separately, Time & Task sheets are currently counted as Prior Auth Letter — that’s a labeling bug we’ll fix.

---

## 7. Patient / caregiver chart photo not linked to ID (urgent)

### Verified design

| Field | Meaning |
|-------|---------|
| Document type **ID** | Checklist / Documents folder |
| `photo_path` | Chart avatar |

They are **not** the same. Chart UI always shows an `<img>`: real photo **or** ui-avatars initials — so it looks like a photo exists even when `photo_path` is null.

### When photo is set today

- `ClientController::scanId` / `CaregiverController::scanId` → `DocumentStorageService::storeIdScan`
- Sets `photo_path` **only if upload is an image** (not PDF)
- Face crop is a heuristic left-panel crop; comment says real vision crop awaits API key

### What does **not** set photo

- Drive migration import of ID
- AI OCR ID scan (fields only)
- PDF ID upload (filed as document; no avatar)
- Caregiver “pick existing front ID” path (assumed gap from investigation)

### Fix (P0)

1. Whenever an ID lands (upload, Scan ID, migration, pick-from-docs): if image → crop; if PDF → rasterize first page → crop → write `photo_path`.
2. Stop using a remote fake avatar that looks captured; show clear initials placeholder when no `photo_path`.
3. Backfill: for charts with ID on file but null `photo_path`, derive avatar once.

---

## Recommended reply to client (short)

> 1) **Delete:** Required documents only had View. Removing a file is under Files → Remove (archives it). We’ll add Remove on the checklist rows too.  
> 2) **Couldn't match:** Remittance lines that didn’t uniquely match one bill. Bills are created by monthly billing; Wednesday Sigma CSV is uploaded by office staff or the agent. Staff link unmatched lines under Payments → Couldn't match.  
> 3) **“DNS” data:** That’s DHS. Those bills come from Valora’s monthly claim generation, not from the mobile app or from the Sigma upload itself.  
> 4) **PDF on paid DHS:** Paying a claim does not attach a claim PDF. The Wednesday Sigma PDF is a remittance statement, stored separately. The PDF button can show even when no claim file exists — we’ll fix that messaging.  
> 5) **Transfer / checklist:** Only confidently matched Drive files imported; other required docs stay Missing until uploaded or re-imported. Time & Task was incorrectly counted as Prior Auth — we’ll correct that.  
> 6) **Chart photo / ID:** Profile picture is separate from the ID document. PDF IDs and migrated IDs don’t currently set the avatar (initials placeholder can look like a photo). Fixing for clients and caregivers is top priority.

---

## Engineering status (2026-10-12 evening)

| # | Item | Status |
|---|------|--------|
| P0 | ID → chart `photo_path` (upload/PDF/migration) + initials avatar | **Done** (branch `fix/id-chart-photo`) |
| P1 | Remove on Required documents checklist | **Done** |
| P1 | Gate claim PDF + remittance statement download | **Done** |
| P1 | Split Time & Task from Prior Auth checklist/classifier | **Done** |
| P1 | Surface AMBIGUOUS/SKIPPED on client chart + Mark READY | **Done** |
| Clarify | Couldn't match / DHS wording on Payments board | **Done** |

Remaining by design / ops: Drive folders that simply lack an ID file; migration still imports READY only (staff Mark READY then Import).

### Pending cohort playbook (Active + Pending)
1. Status filter **Active + Pending**; start with a **Pending-selected** subset for the first pass.
2. Dry scan → Review/Failed → **Bulk Mark READY** (or per-file) for AMBIGUOUS with a person match.
3. Import & auto-fill (READY only). Keep `queue:work --timeout=7200`.
4. Extract: default is **regex-first** (digital forms skip GPT when text exists). Check **Skip AI** only if credits are already dead and you want zero AI.
5. When credits return: **Retry OpenAI quota people** (clears the shared quota flag), then **Apply proposed** so empty chart fields land.
6. Export AMBIGUOUS / openai_quota CSVs from the run report as needed.

---

## Key files

- Documents / checklist: `resources/views/partials/document-checklist-v3.blade.php`, `DocumentController`, `DocumentChecklistItems`
- Sigma / payments: `SigmaBulkImportService`, `PaymentMatchReview`, `BillingBoardController`, `docs/SIGMA_IMPORT_API.md`
- Claim PDF: `BillingClaimsAuditController`, `BillingClaimAudit::resolvedPdfPath`, board drawer
- Migration: `DocumentMigrationService`, `ChartFilingService::guessType`
- Photos: `DocumentStorageService::storeIdScan`, `ClientController::scanId`, `CaregiverController::scanId`
