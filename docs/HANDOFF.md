# Serenity Cares — engineering handoff

Last updated: **2026-12-09**. When this file and the code disagree, the code wins; fix this file.
Background: [PROJECT_STORY.md](PROJECT_STORY.md). History: [sessions/README.md](sessions/README.md).

Evidence labels used below: **[verified]** checked in code or by running it ·
**[docs]** stated in a repository document, not re-checked · **[unknown]** nobody has confirmed it.

## 1. What this is
A back-office EMR + CRM for **Serenity Cares LLC**, a home-care agency: clients, caregivers,
authorizations, compliance, scheduling and visits, EVV, billing and claims, payroll, communications,
documents and e-signature, staff and AI agents. A mobile API (Sanctum + Reverb) serves a caregiver app.

- **Stack:** Laravel 12, PHP 8.2+, Blade, Tailwind CSS 4, Alpine.js, Vite. MySQL in production,
  SQLite for local/tests. A Next.js migration was **cancelled** by the client.
- **Hosting:** Hostinger **shared** web hosting (Business plan), reached through a shared hPanel account
  **[verified 2026-12-09]**. `master` is deployed and the production database exists **[docs]**.
- **Live app:** `app.serenitycaresmi.com`. `serenitycaresmi.com` itself is a separate WordPress site — leave it alone.

## 2. Current state

**2026-12-23:** HHAeXchange test 1-001 **passed on the live server** with the QA credentials (the sign-in code step in Settings was switched off first,
branch `codex/settings-unlock-switch`). Next: scenarios 2-001 … 10-001, but only with dummy data. Branch `codex/hha-phase1-dummy-data` adds
`hha:phase1-prepare` / `hha:phase1-cleanup` and makes `hha:phase1-test` refuse real caregivers and visits. **Not merged, nothing deployed.**
Details: [sessions/2026-12-23-hhax-dummy-data.md](sessions/2026-12-23-hhax-dummy-data.md).
**2026-12-15:** HHAeXchange reports the IPs are whitelisted. Local app runs again (folder moved; `.env` path fixed).
Fixed "Keep me signed in", the 419 page on a stale sign-in tab, and the duplicate menu button.
`codex/serenity-handoff` is pushed with a pull request to `master`; **not merged, nothing deployed**.
**2026-12-16 UTC, server checks:** SSH worked after changing network. **[verified]** The server sends from the whitelisted
address. The HHAeXchange Implementation host accepts the connection but never completes TLS (reset after about 30s),
and also gave no response from the laptop and an outside fetch. Test 1-001 failed only because client ID and secret are
not set.
**[client message, 2026-12-22]** HHAeXchange says that after an outage last week production access is restored but
**sandbox environments are still unavailable** — the likely cause of the reset. Wait for the sandbox; do not test on production.
**[verified 2026-12-22]** The HHAeXchange sandbox answered again (HTTP 400 without credentials). **[verified 2026-12-22] HHAeXchange credentials on the server:** `HHA_CLIENT_ID` is set; `HHA_CLIENT_SECRET` is EMPTY in `.env` and in
both old `.env` backups (which the owner then moved to `~/env-backups`, mode 700). `hha:phase1-test 1-001` still says both are required.
The client says both are on the server; only the ID is. Enter the secret through the Credential Vault page, never in a file or chat.
**[verified 2026-12-22] Vendor documents received** (in the git-ignored `docs/` files, never commit): the HHAeXchange MI API credentials
document holds a QA client ID and secret (production is N/A), the MI technical specification, the MI business requirements,
an NJ integration agreement (not Michigan), the dummy-patient export and an old email. **The client ID in the document is NOT the one in the
server `.env`** (different fingerprint); replace both ID and secret through the Credential Vault page (vault values win over `.env`).
Spec limits worth remembering: token lasts 30 minutes (we cache 25), at most 100 visits per request, five calls per second per consumer.
**[verified 2026-12-22] Server code compared with `master`:** the server is not a git repository; its newest file is dated 2026-11-29.
It had changes not on GitHub, now copied into the branch: required/optional tags on the import templates (3 files) and the
Serenity-branded password/setup/two-step pages (6 files; `master` still had the generic template text there).
The server also hides every dark/light toggle ("light only"); the branch turns the toggle on again, on purpose.
Two leftover `*.bak.20261128205538` files in `app/Services` on the server were deleted by the owner on 2026-12-22.
**[verified 2026-12-22] Branch released to the live app** (`app.serenitycaresmi.com`; the bare domain is the WordPress site) by file copy, not git: the owner uploaded `serenity-release.tar.gz` and extracted it in the app folder; backup of the old files is `~/backup-before-release-2026-12-22.tar.gz` on the server (undo = extract it, then `php artisan view:clear config:clear route:clear`). No migrations, no `.env` change. Live check afterwards: sign-in page 200, one CSRF field, old template text gone, and a POST with a stale token now redirects to `/signin` (no 419 page). PR #1 is merged by the owner, not by Claude.
Server `.env`: texts and faxes set to send through RingCentral; no webhook secret set (the webhook then accepts anyone).
The SSH password was changed; login details are in the local, git-ignored `secret.md` (never in this file).
**[verified]** The repository is still public and has no GitHub Actions workflow, although the server has a deploy key
labelled for GitHub Actions.

### Pick up here (end of 2026-12-09)
| Item | State |
|---|---|
| Branch `codex/serenity-handoff` | Two fix commits are **local only, not pushed**: sidebar/menu/hover and dark mode. The earlier HHAeXchange fix + handoff commit **is** pushed. |
| `master` and the live server | **Unchanged.** None of this work is deployed. |
| HHAeXchange on the server | Waiting for the **test-site client ID and secret** (section 6). |
| Local server | Set up natively and currently **stopped** (section 4 has the start command). |

**Next action:** get the HHAeXchange credentials, enter them in the Credential Vault, press Test connection.
In parallel: find out how code gets onto the server (section 3), then deploy the branch.

### 2026-12-09 — server access, UI and dark mode fixes
- **[verified]** The owner can SSH in (details: hPanel → the `app.` site → Advanced → SSH Access; the SSH password is
  separate from the hPanel login). App folder: `~/domains/serenitycaresmi.com/public_html/app`.
- **[verified]** Server HHAeXchange: implementation URL, attestation approved, office NPI set, **client ID and secret
  missing**. `crontab -l` shows no crontab; hPanel → Cron Jobs has **not** been checked.
- **[screenshot]** RingCentral shows Connected 5/5 on the live app.
- Fixed, not deployed: "Test connection" hover, sidebar expand button, clipped account menu.
- Fixed, not deployed: dark mode, through a generated stylesheet (CLAUDE.md "Dark mode"). Not checked: most pop-ups
  and dropdowns, hover states, mobile widths, other roles, public/portal pages, test suite.
- The app now runs natively on the owner's laptop (portable PHP, SQLite demo data).

### 2026-12-08 — account logins received, HHAeXchange testing unblocked
- The owner has **dashboard logins** (app, Hostinger, Retell, ICHAT, Rippling, CHAMPS/MiLogin, RingCentral) in a
  local, git-ignored `secret.md`. These are not API keys; values are never copied into the repository.
- **[client file]** HHAeXchange reports the IP addresses are whitelisted and testing may proceed.
- The site and SSH first timed out from the owner's connection and later worked; the cause was not established.

### 2026-12-06 — review, one HHAeXchange fix, documentation
- **[verified]** Ported from Valora: caregiver city/state/ZIP are now sent to HHAeXchange from the chart columns
  (`app/Services/HHA/HHASyncService.php`). HHA tests: **46 passed** (faked HTTP only).
- **[verified]** Full Unit + Feature run: **1618 passed, 233 failed** (section 8).
  **The project should not be called stable yet.**

## 3. Branches and deployment
- `master` is the default and deployment branch **[docs]**. Use `codex/…` branches.
- **[verified]** There is **no `.github/` folder** in this repository, although
  [DEPLOYMENT_RELEASE.md](DEPLOYMENT_RELEASE.md), `deploy.sh` and the old handoff refer to
  `.github/workflows/deploy.yml`. **How a push reaches the server is [unknown]** — confirm before
  relying on it, and assume a push to `master` might deploy until proven otherwise.
- `deploy.sh`: requires an existing server `.env`, unpacks the release ZIP, `composer install --no-dev`,
  `migrate --force`, rebuilds caches, restarts queue and Reverb. No seeding. **[verified by reading]**
- Release ZIP: `npm ci && npm run build`, `python3 scripts/test-release.py`,
  `python3 scripts/package-release.py --output serenitycaresmi.zip` **[docs]**.
- Runbook and rollback: [PRODUCTION_RELEASE_RUNBOOK.md](PRODUCTION_RELEASE_RUNBOOK.md). It assumes a
  VPS layout with Supervisor (`/var/www/serenity`), while `scripts/hostinger-bootstrap.sh` assumes
  Hostinger shared hosting. **The real server is shared hosting** and its path matches the bootstrap script
  **[verified 2026-12-09]**, so the runbook's Supervisor, `sudo` and `/var/www` steps do not apply as written.
  Queue workers and the scheduler would have to use Hostinger cron jobs.
- **Deploying the current UI work** needs: `npm run build` (new Tailwind classes), the new `public/build`, both theme
  stylesheets, the changed views, then `php artisan view:clear` on the server. No migrations.

## 4. New laptop setup
Git does **not** carry: `.env`, databases, `vendor/`, `node_modules/`, `public/build/`, credentials,
uploaded files, or Claude's memory.

```sh
git clone https://github.com/AbdulMoiz8994/serenitycaresmi-main.git
cd serenitycaresmi-main
git checkout codex/serenity-handoff     # until this branch is merged into master
```
Then follow [LOCAL_SETUP.md](LOCAL_SETUP.md). Important: set `.env` to SQLite (or a running MySQL)
**before** `composer install` — the app queries the database while booting
(`AppServiceProvider`), so install fails if the database is unreachable **[verified]**.

Optional, to compare with Valora: clone it next to this folder as `valoracares_lat`.

### Running on the owner's Windows laptop (set up 2026-12-09)
The owner wants the app run **natively, not in Docker**. A portable PHP 8.3 lives outside the repository at
`C:\Users\Supreme_Traders\tools\php\php.exe`; the local `.env` (SQLite, fake sending, 2FA off), database and built
assets already exist there. From the project folder in PowerShell:
```powershell
& C:\Users\Supreme_Traders\tools\php\php.exe -S 127.0.0.1:8000 -t public server.php
```
Open http://127.0.0.1:8000/signin and use the demo accounts defined in `database/seeders/UserSeeder.php`.
On another machine, install PHP 8.2+ and follow LOCAL_SETUP.md.

### Alternative for a clean test run: Docker (used on 2026-12-06)
Dockerfile (keep it outside the repository):
```dockerfile
FROM php:8.3-cli
COPY --from=mlocati/php-extension-installer /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions gd zip bcmath intl exif pcntl pdo_mysql imagick @composer
RUN apt-get update && apt-get install -y --no-install-recommends unzip git poppler-utils ghostscript
RUN echo 'memory_limit=1G' > /usr/local/etc/php/conf.d/mem.ini
```
Copy the repository into the container, run `npm run build` (on the host is fine), set SQLite in
`.env`, `composer install`, `php artisan key:generate`, then
`php -d memory_limit=-1 vendor/bin/pest --testsuite=Unit,Feature`.

## 5. Code map
| Area | Where |
|---|---|
| Web / API routes, schedule | `routes/web.php`, `routes/api.php`, `routes/channels.php`, `routes/console.php` |
| Controllers (mobile and agent APIs under `Api/`) | `app/Http/Controllers/` |
| Business logic | `app/Services/` (`HHA/`, `Billing/`, `Payroll/`, `Integrations/`, `Eligibility/`, `Evv/`, `AgentApi/`) |
| Integration settings (encrypted vault) | `app/Models/IntegrationCredential.php`, `app/Services/CredentialVaultService.php`, Global Settings → Integrations |
| Access control | `app/Support/Access.php`, `app/Support/SettingsMenu.php`, `config/staff_access.php`, `app/Http/Middleware/` |
| Invoices (state form) | `app/Services/HomeHelpInvoiceGenerator.php`, `resources/invoices/msa1904/` |
| Tests | `tests/Feature`, `tests/Unit`, `playwright/`, `tests/e2e` |

## 6. HHAeXchange (top priority)
Detail: [HHA_EVV_PHASE1.md](HHA_EVV_PHASE1.md), [HHA_EVV_RECONCILIATION.md](HHA_EVV_RECONCILIATION.md),
[CLIENT_DEPENDENCY_WHATSAPP_DRAFT.md](CLIENT_DEPENDENCY_WHATSAPP_DRAFT.md).

**Code:** `config/hha.php`, `app/Services/HHA/` (client, sync, Phase 1 tests), commands
`hha:configure-mi-qa`, `hha:phase1-prepare`, `hha:phase1-test <scenario>`, `hha:phase1-cleanup`, `hha:sync-evv`.

**Settings:** vault entry `hha`, or `HHA_*` in `.env` (names in `.env.example`). Serenity's tax ID,
office NPI and payer are recorded in `HHA_EVV_PHASE1.md`; confirm the vault matches.

| Phase 1 scenario | Status **[docs]** |
|---|---|
| 1-001 authenticate | **Passed on the live server 2026-12-23** with the QA credentials **[verified by owner]** |
| 2-001 / 3-001 caregiver create/update | Passed earlier (Valora history); **rerun on Serenity with dummy data** |
| 4-001 / 5-001 / 6-001 visit submissions accepted | Passed earlier (Valora history); **rerun with dummy data** |
| 4-002 / 5-002 confirmation (EVVMSID) | Was blocked by missing office NPI; NPI since confirmed; **rerun needed** |
| 7-001 / 8-001 edit and delete | Need an EVVMSID first |
| 9-001 / 10-001 negative tests | Passed earlier; **rerun with dummy data** |
| Michigan attestation | Approved (received 2026-07-16) |
| IP allowlisting (Implementation) | Done, client side (Nov 28) |

**Server settings page:** `/settings/global?tab=credential-vault&integration=hha` (Owner only). On 2026-12-09 it showed
3 of 4 checks passing; tax ID, NPI, payer `MI73`, URLs and scope are filled in. **Only client ID and secret are empty.**
They are Serenity's own test credentials (the code refers to a `MI_API_Credentials` document). Never use another
agency's. Do not screenshot the page once they are saved.

**Next steps**
1. ~~Enter the credentials, press **Test connection**~~ — done; 1-001 passed on the live server 2026-12-23.
2. Deploy the state/ZIP fix and the dummy-data tools (branch `codex/hha-phase1-dummy-data`, owner merges).
3. The live server holds real data, so scenarios 2-001 … 10-001 now **refuse** real caregivers/visits. On the server run
   `php artisan hha:phase1-prepare --dry-run`, then `hha:phase1-prepare`, then the scenarios in the order it prints
   (see [HHA_EVV_PHASE1.md](HHA_EVV_PHASE1.md) "Safe Phase 1 testing"), then `hha:phase1-cleanup` after sign-off.
4. Send HHAeXchange sign-off results; request **production** credentials and a go-live date.
5. Confirm the production payer: MI73 (Home Health, `G0151:TS:0420`) or MI74 (Home Help, `T1019:CG`).

**Traps (lessons from Valora, same code — [verified in code] unless noted)**
- A missing birth date is sent as a made-up `1980-01-01`, and HHAeXchange accepts it. Fill data first.
- A bulk sync against the **test** site marks caregivers `synced` in `employees.metadata.hha_caregiver`;
  they would then be **skipped in production**. Clear the marker, or do not bulk-sync on test.
- Caregiver ExternalID is `champs_provider_id`, else the local employee id. If another system already
  sent the same person under another ID, duplicates appear **[unknown for Serenity]**.
- Only one system may send visits per provider number **[docs, Valora]**.
- Visit payload parses the client's single address line; state/ZIP there have **not** been reviewed.
- Test-site HTTP 403 from the token URL means the server's IP is not allowlisted.

## 7. Other integrations
"Code present" means the code exists, **not** that it works with Serenity accounts. No Serenity
connection was tested by Claude; the RingCentral status below comes from the owner's screenshot.

| Service | Purpose | Settings | State and what is needed |
|---|---|---|---|
| **RingCentral** | SMS, fax, voicemail, calls | `RINGCENTRAL_*`, vault `ringcentral`, `COMMUNICATIONS_WEBHOOK_SECRET`, `COMMUNICATION_SMS_DRIVER` / `FAX_DRIVER` (default `fake`) | **Connected 5/5 on live (2026-12-09).** Still to confirm: the sender number is Serenity's own, webhook secret and subscription, SMS/fax driver in `.env` (default `fake` does not send), 10DLC approval. **Do not send reminder texts** until Appendix A is fixed. Setup: [RINGCENTRAL_INBOX.md](RINGCENTRAL_INBOX.md). Webhook `POST /api/webhooks/ringcentral`. |
| **Google Workspace** (Gmail; probably what was dictated as "jams" — confirm) | Mail in and out | `GOOGLE_WORKSPACE_*`, vault `google_workspace`, `INBOX_*` flags | Code present. Need Serenity mailbox and OAuth credentials. |
| **Rippling** | Payroll | `RIPPLING_API_TOKEN`, vault `rippling` | Connection test only; **payroll batch sync is not built**. [RIPPLING_SETUP.md](RIPPLING_SETUP.md) |
| **AccountantsWorld** | Old payroll | `ACCOUNTANTSWORLD_*` | Legacy code. Client said not to use it for Serenity. |
| **Retell AI** | Wellness / AI secretary calls | `RETELL_*` | Code present. Need API key, agent, number, webhook secret. [RETELL_SETUP.md](RETELL_SETUP.md) |
| **Claim.MD** | Eligibility, 837P claims, ERA | vault `claimmd` | Code present. Need approved account, real payer IDs, enrollment. [ELIGIBILITY.md](ELIGIBILITY.md) **This is the single billing path** (client decision above); a Claim.MD login was not in the shared list. |
| **Availity** | Claims | `AVAILITY_*`, vault `availity` | **Not needed.** Client decision (WhatsApp, about 2026-11-30): Availity and UnitedHealthcare EDI go through the Claim.MD login, and all billing uses Claim.MD. Do not connect Availity. |
| **ICHAT** (background checks; "I chat" in conversation) | Michigan criminal history | vault `ichat`; agent endpoint `ichat-subject` | App side present. The portal agent described in [AGENTS_STATUS.md](AGENTS_STATUS.md) is a patch for an AWS box tied to Valora. A person does checkout; **no CAPTCHA solving**. |
| **CHAMPS / MiLogin, DAAA Compass** | State and agency portals | vault `champs`, per-caregiver logins | Same situation as ICHAT. Need Serenity access and a named reviewer. |
| **Sigma** | DHS payment import | vault `sigma` | Report import present. |
| **SAM.gov / OIG** | Screening | vault `sam_gov` | Needs a free SAM API key. |
| **DocuSign** | Optional e-sign | `DOCUSIGN_*` | Native e-sign works without it; client must choose. |
| **OpenAI / Anthropic** | Document reading, drafts | `OPENAI_API_KEY`, `ANTHROPIC_API_KEY` | Confirm the client's agreement for health data before enabling. |
| **Google Maps** | Address autocomplete | `GOOGLE_MAPS_API_KEY` | Needs Serenity key. |

Enter secrets in the Credential Vault or the server `.env` only. Valora's notes **[docs]** say its
vault page displayed some saved secrets in full; assume the same here until checked, and do not paste
screenshots of that page.

## 8. Test status — 2026-12-06 **[verified]**
Docker, PHP 8.3, SQLite, `.env` containing only `APP_KEY`, container date 2026-12-06:
**1618 passed, 233 failed** (with `.env.example` values: 234 failed). Valora run in the same container:
2091 passed, 434 failed. **222 failures are common to both.** Cause not diagnosed. A rerun with the
clock moved back did not finish, so date dependence is **neither shown nor ruled out**. The container
may differ from the developers' environment.

Largest groups here: `tests/Feature/Modules` 78, `Reports` 24, `BillingClaimsAudit` 23.

**11 fail only in Serenity:**
| Test (file) | Note |
|---|---|
| admin cannot access super admin global settings (`Authentication/UnauthorizedAccessTest`) | Access group |
| admin cannot access super admin global settings page (`Modules/SettingsModuleTest`) | Access group |
| admin cannot manage locations (`Production/PlatformAdminTest`) | Access group |
| non super administrator cannot update global settings (`Settings/GlobalSettingsBackendTest`) | Access group |
| non super admin cannot test integrations (`Settings/GlobalSettingsIntegrationTestTest`) | Access group |
| forbidden routes render branded 403 page (`Settings/SettingsHomeAndErrorsTest`) | Access group |
| completed wellness call without concern verifies the month compliance form (`Automation/MonthlyAutomationTest`) | not investigated |
| send for signature sets awaiting status (`Modules/DashboardModulesIntegrationTest`) | not investigated |
| remote esign link signs and locks the form (same file) | not investigated |
| staff id photo agent page loads with run and history tabs (`Settings/IdPhotoAgentSettingsTest`) | not investigated |
| clients index payload includes ssn last4 next to pending clients (`StaffFeedback/ClientStaffFeedbackResolutionTest`) | not investigated |

Access group: `SettingsMenu::isOwner()` treats the `Administrator` role as Owner, while these tests
expect it to be refused. The same routes and `isOwner` exist in Valora, where at least three of these
tests passed in the full run; **why they differ was not found**. Ask the owner what the rule should be,
then fix code or tests.

## 9. Known problems, in priority order
1. **Safety switches in the docs do not exist in code [verified].** `HHA_LIVE_SYNC` and
   `BILLING_MONTHLY_AUTOMATION_ENABLED` are mentioned in `CLIENT_REQUIREMENTS.md` /
   `PRODUCTION_RELEASE_RUNBOOK.md`; no code reads them. The HHA sync is gated by attestation status
   and credentials, and attestation is approved. Add real switches before enabling the scheduler.
2. **HHAeXchange confirmation tests still to run** (section 6).
3. **233 failing tests** (section 8; not rerun after the 2026-12-09 view changes).
4. **Other agencies' names in code that people see [verified]** — Appendix A.
5. **Deployment path unconfirmed** (section 3).
6. **Repository was public** (checked with `gh repo view`) and its documents contain operational
   details about servers and agencies. Recommend making it private, then rotating anything that was
   ever committed or pasted.
7. [DEPLOYMENT_RELEASE.md](DEPLOYMENT_RELEASE.md) mentions a previously tracked SSH private key and
   old releases that zipped the whole folder. Revoke the key and check the server for stray files.
8. Files under `public/` that look like leftovers (`check.php`, `test.txt`, `test_deploy.txt`,
   `_postman_import/`, `_client_demo/`, `velora-*.css`) — review before keeping them web-reachable.
9. `resources/invoices/msa1904/msa1904_valora.pdf` takes precedence over the standard state form when
   present. Open it and confirm it carries nothing of Valora's.
10. Local demo seed data contains historical example agency/provider values. Never use it on a real
    integration.
11. `billing-claims-audit/classic` returns a 500 (`Undefined array key "submitted"`,
    `pages/billing-claims-audit/index.blade.php`). Found 2026-12-09, not fixed.
12. Below 1024px wide the open sidebar covers the page content. Some text on pink tabs/badges is low-contrast.
13. Passwords for several accounts were shared in chat messages. Advise changing them and using two-step login.

## 10. Scheduler
`routes/console.php` has **25** schedule entries **[verified count]** (Phase 4 plan says 18). The server
needs a cron or worker for them; which are approved to run is a **pending client decision**.

| Can affect the outside world | Entries |
|---|---|
| HHAeXchange | `hha:sync-evv` (hourly) |
| Claims and payments | `GenerateMonthlyClaimsJob` (1st), `billing:sync-payments` (hourly), `billing:status-followups` |
| Texts, email, calls, faxes | `appointments:send-reminders`, `evv:reminders` (twice daily), `wellness:place-monthly-calls`, `livein:followups`, `intake:refax-medical-needs`, `reports:run-scheduled`, `data-exploration:email-scheduled-views`, `tasks:remind-overdue`, `background-checks:reminders`, `inbox:sync` |
| Inbound / internal | the two `communications:sync-inbound` polls, `ringcentral:subscribe`, `evv:monitor`, `evv:suggest-fixes`, `forms:generate-drafts`, `exemptions:monitor-expiry`, `background-checks:run-batch`, `appointments:generate-wellness`, `eligibility:monthly-recheck` |

The grouping is from command names and comments; check each command before enabling it.

## 11. Waiting on the client **[docs]**
HHAeXchange production credentials and go-live date · production payer and procedure codes · Claim.MD
approval, payer IDs, enrollment · which scheduled jobs may run · official mailbox, phone, fax, address,
signature · RingCentral numbers · e-sign choice · Drive source folders and reviewer · payroll mapping ·
portal logins and reviewer · backup owner. Full list: [CLIENT_REQUIREMENTS.md](CLIENT_REQUIREMENTS.md).

## 12. Recommended order of work
1. HHAeXchange: credentials → Test connection.
2. Find out how code reaches the server (hPanel → Advanced → GIT, or file upload; there is no workflow in the repo).
   Back up the database and `.env`, then deploy the branch.
3. Run the HHAeXchange caregiver, visit and confirmation tests.
4. Add real off switches for HHA sync, monthly billing and outbound jobs — **before** any cron job is created.
5. Replace other agencies' names (Appendix A); take names from organization settings.
6. Decide the Administrator/Owner rule; fix the 11 Serenity-only failures, then the shared ones.
7. Connect services one at a time, supervised: Gmail → RingCentral → Claim.MD → Rippling → Retell → portal agents.

## Appendix A — old agency names to replace (file : line, on 2026-12-06)
| File | Lines |
|---|---|
| `app/Services/AppointmentReminderService.php` | 53 (SMS text) |
| `app/Services/Evv/EvvReminderService.php` | 342 (SMS text) |
| `app/Services/CaregiverActivationCodeService.php` | 107, 108 (email body and subject) |
| `app/Http/Middleware/SettingsGuard.php` | 130, 132 (owner email) |
| `app/Http/Controllers/AuthorizationController.php` | 307 |
| `app/Http/Controllers/ClientController.php` | 845 |
| `app/Http/Controllers/Communication/CommunicationController.php` | 261, 262 |
| `app/Http/Controllers/CalendarController.php` | 72 (calendar product ID) |
| `app/Services/Forms/FormPrefillService.php` | 35 |
| `app/Services/Intake/IntakeBoardService.php` | 928 |
| `app/Support/BillingRates.php` | 25 |
| `app/Support/FaxCoverSheet.php` | 53 |
| `app/Support/FormsLibrary.php` | 45 |
| `app/Support/LiveInExemptionEmailTemplate.php` | 69 |
| `app/Support/PriorAuthorizationRequestEmailTemplate.php` | 68 |
| `app/Support/ReassessmentEmailTemplate.php` | 70 |
| `app/Support/TimeTaskRequestEmailTemplate.php` | 68 |
| `resources/views/pages/billing-claims-audit/partials/dhs-document.blade.php` | 8 |
| `resources/views/pages/billing-claims-audit/partials/mich-document.blade.php` | 8 |
| `resources/views/pages/communications/inbox.blade.php` | 366 |
| `resources/views/pages/forms/pdf.blade.php` | 2, 13, 131 |
| `resources/views/pages/inbox/index.blade.php` | 678 |
| `resources/views/pages/inbox/messages.blade.php` | 565 |
| `resources/views/pages/payroll/desk.blade.php` | 509, 516, 577, 578 |

This list comes from a pattern search and includes some comments or fallbacks; it is not guaranteed
complete. "Valora" also appears in many internal comments and identifiers; legacy provider codes and
webhook identifiers are kept on purpose for compatibility (Phase 3 decision).
