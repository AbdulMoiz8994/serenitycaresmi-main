# 2026-10-11 — RingCentral inbox + AI-agent software API ported into Valora

> Written for: the next developer / Claude chat. **No secrets, no PHI.** **verified** = a test or a server check ran; **assumed** = reasoned, not confirmed.

## 1. Goal and outcome
Finish RingCentral and the AI agents (DAAA Compass, CHAMPS, ICHAT) in Valora, each on its own branch, PRs into `main`. Chat/Reverb stay on BeydounTech (not touched).
| Thread | Outcome |
|---|---|
| RingCentral | Ported BeydounTech PR #91 → **PR #1** `feat/ringcentral-inbox-port`. Not merged, not live. |
| AI agents | Ported the software API (BeydounTech #76–#89) → **PR #2** `feat/ai-agents-port`. Not merged, not live. |

## 2. What we did (with proof)
- **RingCentral (verified):** 19 new tests pass (RingCentral mocked). 25 other tests in the related suites fail identically on clean `main`. Adapted to Valora: safer `downloadContent()` kept (FaxService adjusted), voicemail audio exposed to Inbox → Calls via `metadata.recording_url`, `missed` counts as follow-up.
- **Agents (verified):** 77 agent/staff tests pass. Mounted at **`/api/software/v1`** because BeydounTech's `/api/agent/v1/{table}` catch-all would have shadowed Valora's own `/api/agent/v1/me|heartbeat|activity|…` (24 routes checked intact). CHAMPS login is read from Valora's existing encrypted `milogin_password`; the `champs_password` migration was not ported.
- **Server checks (verified, read-only, by Umair):** Valora lives in `/home/beydswaw/valoracares.com` (not a git checkout — zip deploy), `.env` is production with `COMMUNICATION_SMS/FAX_DRIVER=ringcentral`, email `google`, `QUEUE_CONNECTION=database`, queue empty, 0 failed jobs. **The crontab only runs `schedule:run` and `queue:work` for `/home/beydswaw/www` (BeydounTech) — nothing for Valora.** Only Reverb runs. Logs and last communication stop 2026-10-08.
- RingCentral app permissions now include SMS, Fax, Ring Out, Webhook Subscriptions, WebSocket (client screenshots). Credentials were given to Claude in local files under `docs/` (git-excluded locally, never committed, values not read out).

## 3. Decisions made (and why)
- One branch per workstream, inside this repo (no sibling worktree folders) — Umair's instruction.
- Software API under `/api/software/v1`, not `/agent/v1` (collision).
- Read the CHAMPS login from `milogin_password`; no re-encrypting migration (migrations only add).
- Left BeydounTech's mobile caregiver-login provisioning out of the agents branch (unrelated; touches the invite-code flow).

## 4. What we decided NOT to do
- ❌ Add a plain `schedule:run` cron for Valora — it would start live reminders (appointment/EVV SMS + AI calls), billing and background-check jobs for the first time.
- ❌ Move Reverb/chat off BeydounTech now.
- ❌ Auto-submit CHAMPS (Step 13), bypass ICHAT CAPTCHA, build a Claim.MD agent (client dropped it).
- ❌ Merge PRs from Claude — Umair merges; a merge deploys.

## 5. Limitations and risks
- Nothing has run against the real RingCentral, CHAMPS, ICHAT or Compass.
- Valora needs a worker/scheduler decision before RingCentral webhooks do anything (queued).
- `APP_URL` on the server is `http://`; RingCentral needs public https.
- The local `.env` has a malformed `printf 'SOFTWARE_API_URL…` line (breaks Laravel's parser) — remove it; it may contain a token.
- Still unconfirmed: that merging `main` doesn't overwrite hand-applied files in `/home/beydswaw/valoracares.com` (many `valora-changes-*` folders exist on the server).
- Secrets pasted in earlier chats still need rotation (RingCentral client secret/JWT after go-live, ICHAT, Claim.MD, an old Sanctum token, AWS `dev` key).

## 6. Waiting on the client / other people
- Push access to `sshc-orchestrator` (or client applies `docs/agents-repo-change/*.patch` in order).
- `COMPASS_USER` / `COMPASS_PASS` in AWS Secrets Manager `sshc/runtime`.
- CHAMPS Step 12 answers, full-SSN decision, first test caregiver; ICHAT login-code and checkout owner.
- RingCentral: 10DLC status was reported approved by Umair; JWT must have been generated after the permissions change.

## 7. Branches, PRs, state of the world
| Item | State |
|---|---|
| PR #1 `feat/ringcentral-inbox-port` | Open, not merged |
| PR #2 `feat/ai-agents-port` | Open, not merged |
| `docs/handoff-structure` | This docs branch (pushed with this record) |

## 8. Next steps (in order)
1. Umair reviews/merges PR #1 and #2 (each merge deploys; additive migrations only).
2. Decide the cron: narrow `communications:sync-inbound --ringcentral` + `queue:work --stop-when-empty` for Valora (recommended), full scheduler only after a go-ahead.
3. Vault credentials → Test connection → `COMMUNICATIONS_WEBHOOK_SECRET` → `php artisan ringcentral:subscribe` → one controlled call/voicemail/text.
4. Agents: `docs/AGENTS_CUTOVER.md` (token on the server, repoint the AWS box), then supervised runs.

## 9. Mistakes and lessons
- I created sibling git-worktree folders; Umair wanted everything inside this repo on branches. Removed; branches kept. Use `git checkout` of branches in the one folder.
- A baseline test run through a `vendor` junction broke the container; give each checkout its own `vendor`.
- Copying `.env` into a second checkout copied a malformed line; prefer `.env.testing` with `APP_ENV=testing`.

## 10. Start prompt for the next chat
> Read `CLAUDE.md`, `docs/HANDOFF.md`, `docs/sessions/README.md` and this file. PRs #1 (RingCentral) and #2 (agents) are open for Umair to merge. Chat/Reverb stays on BeydounTech. Never push to `main`; one branch per workstream; give Umair the server login command first.
