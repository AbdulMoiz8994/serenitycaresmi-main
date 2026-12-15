# 2026-12-09 — Server access, HHAeXchange check, UI fixes

> Written for: the next developer / Claude chat. No secrets, no names, no PHI.

## 1. Goal and outcome
Get onto the server, check HHAeXchange readiness, fix three screen bugs, then dark mode. Done except HHAeXchange testing,
which waits on credentials.

## 2. What we did (with proof)
- The owner logged in over SSH and ran read-only checks (results in HANDOFF section 2).
- Fixed hover, sidebar toggle and account menu. Checked in Chromium on the local server after the change.
- Fixed dark mode (generated stylesheet); before/after screenshots checked on sample pages.
- Committed both fixes separately, locally. Stopped the local server afterwards.
- Local run without Docker: portable PHP 8.3 outside the repository, SQLite demo data.

## 3. Decisions made
- Owner: run the app natively, not in Docker; long jobs go to a background agent.

## 4. What we decided NOT to do
- No deployment, no push, no scheduler, no changes on the server.

## 5. Limitations and risks
- Bugs were not reproduced in a browser before fixing. PHP tests were not rerun after these view changes.
- Below 1024px the open sidebar covers the page content.

## 6. Waiting on the client / other people
HHAeXchange test-site client ID and secret.

## 7. Branches, PRs, state of the world
| Item | State |
|---|---|
| `codex/serenity-handoff` | UI fix and dark mode commits local, not pushed |
| Production | unchanged |

## 8. Next steps
Enter HHAeXchange credentials and test the connection; confirm how deploys reach the server; deploy.

## 9. Mistakes and lessons
- SSH timed out from the owner's usual connection and later worked; the SSH password differs from the hPanel login.

## 10. Start prompt for the next chat
Read `CLAUDE.md`, `docs/HANDOFF.md` and this file. Next: HHAeXchange test connection, then deployment (HANDOFF sections 2 and 12).
