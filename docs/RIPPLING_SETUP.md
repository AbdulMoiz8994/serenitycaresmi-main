# Rippling payroll setup

Serenity uses **Rippling** for payroll (client decision). Do **not** use AccountantsWorld / Payroll Relief for live Serenity payroll.

## What the dashboard login is for

- Sign-in: https://app.rippling.com/sign-in  
- Use the Serenity admin login only to open Rippling and create an **API token**.  
- The Laravel app never authenticates with email/password.

## What the app needs

| Field | Where | Purpose |
|---|---|---|
| **API token** | Rippling → Developer → API credentials | `Authorization: Bearer …` |
| **Base URL** (optional) | Default `https://rest.ripplingapis.com` | Platform API v2 |
| **API version** (optional) | `RIPPLING_API_VERSION` / header | Dated `YYYY-MM-DD` pin |

Store the token in:

- **Settings → Credential Vault → Rippling**, or  
- Server `.env`: `RIPPLING_API_TOKEN=…`

## Create a token (in Rippling)

1. Log in as an admin who can manage API tokens.
2. Open **Developer → API credentials → New API token**.
3. Grant at least `companies.read` for connection tests; add worker / payroll scopes as payroll sync is built out.
4. Copy the token once and save it in the vault / `.env`.
5. In Serenity: **Global Settings → Integrations → Rippling → Test connection**.

Reference: [Rippling API quickstart](https://developer.rippling.com/documentation/rest-api/essentials/quickstart).

## Code map (this branch)

- Config: `config/rippling.php`
- Client: `app/Services/Payroll/RipplingClient.php`
- Vault key: `IntegrationCredential::KEY_RIPPLING`
- Connection test: `IntegrationConnectionTestService::testRippling()`

Full payroll batch sync (replacing AccountantsWorld export) is **follow-on work** after the token is available and scopes are confirmed.
