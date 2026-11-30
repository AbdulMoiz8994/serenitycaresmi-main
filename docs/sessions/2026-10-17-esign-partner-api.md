# 2026-10-17 — Partner e-sign API (Valora + DocuSign providers)

> Written for: the next developer / Claude chat. **No secrets, no names, no PHI** (see README).

## 1. Goal and outcome
Client wants an e-signature **API** that is not DocuSign-only, with the ability to choose **Valora native** or **DocuSign**. Done locally: `/api/esign/v1` + provider-aware send. Needs migrate + PR.

## 2. What we did (with proof)
- `FormEsignService::sendForSignature($submission, $provider)` — `valora` \| `docusign` \| `auto`.
- Org-scoped `api_keys.organization_id` + `scopes` (additive migration); middleware `esign.api`; `php artisan esign-api:token {org}`.
- Routes: POST send, GET submission, POST resend. Doc: [`docs/ESIGN_API.md`](../ESIGN_API.md).
- Staff fill/edit: optional `esign_provider` select (default `auto`).
- Staff send modal: primary vs secondary email (also-primary copy); enter primary when empty (saved on record); provider in modal; does not close on outside click.
- Chart packet **Send for e-signature** enabled → `POST forms-library/{type}/{id}/esign` via `PacketEsignService` (template per library code).
- Pest: `tests/Feature/Api/EsignApiTest.php` (+ prior branding tests still apply).

## 3. Decisions made (and why)
- Partner API key auth (option 4), not mobile/agent.
- Multi-provider per request; API default `valora`, UI default `auto`.
- Pure `docusign` does not email the Valora link.

## 4. What we decided NOT to do
- DocuSign Connect webhooks / status sync.
- SMS e-sign.
- Reworking TailAdmin global API Keys UI (artisan issues partner keys).

## 5. Limitations and risks
- DocuSign status after send is not polled back into Valora.
- Partner keys stored as plain strings in `api_keys.key` (same as existing TailAdmin keys).

## 6. Waiting on the client / other people
- Umair: migrate on deploy; issue partner key; optional DocuSign vault for `docusign`/`auto`.
- Client: which default provider they want partners to use.

## 7. Branches, PRs, state of the world
| Item | State |
|---|---|
| Local code | Implemented; PR when requested |

## 8. Next steps (in order)
1. PR → merge → `migrate --force`.
2. `php artisan esign-api:token {org}` → give key to partner.
3. Smoke POST `/api/esign/v1/send` with `provider=valora`.

## 9. Mistakes and lessons
- Existing DocuSign client was already there; gap was a first-class Valora provider + partner API surface.

## 10. Start prompt for the next chat
Partner e-sign API is at `/api/esign/v1` with providers valora/docusign/auto. Read `docs/ESIGN_API.md` and `docs/sessions/2026-10-17-esign-partner-api.md`.
