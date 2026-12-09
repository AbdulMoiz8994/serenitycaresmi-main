# Serenity Cares — engineering handoff

Last updated: **2026-12-09**. When this file and the code disagree, the code wins; fix this file.
Background: [PROJECT_STORY.md](PROJECT_STORY.md). History: [sessions/README.md](sessions/README.md).

Evidence labels used below: **[verified]** checked in code or by running it on 2026-12-06 ·
**[docs]** stated in a repository document, not re-checked · **[unknown]** nobody has confirmed it.

## 1. What this is
A back-office EMR + CRM for **Serenity Cares LLC**, a home-care agency: clients, caregivers,
authorizations, compliance, scheduling and visits, EVV, billing and claims, payroll, communications,
documents and e-signature, staff and AI agents. A mobile API (Sanctum + Reverb) serves a caregiver app.

- **Stack:** Laravel 12, PHP 8.2+, Blade, Tailwind CSS 4, Alpine.js, Vite. MySQL in production,
  SQLite for local/tests. A Next.js migration was **cancelled** by the client.
- **Hosting:** Hostinger. **[docs]** as of Nov 28 the site is live, `master` is deployed and the
  production database exists. None of this was checked on the server.
- **Domain in docs:** `app.serenitycaresmi.com` **[docs]**.

## 2. Current state (newest first)
- **2026-12-09, dark mode (not deployed):** fixed with a generated dark stylesheet (see CLAUDE.md "Dark mode").
  Not checked: most pop-ups and dropdowns, mobile widths, other roles. Found, not fixed: `billing-claims-audit/classic`
  returns a 500 (`Undefined array key "submitted"`).

### 2026-12-09 — server access, HHAeXchange settings checked, UI fixes
- **[verified]** SSH works (details in hPanel → Advanced → SSH Access). App folder:
  `~/domains/serenitycaresmi.com/public_html/app`. The app is the `app.` subdomain; the apex domain is a separate WordPress site.
- **[verified]** Server HHAeXchange: implementation URL, attestation approved, office NPI set, **client ID and secret missing**.
  `crontab -l` shows no crontab (hPanel → Cron Jobs not yet checked).
- **[screenshot]** RingCentral shows Connected 5/5 on the live app. Confirm the sender number is Serenity's own; reminder
  texts still carry another agency's name (Appendix A), so do not send them yet.
- Fixed locally, **not deployed**: Test connection hover, sidebar expand button, clipped account menu.
  Deploying needs `npm run build`, the new `public/build`, theme CSS and views, then `php artisan view:clear`.

### 2026-12-08 — account logins received, HHAeXchange testing unblocked
- The owner has **dashboard logins** (app, Hostinger, Retell, ICHAT, Rippling, CHAMPS/MiLogin, RingCentral) in a
  local, git-ignored `secret.md`. These are not API keys; values are never copied into the repository.
- **[client file]** HHAeXchange reports the IP addresses are whitelisted and testing may proceed.
- **[verified]** `app.serenitycaresmi.com` and the apex domain did **not** connect from this laptop (the app host also
  failed from a second fetch service). Cause unknown; confirm in a browser and in Hostinger.
- Still not received: HHAeXchange client ID/secret, RingCentral app credentials/JWT, Google Workspace, Claim.MD.

### 2026-12-06 — review, one HHAeXchange fix, documentation
- **[verified]** Ported from Valora: caregiver city/state/ZIP are now sent to HHAeXchange from the
  chart columns (`app/Services/HHA/HHASyncService.php`). HHA tests: **46 passed** (faked HTTP only).
- **[verified]** Full Unit + Feature run in Docker (PHP 8.3, SQLite): **1618 passed, 233 failed**.
  See section 8. **The project should not be called stable yet.**
- New: `CLAUDE.md`, `PROJECT_STORY.md`, this handoff, session note.
- Branch `codex/serenity-handoff`; not merged into `master`, nothing deployed.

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
  Hostinger shared hosting. **Confirm which the real server is.**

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

### No PHP on the machine? Test in Docker (what was done on 2026-12-06)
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
`hha:configure-mi-qa`, `hha:phase1-test <scenario>`, `hha:sync-evv`.

**Settings:** vault entry `hha`, or `HHA_*` in `.env` (names in `.env.example`). Serenity's tax ID,
office NPI and payer are recorded in `HHA_EVV_PHASE1.md`; confirm the vault matches.

| Phase 1 scenario | Status **[docs]** |
|---|---|
| 1-001 authenticate, 2-001 / 3-001 caregiver create/update | Passed |
| 4-001 / 5-001 / 6-001 visit submissions accepted | Passed |
| 4-002 / 5-002 confirmation (EVVMSID) | Was blocked by missing office NPI; NPI since confirmed; **rerun needed** |
| 7-001 / 8-001 edit and delete | Need an EVVMSID first |
| 9-001 / 10-001 negative tests | Passed |
| Michigan attestation | Approved (received 2026-07-16) |
| IP allowlisting (Implementation) | Done, client side (Nov 28) |

**Next steps**
1. Deploy the state/ZIP fix.
2. On the server: `php artisan hha:phase1-test 1-001`, then caregiver, visit and confirmation scenarios.
3. Send HHAeXchange sign-off results; request **production** credentials and a go-live date.
4. Confirm the production payer: MI73 (Home Health, `G0151:TS:0420`) or MI74 (Home Help, `T1019:CG`).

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
connection was tested on 2026-12-06.

| Service | Purpose | Settings | State and what is needed |
|---|---|---|---|
| **RingCentral** | SMS, fax, voicemail, calls | `RINGCENTRAL_*`, vault `ringcentral`, `COMMUNICATIONS_WEBHOOK_SECRET`, `COMMUNICATION_SMS_DRIVER` / `FAX_DRIVER` (default `fake`) | Code present. Need Serenity app, JWT, number, webhook secret, 10DLC approval for texting. Setup: [RINGCENTRAL_INBOX.md](RINGCENTRAL_INBOX.md). Webhook `POST /api/webhooks/ringcentral`. |
| **Google Workspace** (Gmail; probably what was dictated as "jams" — confirm) | Mail in and out | `GOOGLE_WORKSPACE_*`, vault `google_workspace`, `INBOX_*` flags | Code present. Need Serenity mailbox and OAuth credentials. |
| **Rippling** | Payroll | `RIPPLING_API_TOKEN`, vault `rippling` | Connection test only; **payroll batch sync is not built**. [RIPPLING_SETUP.md](RIPPLING_SETUP.md) |
| **AccountantsWorld** | Old payroll | `ACCOUNTANTSWORLD_*` | Legacy code. Client said not to use it for Serenity. |
| **Retell AI** | Wellness / AI secretary calls | `RETELL_*` | Code present. Need API key, agent, number, webhook secret. [RETELL_SETUP.md](RETELL_SETUP.md) |
| **Claim.MD** | Eligibility, 837P claims, ERA | vault `claimmd` | Code present. Need approved account, real payer IDs, enrollment. [ELIGIBILITY.md](ELIGIBILITY.md) |
| **Availity** | Claims | `AVAILITY_*`, vault `availity` | Code present; credentials/payer unconfirmed. |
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
3. **233 failing tests** (section 8).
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
1. Add real off switches for HHA sync, monthly billing and outbound jobs, with tests.
2. Replace other agencies' names (Appendix A); take names from organization settings.
3. Decide the Administrator/Owner rule; fix the 11 Serenity-only failures, then the shared ones.
4. Confirm the Hostinger server: layout, path, `.env`, database, backups, queue, cron, deploy method.
5. Deploy; finish HHAeXchange Phase 1; get production access.
6. Connect services one at a time, supervised: Gmail → RingCentral → Claim.MD → Rippling → Retell →
   portal agents.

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
