# 2026-10-13 — Smart Drive name / ID matching

> Written for: the next developer / Claude chat. **No secrets, no names, no PHI**.

## 1. Goal and outcome
Drive PDFs use inconsistent names (`ID.PNG`, `Al-Merhat` vs `Almherat`, `AHMAD, SABAH`, `S Ahmad`, Abbas/Abbass). Matching was too strict, so charts stayed empty. **Done:** fuzzy name match + filename search + generic identity siblings + certain classify for bare ID/SSN/mihealth.

## 2. What we did (with proof)
- `DocumentMigrationNameMatch` — compact/hyphen/order/initial/fuzzy last.
- Folder matcher uses fuzzy scores; processPerson also collects files by filename across the tree and includes generic siblings (`ID.PNG`, `SSN.HEIC`, Adobe Scan) in the same folder.
- Classifier / ChartFiling: bare ID, SSN, mihealth → certain intake.
- **Verified:** NameMatch, FolderMatcher, Classifier bare-ID tests.

## 3. Decisions made (and why)
- Filename match can proceed even when no person folder exists (flat Drive layouts).
- Generic identity files only ride along with a name-matched folder/file set (avoid attaching random `ID.PNG` from unrelated folders).

## 4. What we decided NOT to do
- Full-content OCR search of every Drive file for a name (too slow/costly for index step).
- Auto-claim ambiguous multi-person folder collisions.

## 5. Limitations and risks
- Extremely generic scans with no name and not in a person folder still need a folder or named sibling.
- Fuzzy last-name edits (≤2) could theoretically collide on very short surnames — first name is still required.

## 6–10. Next
Staff re-run Clients Sync / dry scan on messy Drive samples. Session note only; Excel migration path unchanged.
