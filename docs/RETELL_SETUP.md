# Retell AI setup (wellness / AI Secretary calls)

Retell powers outbound wellness phone calls. The app talks to Retell over the **API**, not the dashboard email/password.

## What the client login is for

- **Dashboard:** https://dashboard.retellai.com/  
- Use the Serenity Retell login only to open the dashboard and copy keys.  
- Do **not** put the dashboard password in `.env` or Git.

## Keys the app needs

| Env var | Where in Retell | Used for |
|---|---|---|
| `RETELL_API_KEY` | API Keys | Authenticate API calls |
| `RETELL_AGENT_ID` | Agents → wellness / AI Secretary agent | Which voice agent places the call |
| `RETELL_FROM_NUMBER` | Phone Numbers (E.164, e.g. `+1…`) | Caller ID |
| `RETELL_WEBHOOK_SECRET` | Agent / account webhook settings | Verify `POST /api/webhooks/retell` |

Optional: `RETELL_TIMEOUT` (seconds, default 30).

## Server steps (Hostinger / production)

1. Log into the Retell dashboard with the client account.
2. Create or select the wellness agent; copy its `agent_…` id.
3. Create an API key; copy it once.
4. Buy/assign a phone number; copy E.164 format.
5. Point the Retell webhook to:  
   `https://app.serenitycaresmi.com/api/webhooks/retell`  
   and copy the signing secret.
6. On the server `.env` (never overwrite other keys):

```ini
RETELL_API_KEY=...
RETELL_AGENT_ID=agent_...
RETELL_FROM_NUMBER=+1...
RETELL_WEBHOOK_SECRET=...
```

7. Clear config cache:

```bash
php artisan config:clear && php artisan config:cache
```

8. In the app: **Global Settings → Integrations → Retell** → Test connection  
   (or rely on `RetellClient::testConnection()` / wellness UI “AI Secretary connected”).

## Code map

- Config: `config/retell.php`
- Client: `app/Services/Integrations/RetellClient.php`
- Webhook: `routes/api.php` → `webhooks.retell`
- Wellness: `WellnessCallService`, `WellnessCampaignService`, EVV reminders (optional call path)

Until `RETELL_API_KEY` + `RETELL_AGENT_ID` are set, wellness stays in “AI Secretary isn’t connected” mode and no live Retell calls are placed.
