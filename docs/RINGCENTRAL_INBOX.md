# RingCentral in the Communications screen — texts, missed calls, voicemail, fax

> No secrets in this file. Values are entered in **Global Settings → Credential Vault → RingCentral** or the server `.env`, never in git.

## What the staff see (Communications screen)
- Tabs **Missed calls** and **Voicemail** next to Calls / SMS / eFax. A call counts as missed if RingCentral reports it as Missed, No Answer, Rejected or Busy.
- **Voicemail** rows carry the transcript (when RingCentral produced one) and a player on the detail page.
- **Inbound fax** rows carry the fax as a PDF to open/download on the detail page.
- **Reply by text** box on the detail page of any inbound text, missed call or voicemail. It sends to the number the item came from (works for callers who are not in the directory), shows the whole text conversation with that number, and clears the item from "Need reply" once the text is actually delivered.

## How items arrive
1. **Instantly (webhook).** RingCentral calls `POST /api/webhooks/ringcentral` the moment a text, fax or voicemail lands, or a phone call changes state (a call ending triggers a call-log pull, which is where "Missed" is decided). The endpoint accepts RingCentral's `Verification-Token` header, which must equal `COMMUNICATIONS_WEBHOOK_SECRET`.
2. **Every 5 minutes (safety net).** `communications:sync-inbound --ringcentral` polls the message store and call log, so a missed webhook only delays an item. Everything is de-duplicated by RingCentral's id.
3. Webhook items are processed by the queue — on cPanel that is drained by cron, so allow up to about a minute.

## One-time setup (client + Umair)
**Client — RingCentral developer console (the app that owns the JWT):**
1. Permissions: enable **SMS, Fax, RingOut, ReadMessages, ReadCallLog, ReadPresence, ReadAccounts, WebhookSubscriptions** (plus **EditMessages** is NOT needed).
2. Generate a **new JWT** after changing permissions, and note the app's **Client Secret**.
3. Texting US numbers needs the **10DLC / A2P campaign** approved by RingCentral.

**Umair — Credential Vault:** save Client ID, Client Secret, JWT, server URL `https://platform.ringcentral.com`, and the sender number. Run **Test connection** (SMS and Fax rows should be green).

**Umair — server `.env`** (then `php artisan optimize:clear && php artisan optimize`):
```
COMMUNICATIONS_WEBHOOK_SECRET=<long random string, e.g. openssl rand -hex 32>
COMMUNICATION_SMS_DRIVER=ringcentral      # default is "fake": replies are logged but NOT sent
COMMUNICATION_FAX_DRIVER=ringcentral      # same for outbound fax
```
**Then create the subscription (one command, safe to repeat):**
```
php artisan ringcentral:subscribe
php artisan ringcentral:subscribe --status      # shows the active subscription
```
It is also scheduled daily at 04:00 (only when `COMMUNICATIONS_WEBHOOK_SECRET` is set) and renews the subscription instead of creating duplicates.

## Troubleshooting
| Symptom | Cause / fix |
|---|---|
| `ringcentral:subscribe` says it needs `WebhookSubscriptions` | Enable that permission on the RingCentral app, generate a new JWT, update the vault |
| "COMMUNICATIONS_WEBHOOK_SECRET is not set" | Set it in `.env` first (RingCentral echoes it back on every delivery so forged calls are rejected) |
| Reply says sent but nothing arrives | `COMMUNICATION_SMS_DRIVER` is still `fake`, or 10DLC not approved |
| Items appear only every ~5 min | Webhook not subscribed (run `ringcentral:subscribe --status`) — polling is covering |
| Webhook returns 403 | `Verification-Token` ≠ `COMMUNICATIONS_WEBHOOK_SECRET` (secret changed after subscribing → run `ringcentral:subscribe` again; if it renews, delete the old subscription in the RingCentral console and re-run) |
| Voicemail has no transcript | RingCentral did not transcribe it (plan/feature); the recording still plays |

## Code map
- `app/Services/Integrations/RingCentralClient.php` — `downloadContent()` (host-restricted), `listSubscriptions()`, `createWebhookSubscription()`, `renewSubscription()`
- `app/Console/Commands/RingCentralSubscribeCommand.php` — `ringcentral:subscribe`
- `app/Services/Communication/CommunicationInboundService.php` — missed-call outcome, voicemail/fax content download, presence trigger
- `app/Services/Communication/CommunicationSendService.php` — `replyToInbound()`
- `app/Http/Controllers/Communication/CommunicationController.php` — `show()` thread, `reply()`; route `communications.reply`
- `resources/views/pages/communications/show.blade.php`, `index.blade.php` — player, files, thread, reply box, tabs
- Tests: `tests/Feature/Communication/RingCentralInboxTest.php` (19 tests, RingCentral mocked with `Http::fake`)

## Not verified live
Everything above is covered by tests with RingCentral mocked. Nothing has been run against the real RingCentral account yet: the subscription call, real voicemail/fax downloads, and a real reply text still need one controlled check after the client enables the permissions.

## Valora specifics (ported from BeydounTech PR #91, 2026-10-11)
- **Where staff see it:** voicemail audio/transcript and missed calls appear in **Inbox → Calls** (a missed call shows as "Missed call", voicemail plays from the call card); inbound fax PDFs in **Inbox → Fax**; texts in **Messages**. The detail page `/communications/{id}` has the player, files, text thread and **Reply by text** box. The old tabbed Communications page is `/communications/classic`.
- **Code differences from BeydounTech:** `RingCentralClient::downloadContent()` is the host-restricted version and returns `['body','content_type']` (Fax download in `FaxService` was adapted); voicemail audio also sets `metadata.recording_url` so the Calls timeline can play it; `ConversationService::callNeedsFollowUp` treats `call_outcome = missed` as needing follow-up.
- **The server needs a scheduler and a queue worker for Valora.** As of 2026-10-11 the cPanel crontab only ran `schedule:run` / `queue:work` for the BeydounTech folder (`/home/beydswaw/www`). Webhook items are queued (`QUEUE_CONNECTION=database`), so without a worker they never appear. **Do not simply add `schedule:run`**: Valora's schedule also sends appointment/EVV reminders, runs billing and background-check jobs and the HHA sync — decide that separately. A narrow option is a cron that runs only `communications:sync-inbound --ringcentral` and `queue:work --stop-when-empty`.
- Scheduled here: `communications:sync-inbound --ringcentral` every 5 min, `--google` every 15 min, `ringcentral:subscribe` daily at 04:00 (only when `COMMUNICATIONS_WEBHOOK_SECRET` is set).
- Webhook URL must be https and public: `https://<valora domain>/api/webhooks/ringcentral` (the server `.env` has `APP_URL=http://…` — check the site redirects to https).
- Tests: `tests/Feature/Communication/RingCentralInboxTest.php` (19, RingCentral mocked). 25 other tests in the related suites fail identically on clean `main` (verified side by side) — not caused by this work.

## History (older texts, voicemail, faxes and missed calls)
- **Dates:** every RingCentral item now keeps the time RingCentral received it. (Before 2026-10-11 imports were stamped with the import time, so a text from last week showed "12:00 PM, 40 min ago".)
- **Messages screen:** a **When** filter (Today / Last 7 / 30 / 90 days / Older than 90 days / Pick dates) and an **All** status tab sit above the list. History is filed under **Addressed**; use **All** + a date range to browse it.
- **Import older items (one-off, safe to repeat — finished items are skipped):**
  ```
  php artisan communications:backfill-ringcentral --since=2026-08-01 --dry-run
  php artisan communications:backfill-ringcentral --since=2026-08-01
  ```
  `--until=` ends the range; `--repair-times` also fixes the date of items already imported with the import time; `--with-content` also downloads voicemail audio/transcripts and fax PDFs (many more requests — use per month); `--pause=` seconds between pages (default 2, RingCentral rate limits).
- **Quiet by design:** history makes no workflow tasks, no urgent flags, no outside AI calls, and nothing older than `INBOX_HISTORY_DAYS` (default 7) counts as work. A conversation first seen with only old texts/calls is filed as Addressed ("History").
- How far back RingCentral keeps data depends on the plan's retention; ask for a date older than that and the command simply finds nothing.
