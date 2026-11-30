# AI agents → Valora: cutover runbook

> No secrets in this file. The agent token lives only in `/etc/sshc/software-api.env` on the AWS box (root-only).

**What this is.** The SSHC AI agents (AWS box, `/opt/sshc`, repo `sshc-orchestrator`) read and write the software through the
*software API*, mounted in Valora at **`/api/software/v1`** (full reference: [`SOFTWARE_API.md`](SOFTWARE_API.md)).
`/api/agent/v1` is a different API (Staff & AI Agents runtime) — do not point the box at it.
Until now the box's `SOFTWARE_API_URL` pointed at the old BeydounTech app; moving it is a config change, no agent code change.

## Order
1. **Merge the PR** `feat/ai-agents-port` into `main` (Umair merges; the deploy runs `migrate --force`, additive only: `agent_actions`, review columns, CHAMPS application fields).
2. **Valora server** — login: `ssh -i ~/.ssh/id_rsa_beyotech_new -p 21098 beydswaw@162.0.229.134`, then `cd /home/beydswaw/valoracares.com`.
   **Find the organization first, and read the ids — production has TWO organizations with the same name (id 1 holds all the data, id 2 is empty).** `Organization::pluck('id','name')` keys by name and hides one of them, so use:
   ```
   php artisan tinker --execute="echo json_encode(DB::table('organizations')->select('id','name')->get());"
   ```
   Issue the token (write it to a file only you can read — never print it into a terminal you will paste from, and never paste it in chat):
   ```
   (umask 077; php artisan agent-api:token --org=1 --write > ~/agent-token.txt) && echo done
   ```
   Flags: `--write` for Compass and the report uploads (done); add `--credentials` only when the CHAMPS agents are to run; add `--identity` only for the ICHAT agent. Rotating replaces the old token — keep every flag you still need. When finished, `shred -u ~/agent-token.txt`.
3. **AWS box** (Session Manager, user `ubuntu`; the Valora server has no `sudo`, the box does) — back up and edit `/etc/sshc/software-api.env`: `SOFTWARE_API_URL=https://www.valoracares.com/api/software/v1` and the new `SOFTWARE_API_KEY`. **Put the key in double quotes** (`SOFTWARE_API_KEY="3|…"`): a Sanctum token contains `|`, and an unquoted `source` of the file treats it as a pipe. **Do not paste the token through a clipboard of unknown contents**: a hidden `read -rs` prompt cuts off at 4,095 characters, so check the length (a token is 50 characters) before writing. Test with `curl -H "Accept: application/json" -H "Authorization: Bearer …" …/clients` — without the JSON header a rejected token shows up as a confusing 302 redirect instead of 401. Nothing needs restarting: the daily orchestrator run is a one-shot timer and the Jarvis services do not read this file.
4. **Check** — Staff → AI Agents → **Agent activity** shows the first reads/writes; `agent_actions` row count rises.

## Needs people (unchanged by the move)
- Push access to `sshc-orchestrator` (or the client applies `docs/agents-repo-change/*.patch` in order: `use-software-api` → `champs-portal` → `champs-enroll`).
- `COMPASS_USER` / `COMPASS_PASS` (a dedicated agent login) and the CHAMPS/ICHAT secrets in AWS Secrets Manager `sshc/runtime` — entered by the client or AWS admin, never in chat or git.
- CHAMPS logins come from each caregiver's chart (**MILogin User ID** + password on the Personal tab); the agent fetches one at a time via `GET /api/software/v1/champs-login/{id}` and every use is audited.

## Guardrails that stay on
Agents are read/download only on the portals; every change to real data is a **proposal** a person approves in Agent activity; the CHAMPS enrollment agent only fills the form — Step 13 (submit) is always a person's click. Claim.MD agent is dropped (client decision); the ICHAT portal agent is not built yet.
