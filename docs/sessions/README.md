# Session history — how this folder works

One file per working session (a Claude Code chat or a block of work), newest first in the table below. The point is a **long, reliable
memory of what we did, what we decided NOT to do, what the limits are, and what is still waiting on the client** — so a fresh chat (or a
new developer) can pick up without re-deriving anything.

> 🔒 **No secrets in this folder, ever** — no passwords, tokens, API keys, SSNs, OAuth client secrets, caregiver or client names/PHI.
> Say *where* a secret lives (server `.env`, a credential vault), never its value.

> **Serenity note (2026-12-06):** this repository is Serenity Cares. The current rules are in [../../CLAUDE.md](../../CLAUDE.md):
> `master` deploys, work on `codex/…` branches. Entries and "Standing working rules" from before December are Valora history.

## How to use it
- **Start of a chat:** read `docs/HANDOFF.md` (orientation) → this table → the newest session file → its "Next steps" section.
- **End of a chat:** copy [`TEMPLATE.md`](TEMPLATE.md) to `YYYY-MM-DD-short-topic.md`, fill every section, add a row to the table, and add a
  3-line entry to "Current work state" in `docs/HANDOFF.md`. Say what is **verified** vs **assumed** — the value of this folder is that it is honest.
- Facts that stay true (architecture, workflow, how to run) belong in `docs/HANDOFF.md`; per-feature design belongs in its own doc
  (`docs/AGENT_API.md`, `docs/MOBILE_API.md`, …). A session file links to those instead of copying them.

## Standing working rules
- `main` = production. **Never push to it directly.** Work on a branch off `origin/main`, open a PR; **Umair merges** (a merge deploys, and
  Claude's `gh pr merge` is blocked by the permission classifier on purpose — do not work around it).
- **Server work:** Claude never logs in to a server or portal. For any server step, **give Umair the login command first**, then the one command
  to run (one command per block — long multi-line pastes corrupt in the cPanel terminal). Shared cPanel login: see the BeydounTech repo's
  `docs/sessions/README.md`. Valora's folder on that server is separate from BeydounTech's.
- Never print or paste tokens, passwords, SSNs.
- Client-facing messages: short, direct, WhatsApp-style, **no personal names**, and ask only specific questions we truly lack the answer to.
- Umair prefers short answers in chat; long detail goes in these docs.
- Get an **explicit** go-ahead before granting agents new write access or doing anything that touches real-world filings.
- The old BeydounTech repo has diverged from Valora. Its docs are context, not truth, for this code — see `docs/HANDOFF.md`.

## Index

| Date | Session | File |
|---|---|---|
| 2026-12-23 | **Serenity:** HHAX Phase 1 safe testing: dummy caregiver/clients/visits, prepare + cleanup commands, real-data guard | [2026-12-23-hhax-dummy-data.md](2026-12-23-hhax-dummy-data.md) |
| 2026-12-15 | **Serenity:** HHAeXchange IPs whitelisted, local server restored after folder move | [2026-12-15-hha-whitelist-and-local-server.md](2026-12-15-hha-whitelist-and-local-server.md) |
| 2026-12-09 | **Serenity:** SSH access, HHAeXchange server check, sidebar/hover/account-menu fixes, native local setup | [2026-12-09-server-access-and-ui-fixes.md](2026-12-09-server-access-and-ui-fixes.md) |
| 2026-12-08 | **Serenity:** account logins received (kept local), HHAeXchange IPs whitelisted, live site not reachable | [2026-12-08-accounts-and-next-steps.md](2026-12-08-accounts-and-next-steps.md) |
| 2026-12-06 | **Serenity:** review vs Valora, HHAeXchange state/ZIP fix, test run, new handoff | [2026-12-06-serenity-review-and-handoff.md](2026-12-06-serenity-review-and-handoff.md) |
| 2026-10-19 | E-sign API docs, Swagger, packet endpoint, unit tests | [2026-10-19-esign-api-docs-tests.md](2026-10-19-esign-api-docs-tests.md) |
| 2026-10-19 | Chart packet e-sign + enterable primary email (shared modal) | [2026-10-17-esign-partner-api.md](2026-10-17-esign-partner-api.md) |
| 2026-10-17 | Partner e-sign API `/api/esign/v1` (providers: valora / docusign / auto) | [2026-10-17-esign-partner-api.md](2026-10-17-esign-partner-api.md) |
| 2026-10-17 | Valora-branded e-signatures (email + `/esign` pages; DocuSign when configured) | [2026-10-17-valora-branded-esign.md](2026-10-17-valora-branded-esign.md) |
| 2026-10-15 | AI agents installed on the AWS box + pointed at Valora (org 1); ICHAT portal agent + `ichat-subject` endpoint built; client status doc | [2026-10-15-agents-box-cutover-ichat.md](2026-10-15-agents-box-cutover-ichat.md) |
| 2026-10-15 | Valora ID Photo agent (catch-up + auto avatar from front ID) | [2026-10-15-id-photo-agent.md](2026-10-15-id-photo-agent.md) |
| 2026-10-15 | Client chart Drive sync (review-first pills → assign → apply) | [2026-10-15-client-chart-drive-review-sync.md](2026-10-15-client-chart-drive-review-sync.md) |
| 2026-10-14 | Sigma import live progress (Drive-sync style board + classic) | [2026-10-14-sigma-import-progress.md](2026-10-14-sigma-import-progress.md) |
| 2026-10-14 | OpenAI usage panel + unified migration history (Settings + Clients sync) | [2026-10-14-migration-history-openai-usage.md](2026-10-14-migration-history-openai-usage.md) |
| 2026-10-14 | Extensionless Drive ID files skipped → FileTypes MIME/name resolve | [2026-10-14-extensionless-drive-id.md](2026-10-14-extensionless-drive-id.md) |
| 2026-10-14 | RingCentral live + history, Claim.MD connected, Eligibility page, AI-agent status (DAAA / ICHAT / CHAMPS) — PRs #1–#11 | [2026-10-14-agents-ringcentral-claimmd-eligibility.md](2026-10-14-agents-ringcentral-claimmd-eligibility.md) |
| 2026-10-13 | Drive Desktop Patient Folder filename audit → classify/match harden | [2026-10-13-drive-desktop-filename-audit.md](2026-10-13-drive-desktop-filename-audit.md) |
| 2026-10-13 | Smart Drive name/ID matching (hyphen, order, ID.PNG, mihealth) | [2026-10-13-smart-drive-name-match.md](2026-10-13-smart-drive-name-match.md) |
| 2026-10-13 | Clients module Drive sync (no Excel; select clients → match PDFs → fill charts) | [2026-10-13-client-drive-sync.md](2026-10-13-client-drive-sync.md) |
| 2026-10-13 | Faster Drive tree indexing (cache + parallel 8 + pageSize 1000) | [2026-10-13-migration-drive-index-speed.md](2026-10-13-migration-drive-index-speed.md) |
| 2026-10-13 | Migration Excel status filters (Pending / On Hold / Denied / DC / Deceased) | [2026-10-13-migration-status-filters.md](2026-10-13-migration-status-filters.md) |
| 2026-10-13 | Parallel Drive list + AI confidence / multi-file extract accuracy | [2026-10-13-migration-parallel-accuracy.md](2026-10-13-migration-parallel-accuracy.md) |
| 2026-10-13 | Migration speed/accuracy/reliability v2 (regex-first, winners hydrate, shared quota) | [2026-10-13-migration-speed-v2.md](2026-10-13-migration-speed-v2.md) |
| 2026-10-13 | Document migration Drive API harden + Skip AI / Retry quota / Bulk Mark READY | [2026-10-13-migration-api-optimize.md](2026-10-13-migration-api-optimize.md) |
| 2026-10-11 | RingCentral inbox + AI-agent software API ported into Valora (PRs #1, #2) | [2026-10-11-ringcentral-and-ai-agents-port.md](2026-10-11-ringcentral-and-ai-agents-port.md) |
| 2026-10-11 | Valora becomes the primary repo; env files moved; handoff + sessions structure rebuilt for Valora | [2026-10-11-valora-primary-and-handoff.md](2026-10-11-valora-primary-and-handoff.md) |

### Earlier history (before this folder existed — lives in the BeydounTech repo)
Sessions up to 2026-10-10 were recorded in `d:\work\beydountech\docs\sessions\` and `docs\HANDOFF.md` ("Current work state").
They cover the AI-agent software API, CHAMPS/ICHAT/DAAA agents, caregiver mobile logins, Gmail and RingCentral work, and the
authorization save fixes. **Much of that code is not in Valora** — check `docs/HANDOFF.md` → "Divergence from BeydounTech" first.
