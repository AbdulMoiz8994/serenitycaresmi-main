# HHAeXchange EVV Aggregator — Postman / Phase 1

Serenity (MI) third-party EVV aggregation into HHAX. App code already implements OAuth, caregiver/visit sync, vault UI, and `hha:phase1-test`. This doc is the ops checklist for QA → production.

## Isolation (do not break other systems)

| Concern | Guarantee |
|---------|-----------|
| Other vault integrations (Availity, CHAMPS, Sigma, …) | Untouched — only `hha` key is used |
| Live `hha:sync-evv` hourly job | Still blocked while vault `attestation_status=pending` |
| Phase 1 attestation | In-memory `approved` for that artisan process only; vault stays pending |
| Employee / client / org rows | Phase 1 may send payload overrides (e.g. zip); it does not rewrite other agencies’ data |
| Org profile (SSHC seed vs Serenity) | HHA tax/payer come from HHA config/vault (`393517913` / `MI73`), not by overwriting billing/NPI for other flows |

## Serenity MI QA pack (Oct 2026)

| Item | Value |
|------|--------|
| Provider | SERENITY IN HOME CARE LLC DBA SERENITY CARES LLC |
| Environment | Implementation (`https://implementation.hhaexchange.com`) |
| Scope | `write:aggregator` |
| Agency tax ID | `393517913` |
| Payer ID (dummy EDI) | `MI73` |
| Dummy Medicaid IDs | `911111111` … `955555555` (EDI PatDemV4 export) |
| Production credentials | Request from HHAX after Phase 1 sign-off (still N/A) |
| Office NPI | `1679459770` (Confirmed by HHAX Provider Integration on 2026-11-24) |
| Payer / procedure | Dummy EDI uses **MI73** (State of MI Home Health) → default procedure `G0151:TS:0420`. Home Help is **MI74** / `T1019:CG` |
| Attestation status | **Approved** — Received 2026-07-16 per HHAX Provider Integration confirmation |

Attestation: [Third Party EVV Attestation – MI](https://www.cognitoforms.com) (link in MI Business Requirements PDF). Pending attestation blocks **live** sync only — OAuth / Test 1-001 still works.

## Local configure

1. Put QA `client_id` / `client_secret` in `.env` (`HHA_CLIENT_ID`, `HHA_CLIENT_SECRET`) plus tax/payer:

```
HHA_ENVIRONMENT=implementation
HHA_CLIENT_ID=…
HHA_CLIENT_SECRET=…
HHA_SCOPE=write:aggregator
HHA_ATTESTATION_STATUS=approved
HHA_PROVIDER_TAX_ID=393517913
HHA_PAYER_ID=MI73
HHA_OFFICE_NPI=1679459770
```

2. Push env into the credential vault. `--seed-patients` runs `db:seed` and is for **local/test databases only**; on a live server use `hha:phase1-prepare` (below) instead:

```bash
php artisan hha:configure-mi-qa --force --seed-patients
```

3. Authenticate (Phase 1 Test 1-001):

```bash
php artisan hha:phase1-test 1-001
```

If you get **HTTP 403** HTML from the token URL (AWS ELB), HHAX has not allowlisted this machine’s public IP for Implementation. Options:

1. **Best:** ticket HHAX EDI to allowlist your current public IP (check with `https://api.ipify.org`).
2. **VPN:** connect to a network whose egress IP HHAX already allowlists (e.g. client office), then re-run `hha:phase1-test 1-001`.
3. **Proxy:** if you have an HTTP/SOCKS proxy on an allowlisted egress, set `HHA_HTTP_PROXY` in `.env` (e.g. `http://127.0.0.1:8888` or `socks5://127.0.0.1:1080`) and re-run. A random commercial VPN usually will **not** work unless that VPN’s IP is allowlisted.

4. Continue scenarios `2-001` … `10-001` (caregiver → visits → transaction status → edit/delete) with the dummy data from `hha:phase1-prepare` — see **Safe Phase 1 testing** below. Scenarios 2-001 … 10-001 no longer fall back to real caregivers or visits.

5. After HHAX sign-off: set attestation to `approved`, request production credentials, switch vault environment to `production`, set go-live date.

## Safe Phase 1 testing (dummy data only)

HHAX's test system must never receive real caregiver or client data. Scenarios 2-001 … 10-001 therefore **refuse** to run unless
you give them an id of a dummy row (or pass `--allow-real-data`, which needs the owner's approval). 1-001 (authenticate) and the
id-only scenarios 4-002, 5-002 and 8-001 need no data. The tool also refuses to run when HHAX is set to production.

**Order (one command at a time):**

1. `php artisan hha:phase1-prepare --dry-run` — shows what would be created, writes nothing.
2. `php artisan hha:phase1-prepare` — creates (or refreshes) the 5 HHAX QA clients (member ids `911111111` … `955555555`, payer MI73),
   1 dummy caregiver (`HHAX QA Caregiver`, `hhax.qa.caregiver@example.invalid`) and 2 completed 4-hour visits (for Elton John and Alicia Keys).
   It prints the ids and the exact next commands. Safe to re-run.
3. Run, using the ids printed in step 2:
   `hha:phase1-test 2-001 --employee-id=E`, `3-001 --employee-id=E`, `4-001 --schedule-id=V1`,
   `4-002 --transaction-id=<from 4-001>`, `5-001 --schedule-id=V2`, `5-002 --transaction-id=<from 5-001>`,
   `6-001 --schedule-id=V1`, `7-001 --schedule-id=V2 --evvmsid=<from 5-002>`, `8-001 --evvmsid=<from 5-002>`,
   `9-001 --employee-id=E`, `10-001 --employee-id=E`.
4. After HHAX signs off: `php artisan hha:phase1-cleanup --dry-run`, then `php artisan hha:phase1-cleanup` (asks to confirm; `--force` skips).

**What prepare does and does not do**
- Uses the **existing** first organization (fails if there is none) and an existing active location. It never creates an organization
  or a location, and never uses the seeder (which can create another agency's organization).
- The HHAX data is kept exactly as supplied, including state `MI` on Mississippi towns.
- Writes with model events off, so no activity log, notification, email, text, claim or HHA sync fires on create. It sends nothing over HTTP.
- Dummy rows are marked: caregiver and visits carry `metadata.hhax_phase1_dummy`; clients carry `mco_name = HHAX MI QA (MI73)` plus the fixed member ids.
  Prepare refuses to touch a row that has a dummy member id or the dummy email but no marker.
- Kept away from the scheduled jobs: clients are status `Discharged` (not in the monthly eligibility re-check), the caregiver is `Inactive`
  and `evv_exempt` (not in the monthly background-check batch, nor the hourly caregiver sync), visits keep `evv_status = false`
  (not picked by `hha:sync-evv`). Billing needs a verified check-in and an authorization, payroll a verified check-in; the dummy rows have neither.
- Dummy visits still show in reports and visit lists until cleaned up.

**Cleanup** deletes only rows that carry the marker **and** match the fixed fake identity. A dummy client or caregiver that has anything
else attached (a real visit, an authorization, ...) is kept and reported instead of deleted.

## Phase 1 status (Serenity QA, VPN)

| Scenario | Result |
|----------|--------|
| 1-001 Authenticate | Passed |
| 2-001 Create caregiver | Passed |
| 3-001 Update caregiver | Passed |
| 4-001 / 5-001 / 6-001 Visit HTTP accept | Passed (202) |
| 4-002 / 5-002 EVVMSID | **Blocked** — need Serenity **office NPI** (`101007`) |
| 7-001 / 8-001 Edit / delete | **Blocked** — needs EVVMSID from above |
| 9-001 / 10-001 Negative tests | Passed (HTTP 400 as expected) |

## Test 1-001 Authenticate (Postman)

| Field | Value |
|-------|--------|
| Method | `POST` |
| URL (Implementation) | `https://implementation.hhaexchange.com/identity/connect/token` |
| URL (Production) | `https://cloud.hhaexchange.com/identity/connect/token` |
| Body | `x-www-form-urlencoded` |

```
grant_type=client_credentials
client_id={{your_client_id}}
client_secret={{your_client_secret}}
scope=write:aggregator
```

Expect **HTTP 200** with `access_token` (reuse ~30 minutes).

## Subsequent API calls

Header: `Authorization: Bearer {{access_token}}`

| Use | Method | Implementation URL |
|-----|--------|-------------------|
| Caregiver create/update | `POST` | `https://implementation.hhaexchange.com/api/v2/caregivers` → 200 + Transaction ID |
| Visits create (batch) | `POST` | `https://implementation.hhaexchange.com/api/v2/visits` → 202 + Transaction ID |
| Transaction status | `GET` | `https://implementation.hhaexchange.com/api/v2/visits/transactions/{transactionId}` → 200 + EVVMSID |
| Visit update | `PUT` | `https://implementation.hhaexchange.com/api/v2/visits/{evvmsid}` → 202 |
| Visit delete | `DELETE` | `https://implementation.hhaexchange.com/api/v2/visits/{evvmsid}` → 202 |

Swagger payload validation: https://implementation.hhaexchange.com/api/index.html

## Vault “Test connection”

Matches Swagger **Authorize** / Test **1-001**:
1. POST token URL with client credentials + `scope=write:aggregator`
2. Passes when an `access_token` is returned
3. Attestation can still be **Pending** — that only blocks live EVV sync, not OAuth

If Swagger Authorize works but the vault test fails, confirm vault fields match:
- Token URL = `https://implementation.hhaexchange.com/identity/connect/token`
- Scope = `write:aggregator`
- Same `client_id` / `client_secret` used in Swagger
