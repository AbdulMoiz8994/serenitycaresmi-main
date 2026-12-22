<?php

/*
 * Settings "code to save" switch.
 *
 * true (default): locked Settings sections (Credential Vault, billing, security...) need a fresh
 *                 authenticator code, or the password when no authenticator is set up, before they save.
 * false:          the code / password step is skipped. Owner-only access, the change history and the
 *                 stale-edit check still apply. Set SETTINGS_REQUIRE_UNLOCK=false in .env only while
 *                 loading credentials, then remove the line (or set it to true) again.
 */
return [
    'required' => filter_var(env('SETTINGS_REQUIRE_UNLOCK', true), FILTER_VALIDATE_BOOLEAN),
];
