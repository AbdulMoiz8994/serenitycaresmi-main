> **ARCHIVE — not current.** This is the Valora-era handoff that came across with the copy. Paths, domains, record counts and rules below belong to Valora/BeydounTech. Current handoff: [../HANDOFF.md](../HANDOFF.md). Relative links below were written for the docs/ folder.

> **Current Serenity checkout — 2026-11-28:** This repository is `serenitycaresmi-live`; the client confirmed **Serenity Cares LLC** branding. Use `codex/` feature branches. The current workflow deploys **`master`**. Hosting and DB are already live on `master`. Current scope/status: [PHASE_4_PLAN.md](PHASE_4_PLAN.md); client inputs: [CLIENT_REQUIREMENTS.md](CLIENT_REQUIREMENTS.md); setup: [LOCAL_SETUP.md](LOCAL_SETUP.md); deployment: [DEPLOYMENT_RELEASE.md](DEPLOYMENT_RELEASE.md). Stack stays Laravel/Blade — Next.js migration cancelled.
>
> **Historical context below:** Valora/SSHC domains, record counts, server paths and operational claims are old lineage records, not verified Serenity production facts. Do not copy their provider identities or contact details into Serenity. The current deployment never runs demo seeders.

# VALORA — Engineering Handoff

> Orientation doc for anyone (human or AI) picking up this codebase. It is deliberately
> **short and high-signal** — pointers, not a copy of the code. When a detail here and the
> code disagree, the code wins; fix this doc. Last meaningful update: **2026-10-13**.
>
> **Read order for a fresh chat / new developer:** this file → [`sessions/README.md`](sessions/README.md)
> (index) → the newest session file → its "Open / next" section.

## What this is
**Valora Cares** (`valoracares.com`, owned by Beydoun Tech LLC) is the **main production application**:
a Laravel 12 / PHP 8.2 back-office EMR + CRM for home-care agencies, first deployed for
**Supportive Solutions Home Care (SSHC)**. Clients, caregivers, authorizations, compliance,
scheduling/visits, EVV, billing/claims, payroll, inbox, and AI agents.

A **separate Flutter mobile app** (different developer) is the caregiver-facing clock-in / chat /
pay app. **This platform is the source of truth**; it exposes a Sanctum-token REST + WebSocket
API to it (see `MOBILE_API.md`).

> **Lineage:** Valora was built from the older **BeydounTech** repo (`d:\work\beydountech`,
> branch `master`). BeydounTech is now the *old* app. The two have **diverged in both
> directions** — see "Divergence from BeydounTech" below before trusting any BeydounTech doc.

## Stack
- **Laravel 12**, PHP 8.2; Blade + Tailwind v4 + Alpine + Vite. Brand theme: `public/serenitycaresmi-theme.css`.
- **Auth:** session + 2FA for web; **Laravel Sanctum** bearer tokens for mobile + agent APIs.
- **DB:** SQLite locally, MySQL in production. **Queue/cache:** `sync` / `file` locally.
- **Real-time:** Laravel Reverb (Pusher protocol) for live chat — `REVERB_DEPLOY.md`.
- **LLM:** Anthropic Claude for document OCR / field extraction.
- **Integrations:** HHAeXchange (EVV), Availity, Google Workspace (Gmail), Google Maps, RingCentral,
  Sigma (billing import), Slack (agent approvals).
- **Tests:** Pest — `tests/Feature`, `tests/Unit`, browser scripts in `tests/e2e` + `playwright/`.

## Branch & deploy workflow (IMPORTANT)
- **`main` = live production.** Never push to it directly.
- Work on a branch off `origin/main` (e.g. `feat/…`, `fix/…`, `docs/…`), open a **PR into `main`**.
  **Merging (or pushing) to `main` deploys to production** via `.github/workflows/deploy.yml`.
- A human (Umair) merges. Don't try to work around a blocked `gh pr merge`.
- Pipeline: checkout → `npm ci` → `npm run build` → zip (no `.env`, `vendor`, `node_modules`, live
  `storage`) → SCP + SSH → `deploy.sh` (composer install, **`migrate --force` only**, cache rebuild,
  `queue:restart`, Reverb restart). It never runs `migrate:fresh`, `db:wipe` or seeders.
- **The live `.env` is a standalone file on the server** that merges never touch, and the deploy
  **aborts if it is missing**. Any new env key must be added to the server `.env` by hand
  (and to `.env.example`, without a value, in the PR).
- GitHub `production` environment secrets: `SERVER_HOST`, `SERVER_USER`, `SERVER_PORT`,
  `SERVER_SSH_KEY`, `SERVER_KEY_PASSPHRASE`, `SERVER_APP_PATH`.
- **Server:** Valora and BeydounTech are both deployed on the **same cPanel server**, in separate
  folders. `SERVER_APP_PATH` must point at the Valora folder — **never** the BeydounTech one, and the
  two apps must not share a database.
  - ⚠️ **Not yet confirmed (as of 2026-10-11):** the exact Valora folder path, its DB name, and
    that its server `.env` exists. Record them here once checked (path and DB *name* only — never values).
  - cPanel login details for the shared server are in the BeydounTech repo's
    `docs/sessions/README.md`. Claude never logs in to a server — give Umair the command to run.
- **Scheduler:** the app relies on Laravel's scheduler (`routes/console.php` — inbox sync every
  minute, EVV monitor, HHA sync hourly, billing sync hourly, reminders, monthly claims, background
  checks, eligibility recheck, …). The server needs a cron entry running `php artisan schedule:run`
  every minute for Valora. ⚠️ Unverified for the Valora folder.

## Where things live
- HTTP: `app/Http/Controllers/` (mobile API under `.../Api/`), routes in `routes/web.php`,
  `routes/api.php`, `routes/channels.php`, schedule in `routes/console.php`.
- Domain: `app/Models/`, business logic in `app/Services/`, events in `app/Events/`, jobs in `app/Jobs/`,
  console commands in `app/Console/Commands/`.
- Config: `config/agents.php` (agent webhooks + Slack approvals), `config/inbox.php`,
  `config/staff_access.php`, `config/settings_menu.php`, `config/document_migration.php`,
  `config/agent_aws_jobs.php`.
- Env templates: `.env.example` (local), `.env.staging.example`.
- Server ops: `SERVER_SETUP_GUIDE.md` (still BeydounTech-worded; steps are generic).

## Running & testing locally
```bash
php -S 127.0.0.1:8000 -t public server.php     # -t public is REQUIRED or /build/* assets 404
php artisan reverb:start --host=127.0.0.1 --port=8080 --debug   # optional, live chat
php artisan test                                # full suite
php artisan test tests/Feature/Api              # mobile API suite
```
Local `.env` is gitignored (`.env*` except `*.example`). It was seeded from the BeydounTech local
`.env` on 2026-10-11 (SQLite, `QUEUE_CONNECTION=sync`, `MAIL_MAILER=log`, `TWO_FACTOR_ENFORCED=true`),
so run `php artisan migrate --seed` — the SQLite file was **not** copied.

## Divergence from BeydounTech (by file-list comparison, 2026-10-11 — not a code diff)
Both repos share the same ancestry. Since then:

**Only in Valora** (~197 app files, ~71 migrations) — mostly the co-developer's lane:
billing board / bulk import / status follow-ups / payment sync, EVV tracker + rules + reminders,
Drive document migration, inbox sync + bell, caregiver applications / deductions / pay stubs,
client households, wellness appointments + monthly calls, eligibility monthly recheck, live-in
follow-ups, intake re-fax, **Staff & AI Agents workspace** (`AiAgent`, `StaffAiAgentsController`,
`AgentApiController` = `/api/agent/v1` heartbeat/activity/queue-items/decisions/tasks, Slack
approvals, decision webhook).

**Ported into Valora since (2026-10-11 → 10-14, see `sessions/2026-10-14-…`):** the table-based **software API**
for the AWS agents (now at **`/api/software/v1`**, PR #2: `app/Services/AgentApi/**`, `config/agent_api.php`,
`AgentActionsController`, `EnsureAgentApiAccess`, Compass/ICHAT ingest, CHAMPS tables/logins — the CHAMPS login reads
Valora's own encrypted `milogin_password`) and the **RingCentral inbox** (webhook, `ringcentral:subscribe`, voicemail/fax
download, reply by text; PRs #1/#4/#5). Docs: `AGENTS_STATUS.md`, `AGENTS_CUTOVER.md`, `SOFTWARE_API.md`,
`DAAA_COMPASS_AGENT_SETUP.md`, `RINGCENTRAL_INBOX.md`, `ELIGIBILITY.md`.

**Still only in BeydounTech** — Umair's later work, **NOT in Valora**:
- Newer **mobile endpoints**: account delete, FCM device tokens, phone login, email+password
  login, change reports, info-change requests, privacy requests, visit-fix, time, service catalog,
  office documents, caregiver login provisioning (`CaregiverLoginService`, `ProvisionCaregiverLoginsCommand`;
  deliberately left out of PR #2). The mobile app's chat/Reverb stays on BeydounTech for now.
- The hospital-stay model.

**Consequences**
- BeydounTech docs `AI_AGENTS_HANDOFF.md`, `MOBILE_AUTHENTICATION.md`, `MOBILE_PASSWORD_LOGIN.md`,
  `CAREGIVER_LOGIN_FLOW.md`, `MOBILE_API_VELORA.md` describe code that is **not** in Valora and were deliberately
  **not copied**; read them in the BeydounTech repo for design context only. The agent, DAAA and RingCentral docs
  *were* adapted into Valora (listed above).
- `AGENT_API.md` here is the **Staff & AI Agents v1** API (`/api/agent/v1`). The BeydounTech table-based API is
  documented in **`SOFTWARE_API.md`** (`/api/software/v1`) — keep the two apart.
- Porting BeydounTech's features into Valora is a **separate, explicit decision** (cherry-pick by
  feature, with tests). Do not bulk-merge the repos. Record any port in `sessions/`.

## Working rules (carried over from BeydounTech sessions)
- Never print or paste tokens, passwords, SSNs, OAuth secrets. Say *where* a secret lives, not its value.
- Module ownership in BeydounTech: **Umair** = Client / Caregiver / Authorization / Compliance /
  Background checks / mobile API; **co-dev (taimoorKVD)** = Visit Reports / Tasks / Dashboard /
  Billing / Workflow / Staff / Forms / Calendar. ⚠️ Confirm this still applies in Valora.
- Get an **explicit** go-ahead before granting agents new write access or doing anything that
  touches real-world filings.
- Client-facing messages: short, direct, no personal names, ask only what we truly lack.
- Umair prefers short chat answers; long detail goes in `docs/`.

## A note on this doc vs. AI memory
Claude Code memory is stored **per project folder**, so a session opened in `d:\work\valoracares`
starts with **none** of the BeydounTech memory. The repo is therefore the knowledge base:
`CLAUDE.md` (auto-loaded) → this file → `docs/sessions/`. Keep durable facts here; per-session
detail in `sessions/`; per-feature design in its own doc.

## Current work state — pick up here (newest first, keep entries short)

### 2026-10-19 — E-sign API docs, Swagger, packet endpoint, unit tests
- **Done (local):** Partner `POST /api/esign/v1/library/send` (alias `/packet`); OpenAPI + Swagger `/api/esign/v1/docs`; [`ESIGN_API.md`](ESIGN_API.md); Pest Feature + Unit. Needs PR.

### 2026-10-19 — Chart packet e-sign + enterable primary email
- **Done (local):** Shared e-sign modal (primary enter when empty → saved on record; secondary + also-primary; provider). Chart **Documents → Forms & signatures → Send for e-signature** posts `forms-library/{type}/{id}/esign` for ticked esignable forms. Partner API: [`ESIGN_API.md`](ESIGN_API.md). Needs PR.

### 2026-10-17 — Partner e-sign API (multi-provider) — [`sessions/2026-10-17-esign-partner-api.md`](sessions/2026-10-17-esign-partner-api.md) · [`ESIGN_API.md`](ESIGN_API.md)
- **Done (local):** `/api/esign/v1` (API key, org + scope `esign`); providers `valora` \| `docusign` \| `auto`. Staff UI provider select (default `auto`). Migrate `api_keys` org/scopes. Issue key: `php artisan esign-api:token {org}`. Needs PR → migrate → issue partner key.

### 2026-10-17 — Valora-branded e-signatures — [`sessions/2026-10-17-valora-branded-esign.md`](sessions/2026-10-17-valora-branded-esign.md)
- **Done (local):** Dual path kept — always Valora-branded e-sign email + `/esign` page; DocuSign envelope when vault/env credentials exist. Subject/footer “Valora”; BeydounTech stub removed; `DOCUSIGN_*` in `.env.example`. Needs PR → merge; optional live DocuSign credentials for envelopes.

### 2026-10-15 — AI agents on the AWS box + ICHAT agent — [`sessions/2026-10-15-agents-box-cutover-ichat.md`](sessions/2026-10-15-agents-box-cutover-ichat.md)
- **Done (verified):** patches 1–3 installed on the AWS box directly (uncommitted — **never commit / run `deploy.sh` there**: autopull resets it); box points at Valora with an **org 1** `--write` token (HTTP 200, real counts). Production has a **duplicate empty org 2** — always `--org=1`.
- **Built (tests only, not on the box):** ICHAT portal agent (`ichat-portal.patch`) + Valora `ichat-subject` endpoint / `--identity` flag, in PR `feat/ichat-subject-endpoint`. No CAPTCHA solving, no payment. Open: race for the ICHAT form (client).
- **Do not:** run the credential monitor for real (502 of 505 flagged, ~500 Slack messages). Nothing has run on a real portal; nothing is scheduled. Standing status: [`AGENTS_STATUS.md`](AGENTS_STATUS.md).

### 2026-10-15 — ID Photo agent (Valora catch-up) — [`sessions/2026-10-15-id-photo-agent.md`](sessions/2026-10-15-id-photo-agent.md)
- **Done (local):** ID Photo agent lives under **Staff & AI Agents** (`/staff/id-photo-agent` + card). Outcomes: `file_missing` / `no_image` / `no_id`. Scanned PDFs need **Ghostscript or mutool**; HEIC needs Imagick. Migrate `id_photo_agent_*`. Pest green. Needs PR → deploy → migrate → catch-up.

### 2026-10-15 — Client chart Drive sync (review-first) — [`sessions/2026-10-15-client-chart-drive-review-sync.md`](sessions/2026-10-15-client-chart-drive-review-sync.md)
- **Done (local):** Chart breadcrumb **Sync from Drive** → options → live PDF pills + preview → assign profile/demographics/Documents → confirm import. List Sync still auto-imports. Pest: `ClientDriveSyncTest` 14 passed. Needs PR + staff smoke test + queue workers.

### 2026-10-14 — Sigma import progress (async) — [`sessions/2026-10-14-sigma-import-progress.md`](sessions/2026-10-14-sigma-import-progress.md)
- **Done (local):** Staff Import Sigma uses start/progress/stop + live bar (board + classic). Agent API still sync. Needs PR → migrate `sigma_import_runs` + queue workers on live.

### 2026-10-14 — OpenAI usage + unified migration history — [`sessions/2026-10-14-migration-history-openai-usage.md`](sessions/2026-10-14-migration-history-openai-usage.md)
- **Done (local, on `taimoorKVD`):** Log OpenAI tokens/spend; Settings panel with estimated remaining via optional `OPENAI_PREPAID_BALANCE_USD`; unified history for Settings + Clients sync with fill/photo/missing/corrupt buckets. Exact OpenAI balance still not API-available.

### 2026-10-14 — Extensionless Drive IDs (clients + caregivers) — [`sessions/2026-10-14-extensionless-drive-id.md`](sessions/2026-10-14-extensionless-drive-id.md)
- **Done (local):** Audited **31** extensionless Patient Folder files (~20 clients + 10 caregivers). `DocumentMigrationFileTypes` (MIME/magic/name; reject HTML stubs) + `HeicJpegConverter` for avatars/OCR. Needs PR → merge → **bulk Google API re-sync**; server needs Imagick/`magick` for HEIC.

### 2026-10-14 — RingCentral live + history, Claim.MD connected, Eligibility page, AI-agent status — [`sessions/2026-10-14-agents-ringcentral-claimmd-eligibility.md`](sessions/2026-10-14-agents-ringcentral-claimmd-eligibility.md) · standing agent status: [`AGENTS_STATUS.md`](AGENTS_STATUS.md)
- **Live (PRs #1–#11 merged):** RingCentral receives texts/voicemail/fax (webhook subscription renews daily; history + date filter on Messages; backfill command); Claim.MD **Connected** (no claim sent yet); **Eligibility** page (`/eligibility`, via Claim.MD; DHS = paid via Sigma); AI-agent software API at **`/api/software/v1`**.
- **Server:** Valora = `/home/beydswaw/valoracares.com` (zip deploy, not git). Crontab has only a **narrow** Valora cron (queue worker every minute, RingCentral sync every 5 min, subscription renewal daily) beside BeydounTech's — **no full scheduler on purpose** (it would start reminders/billing). Never append to the crontab line by line; write the whole file.
- **Blocked on the client:** push access to `sshc-orchestrator` + `COMPASS_USER/PASS` in AWS (DAAA); **real Claim.MD payer IDs** (still `DEMO-…` → eligibility and 837P cannot work; Settings → Billing rates); MiLogin logins on two test caregivers + CHAMPS Step 12 answers + SSN decision (CHAMPS); ICHAT answers. The AWS box is **not** switched to Valora and **no agent is running**.
- **Decided / not to do:** ICHAT = agent prepares, **a person does one checkout per batch** (no card stored, **no CAPTCHA solving**); **do not turn off production 2FA** (reset the authenticator instead; use the local copy for dev); no "Generate & submit" as a test; no claims while payer IDs are placeholders.
- **Production `.env` facts (Oct 14):** `APP_DEBUG=false`, `LOG_LEVEL=warning` (hardened); **`INBOX_LIVE_SEND` / `INBOX_EMAIL_LIVE` / `INBOX_GMAIL_WRITE` are all `true`** → Messages/Inbox sends are real; `TWO_FACTOR_ENFORCED` is unset on the server (default on) and `TWO_FACTOR_EXEMPT_EMAILS` has one `vc.com` address (check it). After any `.env` edit: `php artisan optimize:clear && php artisan optimize`.

### 2026-10-13 — Drive Desktop filename audit — [`sessions/2026-10-13-drive-desktop-filename-audit.md`](sessions/2026-10-13-drive-desktop-filename-audit.md)
- **Done (local):** Walked Patient Folder on Drive Desktop; hardened classify/match for bare ID/SSN/PHOTO, Medcaid typos, I-9 as `19_001`, Driect Deposit, Caregiver Application path trap, Batol/Alzirgan-style name drift. Unit tests green. No running sync interrupted.

### 2026-10-13 — Smart Drive name/ID matching — [`sessions/2026-10-13-smart-drive-name-match.md`](sessions/2026-10-13-smart-drive-name-match.md)
- **Done (local):** Fuzzy person↔filename/folder match (hyphen, reverse order, initial+last, Abbas/Abbass); collect files by name even without a person folder; include generic `ID.PNG` / `SSN.HEIC` siblings; certain classify for bare ID/mihealth.

### 2026-10-13 — Clients Drive sync (no Excel) — [`sessions/2026-10-13-client-drive-sync.md`](sessions/2026-10-13-client-drive-sync.md)
- **Done (local):** Clients list multi-select → Sync from Drive modal (Google/Desktop/local, caregivers, fill-empty vs overwrite). Matches folders by name/ID, auto-imports READY PDFs, extracts into chart fields. Settings Excel migration untouched; `client_sync` runs hidden there.

### 2026-10-13 — Faster Drive tree indexing — [`sessions/2026-10-13-migration-drive-index-speed.md`](sessions/2026-10-13-migration-drive-index-speed.md)
- **Done (local):** 12h Drive tree cache across dry scans; list parallel default 8; pageSize 1000; fewer progress DB writes; Start checkbox “Re-index Drive”. Restart `queue:work` to pick up.

### 2026-10-13 — Migration Excel status filters (client-list parity) — [`sessions/2026-10-13-migration-status-filters.md`](sessions/2026-10-13-migration-status-filters.md)
- **Done (local):** Status chips Active / Pending / On Hold / Denied / Discharged / Deceased / Active+Pending / All; Excel extract buckets via Client_Status + Pending intake; UI auto-selects those sheets; Pest coverage.

### 2026-10-13 — Migration parallel list + extract accuracy — [`sessions/2026-10-13-migration-parallel-accuracy.md`](sessions/2026-10-13-migration-parallel-accuracy.md)
- **Done (local):** Parallel Drive BFS listing (`list_max_parallel=4`); AI confidence config; top-K same-type merge with score gap. API default + Mark READY unchanged.
- Knobs: `DRIVE_MIGRATION_GOOGLE_LIST_MAX_PARALLEL`, `DRIVE_MIGRATION_FIELD_EXTRACT_AI_MIN_CONFIDENCE`, `DRIVE_MIGRATION_FIELD_EXTRACT_MAX_FILES_PER_TYPE`, `DRIVE_MIGRATION_FIELD_EXTRACT_MULTI_FILE_SCORE_GAP`.

### 2026-10-13 — Migration speed/accuracy/reliability v2 — [`sessions/2026-10-13-migration-speed-v2.md`](sessions/2026-10-13-migration-speed-v2.md)
- **Done (local):** Regex-before-AI; hydrate pickBest winners only; vision attempt cap; shared OpenAI quota Cache; no null-token cache; import chunk fail-continue; auth parse short-circuit; extract unique token so re-runs aren’t dropped.
- **v2 playbook:** Prefer default regex-first extract (no Skip AI needed for digital forms); Retry openai_quota clears shared quota flag; one bad import chunk no longer sticks the run.

### 2026-10-13 — Migration Drive API + staff workflow optimize — [`sessions/2026-10-13-migration-api-optimize.md`](sessions/2026-10-13-migration-api-optimize.md)
- **Done (local):** Drive retries/timeouts/cache/concurrency; `review_reason` TEXT; people plan-vs-on-run label; Skip AI; Retry `openai_quota`; Apply proposed; Bulk Mark READY; AMBIGUOUS/openai_quota CSV; Pest coverage.
- **Pending playbook (staff):** Active+Pending → small Pending-selected first pass → dry scan → Mark READY (bulk OK) → Import → Extract with **Skip AI** if GPT credits low → **Retry OpenAI quota** when credits restored → **Apply proposed** so fields hit charts. Workers: `php artisan queue:work --timeout=7200`.

### 2026-10-12 — Client feedback fixes (branch `fix/id-chart-photo`) — [`CLIENT_FEEDBACK_QUERIES_2026-10-12.md`](CLIENT_FEEDBACK_QUERIES_2026-10-12.md)
- **Done (uncommitted):** ID→chart photo (+ Drive extract); checklist Remove; PDF gated + remittance link; Time&Task split from Prior Auth; migration Mark READY + chart gap banner; Couldn't match/DHS copy.
- Still ops/data: Drive folders without ID files; READY-only import (by design — gaps now visible).

### 2026-10-11 (later) — RingCentral + AI agents ported (PRs #1, #2, not merged) — [`sessions/2026-10-11-ringcentral-and-ai-agents-port.md`](sessions/2026-10-11-ringcentral-and-ai-agents-port.md)
- RingCentral inbox on `feat/ringcentral-inbox-port`; software API for the AWS agents on `feat/ai-agents-port` at `/api/software/v1` (runbook: `docs/AGENTS_CUTOVER.md`).
- **Server finding:** no cron/queue worker runs for Valora (crontab only covers the BeydounTech folder). Do not add a plain `schedule:run` without a go-ahead.

### 2026-10-11 — Valora becomes the primary repo; handoff restructured
- Env files moved from BeydounTech (local `.env` + `.env.testing`, app name → "Valora Cares").
- Handoff rewritten for Valora; `CLAUDE.md` and `docs/sessions/` added. Details:
  [`sessions/2026-10-11-valora-primary-and-handoff.md`](sessions/2026-10-11-valora-primary-and-handoff.md).
- **Open:** confirm server folder / DB / `.env` / cron for Valora; sync `.env.example` with the
  integration keys; decide what (if anything) to port from BeydounTech; first test PR through the pipeline.

## Key docs
- `MOBILE_API.md` — mobile REST + WebSocket contract (the mobile dev's primary reference).
- `AGENT_API.md` — Staff & AI Agents v1 API for the AWS orchestrator.
- `REVERB_DEPLOY.md` — one-time production Reverb setup runbook.
- `SIGMA_IMPORT_API.md`, `PAYROLL_IMPORT_API.md` — billing / payroll imports.
- `BILLING_CLAIMS_AUDIT_FIELD_MAPPING.md`, `HHA_EVV_PHASE1.md`, `CLIENT_FEEDBACK_SIGMA_INVESTIGATION.md`.
- `postman/` — Postman collections + environments.
- `sessions/` — per-session history (see its README).
