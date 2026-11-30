# 2026-10-14 — Sigma import progress (Drive-sync style)

> Written for: the next developer / Claude chat. **No secrets, no names, no PHI** (see README).

## 1. Goal and outcome
Make **Billing & Claims → Import Sigma report** async with a live progress bar (like Clients Sync from Drive), instead of a blocking form POST. **Done** locally: migration, model, chunked `processRun`, queue job, staff JSON API, board + classic Alpine modals, Pest tests. Wednesday agent API stays synchronous.

## 2. What we did (with proof)
- Additive table `sigma_import_runs` + model `SigmaImportRun::progressPayload()` — **verified** migrate locally.
- `SigmaBulkImportService::createRunFromUpload` / `processRun` (chunks of 25) / soft+force cancel — reuses existing match/re-upload guards.
- `ProcessSigmaImportRunJob` + `Billing\SigmaImportRunController` start/progress/stop; routes under `billing-board.sigma-import.*`.
- Board + classic list modals: multipart start → poll ~1.5s → Stop / Force close → Done (+ Couldn't match link).
- Tests: `tests/Feature/Billing/SigmaImportRunTest.php` + unit `processRun` / cancel in `SigmaBulkImportServiceTest` — **verified** 8 passed.

## 3. Decisions made (and why)
- Staff UI only gets async progress; API agents keep sync import (no response-shape change).
- Soft cancel then second stop / `force=1` force-closes (same lesson as stuck Drive sync modal).
- Lines stored on run `summary.lines` for the job; dropped when completed/cancelled.

## 4. What we decided NOT to do
- No PDF statement progress in the same modal (CSV/Excel payments only).
- No change to `schedule:run`; relies on existing Valora queue workers.

## 5. Limitations and risks
- Async UI needs `QUEUE_CONNECTION=database` (or redis) **and** workers; local `sync` finishes before the first poll (still OK).
- Production migrate must run on deploy (`migrate --force`); workers must pick up `ProcessSigmaImportRunJob`.
- Classic modal uses inline `classicSigmaImport()` Alpine helper (board uses `billingBoard` methods).

## 6. Waiting on the client / other people
None for this feature. Umair: merge PR when opened; confirm live queue workers after deploy.

## 7. Branches, PRs, state of the world
| Item | State |
|---|---|
| Code | Local working tree (not committed/PR'd in this session unless asked) |
| Migration | Applied locally |

## 8. Next steps (in order)
1. Claude/dev: branch + PR when asked.
2. Umair: merge → deploy migrate + ensure queue workers.
3. Smoke: Import Sigma on board with a small CSV; confirm progress + Force close.

## 9. Mistakes and lessons
- Org-scope HTTP test hit AreaAccess (`view_billing_amounts`) before controller 404; test disables AreaAccess when checking org isolation.

## 10. Start prompt for the next chat
Continue from `docs/sessions/2026-10-14-sigma-import-progress.md`: Sigma staff import is async (start/progress/stop + Alpine). Open a PR off `origin/main` if not done; after merge, Umair confirms migrate + queue workers. Agent API remains sync.
