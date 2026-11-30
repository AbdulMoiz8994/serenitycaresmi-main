# 2026-10-15 — Client chart Drive sync (review-first)

> Written for: the next developer / Claude chat. **No secrets, no names, no PHI**.

## 1. Goal and outcome
Add **Sync from Drive** on the client chart (breadcrumb top-right): review-first discover → live PDF pills → open/preview → assign profile / demographics / Documents → then import. List Sync stays auto-import. **Done locally.**

## 2. What we did (with proof)
- `ClientDriveSyncService::start(..., reviewMode)` → `client_sync_review`, no auto-import; `confirmReview()` selective import.
- `finalizeDryRun` pauses at `awaiting_review` when review mode.
- Progress JSON: `documents[]` + `after_id`; preview + confirm routes.
- Chart UI: breadcrumb button + `drive-sync-chart-modal` (options → pills → assign → apply).
- **Verified:** `php artisan test tests/Feature/ClientDriveSyncTest.php` (14 passed).

## 3. Decisions made (and why)
- Review-first on chart only; list Sync unchanged.
- Button in breadcrumb row (not Scan/Note/Auth).
- Confirm imports union of upload + demographics + profile picks (extract needs filed sources).

## 4. What we decided NOT to do
- Replace list Sync with review-first.
- Caregiver-chart Sync button this pass.
- Extract-from-Drive without importing demographics picks.

## 5. Limitations and risks
- Queue workers required for import/extract after Apply.
- Demographics-only picks are still imported (filed) so field extract can run.
- Staff smoke test on a real chart not done here.

## 6. Waiting on the client / other people
Staff: open one client chart → Sync from Drive → review pills → Apply → confirm avatar/fields/Documents.

## 7. Branches, PRs, state of the world
| Item | State |
|---|---|
| Local | Uncommitted |
| PR | Not opened |

## 8. Next steps (in order)
1. Staff smoke test on chart.
2. Branch + PR when ready (do not push `main`).
3. Ensure `queue:work` running for import after Apply.

## 9. Mistakes and lessons
Settings page test `assertDontSee('clients-sync')` outdated — unified history shows Clients selection; assertion updated.

## 10. Start prompt for the next chat
Client chart review-first Drive sync is implemented. Read `docs/sessions/2026-10-15-client-chart-drive-review-sync.md`. List Sync still auto-imports. Next: smoke test + PR.
