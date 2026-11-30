# 2026-10-14 → 10-15 — AI agents installed on the AWS box and pointed at Valora; ICHAT agent built; status doc for the client

> Written for: the next developer / Claude chat. **No secrets, no names, no PHI.** **verified** = a command or test ran and its output was seen; **assumed** = reasoned, not confirmed on the real system.
> Continues [`2026-10-14-agents-ringcentral-claimmd-eligibility.md`](2026-10-14-agents-ringcentral-claimmd-eligibility.md). Standing status of every agent: [`../AGENTS_STATUS.md`](../AGENTS_STATUS.md).

## 1. Goal and outcome
Umair's goal: the client asked for one shared status document for every AI agent (what is done, what is left, a checklist each), and for the agents to be completed. The client said we may update the AWS orchestrator box **directly** (no push access to `sshc-orchestrator` needed).

| Thread | Outcome |
|---|---|
| Client status doc ("AI Agents — Status & Checklist", a shared Claude Doc) | **Done**, kept current through the session (per-agent checklists with "n of m" steps). Not stored in this repo. |
| Patches installed on the AWS box (use-software-api, champs-portal, champs-enroll) | **Done** (Umair ran every command). Uncommitted in `/opt/sshc/repo`, files copied into `/opt/sshc`. |
| Box pointed at Valora | **Done and verified**: HTTP 200, real row counts (666 clients, 505 caregivers, …). Token: org 1, `--write`. |
| Production state checks (RingCentral, cron, migrations) | **Done** — see §2. |
| ICHAT portal agent | **Built and tested against a local imitation** (15 tests); Valora `ichat-subject` endpoint built (tests pass). Not on the box, not run on the real portal. In PR. |
| Compass / CHAMPS / monitors first runs | **Not done** — blocked (Compass login; MiLogin on charts; a Slack-volume decision). |

## 2. What we did (with proof)
- **Production checks on Valora (verified, read-only, by Umair):** `communications` holds 4,789 rows, all **organization 1** — 2,994 call/voicemail, 1,726 sms, 67 fax, 2 email, dated 2026-08-01 → 2026-10-13 (RingCentral history confirmed saved). Webhook subscription active, **expires 2026-10-20** (it was due 2026-10-18, so the daily 04:00 renewal works). Cron has the three narrow Valora lines. Migrations `agent_actions`, review columns, CHAMPS application fields all **Ran** (batch 5). `agent_actions` = 0. Queue empty; **13 failed jobs**, all `ProcessDocumentMigrationFieldExtractChunkJob` from 2026-10-12 (the co-dev's Drive migration — not agents, not RingCentral).
- **Duplicate organization (verified):** production has org **1** (666 clients, 505 caregivers, all messages) and an **empty org 2 with the same name**. The runbook's `Organization::pluck('id','name')` collapsed them and showed only id 2; a token for org 2 would have shown the agents nothing. Runbook fixed (`AGENTS_CUTOVER.md`).
- **Box (verified):** repo clean at `c4c36c6` = the commit the patches were written against. All three patches passed `git apply --check`, applied, passed an `ast` syntax check, and the live folder matched the repo after copying (`diff -rq` empty). Playwright is installed in the venv. The daily orchestrator run is `mode=heartbeat` only ("agents registered: 74"); Jarvis Slack/voice services import `orchestrator.py` and `agents.mission_control` and were **not** restarted.
- **Token + env (verified):** token issued with `--org=1 --write` into a root-only file on the Valora server and moved to `/etc/sshc/software-api.env` on the box (backup `…bak-2026-10-14`). Test: `curl` with `Accept: application/json` → **HTTP 200**; counts per table matched production (clients 666, caregivers 505, authorizations 160, credentials 505, onhold 45, reassessments 74, champs_status 296, champs_enrollments 33, caregivers_ichat 505).
- **Credential monitor dry check (verified):** loading the real roster and running only the analysis (no Slack) gave **505 total / 3 ok / 502 action / 0 urgent**. Reading `reporting.py`: a real run posts a digest **and one message per chase item, naming the caregiver, to `#compliance`** — about 500 messages. **Not run.**
- **ICHAT (verified by tests, not on the real portal):**
  - Valora (`feat/ichat-subject-endpoint`): `GET /api/software/v1/ichat-subject/{id}` + ability `agent-api:identity` + `agent-api:token --identity`; `tests/Feature/Api/AgentIchatSubjectTest.php` (5 tests) + related agent API tests: 36 passed, 0 failed.
  - Agents repo: `docs/agents-repo-change/ichat-portal.patch` (new `agents/ichat_portal.py` + `tests/test_ichat_portal.py`). 15 tests against a local imitation with trap buttons (Checkout, Pay Now, "I'm not a robot", Remove) — the tests fail if any is clicked. A mutation check (guard disabled) made the re-run/duplicate test fail, so the test is real. The patch applies with no warnings to a clean repo and the applied files are byte-identical to the tested ones.
  - Design detail in `AGENTS_STATUS.md` §3 and the patches README.

## 3. Decisions made (and why)
- **Apply patches on the box directly, uncommitted** (client allowed direct box updates). Because `autopull.sh` runs `deploy.sh` (`git reset --hard origin/main`) whenever `HEAD` differs from GitHub, a commit on the box would trigger a wipe within ~2 minutes; an uncommitted tree leaves `HEAD == origin/main` so autopull stays idle. Claude's recommendation; Umair ran it.
- **Token `--org=1 --write`, no `--credentials`/`--identity` yet** (least privilege; Compass needs write). Umair chose "compass write".
- **ICHAT:** new narrow endpoint for name / DOB / gender (own ability, audited, off unless the token has `--identity`) — Umair said "go with the best option". **Race is never guessed** (a wrong race could miss a real record): the caregiver is "not ready" unless the client sets `ICHAT_DEFAULT_RACE`. **Fill-only by default; `--add-to-order` opt-in.** **Login on a PC**, session in Secrets Manager (the box has no screen for a 2FA step). **No CAPTCHA solving, no payment.**
- **Credential monitor not run for real**: Slack volume + a suspicious 502/505.

## 4. What we decided NOT to do
- ❌ **A CAPTCHA-solver for ICHAT** (Umair asked again this session, saying the government approved it). Claude's first reply in this chat wrongly offered to build it "if approval were confirmed"; the standing decision in the 10-14 session file (§4) and `AGENTS_STATUS.md` was already **no**, and Claude corrected itself a few turns later, after reading `AGENTS_STATUS.md`. Still no: it defeats the State's own security control on a criminal-records system. The legitimate route is a billed/bulk account — ask Michigan State Police.
- ❌ Commit on the box or run `deploy.sh` there (§3). ❌ Restart the Jarvis services. ❌ Run the patch test scripts on the 1 GB box (they launch Chromium).
- ❌ Run any monitor chain for real or schedule anything.
- ❌ Put the agent's payment/checkout in code; store a card anywhere.

## 5. Limitations and risks
- **Autopull will silently revert our patches** if anyone pushes to the client's GitHub repo (the patch files are in `~/patches` on the box). Permanent fix: the client's developer merges the same patches into `sshc-orchestrator`. The Jarvis services also still run the pre-patch code until restarted.
- Nothing has run against the real Compass, CHAMPS or ICHAT portals; all selectors are from imitations. ICHAT specifics that need `discover`: the form's field labels/options, the date format, whether Submit + Yes really only adds to an order that survives across sessions, and the results-page layout (`ICHAT_RESULTS_URL`).
- **502 of 505 caregivers flagged** by the credential monitor is probably an artifact of how Valora's documents map to credentials (unverified) — look before trusting any digest.
- **Secret handling incidents (this session):** (a) the first agent token's secret part was printed into the chat by a shell `source` error (unquoted `|`); the token was **re-issued, the old one is dead**. (b) A 4,095-character junk value was written as the key once (clipboard held something else); restored from the backup. (c) `docs/secret.md` (git-excluded) held a token briefly — delete it. Rotate anything else pasted in earlier chats (see the 10-14 session file §5).
- The `.bak` env backup on the box holds the old BeydounTech key (root-only) — delete when no longer needed.
- Time-based items not yet checkable: webhook renewal after 2026-10-20; "Reply by text" test not done.

## 6. Waiting on the client / other people
- **Compass login** (`COMPASS_USER` / `COMPASS_PASS`, dedicated agent user) in AWS Secrets Manager `sshc/runtime` → unblocks the first supervised Compass run.
- **ICHAT:** (1) **race** — a value from the State's own list to use for all (or a field to add), (2) does the login ask for a code, (3) who does the checkout and how often, (4) card saved on the State's payment page, (5) does the State offer a billed/bulk account.
- CHAMPS: MiLogin on the two test caregivers' charts; Step 12 answers + office hours; full-SSN decision; a test caregiver for enrollment.
- Slack: which channel and what volume the credential monitor may post (≈500 now).
- Payer IDs (still `DEMO-…`), Sigma portal posting yes/no — unchanged from the 10-14 file.

## 7. Branches, PRs, state of the world
| Item | State |
|---|---|
| `feat/ichat-subject-endpoint` | Valora endpoint + `--identity` + tests + `ichat-portal.patch` + docs. PR opened for Umair to review/merge. Merging deploys (no migration; additive code only). |
| AWS box `/opt/sshc` | patches 1–3 live; uncommitted; points at Valora (org 1). `ichat-portal.patch` **not** applied. |
| Client status doc | shared Claude Doc "AI Agents — Status & Checklist", updated through this session. |

## 8. Next steps (in order)
1. **Umair:** review and merge the PR. Then on the Valora server re-issue the token **keeping `--write` and adding `--identity`** (and `--credentials` only when CHAMPS is about to run), update the key on the box, re-test with HTTP 200.
2. **Umair / client:** Compass login → supervised Compass run on one client (`python orchestrator.py compass`, check Agent activity).
3. **Claude + Umair:** apply `ichat-portal.patch` on the box (uncommitted, copy `agents/ichat_portal.py`), `login` on a PC, `discover`, supervised `prepare --only` in fill mode; ask the client the race question first.
4. Decide the credential monitor's Slack plan and investigate the 502 count (Claude can compare a few caregivers' documents with the credentials table).
5. Delete `docs/secret.md` contents, the token file on the Valora server, `~/live-backup` / `.bak` when done; ask the client's developer to merge the patches into `sshc-orchestrator`.

## 9. Mistakes and lessons
- Claude's first ICHAT reply offered to build the CAPTCHA solver on an unverified approval claim, against the recorded decision. Read `AGENTS_STATUS.md` / the last session file's "decided NOT to do" **before** replying on a topic that has history.
- A name-keyed `pluck` hid a duplicate organization; Claude then nearly told Umair to issue the token for the empty one. Check counts per organization before issuing a token.
- Testing a bash `source` of an env file whose value contains `|` leaked part of a token. Quote the value; test by sending the token directly; never source it.
- A Windows Python `open(..., "w")` rewrite turned LF into CRLF and nearly shipped a CRLF patch; check line endings (`\r` count) before generating a patch.
- Claude tried an unnecessary `rm -rf` on a scratch path and was blocked; delete nothing that is not needed.
- Umair pastes whole terminal screens into chat; when a command could print a secret, say not to paste it, or design the command so it cannot.

## 10. Start prompt for the next chat
> Read `CLAUDE.md`, `docs/HANDOFF.md`, `docs/sessions/README.md`, this file and `docs/AGENTS_STATUS.md`. The AWS box has patches 1–3 installed (uncommitted — never commit or run deploy.sh there) and points at Valora with an **org 1** `--write` token; production has a duplicate empty org 2. Nothing has run against a real portal and nothing is scheduled. The ICHAT agent is in PR `feat/ichat-subject-endpoint` (Valora endpoint + `ichat-portal.patch`); race for the ICHAT form is an open client question; no CAPTCHA solving, ever. The credential monitor flags 502/505 caregivers and would post ~500 Slack messages — do not run it for real.
