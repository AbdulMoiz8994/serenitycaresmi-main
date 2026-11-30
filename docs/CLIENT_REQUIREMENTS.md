# Client requirements and go-live dependencies

Updated: 2026-11-28 (Asia/Karachi). Do not put passwords, tokens, private keys or member data in this document or chat. Configure secrets directly in the approved server environment/vault.

## Confirmed by client / already in place

- Production agency brand: **Serenity Cares LLC**.
- Stack stays **Laravel/Blade**. Next.js migration is **cancelled** — not in scope.
- Hosting is live; **`master` is deployed**; production **DB already exists**.
- HHAX office NPI: **`1679459770`**.
- Michigan third-party EVV attestation: **Approved** (received 2026-07-16).
- HHAX Implementation IP allowlisting: **done** (client side).
- QA payer pack uses **MI73** for dummy EDI (real production payer still needs confirmation below).

## Still pending from client (hosting/DB already done — skip those)

| Priority | Required input or action | What it unlocks |
| --- | --- | --- |
| High | HHAX **production** API credentials (client ID / secret / base URL) + agreed EVV go-live date | Turn on live HHAX sync (`HHA_LIVE_SYNC`) |
| High | Confirm **production** payer: MI73 (Home Health) vs MI74 (Home Help), contracted procedure codes, authorization rules | Correct visit/billing mapping (not just QA dummy) |
| High | Claim.MD account approval, real payer IDs, 837P / 835 ERA enrollment | Live eligibility, claims, payment status |
| High | Confirm which scheduled jobs / automation may run in production (reminders, HHA sync, billing, etc.) | Safe cron + queue without accidental sends/filings |
| Medium | Official Serenity mailbox, public phone/fax, email signature, physical address; RingCentral numbers/webhooks if used | Correct outbound identity |
| Medium | E-sign choice: native in-app vs DocuSign (+ DocuSign credentials if chosen) | Signing workflow for production |
| Medium | Google Drive source folders + named staff reviewer for document migration sign-off | Document/photo reconciliation |
| Medium | Payroll system/account mapping + approved reconciliation owner | Payroll verification |
| Medium | Compass/CHAMPS/ICHAT access + named human reviewer for supervised portal agents | Portal-agent go-live |
| Medium | Backup/restore owner confirmation (DB already exists; who owns dumps/restore) | Ops ownership clarity |

## Handling boundaries

Existing production `.env` and `APP_KEY` stay on the server. To restore real encrypted data into an authorized environment, preserve the original key and files as well as the DB. Never rotate the application key as routine setup on an existing database.

No development step needs production credentials to be pasted here. Pending third-party onboarding is an external acceptance dependency, not evidence that local code work must stop.
