# 2026-10-13 — Drive Desktop Patient Folder filename audit

> Written for: the next developer / Claude chat. **No secrets, no names, no PHI** (see README).

## 1. Goal and outcome
Walk the local Google Drive Desktop Patient Folder tree to see real PDF/image naming, then tighten match/classify so Sync from Drive / migration fill IDs, Medicaid cards, demographics, and caregiver HR forms. **Done (local code + unit tests).** Did not stop or change any in-flight migration/sync run.

## 2. What we did (with proof)
- Sampled ~26 person folders (~490 files) under Drive Desktop shortcut target → `Patient Folder/` (~669 top-level folders). **Verified** on local G: mount.
- Patterns found (examples, no PHI in this doc): bare `ID.PNG` / `SSN.HEIC`; `PHOTO-….jpg` phone snaps; `… ID Medcaid …` typos; `19_001` for I-9; `Driect Deposit`; folder `Caregiver Application/` stealing type from path; first/last spelling drift (`Batol`/`Batoul`, `Al-Zirgan`/`Alzigran`); name order flip; nested `Caregiver/` docs.
- Code:
  - `ChartFilingService::guessType` — PHOTO-* images → ID; HR (W-4/I-9/DD) before application; `19_001` → I-9; `driect` / insurance typos.
  - `DocumentMigrationClassifier` — certain intake for generic identity filenames; caregiver-app remap uses **filename only** (not path).
  - `DocumentMigrationNameMatch` — fuzzy first name; stronger al- last cores; generic `Medicaid Medicare`, `Caregiver ID & Social`, PHOTO/Adobe Scan.
- **Verified:** `php artisan test --filter="DocumentMigrationClassifierTest|DocumentMigrationNameMatchTest"` → 38 passed.

## 3. Decisions made (and why)
- Keep folder-based collection (all files under matched person folder) + name search + generic siblings — do not OCR every bare file Drive-wide (cost).
- Prefer filename tokens over parent folder name for type when they conflict (`Caregiver Application/19_001.pdf` is I-9).

## 4. What we decided NOT to do
- No OCR of entire Drive for nameless files outside a matched person/caregiver folder.
- No change to Excel Settings migration UI or running queue jobs mid-flight.
- No `skip_ai` forced on client sync (extract still uses AI when regex fails).

## 5. Limitations and risks
- Phone snaps classified as ID by name pattern may occasionally be non-ID photos in the same folder — extract/AI should reject empty fields.
- Very divergent spellings beyond ~2 edits still miss.
- Desktop path must be set in `DRIVE_MIGRATION_ROOT` / sync modal for Desktop source.

## 6. Waiting on the client / other people
- Staff smoke: Sync from Drive (Desktop) on a few charts that previously had empty ID/Medicaid/profile — confirm fill.
- Confirm `DRIVE_MIGRATION_ROOT` points at the Patient Folder shortcut path used locally.

## 7. Branches, PRs, state of the world
| Item | State |
|---|---|
| Local uncommitted smart-match + this audit | Not pushed / no PR this session |

## 8. Next steps (in order)
1. Staff: Desktop Sync from Drive on sample clients/caregivers with bare ID / PHOTO / Medcaid names.
2. Claude (if asked): PR with prior client-sync + smart-match + this audit.
3. Umair: merge when ready.

## 9. Mistakes and lessons
- Classifying with `filename + relativePath` lets folder names like `Caregiver Application` win over the real file type — check filename-first for HR forms and remap rules.

## 10. Start prompt for the next chat
Continue Valora Drive sync matching: Patient Folder desktop audit landed (PHOTO→ID, I-9 `19_001`, Driect DD, fuzzy Batol/Alzirgan, generic Medicaid Medicare). Next: staff smoke on Desktop Sync from Drive, or open PR if asked. Do not interrupt in-flight migration runs.
