# 2026-10-13 — Clients module Drive sync (no Excel)

> Written for: the next developer / Claude chat. **No secrets, no names, no PHI**.

## 1. Goal and outcome
Add **Sync from Drive** on the Clients registry: select one/many clients (any status tab), optionally include caregivers, choose Google API / Desktop / local, choose fill-empty vs overwrite, then match folders by name/Medicaid ID, import READY PDFs, extract and apply chart fields. **Does not** use Excel and does **not** interrupt Settings document migration. **Done locally.**

## 2. What we did (with proof)
- Clients list multi-select + Sync modal + in-page progress.
- `ClientDriveSyncService` seeds `DocumentMigrationRun` (`mode=client_sync`, `summary.origin=client_sync`) from chart Client/Employee rows.
- Reuses dry-scan → auto-import READY → field extract with chosen apply mode.
- Settings migration UI / my-active hide `client_sync` runs.
- **Verified:** `php artisan test --filter=ClientDriveSyncTest` (5 passed).

## 3. Decisions made (and why)
- No Excel — people come from selected chart clients (+ caregivers).
- Pre-seed `laravel_match_confidence=exact` so extract gate passes; folder match still uses name/IDs.
- Auto-import after match (unlike Excel dry-scan which stops for Mark READY).

## 4. What we decided NOT to do
- Change or stop in-flight Excel migration runs.
- Second extract/AI stack.
- Pending DHS/MICH sub-filters inside the Sync modal.

## 5. Limitations and risks
- Same env gate as migration (`document_migration` allow local / non-local flag).
- Ambiguous filenames still need review (not auto-READY).
- Queue workers must be running (`php artisan queue:work --timeout=7200`).

## 6. Waiting on the client / other people
Staff: select a small set → Google Drive → Fill empty → confirm charts/Documents.

## 7. Branches, PRs, state of the world
| Item | State |
|---|---|
| Local | Uncommitted with other migration work |
| PR | Not opened |

## 8. Next steps (in order)
1. Restart queue workers.
2. Staff smoke test on Clients list.
3. PR when ready (do not push `main`).

## 9. Mistakes and lessons
Excel dry-scan must stay “review before import”; Clients sync intentionally auto-imports READY after match.

## 10. Start prompt for the next chat
Clients Drive sync is implemented (no Excel). Read `docs/sessions/2026-10-13-client-drive-sync.md`. Settings migration Excel path unchanged. Next: staff smoke test + PR.
