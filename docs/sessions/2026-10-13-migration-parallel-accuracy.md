# 2026-10-13 — Migration parallel Drive list + extract accuracy

> Written for: the next developer / Claude chat. **No secrets, no names, no PHI**.

## 1. Goal and outcome
Ship the two safe deferred wins after v2: parallel Drive folder listing (dry-scan index) and AI confidence / multi-file-per-type accuracy. **Done** in code. Desktop default and auto-import AMBIGUOUS stay out.

## 2. What we did (with proof)
- `list_max_parallel` (default 4, clamp 1–8): BFS batches folder `listChildren` via `Http::pool` — **verified** unit test `test_list_children_for_folders_batches_two_folders`.
- `field_extract_ai_min_confidence` (default 0.85) + prompt sync — **verified** reflection unit test.
- `pickTopFilesPerType` + same-type merge; hydrate uses top-K shortlist (dry-scan + re-extract) — **verified** pick unit test.
- Env knobs documented in `.env.example`.

## 3. Decisions made (and why)
- Keep Drive API default; keep staff Mark READY for AMBIGUOUS (user chose safe slice only).
- Multi-file default K=2 with score gap so we don’t always double AI cost.

## 4. What we decided NOT to do
- Desktop as default source.
- Auto-import AMBIGUOUS without Mark READY.

## 5. Limitations and risks
- Pool first-page failures fall back to serial `listChildren` (still correct, less parallel).
- Live Drive 429 rates under parallel=4 not re-measured this session (**assumed** OK; lower env if needed).
- Same-type disagree → `multi_file_conflict` for staff (more review, safer).

## 6. Waiting on the client / other people
- Staff: small dry-scan to confirm listing wall-clock; spot-check multi-file merges.
- Umair: PR when ready.

## 7. Branches, PRs, state of the world
| Item | State |
|---|---|
| Code | Local working tree |
| PR | Not opened |

## 8. Next steps (in order)
1. Open PR with v1+v2+this slice.
2. Staff Pending cohort check.

## 9. Mistakes and lessons
- Wrapping whole Http::pool in withRetries would replay successful folders — handle per-response / serial fallback instead.

## 10. Start prompt for the next chat
Parallel Drive list + top-K extract accuracy are implemented. API default and Mark READY unchanged. Open PR / staff dry-scan check. Read HANDOFF Current work state.
