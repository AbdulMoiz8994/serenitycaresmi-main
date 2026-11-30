# Change for the agents' repo (`sshc-orchestrator`)

`use-software-api.patch` — 9 files. Applies cleanly to the code running on the server (commit `c4c36c6`).

## Part 1 — four chains read real data (no new dependencies)

Four chains read a hard-coded sample CSV instead of `load_table()`, so they ignore the software API:

| Loader | Table now read through the API |
|---|---|
| `credential_monitor.load_credential_roster` | `credentials` |
| `auth_units_monitor.load_auth_roster` | `authorizations` |
| `onhold_monitor.load_onhold_roster` | `onhold` |
| `reassessment_monitor.load_reassessment_roster` | `reassessments` |

- With no `path` argument each loader now calls `load_table("<table>", cfg)` (API first, same sample CSV as fallback);
  passing a path still reads that file. `orchestrator.py` and `agents/worklist.py` pass `cfg=cfg`.
- `agents/writeback.py` also sends the agent code (e.g. `EN-07`) so the software shows which agent wrote what.
- Not changed: the exclusion sweep (`roster` table is not served yet).
- Verified: with no API configured the patched loaders return exactly the same rows as before.

## Part 2 — DAAA Compass portal agent (`agents/compass_portal.py`, new)

Logs in to the DAAA Compass portal with a headless browser and brings the authorizations into the software.
Follows the "DAAA Portal navigation: billing" video and the CIM *Vendor View for Vendors* guide.

**Does (read + download only):**
1. Log in with `COMPASS_USER` / `COMPASS_PASS` from Secrets Manager `sshc/runtime` (never printed or logged).
2. Notices → Current Notices: each notice is written to the software (`compass_notices`) → a note on the client.
3. Reports → Service Reports: for each DAAA client (from the software's `clients` table), search the last name,
   tick *Include Cost/Unit* + *Service Authorization*, Generate Reports (max 40 per run).
4. Report Downloads: wait until *Completed*, download each PDF, upload it to `POST {SOFTWARE_API_URL}/files`.
   The software saves it in the client's file and proposes the authorization update for staff approval.
5. Slack gets counts only (no names).

**Never does** — blocked in code (`_click` refuses any label matching archive / review / send / post / save /
submit / approve / delete / clear / set / add / password / logout):
Review/Archive a notice (archiving a PCSP notice is the vendor's electronic signature under federal law),
post bills, send a batch, change anything. Billing submission stays with a person.

The fleet self-test does **not** run it (its entry point is `sync_compass`, not `run_*_chain`), so tests never log in.

**Tested** against a local imitation of the portal (login, notices, service reports, report downloads with
Running → Completed, a trap *Review/Archive* button): 1 login, 1 notice written, 2 reports generated, 2 PDFs
downloaded and uploaded, **0 forbidden clicks**. The real portal's page structure may differ in details, hence step 4 below.

## Apply and set up (once)

```bash
cd <repo root>
git apply --check use-software-api.patch && git apply use-software-api.patch
git add -A && git commit -m "Software API for four chains + DAAA Compass portal agent"
git push        # the EC2 box auto-pulls within ~2 minutes
```

On the EC2 box (once):
```bash
/opt/sshc/venv/bin/pip install playwright
sudo /opt/sshc/venv/bin/python -m playwright install --with-deps chromium
```
The box is a t3.micro (1 GB RAM); if Chromium runs out of memory, resize to t3.small.

**Credentials:** add `COMPASS_USER` and `COMPASS_PASS` to Secrets Manager `sshc/runtime` in the AWS console
(the box's role can only read secrets). Use a NEW password (the old one was shared in chat), ideally on a
dedicated Compass user for the agent.

## First run: calibrate, then schedule

1. `cd /opt/sshc && venv/bin/python orchestrator.py compass-discover` — logs in, opens Notices, Service Reports and
   Report Downloads, saves screenshots + button/input names to `/opt/sshc/state/compass-discover` (root-only;
   contains PHI — delete after). Share the logged button/input names (not the screenshots) to adjust selectors if needed.
2. `venv/bin/python orchestrator.py compass` — one real run; check the log line `[compass] done: {...}` and the
   software's **Staff → AI Agents → Agent activity** (PDFs + proposals).
3. Then schedule it daily (e.g. a second systemd service + timer running `orchestrator.py compass`). Give that
   service the same `EnvironmentFile=/etc/sshc/software-api.env` as `sshc-orchestrator.service`, so it has the
   software API URL and key.

**Rollback:** `git revert` the commit. Removing `COMPASS_USER`/`COMPASS_PASS` from the secret stops the portal agent.

---

# Second change — CHAMPS portal agent (`champs-portal.patch`)

Apply **after** `use-software-api.patch` (it builds on the same files). 4 files: `agents/champs_portal.py` (new),
`tests/test_champs_portal.py` (new), `orchestrator.py` (2 modes), `agents/agent_specs.py` (one key).

```bash
git apply --check champs-portal.patch && git apply champs-portal.patch
python tests/test_champs_portal.py        # runs against a local imitation of MiLogin + CHAMPS: 6 tests
git add -A && git commit -m "CHAMPS portal agent (DH-06)" && git push
```

## What it does (DH-06 — read-only)

SSHC staff finish each caregiver's CHAMPS enrollment on the caregiver's behalf, then come back 24–48 business hours
later to see if a Provider ID was issued. The agent does that look, for every caregiver the software lists as
*submitted / in review* (`champs_status` table) that it holds a login for:

1. MiLogin for Business → user ID + password → Log In → CHAMPS → terms → Launch service.
2. **Provider ID issued** (the profile selector shows `NAME 7digits ATI`) → Atypical Access → Go → read the Provider ID.
   Written to the software: `champs_status` `{provider_id, champs_status: active}` → shows up in **Staff → AI Agents →
   Agent activity** as a *proposal*; a person approves it, and only then does the caregiver record change.
3. **No Provider ID yet** → if the login entry also holds the Application ID, SSN, date of birth and home zip, it opens
   *Track Application* and reads the state's message. "Requires additional information" / "not submitted" is written as
   `{issue, message}` → a note on the caregiver so someone makes the 3-way call to the CHAMPS hotline.
   Otherwise it just counts the caregiver as "still waiting" (nothing is written).
4. A saved login that MiLogin rejects → `login_failed` note. A MiLogin MFA prompt → counted, never bypassed.

**Never does** (enforced by an allow-list in `_click`, anything else is refused and the run stops): New Enrollment,
Manage Provider Information, Add / Save / Finish, *Submit Application*, *Submit Modification Request*, Undo, password
changes, Log out. Starting or submitting an enrollment stays with staff — the submit is a legal attestation.
SSNs and passwords are only typed into the portal: never logged, never written to the software, never sent to Slack
(Slack gets counts only). At most 25 caregivers per run, a pause between each, one fresh browser session per caregiver.

## Where the caregivers' logins come from — the caregiver chart, not a secret

Every caregiver has their OWN MiLogin account (no agency login), so there are ~200 logins. They live in each caregiver's **chart**
in the software (Caregiver → Access tab: *MILogin User ID* + write-only *Password*, stored **encrypted**). The agent fetches **one
login at a time, right before it signs in**, from the audited endpoint:

```
GET {SOFTWARE_API_URL}/champs-login/{caregiver_id}      Authorization: Bearer <SOFTWARE_API_KEY>
→ 200 {"user": "...", "password": "...", "email": "..."}      404 when the chart holds no usable login
```

The endpoint needs the **separate token ability `agent-api:credentials`** (issue the token with
`php artisan agent-api:token --org=1 --write --credentials`; rotating a token replaces the old one, so keep all the flags), is
rate-limited, never cached, and writes a "Credential used" line (never the password) to the caregiver's Audit Trail every time.
The software tables `champs_status` / `champs_enrollments` carry `has_login` (yes/no) so the agent only asks for caregivers that have one.

## Secret (optional) — `CHAMPS_ACCOUNTS` (AWS Secrets Manager `sshc/runtime`)

Only the things the app does not hold, keyed by caregiver name as it appears in the software:

```json
{"Jane Aide": {"application_id": "<optional>", "ssn": "<optional>", "dob": "MM/DD/YYYY", "zip": "<optional>"}}
```

`application_id`, `ssn`, `dob`, `zip` are optional; without them the agent can still read an issued Provider ID, it just cannot run
Track Application. Add `"user"` + `"password"` to an entry only as a **fallback** for a caregiver whose chart has no login. The capability
key `champs_portal` in `agent_specs.py` means `CHAMPS_ACCOUNTS`.

## First run: calibrate, then schedule

1. `python orchestrator.py champs-portal-discover` — logs in with the first saved login and saves screenshots plus the
   button / link / selector names of the MiLogin home and the CHAMPS landing page to `/opt/sshc/state/champs-discover`
   (root-only, contains PHI — delete after). Selectors were tested only against an imitation, so expect small tweaks.
2. `python orchestrator.py champs-portal` — one real run; check the log line `[champs] done: {...}` and Agent activity.
3. Schedule daily with the same `EnvironmentFile=/etc/sshc/software-api.env` as the other service.

**Rollback:** remove `CHAMPS_ACCOUNTS` from the secret (the agent then skips) or `git revert` the commit.

---

# Third change — CHAMPS enrollment agent (`champs-enroll.patch`)

Apply **after** `champs-portal.patch`. 3 files: `agents/champs_enroll.py` (new), `tests/test_champs_enroll.py` (new, 13 tests vs a local
imitation of MiLogin + CHAMPS), `orchestrator.py` (+6 lines, mode `champs-enroll`). Needs the software's new read table
`champs_enrollments` (deployed with the same release).

```bash
git apply --check champs-enroll.patch && git apply champs-enroll.patch
python tests/test_champs_enroll.py
git add -A && git commit -m "CHAMPS enrollment agent (DH-07, fill-only)" && git push
```

## What it does — FILLS the application, never submits

For each caregiver in `champs_enrollments` that is `ready` (signed MSA-204 + the chart holds their MiLogin login + every field present) and that we hold
the **full SSN** for (the login is fetched from the chart just before use): MiLogin → CHAMPS → New Enrollment (Atypical individual) → **Step 1** basic information (SSN from the secret) → Finish →
**Application ID written to the software at once** (so nobody starts a second application) → **Step 2** locations (Primary Practice,
Correspondence, Pay To) → **Step 3** specialty (Atypical Individual / Home Help Individual) → **Step 12** checklist → **stop**. The software gets
`ready_to_submit` (a note on the caregiver); a person reviews the application in CHAMPS and does **Step 13**.

**Never does** (allow-list + forbidden list in `_eclick`): Step 13 / Submit Application / the agreement "Next", delete / remove / undo / withdraw,
change passwords, log out. There is **no submit mode** — the submit is a legal attestation by the caregiver. (`CHAMPS_ENROLL_MODE` only accepts `fill`.)

**Stops on any surprise and never retries** (a retry could create a duplicate application): unexpected page, a portal error, unreadable Application ID,
a checklist question with no configured answer. It tells the software (note with the Application ID if one exists), saves a screenshot to
`/opt/sshc/state/champs-discover` (root-only, PHI — delete after), and ends the whole run. Account-level problems (login rejected, MFA, already has a
Provider ID, application already in progress) only skip that caregiver. One run at a time (lock file), max 5 applications per run.

## Secrets (AWS Secrets Manager `sshc/runtime`)

- Logins: from the caregiver charts, one at a time, via `champs-login` (see "Where the caregivers' logins come from" above). The token needs `--credentials`.
- `CHAMPS_ACCOUNTS` — now only the full SSN per caregiver: `{"Jane Aide": {"ssn": "123456789"}}` (the app stores only the last 4 digits; this is the one
  secret that remains). Optional `"email"` = the caregiver's MiLogin email; if it differs from the email in the software the agent skips (CHAMPS wants the MiLogin email).
- `CHAMPS_ENROLL_CONFIG` — **nothing is guessed; without it the agent refuses to start**:
  ```json
  {"office_hours": "closed",
   "checklist": [{"match": "regex on the question text", "answer": "Yes", "comment": "optional, may use {county} {client_name}"}]}
  ```
  `office_hours` is `"closed"` or `{"open": "8:00 AM", "close": "5:00 PM"}`. Every Step 12 question needs a rule; a question without one stops the run.

## First run

1. Put ONE real, ready caregiver in the secrets and run `python orchestrator.py champs-enroll --only "Jane Aide"` while a person watches the result
   in CHAMPS (selectors were only tested against an imitation — expect small tweaks; the stop screenshot shows where).
2. Check Staff → AI Agents → Agent activity: an `in_progress` write with the Application ID, then `ready_to_submit`.
3. A person opens the application in CHAMPS, checks it, does Step 13. Only then widen to more caregivers; then schedule it.

**Rollback:** remove `CHAMPS_ENROLL_CONFIG` (the agent then refuses to run) or `git revert` the commit.

---

# Fourth change — ICHAT portal agent (`ichat-portal.patch`)

Apply **after** the other three (it only adds two new files and touches nothing else; it does not edit `orchestrator.py`). 2 files:
`agents/ichat_portal.py` (new) and `tests/test_ichat_portal.py` (new, 15 tests against a local imitation of the ICHAT Background Search).
It uses `agents/ichat_kb.py` (already in the agents repo). Needs the Valora endpoint `GET /ichat-subject/{id}` (the `feat/ichat-subject-endpoint` PR) and a token issued with `--identity`.

```bash
git apply --check ichat-portal.patch && git apply ichat-portal.patch
python tests/test_ichat_portal.py        # needs: pip install playwright requests; playwright install chromium
```
On the AWS box, apply it **uncommitted** and copy `agents/ichat_portal.py` into `/opt/sshc/agents/` (see `AGENTS_STATUS.md` §4 for why: autopull resets the repo whenever `HEAD` differs from GitHub).

## What it does

Run from `/opt/sshc` as root: `venv/bin/python -m agents.ichat_portal <command>`.

| Command | What it does |
|---|---|
| `login` (on a **PC**, needs a screen) | Opens ICHAT in a visible browser. A **person** logs in (MiLogin + the 2FA code) and presses Enter; the browser session is saved to `ichat-session.json`. Put its contents in AWS Secrets Manager `sshc/runtime` as `ICHAT_SESSION`, then delete the file. The session lasts about a year. The program never sees the password or code. |
| `discover` | One-time calibration with the saved session: screenshots + the names of fields / buttons / links / options of the search form (and the results page when `ICHAT_RESULTS_URL` is set) in `/opt/sshc/state/ichat-discover` (root-only; the results page shows names — delete after). |
| `prepare [--add-to-order] [--only NAME …]` | Finds active caregivers due (no ICHAT yet, or the last one is ≥ 335 days old; ≤ 20 per run), fetches each one's name / date of birth / gender from `ichat-subject`, fills the Background Search form (Reason = Employment) and reads every field back. **Default: nothing is submitted.** `--add-to-order` also clicks *Submit* + the confirmation *Yes*, which only adds the search to the account's order. Skips anyone added in the last 14 days (state file `/opt/sshc/state/ichat-prepared.json`) so a re-run cannot buy a second $10 search. Slack: counts only. |
| `collect` | After a person has paid: opens `ICHAT_RESULTS_URL`, downloads each finished PDF from the last 45 days and uploads it with `POST /files` kind=`ichat_result` (name + search date; never the date of birth). The software files it on the chart, flags a "record found", or proposes "no record → Clear" for a person to approve. |

## Never does

Checkout, Pay Now, anything with a card, the "I'm not a robot" box, any CAPTCHA, Cancel / Remove / Log out / passwords (allow-list + forbidden list in `_click`; the tests plant trap buttons for each). If a robot check appears on the search form the run **stops** and says so in Slack. **Race is never guessed** — a caregiver is "not ready" unless `ICHAT_DEFAULT_RACE` is set (by the client, a value from the State's own list).

## Secrets / settings (AWS Secrets Manager `sshc/runtime`)

- `ICHAT_SESSION` — the saved browser session (JSON), from `login`.
- `ICHAT_DEFAULT_RACE` — optional, client-set; without it nobody is prepared.
- `ICHAT_RESULTS_URL` — the results / search-history page, found with `discover`; `collect` skips until it is set.
- Env (optional): `ICHAT_BASE_URL` (default `ichat_kb.ICHAT_URL`), `ICHAT_MAX_PER_RUN` (20), `ICHAT_PAUSE_SECONDS` (4), `SSHC_STATE_DIR` (`/opt/sshc/state`).

## First run

1. `login` on a PC → upload `ICHAT_SESSION` → `discover` → check the screenshots and field names (selectors were tested only against an imitation; expect tweaks).
2. `prepare --only "<one caregiver>"` (fill mode) while a person watches Slack and the counts.
3. Only then `prepare --add-to-order --only "<one caregiver>"`, log in to ICHAT and look at the order, and decide whether to widen.
4. A person does the one checkout. Then `collect` and check Staff → AI Agents → Agent activity.

**Rollback:** delete `agents/ichat_portal.py` (nothing else references it) or remove `ICHAT_SESSION` (the agent then stops at "login required").

