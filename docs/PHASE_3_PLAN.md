# Phase 3 — Laravel stabilization

Updated: 2026-11-21 (Asia/Karachi). Working branch: `codex/phase-3-stabilization`.

## Agreed scope

Keep PHP/Laravel, Blade, Tailwind, Alpine and the existing database architecture. The client confirmed **Serenity Cares LLC** as the production branding. Do not replace organization records, tax IDs, NPIs or historical records with another agency's seeded values.

Phase 3 stabilizes the existing application: a repeatable isolated local baseline, deployment hygiene, reliable HHAX confirmation handling, focused regression/browser checks, and an explicit client dependency list. Source implementation, local verification and live verification are separate statuses.

## Work packages and acceptance

| Package | Acceptance evidence | Status |
| --- | --- | --- |
| Local baseline | Dependencies install, new local SQLite DB migrates/seeds, production assets build, login/dashboard/client pages run | Setup and build passed; runtime checks in progress |
| Deployment | Release excludes workstation files, secrets, live storage and caches; deploy does not reset accounts or seed demo organizations; production demo seeding refused | Implementation/review in progress |
| HHAX reliability | HTTP acceptance stays pending; subsequent polls confirm or report rejection without duplicate submission; pending attestation still blocks export | Implementation/review in progress |
| Branding/config | Current Serenity identity used in communication defaults; no guessed contact/provider IDs; legacy protocol identifiers remain compatible | In progress |
| Verification | Targeted regressions, broader baseline results, browser smoke and cache/route checks recorded | In progress |
| Handoff | Client requirements and remaining work distinguish development blockers from external go-live prerequisites | See CLIENT_REQUIREMENTS.md |

The user-added `docs/sow-trd/` folder is source material, not a release asset. It remains untouched and must not be committed or packaged with credentials.

## Architecture decisions

- Controllers remain thin adapters around existing domain services; do not introduce a second backend.
- Existing Sanctum/mobile/agent/e-sign contracts remain compatible, including legacy provider codes and webhook identifiers.
- HTTP request acceptance and asynchronous business confirmation are separate EVV states. Store the transaction reference before polling; retry status checks without re-posting an accepted visit.
- Preserve `APP_KEY` and encrypted records when restoring existing databases. New keys are for fresh disposable environments only.
- Release packaging includes runtime sources/assets through an explicit allowlist. Server `.env`, files and operational credentials are managed separately.
- Local tests use fake/log integrations and a separate DB. Do not run production sends, claims, portal filings, deploy scripts, or the full scheduler as a smoke test.

## Phase 4 — operational completion and acceptance

1. Resolve HHAX office/payer/attestation inputs, finish Implementation tests, obtain sign-off and production access.
2. Verify exact Serenity server configuration, MySQL, backups, queue workers, Reverb and individually approved scheduler jobs.
3. Validate real payer mappings, eligibility/claim lifecycle, Sigma/payroll reconciliation and e-sign delivery with authorized test cases.
4. Reconcile client/caregiver documents and verify portal agents with supervised cases and staff approval.
5. Role-based UAT and a documented production release/rollback checklist.

Stack stays Laravel/Blade. Next.js / React migration is cancelled — not in scope.
