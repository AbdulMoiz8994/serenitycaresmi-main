# Phase 3 deployment changes

This repository deploys **`master`**, not the `main` branch described in older
Valora handoff notes. Work on a `codex/` feature branch and review the change before
merging. No production deployment was performed during this cleanup.

## Release construction

After `npm ci` and `npm run build`, run:

```sh
python3 scripts/test-release.py
python3 scripts/package-release.py --output serenitycaresmi.zip
```

The packager includes application source, configuration, routes, resources,
libraries, migrations/seeders/factories, public runtime assets, Composer manifests,
the deployment script, and the e-sign OpenAPI contract. It requires the compiled
Vite manifest and essential Laravel entry points. Symlinks are never packaged.

It excludes workstation folders/history, all environment files, credentials
documents, live storage/uploads, local databases, cached configuration, source
backups, browser fixtures, and public diagnostic PHP files. `vendor` is installed
on the server; `node_modules` and development/test tools are not released.

The GitHub workflow runs on pushes to `master` only. A merged pull request
already causes a push; a second pull-request-closed deployment is unnecessary.

## Existing production application

`deploy.sh` preserves the existing server `.env`, aborts if it is missing, clears
previous release caches, installs locked Composer dependencies, and applies
forward migrations. It never generates an encryption key, resets the database,
or seeds demo users/organizations/roles. Ordinary deploys must not reset existing
account passwords or agency identity.

The `DatabaseSeeder` and `UserSeeder` explicitly refuse environments other than
local, staging, and testing. The root guard runs before creating any demo agency,
lookup, role or user records. The old `hostinger-seed-users.sh` command is retired and exits without
changing anything. Production staff should use the account invitation/setup
flow. Any required permission/bootstrap change needs a separately reviewed
migration/provisioning step; do not restore automatic demo seeding.

Explicit `RolesAndPermissionsSeeder` provisioning is additive and syncs the current
staff-access catalog without resetting customized staff-type defaults. Re-running
it preserves existing custom/catalog grants; it is not a mechanism for revoking
permissions. Use the staff permission editor for deliberate grants/revocations.
The configured Administrator/Owner retains the catalog's existing all-boxes policy.

## Operator follow-up

- Inspect whether the tracked SSH private key is still authorized anywhere;
  rotate/revoke it if it has been used. Never print or paste the key.
- Phase 3 removes workstation credentials/history from the Git index while preserving
  the local files. Address existing repository history using the agreed repository-owner process. The release
  allowlist does **not** remove secrets from historical commits.
- Previous releases zipped the whole working directory. Check the existing
  server application directory for `.ssh`, shell/database histories, credentials
  documents and public diagnostics. The new release does **not** delete existing
  server files; back up and remove verified unwanted artifacts separately.
- Review existing demo/dev accounts and any production 2FA exceptions. Blocking
  future demo seeding does **not** disable already provisioned accounts.
- Confirm the real server application path, database identity, PHP extensions,
  persistent queue workers and intended scheduled jobs. Do not enable all
  scheduled jobs merely to test deployment: some send real messages or claims.
- Preserve the original production `APP_KEY` when restoring its database; encrypted
  vault/chart fields depend on it.

Verification: `scripts/test-release.py` checks ZIP contents against planted secret,
upload, symlink and diagnostic fixtures, requires runtime assets, and executes
`deploy.sh` with stubbed application commands to verify preservation/no-seeding.
`tests/Feature/Security/DemoUserSeederTest.php` verifies protected environments
leave accounts unchanged and demo provisioning remains available for tests.
