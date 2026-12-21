# 2026-12-06 — Serenity review, HHAeXchange state/ZIP fix, handoff rewrite

> Written for: the next developer / Claude chat. No secrets, no names, no PHI.

## 1. Goal and outcome
Understand this copy of Valora, check that it is stable, get it ready as a separate entity, and leave a
handoff another laptop can start from. **Partly done:** reviewed, one fix, documented. Not stable yet.

## 2. What we did (with proof)
- Compared with the sibling Valora repo and read the docs.
- Ported Valora's caregiver city/state/ZIP fix to `HHASyncService::buildCaregiverPayload`, plus one test.
  **Verified:** `tests/Feature/HHA` 46 passed (faked HTTP).
- Full Unit + Feature run in Docker: 1618 passed, 233 failed; compared with Valora (222 shared,
  11 Serenity-only). Details: `../HANDOFF.md` section 8.
- Wrote `CLAUDE.md`, `PROJECT_STORY.md`, a new `HANDOFF.md`; old handoff moved to
  `history/VALORA_HANDOFF_ARCHIVE.md`.

## 3. Decisions made
- Serenity gets its own handoff; Valora history is kept as an archive.
- Work goes on a branch, not straight to `master` (deploy path unconfirmed).

## 4. What we decided NOT to do
- No server or portal logins, no live API calls, no scheduler, no merge into `master`.
- Did not bulk-port Valora's newer features.
- Did not change old agency names or add off switches yet (proposed next).

## 5. Limitations and risks
- Server, Hostinger setup and every live integration are unchecked.
- Test failures are not diagnosed; the clock-shifted rerun did not finish.
- No video was received with the request; only text.

## 6. Waiting on the client / owner
See `../HANDOFF.md` section 11. Owner: confirm the Administrator/Owner rule, Hostinger access, repo
visibility, and whether "jams" in the dictated request meant Google Workspace/Gmail.

## 7. Branches, PRs, state of the world
| Item | State |
|---|---|
| `codex/serenity-handoff` | fix + docs; for review; not merged |
| `master` | unchanged |
| Production | not touched |

## 8. Next steps
`../HANDOFF.md` section 12.

## 9. Mistakes and lessons
- `composer install` needs a reachable database (the app queries it at boot).
- The full test run needs `php -d memory_limit=-1 vendor/bin/pest` when memory runs out.

## 10. Start prompt for the next chat
Read `CLAUDE.md`, `docs/PROJECT_STORY.md`, `docs/HANDOFF.md` and this file. Serenity is a separate
entity copied from Valora. Next: add real off switches for HHAeXchange sync and billing automation,
replace other agencies' names (Appendix A), then work through the failing tests. Do not touch
production or start the scheduler without approval.
