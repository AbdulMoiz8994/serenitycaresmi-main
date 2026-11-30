# 2026-10-13 — Faster Drive tree indexing

> Written for: the next developer / Claude chat. **No secrets, no names, no PHI**.

## 1. Goal and outcome
Dry-scan Drive indexing (full BFS of ~1.5k+ folders) was the longest step. Speed it up for first and later runs without changing matching correctness. **Done locally.**

## 2. What we did (with proof)
- **Tree index cache** (default TTL 12h): after a live BFS, save JSON under `document_migration.google.cache_path`; later dry scans reuse it unless **Re-index Drive** is checked.
- **Parallel list default 8** (clamp 1–12); **pageSize 1000** (API max).
- Fewer progress DB writes (every ~25 folders / 3s; cancel refresh every 2s).
- Start UI checkbox “Re-index Drive” → `force_drive_reindex`.
- **Verified:** `test_drive_tree_cache_reused_until_force_refresh`.

## 3. Decisions made (and why)
- Cache whole tree (not per-person search) so matching stays identical.
- Opt-in force refresh when Drive folders changed; default reuse for repeated Pending/Active passes.

## 4. What we decided NOT to do
- Skip indexing entirely / name-only Drive search (risk missing nested folders).
- Desktop as default source.

## 5. Limitations and risks
- First index after deploy (or cache miss / force) is still API-bound; cache helps **repeat** runs most.
- Stale cache for up to TTL if Drive changed and staff forget Re-index.
- Higher parallel may hit 429 more often — lower `DRIVE_MIGRATION_GOOGLE_LIST_MAX_PARALLEL` if needed.
- Queue workers must be restarted to load this code.

## 6. Waiting on the client / other people
Staff: restart `queue:work`, let one full index finish (writes cache), then later scans should show “Using cached Drive index…”.

## 7. Branches, PRs, state of the world
| Item | State |
|---|---|
| Local | Uncommitted with other migration work |
| PR | Not opened |

## 8. Next steps (in order)
1. Restart queue workers.
2. Finish or re-run one live index to seed cache.
3. Confirm second dry scan skips BFS.

## 9. Mistakes and lessons
Earlier parallel=4 helped but every run still re-walked the tree — cache was the missing piece for staff iteration.

## 10. Start prompt for the next chat
Drive tree cache + faster list defaults are in. Read `docs/sessions/2026-10-13-migration-drive-index-speed.md`. Restart workers; first live index seeds cache; later runs reuse unless Re-index Drive.
