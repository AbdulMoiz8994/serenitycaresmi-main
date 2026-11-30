# Partner e-sign API — integration guide

External integrations send forms for electronic signature using **Valora’s built-in flow**, **DocuSign**, or **auto** (Valora email + DocuSign when configured).

| Resource | URL |
|---|---|
| Base API | `https://<host>/api/esign/v1` |
| OpenAPI (YAML) | `GET /api/esign/v1/openapi.yaml` |
| Swagger UI | `GET /api/esign/v1/docs` |
| This guide | `docs/ESIGN_API.md` |
| Spec source | `docs/openapi/esign-v1.yaml` |

No secrets in this doc — store API keys in your secret manager.

---

## 1. Architecture (what you are integrating)

```
Partner system
    │  Bearer / X-Api-Key (org + scope esign)
    ▼
/api/esign/v1/{send|library/send|submissions…}
    │
    ├─ FormEsignService (provider: valora | docusign | auto)
    │     ├─ Valora: FormEsignRequestMail → /esign/{token}
    │     └─ DocuSign: DocuSignClient envelope (when configured)
    │
    └─ PacketEsignService (library codes → FormTemplate + submission)
```

**Staff UI** (same services, session auth):

| Surface | Route |
|---|---|
| Forms Tracking fill/edit | `POST /forms/{template}` with `action=send_signature` |
| Chart Documents → Forms & signatures packet | `POST /forms-library/{client\|caregiver}/{id}/esign` |

Partners should use **`/api/esign/v1`** only. Staff routes require a logged-in Valora user + 2FA.

---

## 2. Authentication

Partners and mobile apps **never create keys themselves**. A Valora admin issues a key once and hands it over out-of-band (password manager, secure channel). The client stores it as a secret and sends it on every request.

### How mobile / other platforms get a token

| Who | How |
|---|---|
| Valora admin (**live** keys) | **Settings → Partner e-sign API** → Generate key → Copy (shown once) → share securely; Revoke anytime (admin login; no extra authenticator unlock) |
| Anyone (sandbox Try-it-out) | Enable testing mode in Settings → Security, then Swagger `/api/esign/v1/docs` → **Generate** (no login) |
| Valora admin / ops (CLI) | `php artisan esign-api:token {organization_id} --name="Partner Name"` |
| Mobile / partner backend | Receives the **live** key from Valora; store in env / secure storage — **not** in the app binary or git |

### Issue a key (CLI, shown once)

```bash
php artisan esign-api:token {organization_id} --name="Partner Name"
```

Copy the printed key immediately; it is not shown again in lists.

### Send on every request

- `Authorization: Bearer <key>` **or**
- `X-Api-Key: <key>`

Requirements:

- Key `active = true`
- `organization_id` set (org-scoped)
- Scope includes `esign`

Legacy global API keys from the TailAdmin UI **cannot** call this API (401).

### Revoke

```bash
php artisan esign-api:token {organization_id} --revoke={api_key_id}
```

### Rate limit

Authenticated endpoints: **60 requests / minute** per key (`throttle:60,1`). Docs routes are unauthenticated and unthrottled by that middleware.

---

## 3. Providers

| Value | Behavior | Typical `esign_channel` | `signing_url` |
|---|---|---|---|
| `valora` (API default) | Valora-branded email + `/esign/{token}` only. No DocuSign call. | `email_link` | Present while awaiting |
| `docusign` | DocuSign envelope only. **422** if not configured or no signer email. | `docusign` | `null` (signer uses DocuSign email) |
| `auto` | Valora email always; DocuSign when vault/env credentials work (best-effort). | `email_link` or `docusign` | Present if Valora token kept |

Staff UI “Send for e-signature” defaults to **`auto`** unless a provider is selected in the modal.

### DocuSign configuration (ops)

- Credential Vault → DocuSign, **or**
- Server env `DOCUSIGN_*` (see `.env.example`)

Without DocuSign credentials, use `provider=valora` (or `auto`, which still sends the Valora email).

---

## 4. Endpoints

Base: `https://<host>/api/esign/v1`

### 4.1 POST `/send` — single template

Creates a draft submission and sends it for signature.

**Body**

| Field | Required | Notes |
|---|---|---|
| `template_id` | yes | Must belong to the key’s org and be active |
| `subject_type` | yes | `client` or `caregiver` (caregiver → employee templates) |
| `subject_id` | yes | Must belong to the key’s org |
| `fields` | no | Object of field key → value |
| `provider` | no | Default `valora` |
| `email` | no | Override recipient; omit to use subject primary |
| `also_primary` | no | If `email` set, also mail the subject’s primary |

**Example**

```http
POST /api/esign/v1/send
X-Api-Key: <key>
Content-Type: application/json

{
  "template_id": 12,
  "subject_type": "client",
  "subject_id": 34,
  "fields": { "full_name": "Jane Doe" },
  "provider": "valora"
}
```

**200**

```json
{
  "ok": true,
  "submission": {
    "id": 99,
    "status": "awaiting_signature",
    "provider_requested": "valora",
    "esign_channel": "email_link",
    "esign_external_id": null,
    "esign_sent_at": "2026-10-19T12:00:00+00:00",
    "expires_at": "2026-11-02T12:00:00+00:00",
    "signed_at": null,
    "template_id": 12,
    "template_name": "Consent",
    "signing_url": "https://<host>/esign/…"
  }
}
```

### 4.2 POST `/library/send` — send by forms-library code

Same recipient/provider rules as `/send`, but you pass **library codes** (e.g. `SSHC-CA`) instead of a `template_id`. Valora resolves/creates org `FormTemplate` rows by slug and prefills from the chart. Same idea as chart **Documents → Forms & signatures**.

Legacy alias: `POST /packet` (same handler).

| Field | Required | Notes |
|---|---|---|
| `subject_type` | yes | `client` or `caregiver` |
| `subject_id` | yes | |
| `codes` | yes | Non-empty array of library codes; only `esign: true` codes are eligible |
| `provider` | no | Default `valora` |
| `email` | no | Override / enter recipient |
| `also_primary` | no | Copy to primary when override is set |
| `save_primary` | no | If subject has no email and `email` is set, persist it on the subject |

**Example**

```http
POST /api/esign/v1/library/send
Authorization: Bearer <key>
Content-Type: application/json

{
  "subject_type": "client",
  "subject_id": 34,
  "codes": ["SSHC-CA"],
  "provider": "valora",
  "email": "signer@example.com",
  "save_primary": true
}
```

**200**

```json
{
  "ok": true,
  "message": "1 form sent for e-signature.",
  "provider_requested": "valora",
  "sent": 1,
  "skipped": 0,
  "errors": [],
  "submission_ids": [101]
}
```

Partial success: some codes may be skipped (unknown, not esignable, missing PDF) with messages in `errors`. If **nothing** was sent and there were errors, the API returns **422**.

### 4.3 GET `/submissions/{id}`

Status for a submission in the key’s organization. Cross-org IDs return **404**.

### 4.4 POST `/submissions/{id}/resend`

```json
{ "provider": "valora" }
```

`provider` optional; defaults from prior `esign_channel` (`docusign` / `email_link`) or `valora`.

Fails with **422** if already `signed` or `voided`.

---

## 5. Errors

All error bodies:

```json
{ "ok": false, "error": "<code>", "message": "<human text>" }
```

| HTTP | `error` | When |
|---|---|---|
| 401 | `unauthenticated` | Missing/invalid key or key lacks `esign` + org |
| 404 | `not_found` | Template, subject, or submission not in org |
| 422 | `invalid` | Validation, DocuSign required but failed, no recipient, already signed, library send sent=0 |

Laravel validation failures may also return the standard `message` + `errors` shape (422) for malformed JSON fields.

---

## 6. Signer experience (Valora path)

1. Signer receives **FormEsignRequestMail** (subject/footer branded Valora).
2. Link: `https://<host>/esign/{signing_token}` (public; token is the secret).
3. Signer completes the form; status → `signed`; token cleared.
4. Links expire after **14 days** (`expires_at`); status may become `expired`.

Partners should poll `GET /submissions/{id}` (or listen for future webhooks if added later). There is **no partner webhook** in v1.

---

## 7. Integration checklist

1. Obtain org id from Valora admin.
2. Run `php artisan esign-api:token {org}` on the environment (Umair / ops — never commit the key).
3. Open `https://<host>/api/esign/v1/docs` and authorize with the key (Swagger “Authorize”).
4. Confirm a test client has a primary email (or pass `email` + optional `save_primary` on library send).
5. Call `POST /send` with a known `template_id`, or `POST /library/send` with an esignable library code.
6. With `MAIL_MAILER=log` locally, check `storage/logs/laravel-YYYY-MM-DD.log` for the message (daily channel).
7. Open `signing_url` from the response and complete a test signature.
8. `GET /submissions/{id}` until `status` is `signed`.

### Postman / curl

```bash
curl -sS -X POST "https://<host>/api/esign/v1/send" \
  -H "X-Api-Key: $ESIGN_KEY" \
  -H "Content-Type: application/json" \
  -d '{"template_id":12,"subject_type":"client","subject_id":34,"provider":"valora"}'
```

```bash
curl -sS "https://<host>/api/esign/v1/submissions/99" \
  -H "Authorization: Bearer $ESIGN_KEY"
```

---

## 8. Staff chart forms (same product, different auth)

Chart **Documents → Forms & signatures → Send for e-signature**:

- Modal: primary (enter if empty → saved), secondary, also-primary, provider.
- POST `forms-library/{type}/{id}/esign` with `codes[]`, `provider`, email choice fields.
- Implemented by `PacketEsignService` (staff passes the logged-in `User`).

Partner `POST /library/send` uses the same service with `user = null` (API-created submissions have no `created_by_user_id`).

---

## 9. Local / Swagger testing

```bash
php -S 127.0.0.1:8000 -t public server.php
php artisan esign-api:token 1 --name="Local partner"
# Swagger + Test lab: http://127.0.0.1:8000/api/esign/v1/docs

php artisan test tests/Feature/Api/EsignApiTest.php
php artisan test tests/Unit/Services/FormEsignServiceTest.php
php artisan test tests/Unit/Services/PacketEsignServiceTest.php
```

### Recommended Try-it-out flow

1. Open `/api/esign/v1/docs` → **Test lab**.
2. Set **Testing mode** dropdown to **Enabled** → **Save testing mode** (or Settings → Security → same dropdown).
3. Paste API key → **Authorize Swagger**.
4. Enter your inbox → **Create sandbox fixtures** (`POST /sandbox/setup`).
5. Use **Provider sample** dropdown → **Copy JSON**.
6. Open **POST /send** (or `/library/send`) → paste → **Execute**.
7. For Valora/auto: open `signing_url` or check `MAIL_MAILER=log` → `storage/logs/laravel-YYYY-MM-DD.log`.
8. Poll **GET /submissions/{id}** until `signed`.

**Testing mode** is stored in global settings (`flags.esign_testing_mode`) — a **Disabled / Enabled** dropdown, not an `.env` value. Production `/send` still works when testing mode is off; only sandbox fixture helpers are gated.

### Provider evaluation matrix

| Scenario | Body example | Pass criteria |
|---|---|---|
| Valora happy path | `sample_requests.valora` | 200, `email_link`, `signing_url`, mail received |
| DocuSign configured | `sample_requests.docusign` | 200, `docusign`, `esign_external_id`, no Valora mail |
| DocuSign missing | same | 422 `invalid` |
| Auto without DocuSign | `sample_requests.auto` | 200, Valora mail, usually `email_link` |
| Auto with DocuSign | same | 200, mail + may be `docusign` |
| Secondary + primary | `valora_secondary_and_primary` | two Valora mails |
| Library codes | `library_valora` → `POST /library/send` | `sent >= 1`, library PDF present |
| Auth failure | no key | 401 |
| Cross-org id | other org’s submission | 404 |

### Ideas for even easier / stricter testing (not all built)

| Idea | Why | Status |
|---|---|---|
| Sandbox fixtures + Test lab UI | Real IDs + provider bodies without guessing | **Built** |
| Provider-specific OpenAPI examples | Compare valora vs docusign vs auto in Swagger | **Built** |
| Expected-result hints per sample | Know what “good” looks like | **Built** |
| Partner webhooks on `signed` | Avoid polling | Not in v1 — poll GET |
| Idempotency-Key header | Safe retries from partners | Future |
| `dry_run=true` on send | Validate payload without mailing | Future |
| Read-only `GET /templates` | Discover template ids without sandbox | Future |
| Contract tests in CI against OpenAPI | Spec drift detection | Future (Pest covers behavior today) |
| Staging DocuSign demo account | Prove envelope path before go-live | Ops / vault |

---

## 10. Related code

| Piece | Location |
|---|---|
| Routes | `routes/api.php` (`esign/v1`) |
| Controller | `app/Http/Controllers/Api/Esign/EsignApiController.php` |
| Docs / Swagger | `app/Http/Controllers/Api/Esign/EsignDocsController.php` |
| Auth middleware | `app/Http/Middleware/AuthenticateEsignApiKey.php` |
| Token command | `app/Console/Commands/IssueEsignApiTokenCommand.php` |
| Core send | `app/Services/FormEsignService.php` |
| Library send service | `app/Services/PacketEsignService.php` |
| Feature tests | `tests/Feature/Api/EsignApiTest.php` |
| Unit tests | `tests/Unit/Services/FormEsignServiceTest.php`, `PacketEsignServiceTest.php` |
