# 2026-12-15 — HHAeXchange IPs whitelisted, local server restored

> Written for: the next developer / Claude chat. No secrets, no names, no PHI.

## 1. Goal and outcome
See the branches, run the app locally, prepare HHAeXchange testing on the server. Local app runs; server steps
were handed to the owner and no results are back yet.

## 2. What we did (with proof)
- **[verified]** GitHub has no pull requests. Branches: `master` and `codex/serenity-handoff` (two commits not pushed).
- **[verified]** The project folder had moved, so the local `.env` database path and `public/storage` link were stale.
  Both fixed; `/signin` returns 200.
- **[verified]** `app.serenitycaresmi.com` and the apex domain resolved but did not connect from the laptop.
- **[verified]** The laptop's public IP on this day was not on the whitelisted list.
- **[client message]** The server, edge and developer IPs are whitelisted and testing may proceed. The list is held
  by the owner, not in this repository.

## Sign-in fixes (not deployed)
- `/signin` now sends an already signed-in or remembered user into the app; a stale sign-in tab shows a message
  instead of "419 Page Expired"; the "Keep me signed in" tick survives a wrong password.
- **[verified]** Browser check on the local app (two-step login off). Authentication tests: 33 passed, 5 failed; the
  same 5 fail without these changes.
- One test changed on purpose: a signed-in visit to `/signin` now expects a redirect, not the form.
- Open: the remember cookie lasts 400 days (framework default) and outlives the inactivity timeout. Owner to decide.

## Menu toggle (not deployed)
- Removed the second menu button beside the header search; the arrow next to the logo is the only one.
  **[verified]** It opens and closes the menu at 1440px and 390px wide on the local app.

## Push, pull request, login key
- Pushed `codex/serenity-handoff` and opened a pull request to `master` for the owner to review.
- **[verified]** HHA-filtered tests: 57 passed, 1 failed (`EvvStatusWorkflowTest`; fails with the old HHA code too).
- No private key for the server's deploy key was found on the laptop. A new key pair was made for the owner
  (`~/.ssh/serenity_hostinger`, no passphrase); the owner adds the public half in hPanel.

## Server checks (2026-12-16 UTC, run by the owner)
- **[verified]** The Hostinger address timed out from the laptop's usual Wi-Fi (SSH and website); SSH worked from
  another network. Cloudflare WARP was installed on the laptop, never connected, and is left switched off.
- **[verified]** The server's outbound IPv4 address is the whitelisted one.
- **[verified]** Token URL on the Implementation host: TCP connects, TLS hello gets no answer, reset after about 30s.
  No response either from the laptop or an outside fetch. Cause unknown; ask HHAeXchange.
- **[verified]** `hha:phase1-test 1-001`: client ID and secret are not set on the server.
- **[verified]** Retried about 00:20 UTC on 17 December, also limited to TLS 1.2 with classic curves: same reset.
  So handshake size is not the cause. SSH login with the owner's new key works.

## 6. Waiting on the client / other people
HHAeXchange test client ID and secret (not seen on the server as of 2026-12-09).

## 8. Next steps
1. On the server: check the outbound IP and the token URL response, then enter credentials and run `1-001`.
2. Before `2-001` onwards: pass `--employee-id` / `--schedule-id` for **test records**. Without them the command
   picks the first real caregiver and the latest real clocked visit. Do not run `--seed-patients` on production.
3. Compare the server's code with `master` before deploying; the owner believes the server may have changes.
4. Deploy after the pull request is reviewed and merged.

## 10. Start prompt for the next chat
Read `CLAUDE.md`, `docs/HANDOFF.md` and this file. Next: the results of the server checks.
