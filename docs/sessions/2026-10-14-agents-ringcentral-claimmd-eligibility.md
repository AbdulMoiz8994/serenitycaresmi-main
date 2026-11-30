# 2026-10-11 → 2026-10-14 — RingCentral live + history, Claim.MD connected, Eligibility page, AI-agent status (DAAA / ICHAT / CHAMPS)

> Written for: the next developer / Claude chat. **No secrets, no caregiver/client names, no PHI.** **verified** = a test or a server/browser check ran; **assumed** = reasoned from code or what someone said, not confirmed on the real system.
> One long chat (continues [`2026-10-11-ringcentral-and-ai-agents-port.md`](2026-10-11-ringcentral-and-ai-agents-port.md) and [`2026-10-11-valora-primary-and-handoff.md`](2026-10-11-valora-primary-and-handoff.md)). The standing status of every agent is in [`../AGENTS_STATUS.md`](../AGENTS_STATUS.md).

## 1. Goal and outcome
Umair's goal: finish **RingCentral** and the **AI agents** (DAAA Compass, CHAMPS, ICHAT) in Valora (the production app, `main`), each workstream on its own branch, PR into `main`, Umair merges. Chat / Reverb stays on BeydounTech (not moved).

| Thread | Outcome |
|---|---|
| RingCentral inbox (texts, missed calls, voicemail, fax, webhook) | **Live and receiving** (verified in the browser: real texts and voicemail from the office number). PRs #1, #4, #5 merged. |
| RingCentral history + date filter | **Built, merged, backfill run** (verified on the server). |
| Claim.MD (clearinghouse) | **Connected** (Test connection green). No claim has been sent yet. Payer IDs are still placeholders. |
| Eligibility page (every client at once, via Claim.MD) | **Built and merged** (PRs #8–#10). **First live check failed** because payer IDs are `DEMO-…` placeholders — waiting on real IDs. |
| AI-agent software API (`/api/software/v1`) | **Ported and merged** (PR #2). Box **not** switched over, **not** running — blocked on the client (push access + Compass login). |
| ICHAT agent | **Not built.** Decisions taken (§3), client answers received (§6). |
| CHAMPS agents | Code ready in patches; **not run**. Needs MiLogin logins on the charts + push access. |
| Claim.MD AI agent | **Not needed** — Valora's own billing code talks to Claim.MD. |

## 2. What we did (with proof)

### 2.1 Server facts learned and set (all via Umair's SSH; Claude never logged in)
- Valora lives in **`/home/beydswaw/valoracares.com`** on the shared cPanel host (BeydounTech is `/home/beydswaw/www`). It is a **zip deploy, not a git checkout** (`git log` fails there). Login command: see the BeydounTech/README standing rules (`ssh -i ~/.ssh/id_rsa_beyotech_new -p 21098 beydswaw@162.0.229.134`, then `cd /home/beydswaw/valoracares.com`).
- **verified (Oct 11):** the cPanel crontab only ran `schedule:run` + `queue:work` for the **BeydounTech** folder. **Valora had no scheduler and no queue worker** (logs and last communication both stopped Oct 8; `QUEUE_CONNECTION=database`; only Reverb was running). A plain `schedule:run` for Valora was **deliberately not added**: Valora's schedule sends appointment/EVV reminders, runs billing, background-check and HHA jobs that had never run on a timer.
- **Crontab now (verified, 8 lines):** `MAILTO`, `SHELL`, three BeydounTech lines (`schedule:run`, `queue:work`, `reverb_watchdog.sh`, every 5 min) **plus three narrow Valora lines**: `queue:work --stop-when-empty --tries=3` every minute, `communications:sync-inbound --ringcentral` every 5 min, `ringcentral:subscribe` daily 04:00. A copy of the full file is at `~/crontab-full.txt` on the server.
- **Incident (lesson):** appending cron lines one by one with `(crontab -l; echo …) | crontab -` **wiped** the existing crontab (including BeydounTech's three lines) and our own first line. Restored by writing the **whole** file with one `printf … > ~/crontab-full.txt` then `crontab ~/crontab-full.txt`. **Never append to the crontab line by line; always write the full file.** Reverb survived.
- **`.env` (Valora, production):** `APP_URL` switched to **https://www.valoracares.com** (RingCentral rejects http webhooks); `COMMUNICATION_SMS_DRIVER` and `COMMUNICATION_FAX_DRIVER` = `ringcentral`, email = `google`; `COMMUNICATIONS_WEBHOOK_SECRET` was **already set** — a duplicate line was added by mistake and removed (keep exactly one; the original was kept). After any `.env` edit run `php artisan optimize:clear && php artisan optimize`.
- **Production `.env` review (Oct 14, from a pasted copy; values hidden when read):** `TWO_FACTOR_ENFORCED` is **not set on the server** (default = on; the `true` line Umair saw is only in his *local* `.env`, which he set to `false` for local development); `TWO_FACTOR_EXEMPT_EMAILS` has **one** address at a `vc.com` domain (not Umair's, not admin@beydountech.com) — **an account exempt from 2FA on production; check who it is and whether it is still needed**; **`INBOX_LIVE_SEND=true`, `INBOX_EMAIL_LIVE=true`, `INBOX_GMAIL_WRITE=true`** (replies on Messages/Inbox **really send** texts/emails/faxes and write label/read/star changes back to Gmail — there is no "test mode" safety net); `SESSION_SECURE_COOKIE=true`, `AVAILITY_ENV=demo`, `WORKFLOW_QUEUES_DEMO=false`, `COMMUNICATIONS_AI_DRIVER=local`, `MAIL_MAILER=gmail`.
- **Hardening done on the server (verified by `grep` on the live `.env`):** `APP_DEBUG=true → false` and `LOG_LEVEL=debug → warning`, then `optimize:clear && optimize`. Errors now show a plain "Server Error" page; details are in `storage/logs/laravel-YYYY-MM-DD.log` (`tail -n 50 storage/logs/laravel-$(date +%Y-%m-%d).log`).
- The local copy `.env.production` (git-ignored, in the project folder) holds the full production secrets in plain text — delete it; rotate anything in it if it ever left the machine. The public website does **not** serve `CLAUDE.md`, `docs/`, `deploy.sh` (404) or `.env`, `.git` (403) — verified by `curl` on Oct 14.
- Migrations from PR #2 ran on deploy (batch 5: `agent_actions`, review columns, CHAMPS application fields) — verified with `migrate:status`.
- The local `.env` (Windows) once contained a malformed `printf 'SOFTWARE_API_URL…` line that breaks Laravel's parser (possibly a pasted token). Run tests with `APP_ENV=testing` (uses `.env.testing`).

### 2.2 RingCentral (docs: [`../RINGCENTRAL_INBOX.md`](../RINGCENTRAL_INBOX.md))
- **PR #1** (port of BeydounTech #91): missed-call detection, voicemail audio/transcript and fax PDFs downloaded (host-restricted `downloadContent`), reply by text, `ringcentral:subscribe`, webhook with RingCentral's `Verification-Token`, 5-minute poll as safety net. **19 tests** (RingCentral mocked).
- **verified live:** vault **Test connection 5/5 green** (OAuth for the office extension, SMS sender number, SMS and Fax permission). Subscription created Oct 11 → `https://www.valoracares.com/api/webhooks/ringcentral`, **expires 2026-10-18**, renewed by the 04:00 cron. Real inbound texts and voicemails appeared on **Messages** (Text messages and Calls tabs).
- Where staff see things: **Messages** (`/communications/messages`) tabs *Caregiver app / Text messages / Calls*; faxes in **Inbox → Fax**; detail page `/communications/{id}` has the player and the **Reply by text** box. The Messages screen's own Send is gated by `INBOX_LIVE_SEND` (default off → "Test mode: saved, not sent"); the detail-page reply uses `COMMUNICATION_SMS_DRIVER` (live).
- **Found:** the old code stamped every import with the import time (all texts showed "12:00 PM"). **PR #4** keeps RingCentral's own time, adds the **When** date filter (+ an **All** status tab) on Messages, and `communications:backfill-ringcentral --since=YYYY-MM-DD [--until --dry-run --repair-times --with-content --pause]`. History older than `INBOX_HISTORY_DAYS` (default 7) is filed as **Addressed**, makes no tasks/urgent flags, no outside AI calls. **PR #5** fixed the call log stopping after page 1.
- **verified (Oct 11):** dry run since 2026-08-01 found 1,891 texts/voicemail/fax (1,859 new) and 100 calls; the real run imported **1,859 + 52** (29 calls skipped by design: voicemail calls come from the message store); a second run imported 0 (idempotent).
- **Not done / assumed:** after PR #5 merged, **re-run `communications:backfill-ringcentral --since=2026-08-01` once** to pick up older calls (not confirmed run). How far back RingCentral keeps data is plan-dependent (not checked). Messages only builds conversations from the last **180 days** (texts) / **365 days** (calls) — older imports exist but do not show unless those windows are extended.

### 2.3 Claim.MD and billing
- The Claim.MD **AccountKey** is saved in Credential Vault → Claim.MD (key fields are write-only: a blank box after reload is normal; the placeholder says "Leave blank to keep current" when a key exists). The key shown in Claim.MD is generated once; deleting it invalidates the old one. The earlier key was pasted in chats and should be rotated.
- The card said "NOT CONFIGURED" because no connection test existed. **PR #7** added a read-only **Test connection** (asks Claim.MD for its response list; never shows the key). **verified live: "Connected, 2/2 checks passed"**.
- **PR #10** also fixed *Settings → Billing & Claims → Submission channels*: the MICH row said "Availity — not configured"; it now reads **MICH / ICO 837P · Claim.MD** (Availity kept as "older bills only"); the combined "Test all billing connections" checks Claim.MD. DHS email channel (Gmail) is Connected. **Sigma Portal · RPA** stays Not configured (needs a Sigma portal login in the vault; only matters if the client wants an agent to post to the portal — payments arrive through **Import Sigma report**).
- How billing sends (code, co-dev's): MICH/ICO → 837P via Claim.MD; DHS → Home Help invoice emailed to the ASW (+ Sigma); DAAA → Compass. Claim.MD also pulls claim status and ERA (EOB) payments (`billing:sync-payments`, **needs the scheduler — not running**).
- **Billing board (Oct 11 screenshot):** Ready to send 0 · Rejected 4 ($8,693) · Not billed 37 (for Sep 2026) · Awaiting payment 342 ($489,931, mostly old carried-over bills) · Paid 1,717 · 109 payments couldn't be matched. **Do not click "Generate & submit"** to test: it builds and sends the whole period (DHS emails to real ASWs, MICH to Claim.MD). The only single-claim action is **Resubmit** on a Rejected MICH/ICO bill, or **Submit to Claim.MD** on a Ready bill. Claim.MD itself has "Require approval before transmit" ticked, so nothing leaves without a person approving it there.
- **Payer IDs are placeholders** (`DEMO-MOLINA` etc.; set in *Settings → Billing rates → MICH rates → Payer ID*). The same IDs feed 837P claims, so **no claim should be sent until real ones are entered.**

### 2.4 Eligibility page ([`../ELIGIBILITY.md`](../ELIGIBILITY.md))
- Client request (Oct 12): a universal eligibility page, verified through Claim.MD. The existing chart "Verify eligibility" and the monthly re-check used **Stedi** (still the fallback).
- **PR #8**: menu **Eligibility** (`/eligibility`): every active client — Verified / Coverage issue / Couldn't verify / Not checked / No payer on file; tabs, program filter, search; **Check now** and **Check all** (queued 20 at a time, 30 s apart). `ClaimMdEligibilityService` (270/271, payer = the client's MCO payer ID), results stored on the chart + coverage log ("Claim.MD eligibility"). An unreadable reply is an error, **never "active"**. `eligibility:claimmd-probe <client id> [--show --save]` runs one real check and prints the fields sent and reply field names. **PR #9**: real Claim.MD error text (error lists with field names). **PR #10**: **DHS clients are paid by MDHHS through Sigma** (client's words) → shown as "DHS · paid via Sigma", excluded from checks; the ICO filter fixed (uses `program_display`).
- **verified live (client id 2, Molina):** payer ID was `DEMO-MOLINA`; request fields sent: names, DOB, payer, relationship, date of service, agency NPI and tax ID (no member number — that chart has none); Claim.MD replied with an `error`. **Assumed cause: the placeholder payer ID.** The real reply shape and required fields are still unconfirmed.
- Client "believes" Claim.MD eligibility is enabled (not confirmed).

### 2.5 AI agents — software API in Valora (details: [`../AGENTS_STATUS.md`](../AGENTS_STATUS.md), [`../AGENTS_CUTOVER.md`](../AGENTS_CUTOVER.md), [`../SOFTWARE_API.md`](../SOFTWARE_API.md))
- **PR #2** ported BeydounTech's software API, mounted at **`/api/software/v1`** (not `/api/agent/v1`, which is the co-dev's Staff & AI Agents runtime API — the BeydounTech catch-all `/{table}` would have shadowed `/me`, `/heartbeat`, `/activity`). **77 tests pass.** CHAMPS login is read from Valora's existing encrypted `milogin_password` (audited endpoint `GET /champs-login/{id}`, own token ability); the `champs_password` re-encrypt migration was **not** ported; BeydounTech's mobile caregiver-login provisioning was left out. Approval queue: **Staff & AI Agents → Agent activity**.
- A rebuilt package for the client's developer: `sshc-orchestrator-DAAA-update-valora.zip` (patch `use-software-api.patch` — byte-identical to what the developer already reviewed — + `APPLY_THIS.md` + the Valora-corrected setup guide). It sits in the project root, **git-excluded**. **PR #6** fixed the stale BeydounTech wording in the setup guide.
- The client's developer replied (twice) that they need **push access / the repo URL for `sshc-orchestrator`** and the two Compass secrets in AWS Secrets Manager (`sshc/runtime`, us-east-1). We have no access to that repo; the box's `GITHUB_TOKEN` is read-only. The repo URL can be read from the box: `sudo git -c safe.directory=/opt/sshc/repo -C /opt/sshc/repo remote get-url origin | sed 's#//[^@]*@#//#'`.
- **Not verified:** no token has been issued on Valora, the box still points at BeydounTech, nothing has run against any real portal.

### 2.6 CHAMPS data checks and a UI bug
- Caregiver **#45** (test candidate): CHAMPS Provider ID on file, status **Associated**, MiLogin ID/password not on file, **date of birth missing**. Another (Pending) caregiver: Provider ID on file, status **Pending**, DOB present, email blank, no MiLogin. Both CHAMPS Agent cards say "Needs credentials".
- **Bug:** *Apps & Access → CHAMPS Agent → Add MILogin credentials* was a link to the same page (nothing happened). **PR #11** makes it scroll to and open the **CHAMPS & Provider** editor (MILogin User ID + write-only password). Verified in the browser by Umair (it redirected to the editor).
- The Oct 7 WhatsApp voice note (transcribed with Whisper, partly garbled Urdu): each caregiver has their own MiLogin ID + password; a new caregiver gets theirs a couple of days after registering; the agent logs in with each one.

## 3. Decisions made (and why)
- **One branch per workstream, all inside `d:\work\valoracares`** (no sibling folders / worktrees) — Umair's instruction; PRs into `main`; Umair merges.
- **Software API under `/api/software/v1`** (route collision). **Read the CHAMPS login from `milogin_password`**; no data-rewriting migration (migrations only add).
- **Narrow cron for Valora, not `schedule:run`** (see §2.1).
- **Claim.MD needs no agent**: the app sends/pulls through Claim.MD itself; it only needed the AccountKey.
- **DHS = Sigma, not Claim.MD** (client). Eligibility page: DHS shown as paid via Sigma, no check.
- **ICHAT (client answers, Oct 12):** reports expire after about **one year**; renew if the caregiver is still active. The agent logs in after a **person completes the 2FA/MiLogin step manually** (the login lasts about a year, then a person repeats it). Payment is the **business card**. Design: the agent finds renewals due (~30 days before expiry, still active), fills each search up to Submit, pings Slack "N ready — needs one checkout"; **a person does one checkout per batch** (tick "I'm not a robot" + Pay); the agent then downloads reports and files them on the chart. The client's card number is **never stored in Valora or an agent**; if the client insists the agent pays it needs a separate limited card kept only in AWS and a per-payment person approval.

## 4. What we decided NOT to do (do not re-propose without a reason)
- ❌ **A CAPTCHA-solver integration for ICHAT.** The client offered a solver API key and Umair asked for it (twice, explicitly dismissing legal concerns). **Claude declined**: the robot check is the state's security control on a criminal-records system; building a way past it is not something to build, whoever approves. Offered instead: person ticks it once per batch; the client can ask Michigan State Police whether ICHAT offers an approved bulk/billed account (unknown). If this comes up again, the answer stays no.
- ❌ **Turning off 2FA on the production Owner login (`admin@beydountech.com`, staff #2).** Umair asked to set `TWO_FACTOR_ENFORCED=false` on the server to avoid asking the client for codes. **Claude declined to give those steps**: the UI toggle is locked on purpose ("Always on for the Owner"); the env switch is documented dev-only and would disable 2FA for *everyone*; `TWO_FACTOR_EXEMPT_EMAILS` exempts one address but still weakens a full-access account holding SSNs. Offered: **Reset authenticator** (staff page → Account actions), scan the QR into your own authenticator app (only if you are the person who signs in as that account; otherwise ask the client first); use the **local** copy for development (`TWO_FACTOR_ENFORCED=false` in the local `.env` is fine). Earlier BeydounTech history: a temporary prod exemption was added and later **removed** deliberately.
- ❌ Add Valora's full scheduler without an explicit go-ahead; move Reverb/chat off BeydounTech now; auto-submit CHAMPS (Step 13); build a Claim.MD *agent*; store full SSNs (still the open decision below); merge PRs from Claude.
- ❌ Click "Generate & submit" on the billing board as a test; send any claim while payer IDs are `DEMO-…`.
- ❌ Use `git stash`/junction `vendor` tricks or sibling worktrees (see §9).

## 5. Limitations and risks
- **Nothing has run against the real Claim.MD eligibility, CHAMPS, ICHAT or Compass.** Eligibility parsing and request fields are best-effort until a probe succeeds with a real payer ID.
- **Payer IDs are placeholders** → eligibility and any 837P would fail. DHS has no payer by design.
- **No Valora scheduler:** claim-status/ERA sync (`billing:sync-payments`), monthly claim generation, reminders, EVV jobs, `eligibility:monthly-recheck` do **not** run by timer. Decide separately (narrow billing-only cron vs full scheduler) with the client.
- Webhook subscription **expires 2026-10-18**; the daily 04:00 cron renews it — check `php artisan ringcentral:subscribe --status` after that date.
- **`INBOX_LIVE_SEND=true` on production (confirmed Oct 14):** the Messages screen's *Send* really transmits — never reply to real caregivers/clients while testing; use your own number.
- Pre-existing failing tests (identical on clean `main`, verified side by side each time): e.g. 25 in the Communication/Settings suites, ~69 in billing/settings, 36 in caregiver/CHAMPS, 68 in client/menu/authorization. Always compare to `main` before blaming a change.
- A parallel co-dev stream merges into `main` (Drive/migration/clients-sync, PR #12 etc.); expect conflicts in `routes/web.php` and Messages/Inbox views.
- **Secrets exposed in chats/screenshots/files — rotate:** RingCentral client secret + JWT (given in two local files `docs/rc-credentials.json`, `docs/secret.md`, **git-excluded via `.git/info/exclude`, delete them once the vault is loaded**), the Claim.MD AccountKey (generated Oct 4, shared before), ICHAT and Claim.MD passwords from earlier chats, an old Sanctum token, the AWS `dev` key. A screenshot with an unmasked SSN was shared in chat — mask before sharing.
- Whisper transcription of the voice note is approximate.

## 6. Waiting on the client / other people (and the message as sent)
**Sent as one WhatsApp message (Oct 13):**
1. **Payer IDs** — real Claim.MD payer IDs for Molina, Humana, Aetna Better Health, UnitedHealthcare and any others, typed in *Settings → Billing rates → Payer ID* (found in Claim.MD's Payer List, or from their billing person).
2. **DAAA** — add the developer as a collaborator (Write) on `sshc-orchestrator`; add `COMPASS_USER` / `COMPASS_PASS` (a separate Compass login for the agent) in AWS Secrets Manager `sshc/runtime` — never in chat.
3. **CHAMPS** — the caregiver's own MiLogin User ID + password typed into *CHAMPS & Provider → Edit* (if forgotten, they reset it on the MiLogin site); first test = the Pending caregiver, then caregiver #45. Client said they "will provide the number" (which number — first test caregiver or SSN — was not specified).
4. **ICHAT** — no captcha solver; one person does one checkout per batch; save the business card on the state's payment page if allowed; (open) does the state offer a billed/bulk account?
5. **DHS** — confirm no insurance check is needed (paid via Sigma). Client already said yes.
**Still open:** CHAMPS Step 12 checklist answers + office hours (Closed or times); **full SSN source** (encrypted field yes/no — the app keeps last 4 only); who can push to `sshc-orchestrator` / add AWS secrets; Claim.MD eligibility enabled? (client "believes" yes); does the client want Sigma portal **posting** (needs a Sigma portal login) or only the report import?

## 7. Branches, PRs, state of the world
| PR | What | State |
|---|---|---|
| #1 | RingCentral inbox | merged, live |
| #2 | AI-agent software API (`/api/software/v1`) | merged, deployed (migrations ran); **box not switched** |
| #3 | Handoff docs | merged |
| #4 | RingCentral history, date filter, backfill | merged; backfill run |
| #5 | Backfill follows the call log past page 1 | merged; **re-run backfill once** |
| #6 | DAAA guide points at Valora | merged |
| #7 | Claim.MD real Test connection | merged; Connected |
| #8, #9, #10 | Eligibility page; real error text; DHS via Sigma + Billing channels show Claim.MD | merged |
| #11 | Add MILogin credentials opens the editor | merged |
| (this PR) | Session record + AGENTS_STATUS + handoff entry | docs only |

## 8. Next steps (in order)
1. **Client** (nothing moves without these): push access to `sshc-orchestrator`; `COMPASS_USER/PASS` in AWS; real payer IDs; MiLogin logins for the two test caregivers; CHAMPS Step 12 answers; SSN decision; Claim.MD eligibility enabled.
2. **Umair (server, Claude gives the login command first):** re-run `communications:backfill-ringcentral --since=2026-08-01`; check `ringcentral:subscribe --status` after 2026-10-18; decide the billing cron.
3. **After real payer IDs:** `php artisan eligibility:claimmd-probe <client id>` on a MICH client that has a member ID → paste the output (it now shows Claim.MD's real error text) → adjust fields/parsing → then **Check all**. Then one controlled test claim (Resubmit a Rejected MICH bill or submit one Ready bill; approve it in Claim.MD) and watch status/ERA come back.
4. **Agents cutover** per [`../AGENTS_CUTOVER.md`](../AGENTS_CUTOVER.md): merge is done → on the Valora server issue the token (`php artisan agent-api:token --org=<id> --write`, capture without printing) → repoint `/etc/sshc/software-api.env` on the AWS box to `https://www.valoracares.com/api/software/v1` → supervised Compass run on one client → check **Agent activity**.
5. **Claude, once unblocked:** build the **ICHAT agent** (design in §3); supervised CHAMPS status check on the Pending caregiver then caregiver #45.
6. Later/optional: extend Messages windows beyond 180/365 days; scheduler decision; rotate exposed secrets; delete the two local credential files.

## 9. Mistakes and lessons
- Claude created **sibling git worktrees** — Umair wanted everything inside the one repo on branches. Removed; commit before switching branches; never `git stash`.
- A baseline test run through a **`vendor` junction** broke the container; give each checkout its own `vendor`. Always compare failures against clean `main` (same filter), never against memory.
- **Cron append wiped the crontab** (§2.1). **Re-running a command whose output said "1"** (secret already existed) added a duplicate `.env` line — read the check's output before the next command.
- `Http::fake()` stubs **accumulate** (first match wins) — use one fake with a sequence in tests; helper functions in Pest files cannot call `createClient`/`createUser` (protected) — use the models directly; `createEmployee` needs `position => 'Caregiver'` for the profile page to find it.
- Claude mixed up two caregivers in screenshots once (45 vs the Pending one) — IDs come from the profile URL, not memory.
- Bash heredocs with mixed quotes break; use the file tools. Foreground `sleep` is blocked; use the background + wait pattern.
- Guidance on "where to get the payer ID" was confusing for the client — it is the short insurer code in Claim.MD's Payer List (or from the billing person), typed into Settings → Billing rates.

## 10. Start prompt for the next chat
> Read `CLAUDE.md`, `docs/HANDOFF.md`, `docs/sessions/README.md`, this file and `docs/AGENTS_STATUS.md` (and `docs/AGENTS_CUTOVER.md`). All PRs #1–#11 are merged and live: RingCentral is receiving (with history + date filter), Claim.MD is connected (no claim sent yet; **payer IDs are still `DEMO-…`**), the Eligibility page exists (first live probe failed on the placeholder payer ID), the software API is deployed at `/api/software/v1` but the AWS agents box is **not** switched or running (waiting on the client: push access to `sshc-orchestrator`, Compass login in AWS Secrets Manager, MiLogin logins on two test caregivers, CHAMPS Step 12 answers, SSN decision). ICHAT agent is not built: design = agent prepares, a person does one checkout per batch; **do not build CAPTCHA solving or turn off production 2FA** (§4). Valora's server has only a narrow cron (queue worker + RingCentral sync + subscription renewal) — no full scheduler. One branch per workstream inside `d:\work\valoracares`, PRs into `main`, Umair merges; for any server step give Umair the SSH login command first, one command per block, never print secrets.
