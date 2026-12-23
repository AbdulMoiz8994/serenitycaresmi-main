# 2026-12-23 — HHAX Phase 1: dummy data and a real-data guard

> Written for: the next developer / Claude chat. No secrets, no names, no PHI.

## 1. Goal and outcome
Make HHAeXchange Phase 1 sandbox scenarios 2-001 … 10-001 safe to run on the live server, which holds real caregiver and client data.
Done in code on branch `codex/hha-phase1-dummy-data` (pull request to `master`, owner reviews). **Not merged, not deployed, not run on the server.**
1-001 (authenticate) already passed on the live server today with the QA credentials.

## 2. What we did (with proof)
- Found **[verified in code]** that `hha:phase1-test` fell back to the first real caregiver and the latest real clocked visit when no id was given,
  and silently created a "Phase1 Caregiver" row if there was none. 9-001 and 10-001 also send a caregiver, so they had the same problem.
- New `hha:phase1-prepare` (`--dry-run`): creates the 5 HHAX QA clients, 1 fake caregiver and 2 completed 4-hour visits on the existing
  organization. Idempotent, additive, events off, no HTTP. Prints the ids and the exact next commands.
- New `hha:phase1-cleanup` (`--dry-run`, `--force`): deletes only marked dummy rows; keeps a dummy client/caregiver that has anything else attached.
- `hha:phase1-test`: 2-001 … 7-001, 9-001 and 10-001 now refuse without `--employee-id` / `--schedule-id`, refuse non-dummy rows unless
  `--allow-real-data`, refuse an incomplete caregiver (no birth date, no full address) instead of sending a made-up value, and refuse to run
  when HHAX is set to production. The "Phase1 Caregiver" creation is gone. 8-001, 4-002, 5-002 need only an id from HHAX and are unchanged.
- The 5 patients now live in `App\Services\HHA\HHAPhase1DummyData`; `HhaMiTestPatientsSeeder` uses it (still works, local/test only).
- Tests: new `tests/Feature/HHA/HHAPhase1DummyDataTest.php` (25 tests). Older HHA tests that used ordinary rows now pass `allow_real_data`.
- **[verified]** `php artisan test --testsuite=Unit,Feature --compact --filter=Hha`: 81 passed, 1 failed. The failure is
  `EvvStatusWorkflowTest` (completed visits with local EVV), which also fails on `master` before this change. Also ran prepare, a second
  prepare, cleanup dry-run, cleanup and a refused 2-001 by hand on a throwaway SQLite database.

## 3. Decisions made (and why)
- Dummy clients are saved as status `Discharged`, the caregiver as `Inactive` + `evv_exempt`, visits with `evv_status = false`: so the monthly
  eligibility re-check, background-check batch, hourly `hha:sync-evv` (visits and caregivers) skip them. (Claude's choice; owner may change.)
- Prepare never creates an organization or location and never uses the seeder trait (it can create another agency's organization).
- Markers: caregiver and visits `metadata.hhax_phase1_dummy`; clients `mco_name = 'HHAX MI QA (MI73)'` plus the 5 fixed member ids (clients have no metadata column).

## 4. What we decided NOT to do
- Did not "fix" state `MI` on the Mississippi towns: HHAX supplied it that way.
- Did not remove `hha:configure-mi-qa --seed-patients` (it runs `db:seed`); the docs now say local/test only. Consider removing it later.
- Did not touch the server, the scheduler, or any credential.

## 5. Limitations and risks
- Not run against MySQL or the real sandbox. The JSON lookup `metadata->hhax_phase1_key` is standard on both, but only SQLite was exercised.
- Dummy visits show in reports and visit lists until cleanup. Billing needs a verified check-in and an authorization, payroll a verified check-in
  **[read in code]**; the dummy rows have neither, so they are not billed or paid.
- Not fully audited: every report and workflow queue that lists completed visits.
- A "Phase1 Caregiver" row from an older run (email `phase1.caregiver@example.com`) is not removed by cleanup because it cannot be proven dummy.
- Whether HHAX accepts the dummy caregiver (made-up SSN default `999999999`, licence default from `config/hha.php`) is only known by running 2-001.

## 6. Waiting on the client / other people
Nothing new. Still open from before: production payer (MI73 or MI74) and production credentials after sign-off.

## 7. Branches, PRs, state of the world
| Item | State |
|---|---|
| `codex/hha-phase1-dummy-data` | Pushed, pull request to `master`, owner reviews and merges |
| Server | Unchanged; 1-001 passed 2026-12-23 |

## 8. Next steps (in order)
1. Umair: review and merge, deploy, then on the server `hha:phase1-prepare --dry-run`, `hha:phase1-prepare`, then the scenarios in the printed order.
2. Umair: send HHAX the results; after sign-off run `hha:phase1-cleanup --dry-run` then `hha:phase1-cleanup`.
3. Claude: if 4-002/5-002 still fail on the office NPI, look there next.

## 9. Mistakes and lessons
- First prepare run on an empty SQLite database failed: `clients.office_location` is NOT NULL (default "Michigan"). The tests had a location, the real
  case may not. Fixed by leaving the column out when no location exists; the test now covers it.

## 10. Start prompt for the next chat
"Read CLAUDE.md, docs/HANDOFF.md and docs/sessions/2026-12-23-hhax-dummy-data.md. The dummy-data branch is merged and deployed; help me run the Phase 1
scenarios 2-001 to 10-001 on the server one command at a time and record each result."
