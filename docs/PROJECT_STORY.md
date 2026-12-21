# Project story — where Serenity Cares came from

> Written for: anyone (person or AI) opening this repository for the first time.
> Sources: the developer's own account (2026-12-06) and the documents in this repository and the
> sibling Valora repository. Dates are as written in those documents.

## In one paragraph
The same client has had this home-care platform built in stages. It began as **BeydounTech**, where
the HHAeXchange (EVV) integration was first worked on and verified. The client then rebranded the work
as **Valora Cares**. **Serenity Cares** is a copy of Valora, made for a **different entity** of the same
client. It must run on its own: own brand, hosting, database, credentials and provider identifiers.
HHAeXchange has to work for Serenity as well.

## The three codebases
| | BeydounTech | Valora Cares | Serenity Cares (this repo) |
|---|---|---|---|
| Role | The first project | Rebrand and main development line | Copy of Valora for a separate entity |
| Agency in its data/docs | Supportive Solutions Home Care (SSHC) | SSHC | **Serenity Cares LLC** |
| HHAeXchange | Sends to production (per Valora notes, 2026-12-03) | On the test site; cutover from BeydounTech decided 2026-12-03, not done | On the test ("Implementation") site; Phase 1 testing |
| Hosting | cPanel, shared with Valora | cPanel, own folder | Hostinger |
| Payroll | — | AccountantsWorld | **Rippling** (client decision: not AccountantsWorld) |
| GitHub | separate repo | separate repo | `AbdulMoiz8994/serenitycaresmi-main` |

"Same client, different entity" means code and lessons can be shared. Identity, credentials, data and
server settings cannot.

## Timeline
| When (2026) | What happened |
|---|---|
| Before October | BeydounTech is built: EMR/CRM, mobile API, AI agents, HHAeXchange work. |
| Oct 11 | Valora becomes the primary repository; handoff documents rebuilt; RingCentral inbox and the agents' software API ported from BeydounTech. |
| Oct 13–19 | Valora: Drive document migration, Sigma import, eligibility page, e-signatures and partner e-sign API. The history in `docs/sessions/` up to Oct 19 came across with the copy. |
| Nov 21–23 | Serenity: Phase 3 stabilization (deploy hygiene, safer HHAeXchange confirmation handling) and Phase 4 planning (runbook, client dependency list). |
| Nov 24 | HHAeXchange confirms Serenity's office NPI. |
| Nov 28 | Serenity docs record: hosting live, `master` deployed, production database exists, HHAeXchange IP allowlisting done (client side). |
| Nov 30 | The repository's history starts here as a single commit, so earlier Git history is not in this repo. |
| Dec 3 | Valora finds and fixes the caregiver state/ZIP bug; decides to cut over from BeydounTech. |
| Dec 6 | Serenity: review against Valora, state/ZIP fix ported, test suite run in Docker, this documentation written. |

## What came across in the copy, and is only history
Much of `docs/` was written for Valora or BeydounTech. Treat these as design context, **not as facts
about Serenity**:
- `docs/history/VALORA_HANDOFF_ARCHIVE.md` — the old handoff.
- `docs/sessions/` entries dated 2026-10-11 to 2026-10-19.
- `docs/AGENTS_STATUS.md`, `AGENTS_CUTOVER.md`, `DAAA_COMPASS_AGENT_SETUP.md`, `agents-repo-change/`
  — describe an AWS agent box that points at **Valora**. Nothing here shows a Serenity equivalent.
- `docs/RINGCENTRAL_INBOX.md`, `ELIGIBILITY.md`, `REVERB_DEPLOY.md` — the feature design applies;
  the "live" status statements are Valora's.
- `GUIDE_ROMAN_URDU.md`, `SERVER_SETUP_GUIDE.md`, `fix-production.sh`, `nixpacks.toml`,
  `Client_*_Status.html` — older material; check against the current docs before relying on it.

## Valora has moved on since the copy
Valora has later work that Serenity does **not** have (by session index and file comparison, not a
full code review): the Migration Desk and audit ledger, mass and automatic texts, automations,
appointment text reminders, e-sign follow-up, status-change approvals, caregiver matching and chart
merging, staff password changes, idle sign-out, and 31 database migrations. Porting any of it is a
separate decision, one feature at a time.
