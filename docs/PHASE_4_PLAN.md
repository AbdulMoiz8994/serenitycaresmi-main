# Phase 4 — Operational Completion, Production Runbook & Acceptance Plan

Updated: 2026-11-23. Working branch: `feat/phase-4`.
Parent branch: `feat/phase-3` (Commit `8c28710db594cc30a41e14fdd9554d7d1523c6e5`).

---

## 1. Executive Scope

Phase 4 establishes complete operational readiness for Serenity Cares LLC on the stabilized Laravel/Blade application. It transitions the system from developer-isolated verification to production operational safety.

**Strict Stack Boundaries:**
- The existing PHP 8.2+ / Laravel 12, Blade, Tailwind CSS 4, Alpine.js, and Vite architecture is preserved.
- Next.js / React migration is cancelled and out of scope.
- No live external API calls (HHAX, Claim.MD, Availity, RingCentral, Gmail, State portals) are made without verified credentials and explicit client sign-off.
- HHAX live synchronization remains gated until production credentials and remaining payer/ops confirmations are in place (office NPI and attestation are already confirmed).

---

## 2. Work Packages & Implementation Tasks

| Work Package | Focus Area | Eligible Without Client Access? | Tasks |
|---|---|---|---|
| **WP 4.1: Production Runbook & Rollback** | Operations & Deployment | **Yes (Internal)** | Document step-by-step production release runbook, backup strategy, server environment verification, supervisor config, and immediate rollback procedures. |
| **WP 4.2: Scheduler & Queue Safety** | Background Workers & Automation | **Yes (Internal)** | Audit and enforce safeguards across all scheduled jobs in `routes/console.php`. Ensure every automated action is idempotent, checks connection status, and respects environment gates. |
| **WP 4.3: Payer & Claims Verification Harness** | Billing & Portability | **Yes (Internal)** | Build and test payer mapping matrix (supporting MI73 Home Health vs MI74 Home Help) and Claim.MD / Availity mock verification harness. |
| **WP 4.4: Supervised Agent & Document Safety** | Intake, Documents, Agents | **Yes (Internal)** | Verify human supervision gates on automated background agents; document document migration reconciliation procedures. |
| **WP 4.5: External Integration Certification** | Live HHAX, Claim.MD, Availity | **No (Client Dependent)** | Blocked on client credentials, NPI, payer confirmation, and Michigan EVV attestation sign-off. |

---

## 3. Explicit Client Dependency Gate

Tasks requiring external client authorization or third-party input are strictly gated:

### Priority 1: High Blockers (Required for Live External Synchronization)
1. **HHAX Registered Office NPI (`HHA_OFFICE_NPI`):** Required to resolve `101007 Office is not found` on visit aggregations and obtain live EVVMSID.
2. **Payer Selection Confirmation:** Confirm whether clinical services bill under **MI73** (Home Health, procedure `G0151:TS:0420`) or **MI74** (Home Help, procedure `T1019:CG`), contracted procedure codes, and authorization rules.
3. **Michigan Third-Party EVV Attestation:** Attestation submission date and approval status from Michigan Department of Health and Human Services (MDHHS) / HHAX EDI. Live sync remains blocked while `HHA_ATTESTATION_STATUS=pending`.
4. **HHAX Production API Credentials:** Production client ID, secret, and API base URL upon implementation QA sign-off.
5. **Hosting Server Egress IP Allowlisting:** Public IP address of the production application server for HHAX firewall allowlisting.
6. **Production Infrastructure Ownership:** Domain name, production server access, MySQL version, queue worker process manager (Supervisor/systemd), Reverb daemon, and automated backup storage location.
7. **Claim.MD Account & Payer Enrollment:** Production Claim.MD account approval, payer enrollment for Michigan Medicaid / managed care plans, and 837P / 835 ERA setups.

### Priority 2: Medium Prerequisites (Outbound Communications & Signing)
8. **Public Contact & Mailbox Details:** Serenity public phone, fax, official notification email (`noreply@serenitycaresmi.com`), and physical office address.
9. **E-Sign Platform Confirmation:** Client decision on native in-app e-signing versus external DocuSign integration, including API credentials if DocuSign is chosen.
10. **Google Drive Document Source Folders:** Source folder structure, member files verification, and staff reviewer assignment for document migration sign-off.
11. **State Portal Access & Supervision:** Staff reviewer assignment and supervised portal automation approval.

---

## 4. Rollback and Disaster Recovery Plan

1. **Pre-Deployment Backup:**
   - Full MySQL dump: `mysqldump -u <user> -p <database> | gzip > backup_pre_phase4_$(date +%Y%m%d%H%M%S).sql.gz`
   - Existing `.env` preservation check.
   - Vite manifest and public assets archive.
2. **Atomic Release via Symlink:**
   - Releases deployed to `/var/www/serenity/releases/<release_id>` with symlink to `/var/www/serenity/current`.
   - If deployment verification fails, revert symlink to previous release in < 5 seconds:
     ```sh
     ln -sfn /var/www/serenity/releases/<previous_id> /var/www/serenity/current
     php /var/www/serenity/current/artisan optimize:clear
     php /var/www/serenity/current/artisan queue:restart
     ```
3. **Forward-Only Database Migrations:**
   - Migrations in Phase 3 and Phase 4 are additive.
   - In the event of a rollback, previous application code remains forward-compatible with added columns and indices.

---

## 5. Acceptance Criteria

1. `docs/PRODUCTION_RELEASE_RUNBOOK.md` is complete, providing explicit commands for deployment, supervisor, backups, and rollback.
2. Scheduler and queue safety audit confirmed: all 18 scheduled tasks in `routes/console.php` are idempotent, guarded against unconfigured services, and respect dry-run/testing isolation.
3. Automated test suites pass across security, EVV reliability, payroll/billing portability, and release packaging.
4. Headed browser UAT tests pass across all core modules and user roles.
5. `feat/phase-4` is committed and pushed to `origin/feat/phase-4`.
