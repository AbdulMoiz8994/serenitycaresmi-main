# 2026-10-13 — Migration speed / accuracy / reliability v2

> Written for: the next developer / Claude chat. **No secrets, no names, no PHI** (see README).

## 1. Goal and outcome
After run-#2 harden (retries, Skip AI, Bulk Mark READY), ship the next high-ROI slice: faster extract (regex first, download winners only, vision cap), more reliable import/quota/token handling, and light accuracy (auth short-circuit + extract unique lock). **Done** in code; not yet PR’d.

## 2. What we did (with proof)
- Null OAuth token no longer cached (~50m stuck) — **verified** unit test.
- Shared OpenAI quota Cache (30m) + clear on Retry — **verified** unit test.
- Import chunk fail-and-continue (pending decrements; failed count preserved) — **verified** unit test.
- Regex-before-AI (`field_extract_regex_first` default true) — **verified** unit test.
- Hydrate only `pickBestPerType` winners (+ up to 2 ID files for photo).
- Vision attempts capped (`field_extract_max_vision_attempts` default 2).
- Auth parse: strong DHS skips MICH second parse.
- Extract orchestrator uniqueId includes apply mode + token so re-runs aren’t dropped — **verified** unit test.
- Pest: `DocumentMigrationOptimizeTest` (12) + chart flow still green.

## 3. Decisions made (and why)
- Regex-first default on — digital forms should not burn GPT when text layer exists.
- Defer parallel Drive BFS listing and confidence-threshold redesign (rate-limit / staff sign-off).

## 4. What we decided NOT to do
- Parallel folder listing; multi-file-per-type merge; Desktop default; auto-import AMBIGUOUS.

## 5. Limitations and risks
- Regex may miss fields that vision would catch on text-poor scans (AI still runs when regex empty).
- Auth “both DHS+MICH strong” ambiguity is weaker when DHS is strong first (returns DHS without checking MICH).
- Live Drive end-to-end wall-clock not re-measured this session (**assumed** faster).

## 6. Waiting on the client / other people
- Staff: re-run a small Pending cohort with default extract (regex-first) after merge.
- Umair: PR merge when opened.

## 7. Branches, PRs, state of the world
| Item | State |
|---|---|
| Code | Local working tree (uncommitted with prior optimize) |
| PR | Not opened |

## 8. Next steps (in order)
1. Open PR off `origin/main` with v1+v2 optimize.
2. Optional later: parallel Drive list; confidence threshold tune.

## 9. Mistakes and lessons
- Caching failed token refresh as null locked Drive for ~50m — never cache null.
- Process-local quota made every worker re-burn a dead OpenAI key.

## 10. Start prompt for the next chat
Migration v2 is implemented (regex-first, hydrate winners, vision cap, shared quota, import fail-continue, extract unique token). Open a PR if needed; then staff re-test Pending playbook with default extract. Read `docs/HANDOFF.md` and this session.
