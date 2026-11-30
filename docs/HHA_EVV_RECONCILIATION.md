# HHAX visit delivery and reconciliation

Phase 3 implementation, 2026-11-21. This describes application behavior; it is not evidence of HHAX production certification. No live requests were made during development.

## Delivery states

Visit delivery is stored in `schedules.metadata.hha_export`.

| Status | Meaning | Automatic next action |
| --- | --- | --- |
| `pending` | HHAX accepted the visit and returned a transaction ID, but final confirmation is not available | Poll that same transaction; do not POST the visit again |
| `synced` | The transaction is confirmed and an EVVMSID is available | No duplicate export |
| `rejected` | HHAX transaction payload explicitly reports Failed/Error/Rejected | Stop and review the validation error |
| `needs_review` | Submission outcome is ambiguous, transaction ID is missing, or 24 status checks remain unconfirmed | Stop automatic writes and reconcile the record with HHAX |

`external_id` may contain a transaction ID: it is NOT proof of final EVV acceptance. Only `evvmsid` plus a confirmed transaction establishes `synced`. Pending HTTP 200/204 responses do not pass Phase 1 confirmation tests. For a batch, a failed/pending detail prevents successful confirmation of the batch.

## Scheduling and concurrency

- Clean clock-out is committed locally before best-effort remote export. If a caller wraps clock-out in another transaction, export waits for that outer commit; rollback cancels it.
- `hha:sync-evv` also polls existing submissions, including legacy `synced` records missing an EVVMSID, using their stored transaction IDs. Local cancellation does not hide an already submitted transaction from reconciliation.
- Each poll persists `poll_attempts`, `last_polled_at`, and (while pending) `next_poll_at`. A minimum one-minute interval prevents tight polling; the existing hourly scheduler determines the normal frequency. At 24 unsuccessful checks the visit requires review.
- An ambiguous POST outcome is recorded before sending, so a transport timeout/crash after possible remote acceptance cannot trigger an automatic duplicate POST. This favors reconciliation over duplicate clinical visit creation.
- A per-visit cache lock prevents clock-out and the scheduler submitting concurrently. All application processes/hosts must share a lock-capable cache store; local file cache only coordinates processes on the same filesystem. The lock TTL covers caregiver/export/poll 401 retries and OAuth refresh timeouts.
- OAuth is reused until expiry. Cache keys include token host, client ID/secret and scope to isolate credential rotation and environments. Explicit Test connection still obtains a fresh token.
- Caregiver transport failures are recorded and do not abort the whole visit batch.
- Live sync/polling remains gated while attestation is Pending. The QA Phase 1 process temporarily approves runtime config only and restores it afterward.

## Human reconciliation

A `rejected` or `needs_review` status must be reviewed against the remote transaction/visit. Correct office NPI, provider/payer mapping or payload data as appropriate; confirm whether HHAX already created the visit before any new submission. Do not clear metadata and blindly rerun an export. There is no new automatic replay or remote delete/update behavior in this change.

The existing Phase 1 runner can inspect a transaction with `hha:phase1-test 5-002 --transaction-id=<id>` in the QA environment. Its detailed/raw output may contain sensitive visit data: keep it out of Git and shared logs. It does not update stored visit reconciliation state.

Still required from the client: HHAX-registered office/location NPI, payer/program confirmation (MI73 vs MI74), actual attestation status, allowlisted QA server egress if used, and HHAX sign-off/production credentials after testing. See `HHA_EVV_PHASE1.md`.

## Verification

Fake-HTTP/database tests exercise accepted → pending → confirmed without a second POST, explicit rejection, transient HTTP/connection failures, bounded polling, legacy records, missing transaction IDs, overlapping locks, OAuth reuse/rotation, old-record selection, caregiver failure, attestation gates, and clock-out commit/rollback boundaries.

```bash
php artisan test tests/Feature/HHA tests/Feature/Regression/HHAAttestationStatusTest.php tests/Feature/Schedule/ScheduleClockFlowTest.php tests/Unit/ScheduleClockServiceTest.php tests/Feature/Completion/RemainingFeaturesTest.php tests/Feature/Settings/HhaVaultTest.php
```

These tests use fake tokens/patients and do not establish live HHAX certification. Caregiver edit propagation, remote visit edits/deletes after local changes, and a staff reconciliation UI remain separate integration work.
