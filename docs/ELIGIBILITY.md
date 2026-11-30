# Eligibility page — insurance verification for every client

**Menu → Eligibility** (`/eligibility`). One row per **active** client: Verified / Coverage issue / Couldn't verify / Not checked / No payer on file. Tabs, program filter (MICH / ICO / DHS) and search. **Check now** checks one client; **Check all** checks everyone with a plan (queued in batches of 20, 30 seconds apart — needs the queue worker; results appear over a few minutes, refresh the page).

## How a check works
- Runs through **Claim.MD** when its AccountKey is saved (Settings → Credential Vault → Claim.MD), otherwise through Stedi if that is connected. Results are saved on the client chart and in the coverage log (labelled "Claim.MD eligibility"), exactly like the chart's own Verify eligibility.
- Claim.MD needs a known **payer**. The payer is the client's MCO, and its payer ID is the one billing already uses for the 837P (**Settings → MICH unit rates → payer ID**). A client whose plan has no payer ID shows **No payer on file** and is never guessed or sent. DHS clients (MDHHS) have no payer ID here and show the same until a Medicaid payer is chosen.
- Fields sent: last/first name, date of birth, member ID (plan member ID, else Medicaid ID), payer ID, service date (today), agency NPI and tax ID.
- A reply we cannot read is **Couldn't verify** — never "Verified".

## First live check (do this once, before "Check all")
The exact shape of Claim.MD's reply is confirmed on a real check. On the server, in the Valora folder:
```
php artisan eligibility:claimmd-probe <client id>          # shows payer, fields sent, result, reply field names
php artisan eligibility:claimmd-probe <client id> --show   # also prints the raw reply (contains member data)
php artisan eligibility:claimmd-probe <client id> --save   # also saves the result on the chart
```
If it says "couldn't be read" or Claim.MD reports a missing field, send the field names (not the member data) and the parsing/fields get adjusted.

## Finding payer IDs without logging in to the Claim.MD website
The saved AccountKey can read Claim.MD's payer list (read-only, nothing is sent or changed). On the Valora server:
```
php artisan claimmd:payers molina humana "aetna better" unitedhealthcare
```
It prints, for each name fragment, every matching payer with all the fields Claim.MD returned (payer ID, and the flags for claims / eligibility / ERA / enrollment). 
Pick the Michigan Medicaid entry that supports claims (837P) **and** eligibility, and confirm it with the plan's billing contact before typing it into Settings → Billing rates → Payer ID. 
**Not yet run against the real Claim.MD:** the `/services/payerlist/` call and its reply shape are assumed from Claim.MD's API naming; the command prints the field names it gets so any difference is visible.

## Needs (client)
- Claim.MD account with **eligibility** enabled.
- Payer IDs filled in for each MCO (Settings → MICH unit rates).
- Agency NPI and tax ID on the organization profile.
- Member IDs on the charts.
