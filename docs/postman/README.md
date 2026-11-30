# Valora Postman collections

Local developer setup for the APIs documented under `docs/`.

## Import into Postman (GUI)

1. Open **Postman**
2. **Import** → select this folder (or the files below)
3. Import environment: `environments/Serenitycaresmi_Local.postman_environment.json`
4. For a live Sigma verify run, also import `environments/Serenitycaresmi_Local_Runtime.postman_environment.json` (created by bootstrap)
5. Select environment **Valora Local** / **Valora Local Runtime** in the top-right
6. Run collections in order: `01` → `05`

| File | Coverage |
|------|----------|
| `01_Auth.postman_collection.json` | Sanctum login / me / user / refresh |
| `02_Sigma_Import_API.postman_collection.json` | Staff Sigma remittance (CSV, lines, PDF, list, download) |
| `03_Payroll_Import_API.postman_collection.json` | Payroll import (**preview only**) |
| `04_Agent_API.postman_collection.json` | Agent `/api/agent/v1` + Sigma agent aliases |
| `05_Mobile_Caregiver_API.postman_collection.json` | Caregiver mobile read endpoints |

Fixtures live in `fixtures/` (CSV/PDF). Working directory for file uploads should be `docs/postman`.

## CLI verify (Newman) — same as Collection Runner

One-shot (bootstrap → run all → cleanup):

```powershell
powershell -ExecutionPolicy Bypass -File docs/postman/run-local-newman.ps1
```

Or step-by-step from repo root with `npx newman run … -e docs/postman/environments/Serenitycaresmi_Local_Runtime.postman_environment.json --working-dir docs/postman`.

Bootstrap seeds **disposable** `LOCAL-PM-*` claims (+ temp caregiver Employee link) only; cleanup deletes them.
