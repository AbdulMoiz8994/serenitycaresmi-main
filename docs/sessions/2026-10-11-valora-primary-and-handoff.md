# 2026-10-11 — Valora becomes the primary repo; handoff restructured

> Written for: the next developer / Claude chat. **No secrets, no names, no PHI** (see README).

## 1. Goal and outcome
Valora Cares is now the main production app and BeydounTech is the old one, so all work moves here.
Goals: (a) move the local env files over, (b) check Valora can be pushed to production easily,
(c) restructure the handoff so the knowledge base works from this repo. **Partly done** — docs and local env
done; server-side facts still unconfirmed (section 5).

## 2. What we did (with proof)
- **Env:** copied BeydounTech's local `.env` and `.env.testing` into this repo; set `APP_NAME="Valora Cares"`.
  Verified with `git check-ignore` that both are ignored and `git status` shows nothing to commit. The SQLite DB file was **not** copied.
- **Pipeline review (read-only):** `.github/workflows/deploy.yml` + `deploy.sh` — triggers on push/merge to `main`; zip excludes `.env`;
  deploy aborts if the server `.env` is missing; runs `migrate --force` only. Nothing was run or pushed.
- **Code comparison with BeydounTech** (file lists, not a code diff): the repos diverged both ways — see `HANDOFF.md` → "Divergence".
  Confirmed in `routes/api.php`/controllers that Valora lacks account-delete, devices/FCM, phone login, change-report, privacy and
  the table-based agent API.
- **Docs (branch `docs/handoff-structure`, uncommitted at time of writing):** rewrote `docs/HANDOFF.md` for Valora; added `CLAUDE.md`,
  `docs/sessions/{README,TEMPLATE}.md` and this file.

## 3. Decisions made (and why)
- **Repo is the knowledge base.** Claude memory is per project folder, so a chat opened here starts empty; `CLAUDE.md` (auto-loaded)
  points to `HANDOFF.md` and `sessions/`. (Claude's recommendation.)
- **BeydounTech docs were not copied.** Several describe code that isn't in Valora; copying would mislead. (Claude's recommendation.)
- **Branch/PR workflow carried over**, with `main` in place of `master`.

## 4. What we decided NOT to do
- Not bulk-merging or porting BeydounTech code into Valora — that is a separate, explicit, per-feature decision.
- Not copying `database.sqlite` (local test data) — run `migrate --seed` instead.
- Not pushing or merging anything: a merge to `main` deploys to production.

## 5. Limitations and risks
- **Assumed, unverified:** that the Valora folder on the shared cPanel server has its own `.env`, its own DB (not BeydounTech's), a
  `schedule:run` cron, and that the six GitHub `production` secrets exist with `SERVER_APP_PATH` pointing at Valora.
- The pipeline has only run on the first few commits; no end-to-end check since the last changes.
- `.env.example` lacks many integration keys (Availity, Google Workspace/Maps, HHA, Anthropic, Claim.MD) that the code uses.
- Module-ownership rules are carried over from BeydounTech and may not match Valora.

## 6. Waiting on the client / other people
Nothing for the client. Umair to confirm the server items in section 5.

## 7. Branches, PRs, state of the world
| Item | State |
|---|---|
| `docs/handoff-structure` (valoracares) | Created locally; docs written; not committed, not pushed |
| `main` (valoracares) | Untouched |
| Local `.env` / `.env.testing` | In place, gitignored |

## 8. Next steps (in order)
1. **Umair:** confirm Valora server folder path, DB name, server `.env` presence, cron; record in `HANDOFF.md`.
2. **Claude:** sync `.env.example` with the integration keys (names only); PR into `main`.
3. **Claude:** commit the docs branch and open a PR; **Umair** merges as the first low-risk pipeline test.
4. **Umair/Claude:** decide what, if anything, to port from BeydounTech.

## 9. Mistakes and lessons
- Early in the chat I assumed Valora was a straight copy of BeydounTech. A file-list comparison showed they had diverged in both
  directions — compare before copying docs or code across.

## 10. Start prompt for the next chat
"Read CLAUDE.md, docs/HANDOFF.md and docs/sessions/2026-10-11-valora-primary-and-handoff.md. Valora is the production repo
(`main` deploys). Pick up at 'Next steps'."
