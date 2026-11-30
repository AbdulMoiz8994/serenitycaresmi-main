# DAAA Compass agent — step-by-step setup (for the developer who owns the agents repo and the AWS box)

> **Who this is for:** the developer who can push to the private agents repo `sshc-orchestrator` and open a terminal on the AWS orchestrator box.
> **No secrets in this file.** Passwords, tokens and keys go into AWS Secrets Manager `sshc/runtime` only — never into chat, git or this file.
> **Status when written (2026-10-09):** the software side is live; the agent itself has **never run against the real Compass portal**. Everything below is "do it once, supervised, one step at a time". Statuses marked *not verified* come from documents, not from looking at the box.

## 0. What this agent does

Logs in to the DAAA **Compass** vendor portal with a headless browser and brings authorizations into the software:

1. **Notices** → each current notice is written to the software (`compass_notices`) and becomes a note on the client.
2. **Service Reports** → for each DAAA client (read from the software), generates the *Service Authorization* report (max 40 per run).
3. **Report Downloads** → waits for *Completed*, downloads each PDF, uploads it to the software. The software saves it in the client's file and creates an **authorization proposal** that staff approve (Staff → AI Agents → Agent activity). Nothing changes in the client's authorization until a person approves.

**It never** archives/reviews a notice (that is the vendor's legal e-signature), posts bills, sends a batch, saves, submits, deletes or changes a password. This is enforced in code (`_click` refuses those labels). Billing submission stays with a person.

## 1. What already exists (so you do not rebuild it)

| Piece | Where | State |
|---|---|---|
| Software API: upload endpoint `POST /api/software/v1/files` (Service Authorization PDF → client file + proposal), `compass_notices` write table, clients table | the Valora web app | **Live** on valoracares.com (PR #2), tested |
| The agent `agents/compass_portal.py` + wiring | patch `docs/agents-repo-change/use-software-api.patch` in the `valoracares` repo | Written and tested against a **local imitation** of Compass; **not confirmed applied** to `sshc-orchestrator` |
| Portal walkthrough | `docs/DAAA/DAAA Portal navigation_ billing.mp4` and the two Compass user guides (same folder) | Source the agent was written from |
| Orchestrator box | AWS `us-east-1`, instance `sshc-orchestrator`, code in `/opt/sshc` | Runs **only the daily heartbeat** (*not verified since 2026-10-04*) |

## 2. Before you start — get these 4 things

1. **Software API URL and key** — these live in the root-only file `/etc/sshc/software-api.env` on the box (not in Secrets Manager; the agent reads them through `systemd-run -p EnvironmentFile=…`). The key is a token issued on the web app server by Umair: `php artisan agent-api:token --org=1 --write` (add `--credentials` only if the CHAMPS agents will use the same token; rotating a token replaces the old one, so keep all flags you need). Check the file has both entries without printing values:
   ```bash
   sudo cut -d= -f1 /etc/sshc/software-api.env
   ```
   You want to see `SOFTWARE_API_URL` and `SOFTWARE_API_KEY`. If the file is missing or lacks the key, Umair issues a token and adds both lines.
   **The URL must be Valora's:** `SOFTWARE_API_URL=https://www.valoracares.com/api/software/v1` (the key must be a token issued on the Valora server — the old BeydounTech URL and token no longer apply). See `docs/AGENTS_CUTOVER.md`.
2. **A dedicated Compass user for the bot** and its password → `COMPASS_USER`, `COMPASS_PASS` in `sshc/runtime`. Use a **new** password (the earlier one was shared in chat). Only someone with Secrets Manager write rights (client/AWS admin) can add these — the box role can only read.
3. **Push access** to the `sshc-orchestrator` repo.
4. **A terminal on the box** (EC2 console → Connect → Session Manager or EC2 Instance Connect, user `ubuntu`). Use **bash**, not PowerShell.

Check the secret names exist (names only, never values):
```bash
/opt/sshc/venv/bin/python -c "import boto3,json;s=boto3.client('secretsmanager',region_name='us-east-1').get_secret_value(SecretId='sshc/runtime')['SecretString'];print(sorted(json.loads(s).keys()))"
```
**State on 2026-10-09 (checked on the box):** the secret holds only `GITHUB_TOKEN`, `SAM_API_KEY`, `SLACK_APP_TOKEN`, `SLACK_BOT_TOKEN`, `SLACK_CHANNEL`. **`COMPASS_USER` and `COMPASS_PASS` are missing** and must be added (by the client/AWS admin). The box's repo HEAD was still `c4c36c6` (2026-07-21), so the patch's base is current. `GITHUB_TOKEN` is the box's read access to the private repo — do not reuse it to push; get your own access.

## 3. Step 1 — apply the patch to the agents repo

On your computer, in a clone of `sshc-orchestrator` (base commit the patch was checked against: `c4c36c6`; if the repo has moved on and the dry run fails, port the hunks by hand — it is 9 files):
```bash
git apply --check /path/to/valoracares/docs/agents-repo-change/use-software-api.patch
```
```bash
git apply /path/to/valoracares/docs/agents-repo-change/use-software-api.patch
```
```bash
git add -A && git commit -m "Software API for four chains + DAAA Compass portal agent" && git push
```
The box pulls new commits by itself about every 2 minutes. Confirm on the box:
```bash
ls -l /opt/sshc/agents/compass_portal.py
```

## 4. Step 2 — install the browser on the box (once)

```bash
sudo /opt/sshc/venv/bin/pip install playwright
```
```bash
sudo /opt/sshc/venv/bin/python -m playwright install --with-deps chromium
```
The box is a t3.micro (1 GB). If Chromium is killed for memory, resize the instance to t3.small.

## 5. Step 3 — calibrate against the real portal (read-only)

This logs in, opens Notices, Service Reports and Report Downloads, and saves screenshots + button/input names. **The selectors were only tested against an imitation, so expect small fixes.** Run through `systemd-run` (never `source` the env file — the token contains `|`):
```bash
sudo systemd-run --wait --collect --pipe -p EnvironmentFile=/etc/sshc/software-api.env -p WorkingDirectory=/opt/sshc /opt/sshc/venv/bin/python orchestrator.py compass-discover
```
Output is in `/opt/sshc/state/compass-discover` (root-only, **contains PHI**). Share the logged button/input *names* with Umair (not the screenshots). Delete the folder afterwards:
```bash
sudo rm -rf /opt/sshc/state/compass-discover
```
If login fails or a page does not match, stop here and fix `agents/compass_portal.py` selectors; do not move to Step 4.

## 6. Step 4 — one real, supervised run

```bash
sudo systemd-run --wait --collect --pipe -p EnvironmentFile=/etc/sshc/software-api.env -p WorkingDirectory=/opt/sshc /opt/sshc/venv/bin/python orchestrator.py compass
```
Look for the log line `[compass] done: {...}`, then in the web app open **Staff → AI Agents → Agent activity**: you should see uploaded PDFs and **authorization proposals** (not applied). Open one client's file and check the PDF is the right client's. Have a person approve/reject one proposal to confirm the flow end to end.

## 7. Step 5 — schedule it (only after Step 4 looks right)

Example units (not tested — match the `User=` and paths to the existing `sshc-orchestrator.service` first with `systemctl cat sshc-orchestrator.service`):

`/etc/systemd/system/sshc-compass.service`
```ini
[Unit]
Description=SSHC DAAA Compass portal agent

[Service]
Type=oneshot
WorkingDirectory=/opt/sshc
EnvironmentFile=/etc/sshc/software-api.env
ExecStart=/opt/sshc/venv/bin/python orchestrator.py compass
```
`/etc/systemd/system/sshc-compass.timer`
```ini
[Unit]
Description=Run the Compass agent daily

[Timer]
OnCalendar=*-*-* 12:30:00 UTC
Persistent=true

[Install]
WantedBy=timers.target
```
```bash
sudo systemctl daemon-reload && sudo systemctl enable --now sshc-compass.timer
```

## 8. How to check it is running (any time)

```bash
systemctl list-timers --no-pager | grep -i sshc
```
```bash
sudo tail -n 40 /opt/sshc/logs/orchestrator.log
```
```bash
sudo journalctl -u sshc-compass.service -n 50 --no-pager
```
And in the web app: Staff → AI Agents → Agent activity (what it wrote and what waits for approval).

## 9. Rollback and safety

- Stop the agent: `sudo systemctl disable --now sshc-compass.timer`, or remove `COMPASS_USER`/`COMPASS_PASS` from the secret.
- Undo the code: `git revert` the commit in `sshc-orchestrator`.
- Never leave `/opt/sshc/state/*-discover` folders behind (PHI).
- If the portal shows MFA/CAPTCHA, the agent counts it and stops — it never tries to get around it.

## 10. Open items

- Everything in §5–§7 is **not verified against the real Compass**; expect selector tweaks.
- Whether the patch was already applied by someone else: check Step 1's `ls` first.
- Do the next agents (CHAMPS portal, then ICHAT) one at a time **after** Compass is stable; their patches and notes are in `docs/agents-repo-change/README.md`.
