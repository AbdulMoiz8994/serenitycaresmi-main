# 2026-10-13 — Document migration Drive API + staff workflow optimize

> Written for: the next developer / Claude chat. **No secrets, no names, no PHI** (see README).

## 1. Goal and outcome
Harden Google Drive API migration (retries, timeouts, cache, concurrency), fix run-#2 reliability bugs (`review_reason` truncation, OpenAI quota parking), and improve staff workflow (people counters, Skip AI, Retry openai_quota, Apply proposed, Bulk Mark READY, Pending playbook, cohort CSVs). **Done** in code; not yet on a PR/branch for merge.

## 2. What we did (with proof)
- Drive client: retries/backoff on list/download; timeout default 120; cache reuse + extract concurrency cap — **verified** via unit test `test_drive_with_retries_*`.
- Additive migration `review_reason` → TEXT + clip on write — **verified** via `test_review_reason_clips_long_messages`.
- Progress UI: planned vs on-run people label; extract chunk messages from real pending/last_chunk — **assumed** (UI not browser-tested this session).
- Skip AI (regex only), park `openai_quota`, Retry quota people, Apply proposed (run-wide) — **verified** skip-AI + retry filter unit tests; HTTP apply/retry endpoints wired.
- Bulk Mark READY on Review/Failed + AMBIGUOUS / openai_quota CSV exports + Pending cohort copy — **verified** bulk mark-ready service + HTTP tests.
- Pest: `tests/Unit/DocumentMigrationOptimizeTest.php` (7) + existing chart flow still green (17).

## 3. Decisions made (and why)
- Stay on Drive API (not Desktop default) — staff already use API; harden instead of switching.
- Never auto-import AMBIGUOUS — staff Mark READY required.
- Skip AI is opt-in checkbox so first pass can finish without GPT credits.

## 4. What we decided NOT to do
- Switching default source to Desktop.
- Auto-importing AMBIGUOUS without Mark READY.
- Destructive migrations.

## 5. Limitations and risks
- Full Pending dry-scan → import → extract path not re-run end-to-end against live Drive this session (**assumed**).
- OpenAI quota parking is per-process (in-memory lastError); workers still need credits restored before Retry without Skip AI.
- Bulk Mark READY only selects matchable docs on the **current page**.

## 6. Waiting on the client / other people
- Staff: run Pending playbook on a small cohort once this lands.
- Umair: merge PR when opened; ensure queue workers use `--timeout=7200`.

## 7. Branches, PRs, state of the world
| Item | State |
|---|---|
| Plan | `migration_api_optimize` (local Cursor plan; do not edit) |
| Code | Uncommitted / local working tree |
| PR | Not opened this session |

## 8. Next steps (in order)
1. Claude/dev: commit on a feature branch off `origin/main`, open PR.
2. Staff: Active+Pending small Pending-selected pass — dry scan → Mark READY → Import → Extract (Skip AI if needed) → Retry AI when credits available → Apply proposed.
3. Umair: merge when green.

## 9. Mistakes and lessons
- Run #2 stampede + VARCHAR `review_reason` + GPT credits left most people unfilled — address with retries/cap, TEXT, and Skip AI / Retry / Apply proposed.
- PEOPLE `591/472` confused staff — label now distinguishes plan vs on-run rows.

## 10. Start prompt for the next chat
Continue document migration optimize: code is implemented (Drive retries, review_reason TEXT, Skip AI, Retry openai_quota, Apply proposed, Bulk Mark READY, cohort CSVs). Open a PR off `origin/main` if not already; then staff Pending playbook. Read `docs/HANDOFF.md` Current work state and this session file.
