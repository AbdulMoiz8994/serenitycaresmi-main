# 2026-10-15 — Valora ID Photo agent (catch-up + auto)

> Written for: the next developer / Claude chat. **No secrets, no names, no PHI** (see README).

## 1. Goal and outcome
Client asked for a **separate agent** that finds IDs in Drive/chart, files them on the patient/caregiver chart, and sets the chart icon from the face on the ID — catch up existing Active/Pending people, then auto for new/pending. **Done (local):** Valora-owned ID Photo pipeline (not AWS). Mixed-image vision split deferred to phase 2.

## 2. What we did (with proof)
- Hardened `DocumentStorageService::backfillMissingProfilePhotos`: Active/Pending (+ waiting) cohort by default; skip Back ID; `skipped_back_only` in report; options for org / all-statuses / clients-only / caregivers-only / status list.
- Added `isBackIdDocument` / `isFrontIdDocument`.
- Artisan `charts:backfill-id-photos` gains `--queue`, `--all-statuses`, `--clients-only`, `--caregivers-only`, `--status=*`.
- Queued job `ProcessIdProfilePhotosJob` (logs `id_photo_agent.backfill_finished`).
- `AiController::scanId` optional `client_id` / `employee_id` → file Front ID + set `photo_path`.
- Enroll/create: `id-scan` keeps image as `id_scan_image`; `ClientController::store` / `CaregiverController::store` call `storeIdScan`.
- Tests: `IdProfilePhotoTest` + `AiEndpointsTest` — **17 passed** (verified).
- UI home: **Staff & AI Agents → ID Photo agent** (card on AI Agents tab + `/staff/id-photo-agent`). Valora-owned (not AWS). Settings URL redirects. Single **Run** button; results use outcome tabs (Photo set / File missing / Cannot read / No ID / All).
- Headshot crop tightened to the left portrait panel on landscape US IDs (MI red-box region: ~27%×54%, stops above signature).

## 3. Decisions made (and why)
- **Valora job, not AWS agent** — chart docs + avatars are Valora’s domain (Claim.MD precedent). Client “separate agent / not our AI agent” = dedicated Valora worker, not Compass/document portal agent.
- Catch-up is **manual once** (or `--queue`); going forward is **automatic** on Scan ID / ID upload / Drive import (existing) + enroll keep-file.

## 4. What we decided NOT to do
- No new AWS/`sshc-orchestrator` agent or Slack approval loop for cropping.
- No vision collage split in this pass (phase 2).
- No overwrite of existing `photo_path` on catch-up.

## 5. Limitations and risks
- Headshot crop remains left-panel heuristic on landscape cards (not ML face detect).
- HEIC still needs Imagick/`magick`/`heif-convert` on the server.
- Extensionless Drive ID indexing must be deployed for Drive catch-up of those files.
- Intake wizard still only stores OCR JSON in `scanned_documents` (no image bytes) — use enroll Scan ID keep-file or chart Scan ID after convert.
- **Catch-up on Laragon:** many rows are **file_missing** (DB path, no bytes). **cannot read** is almost always scanned PDF with no embedded JPEG — needs **Ghostscript or mutool** on PATH (Imagick for HEIC). Bare `id medica` regex wrongly matched surnames like “Obeid Medical…” — fixed with `\bid`. Social/SSN cards skipped for avatar. Outcomes: `no_id` | `file_missing` | `no_image` | `updated`.

## 6. Waiting on the client / other people
- Umair: PR → merge → deploy; then dry-run + catch-up on live (commands below). Confirm HEIC tools if phone IDs are HEIC.

## 7. Branches, PRs, state of the world
| Item | State |
|---|---|
| ID Photo agent code | Local (uncommitted with other work possible) |
| Production catch-up | Not run |

## 8. Next steps (in order)
1. PR + merge deploy.
2. Umair on server (after deploy):
   ```bash
   cd /home/beydswaw/valoracares.com && php artisan charts:backfill-id-photos --dry-run
   ```
   Then without `--dry-run` (or `--queue` if `queue:work` is running with a long timeout).
3. Spot-check a few Active/Pending charts for avatar.
4. Phase 2 later: vision ID region split for mixed collage images.

## 9. Mistakes and lessons
- `ai.scan-id` used to discard the image; create forms never filed ID. Keep-file + optional chart id closes the gap without an AWS agent.

## 10. Start prompt for the next chat
Read `docs/HANDOFF.md` and `docs/sessions/2026-10-15-id-photo-agent.md`. Valora ID Photo agent catch-up is coded; run dry-run then backfill after deploy. Phase 2 is vision crop for multi-doc images.
