# 2026-10-14 — OpenAI usage panel + unified migration history

> Written for: the next developer / Claude chat. **No secrets, no names, no PHI** (see README).

## 1. Goal and outcome
Staff asked for (1) knowing remaining OpenAI credits and (2) history of correctly filled / incorrect / missing / photo / docs / corrupted / success-fail across Settings migration **and** Clients selection sync. **Done locally** on `taimoorKVD` (no new branch).

## 2. What we did (with proof)
- Table `openai_usage_logs` + model `OpenAiUsageLog` — logs tokens/cost per Chat Completions call.
- `OpenAiService` records successful/failed usage; field extract sets context (`source=document_migration`, `migration_run_id`).
- `OpenAiUsageReporter` — logged spend, today’s spend, optional estimated remaining from `OPENAI_PREPAID_BALANCE_USD` (OpenAI has no remaining-credits API — **verified** via current Admin/Costs docs).
- `DocumentMigrationHistoryService` — unified runs (settings + `client_sync`) with outcome buckets (filled, conflict, not filled, photo ok/fail, missing/review, failed/corrupted, quota).
- Settings → Document Migration UI: OpenAI panel + Migration history filters (All / Settings / Clients selection) + per-run outcome grid.
- `.env.example` documents `OPENAI_*` / prepaid / Anthropic keys.
- **Verified:** `php artisan test --filter=DocumentMigrationHistoryAndUsageTest` (4) and `DocumentMigrationOptimizeTest` (16). Local migrate applied.

## 3. Decisions made (and why)
- Stay on **`taimoorKVD`** (user request) — no feature branch.
- Estimate remaining = prepaid env − logged Valora spend (not fake exact balance).
- Include `client_sync` in Settings history (previously hidden) so one place covers both entry points; Clients view link kept for sync runs.

## 4. What we decided NOT to do
- No Admin Costs API integration yet (needs separate org admin key + more ops).
- No exact OpenAI dashboard scrape.
- Did not change Clients Sync modal UI beyond history visibility from Settings.

## 5. Limitations and risks
- Spend estimates depend on configured list prices; OpenAI rate changes drift the numbers.
- Prepaid remaining is only as good as staff updating `OPENAI_PREPAID_BALANCE_USD` after top-ups, and only counts calls Valora logged (not other apps on the same key).
- Deleting migration runs does **not** wipe usage logs (intentional).
- Corrupted bucket is heuristic (error_message keywords + failed/skipped).

## 6. Waiting on the client / other people
- Optional: set `OPENAI_PREPAID_BALANCE_USD` on server `.env` after each credit purchase if they want the remaining estimate.
- Umair: migrate on deploy (`migrate --force` already in pipeline) when this lands on `main`.

## 7. Branches, PRs, state of the world
| Item | State |
|---|---|
| Branch | `taimoorKVD` (local changes; not committed unless asked) |
| PR | Not opened |

## 8. Next steps (in order)
1. Staff: open Settings → Document Migration — confirm OpenAI panel + history with a client_sync run if one exists.
2. Claude/Umair: commit on `taimoorKVD` when ready, then PR → `main` (Umair merges).
3. After merge: set prepaid env on server if desired; `php artisan optimize:clear`.

## 9. Mistakes and lessons
Laravel pluralized `OpenAiUsageLog` → `open_ai_usage_logs`; fixed with explicit `$table = 'openai_usage_logs'`.

## 10. Start prompt for the next chat
Continue Valora on `taimoorKVD`. Latest: OpenAI usage logging + estimated remaining credits panel, unified migration history (Settings + Clients sync) with fill/photo/missing/corrupt buckets. Read `docs/HANDOFF.md` and `docs/sessions/2026-10-14-migration-history-openai-usage.md`. Uncommitted unless committed. Next: staff smoke-test UI, then commit/PR when ready.
