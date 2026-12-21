# Serenity Cares — instructions for Claude Code (and any new developer)

This repository is the **Serenity Cares LLC** home-care EMR/CRM (Laravel 12, Blade, Tailwind 4).
It started as a **copy of Valora Cares**, but it is a **separate legal entity** with its **own
deployment, database, credentials and provider IDs**.

## Read in this order before doing anything
1. [docs/PROJECT_STORY.md](docs/PROJECT_STORY.md) — where this project came from and why.
2. [docs/HANDOFF.md](docs/HANDOFF.md) — current state, integrations, known problems, next steps.
3. [docs/sessions/README.md](docs/sessions/README.md) → the newest session file.

## Non-negotiables
- **Never carry another agency's identity into Serenity:** no Valora / Supportive Solutions (SSHC) /
  BeydounTech names, domains, phone numbers, tax IDs, NPIs, credentials or member data.
- **This GitHub repository was PUBLIC when checked on 2026-12-06.** Never commit secrets, passwords,
  tokens, keys, SSNs, client or caregiver names, or member data.
- **`master` is the deployment branch.** Work on a `codex/…` branch; the owner reviews and merges.
- **Do not start the scheduler (`schedule:run` / `schedule:work`) on a server** until the gating
  problem in HANDOFF "Known problems" #1 is fixed or the owner explicitly approves. Some jobs can send
  real visits, claims, texts and calls.
- **Do not point HHAeXchange at production** (`cloud.hhaexchange.com`) before sign-off.
- **Never seed or reset production** (`db:seed`, `migrate:fresh`, `db:wipe`, `key:generate`).
  Migrations on live data only add.
- **Never log in to a server or portal.** Give the person the command to run, one command per block.
- No CAPTCHA solving, and no agent submits, pays or files anything without explicit approval.

## Working style
- Run long jobs (code fixes, test runs, audits) in a **background agent** so the main chat stays free.
- The owner writes casually (often voice-dictated). Answer in short, plain English; put long detail
  in `docs/`.
- Say what is **verified** and what is only **read in docs** or **assumed**.
- The sibling Valora repo (if present at `../valoracares_lat`) is often **ahead**. Check it for fixes
  worth porting, port one feature at a time with tests, and never bulk-merge.

## Run and test
```sh
php -S 127.0.0.1:8000 -t public server.php    # -t public is required
php artisan test --testsuite=Unit,Feature --compact
```
A new machine has no `.env`, database, `vendor/` or `node_modules/` — see HANDOFF "New laptop setup".

## Dark mode
`public/serenitycaresmi-dark.css` is **generated**. Do not edit it by hand. After changing colours or styles run
`node tools/build-dark-css.mjs` (after `npm run build` if Tailwind classes changed); hand fixes go in
`tools/dark-overrides.css`.

## End of every session
Add `docs/sessions/YYYY-MM-DD-topic.md` from the template, add it to the index, and update
"Current state" in `docs/HANDOFF.md`.
