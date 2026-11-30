# Agent software API — read + write-back

The SSHC AI-agent **orchestrator** (separate Python program on AWS, us-east-1, repo `sshc-orchestrator`)
reads its working data from this app. `agents/datasource.py → load_table(name)` calls

```
GET {SOFTWARE_API_URL}/{name}      Authorization: Bearer {SOFTWARE_API_KEY}      (30 s timeout, no pagination)
```

so our job is to serve `GET /api/software/v1/{name}` with the **orchestrator's own column names**. No agent
code changes for the tables below. Background and decisions: `docs/AI_AGENTS_HANDOFF.md`.

* `SOFTWARE_API_URL` = `https://<app-host>/api/software/v1`
* Response: `{"rows":[{…}], "meta":{"table","count","generated_at"}}` — the orchestrator reads `rows`.
* `GET /api/software/v1` lists the served tables and their columns.
* Unknown table → **404**, and the orchestrator then **silently falls back to its sample CSV** for that table
  (see "Gotchas").

## Auth

* Only an **AI Agent** user (`User::ROLE_AI_AGENT`, active, with an organization) holding a Sanctum token with the
  `agent-api:read` ability. Everything else → 403. Throttled 120 req/min.
* The token sees **its own organization only**. If the user is linked to a *Staff → AI Agents* record
  (`ai_agents.user_id`), that record's `scope_location_ids` / `scope_client_ids` / `scope_programs` narrow the data, and a
  disabled/paused record turns the feed off (kill switch).
* Issue / rotate / revoke the orchestrator's token (shown once):

  ```bash
  php artisan agent-api:token --org=<organization id>     # prints the token → AWS Secrets Manager sshc/runtime SOFTWARE_API_KEY
  php artisan agent-api:token --revoke
  ```
* Each call is logged (`agent_api.read`: user, table, rows, ms, ip).
* **One caregiver's CHAMPS login** — `GET /api/software/v1/champs-login/{caregiver_id}` — is a separate, narrower power: it needs the extra token
  ability `agent-api:credentials` (`php artisan agent-api:token --org=<id> --write --credentials`), is limited to 30 req/min, is never cached, only
  serves caregivers of the token's organization who are still on staff and have BOTH a MiLogin user ID and a password, and writes a
  "Credential used" line (never the password) to the caregiver's Audit Trail on every call. The password is stored encrypted
  (`employees.champs_password`, `encrypted` cast); staff enter it on the caregiver's Access tab (write-only). `champs_status` and
  `champs_enrollments` carry `has_login` (yes/no) but never the login. The full SSN is not stored and is never served.
* **One caregiver's legal name, date of birth and gender (ICHAT agent)** — `GET /api/software/v1/ichat-subject/{caregiver_id}` — is another separate,
  narrow power: it needs the token ability `agent-api:identity` (`php artisan agent-api:token --org=<id> --write --identity`; keep every flag you still need),
  is limited to 30 req/min, is never cached, only serves active caregivers of the token's organization that have a first name, last name and date of birth,
  and writes an "Identity used" line (never the date of birth) to the caregiver's Audit Trail on every call. Reply:
  `{caregiver_id, first_name, last_name, dob (YYYY-MM-DD), gender|null}`. **Race is not stored in the app, so it is not served** — the agent never guesses it.
  The read tables above still never carry a date of birth (covered by a test).
* No SSN / DOB / bank data is served by these tables. (Phase B/C tables that carry them — `dd_forms`, `roster`,
  `intake_*` — must mask.)

## Tables served

| Table | Source | Notes |
|---|---|---|
| `clients` | `Client` | `status` = current status name; `program` = coverage type name; `eligibility_verified` = eligibility date present; `intake_docs_complete` = client document checklist complete |
| `onhold` | `Client` + `ClientStatusHistory` | only clients whose status contains "hold"; `on_hold_since` = date they entered it, `reason` from that status change |
| `authorizations` | `CareDetail` | `units_authorized/used`, `service_code`, `member_id`, `health_plan` for EN-07. **DHS rows have blank `pa_start`/`pa_end`** (see below) |
| `reassessments` | `CareDetail` (DHS only) | latest authorization per DHS client: last assessment = start, due = end date (or start + 6 months) |
| `compliance_forms` | `ComplianceForm` | last 12 months; `form_received_date` only when Submitted/Verified; `due_day` = 10 |
| `caregivers` | `Employee` (position Caregiver) | `active` = status Active; `assigned_client` = active assignment |
| `caregivers_champs` | `BackgroundCheck` CHAMPS | provider id from the check row, else profile `champs_provider_id` |
| `caregivers_ichat` | `BackgroundCheck` ICHAT + documents | `ichat_pdf_on_file` = a document named/typed ICHAT exists |
| `credentials` | caregiver `Document`s | `tb_test_expiry`, `cpr_expiry`, `annual_training_expiry`, `license_expiry` = latest `expires_at` of a matching document; `onboarding_*` = document checklist |
| `evv_visits` | `Schedule` (care visits, last 60 days) | `exception_type=schedule_mismatch` only for a finished visit whose EVV check failed; missing clock-in/out is left blank for DH-10 to detect |
| `champs_status` | `Employee` + CHAMPS `BackgroundCheck` | DH-07: `champs_status` = none / in_progress / submitted / in_review / active / denied (`in_progress` = an application exists but is not submitted; a Provider ID always means active; a *Flagged* check reads as denied so a person looks at it); `submitted_date` starts the 30-day "stalled" clock; `application_id` is what staff quote to the state. Caregivers who have left are left out |
| `provider_linkage` | active `CaregiverAssignment` | DH-03: one row per active caregiver ↔ client; `provider_id`, `champs_association_date`, `case_start_date`. No CHAMPS usernames or passwords are ever served |
| `billing_periods` | `Schedule` + `ComplianceForm` | per client-month (12 months): verified hours (completed visits), EVV %, compliance call verified (form status Verified), payer, rate |

Every row also carries `client_id` / `caregiver_id` (names are not unique); agents ignore unknown columns.

### DHS is not an expiring authorization
In this app a DHS Home Help authorization's end date is a **6-month reassessment**, never an expiry (the Authorizations page
never says "Expired" for DHS). The orchestrator's `check_authorization` has no such rule — a past `pa_end` is `EXPIRED → URGENT`
and CP-02 puts the client's billing on HOLD. Ali's own sample leaves DHS `pa_start`/`pa_end` blank, so we do too, and serve the
reassessment date through `reassessments`. MICH / ICO / DAAA keep real PA dates.

## Not served yet (still sample CSV on the orchestrator)
`invoices`, `claims_payments`, `denials`, `eob_lines`, `portal_claims`, `payroll_batch`, `dd_forms`, `evv_weekly`,
`evv_reconciliation`, `hospital_travel`, `compliance_calls`, `incoming_documents`, `inbound_*`, `sms_threads`, `voicemails`,
`intake_*`, `leads`, `transfers_in`, … (full list: `docs/AI_AGENTS_HANDOFF.md` §12). They need new tables, Phase B write-back, or vendor
connectors.

## Gotchas (read before flipping the production secrets)

1. **Silent fallback to fake data.** When the API errors or 404s, `load_table` logs a warning and reads the sample CSV. After
   `SOFTWARE_API_URL` is set, any table not in the list above still runs on fake data — check the orchestrator log for
   `falling back to CSV`.
2. **Five older chains never call `load_table`.** `exclusion_monitor.load_roster`, `credential_monitor.load_credential_roster`,
   `auth_units_monitor.load_auth_roster`, `onhold_monitor.load_onhold_roster`, `reassessment_monitor.load_reassessment_roster` read
   hard-coded `/opt/sshc/data/*_sample.csv` (called from `orchestrator.py` modes `sweep`, `credentials`, `auth`, `onhold`,
   `reassess` and from `agents/worklist.py`). Setting the two secrets does **not** change them. Fix = a small PR on Ali's repo: replace
   each with `load_table("<name>", cfg)` (tables `roster`, `credentials`, `authorizations`, `onhold`, `reassessments`; `roster` is
   not served yet).
3. Whole table per request, no pagination, 30 s timeout: windows (12 months / 60 days) keep payloads small. Add `?since=` if a table grows.
4. The daily systemd job runs `orchestrator.py` with no mode = heartbeat only; real chains must be scheduled separately.

## Local end-to-end test (no AWS, no Slack)

```bash
php artisan agent-api:token --org=1 > token.txt           # keep it out of git
php -S 127.0.0.1:8097 -t public server.php
# in an unzipped sshc-orchestrator-main (python 3, no pip deps needed):
LOCAL_API_URL=http://127.0.0.1:8097/api/software/v1 LOCAL_API_KEY=$(cat token.txt) python run_local.py prebill
```
`run_local.py` is a small wrapper that redirects the orchestrator's hard-coded `/opt/sshc/*` paths into a sandbox folder and
drops AWS/Slack credentials; modes worth trying: `prebill`, `onboarding`, `activation`, `worklist`. Tests:
`php vendor/bin/pest tests/Feature/Api/AgentApiReadTest.php`.

## Write-back

`agents/writeback.py → write_record(table, key, fields)` does `POST {SOFTWARE_API_URL}/{table}` with `{"key": …, "agent": …, **fields}`
and only looks at the HTTP status. We serve `POST /api/software/v1/{table}`:

* Needs a token with **`agent-api:write`** (`php artisan agent-api:token --org=N --write`; the default token is read-only).
  The orchestrator uses ONE key for reads and writes, so enabling writes means re-issuing that key with `--write`.
* Allowed tables = `config/agent_api.php → write_tables` (the 35 tables the agents write to today); anything else → 404
  (the orchestrator logs "left un-written" and carries on).
* **Every write is recorded** in `agent_actions` (org, token user, agent code, table, key, fields, outcome, ip). Re-sending the
  same write returns 200 and is stored once; a changed result for the same key is a new entry.
* Field names matching `ssn|routing|account_n|password|secret|token` are stored as `[redacted]`.
* Response: `201 {id, table, key, outcome, duplicate:false}` (200 when duplicate). 600 writes/min.

### What a write does in the app (`App\Services\AgentApi\AgentActionApplier`)

| Agent writes | Result | `outcome` |
|---|---|---|
| `champs_status` with `provider_id` / `association_date` / status `active` or `denied` (DH-06 portal agent) | a **proposal** to update the caregiver (and their CHAMPS check row) | `pending_review` → a person approves it. These drive payroll eligibility, HHAeXchange and claims, so they are never applied silently |
| `champs_status` with `application_id` / `submitted_date` / status `in_progress`, `submitted`, `in_review` | tracking details on the caregiver profile, plus a note | `applied` at once (they decide nothing about pay, and applying them is what stops the same application being started twice) |
| `champs_status` with `issue` (`ssn_already_registered`, `additional_information_required`, …) + `message` | a **Concern** note on the caregiver profile ("CHAMPS needs a person: …") so someone calls the CHAMPS hotline | `applied` |
| `tasks` (e.g. voicemail follow-up) | an office **Task**, `awaiting_approval = true`, assignee "agent" | `applied` |
| `authorizations` with `renewal_state` RENEW_NOW / LAPSED / RENEW_SOON (EN-06) | a note on the client's activity timeline | `applied` |
| `client_quality_scores` with `passed = false` (AD-06) · `applications` with `qa_outcome = NOT_READY` (IN-06) | a note on the client's activity timeline | `applied` |
| `evv_weekly_actions` with `outcome != OK` (EV-01) · `month_close_readiness` with `clean = false` (CP-07) | a note on the caregiver profile (author type "agent") | `applied` |
| `authorizations` with `pa_start` / `pa_end` / `hours_per_week` (EN-05) | a **proposal** to update the client's latest authorization | `pending_review` → a person approves or rejects it in **Staff → AI Agents → Agent activity** |
| everything else (fax / email / SMS queues, drafts, leads, digests, …) | logged only | `recorded` |

* The client / caregiver is found by **exact, unique** name inside the token's organization (or `client_id` / `caregiver_id` when sent).
  Unknown or ambiguous names are only recorded, with `apply_error` set — never attached to the wrong person.
* An approved change is validated (dates parse, end ≥ start, 0–168 hours), written to `care_details`, and logged in the client's
  activity timeline with the old and new values and the approver. A bad proposal ends as `failed`, with nothing changed.
* **There is deliberately no applier for** email/SMS sending, denials / claims / billing / payroll, or the MDHHS-6200.
* Outcomes: `recorded` · `applied` · `pending_review` · `rejected` · `failed`.

## Files from portals — `POST /api/software/v1/files`

multipart: `file` (pdf / csv / txt, max 10 MB), `kind` (`service_authorization` | `monthly_detail` | `notice_report` | `other`),
optional `agent`, `period`. Needs `agent-api:write`. Used by the DAAA Compass portal agent (`agents/compass_portal.py`).

* `service_authorization` PDFs are read (`App\Services\AgentApi\Compass\ServiceAuthorizationParser`: CURRENT SERVICES only;
  units/week from the "Repeating Date-Anytime" lines; hours = units / 4; rate, fund source, SDL, dates). The participant
  ("LAST, FIRST") is matched to a unique client; the PDF is saved in that client's documents
  ("DAAA Service Authorization <compass id> (<start> to <end>)") and an authorization **proposal** is created for staff approval.
* No unique client / any other kind → kept privately in the agent inbox (`storage/app/agent-inbox/<org>/`), downloadable
  from **Agent activity**. The same file twice is stored once.
* `kind=ichat_result` (a finished ICHAT report PDF; extra fields `person` or `caregiver_id`, `searched_on`): saved in the **caregiver's** documents
  ("ICHAT background check <date>") only when the caregiver is one unique person AND the report names them; otherwise kept in the agent inbox.
  *Record found* → the caregiver's ICHAT check is set **Flagged** at once + a Concern note (never an automatic disqualification).
  *No record* → a **proposal** (`ichat_results`) a person approves; approval sets the check Clear, `last_run` = search date, `next_due` = +1 year.
  Unreadable → filed with a note for a person. The search itself (a $10 fee, CAPTCHA, Pay button) is never done by an agent.
* `compass_notices` (generic write table) → a note on the client: "DAAA Compass notice: … (effective …)".

### Turning writes on
Re-issue the orchestrator key with write access and replace it in `/etc/sshc/software-api.env` on the orchestrator box:
```bash
php artisan agent-api:token --org=<id> --write          # on the app server; prints the new token once
```
To turn writes off again, issue a read-only token (`php artisan agent-api:token --org=<id>`) or `--revoke`.
