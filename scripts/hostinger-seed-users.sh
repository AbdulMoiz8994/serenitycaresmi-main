#!/usr/bin/env bash
set -euo pipefail
# Retired: this script used to install demo accounts on the production host and
# overwrite deployed source from /tmp. It must not be used for provisioning.
echo "ERROR: Production demo seeding is disabled. Invite real staff through My Staff; use UserSeeder only on local/staging/testing databases." >&2
exit 1
