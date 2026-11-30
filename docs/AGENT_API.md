# Velora Agent API (v1)

For the AWS orchestrator. Each AI agent talks to Velora with its own token.

- Base URL: https://<velora-host>/api/agent/v1
- Header: Authorization: Bearer <token>, Accept: application/json
- Token: Staff & AI Agents → agent → "Regenerate API token" (shown once; the old one stops working).
- 403 = token is not an agent's. 423 = agent paused or turned off in Velora. 422 = validation. Limit: 240 calls/min per token.

## Endpoints

| Method | Path | Purpose |
|---|---|---|
| GET | /me | Agent profile, autonomy, permissions, scope, credential keys |
| POST | /heartbeat | Marks the agent as running. Returns open task count |
| POST | /activity | Log one unit of work |
| POST | /queue-items | Raise an approval, a problem (exception) or a human task |
| GET | /queue-items/{id} | Status of an item this agent raised |
| POST | /queue-items/{id}/withdraw | Agent no longer needs a decision |
| GET | /decisions?since=ISO8601 | Owner decisions on this agent's items (default: last 7 days) |
| GET | /tasks?status=todo,in_progress | Tasks assigned to this agent |
| POST | /tasks/{id}/claim | Start a task (todo → in_progress) |
| POST | /tasks/{id}/complete | Finish a task. "Asks first" agents put the result in the owner's approval queue |
| POST | /billing/sigma/import | Upload Sigma DHS EFT CSV/Excel (+ optional PDF) → post payments |
| POST | /billing/sigma/import/lines | Import parsed Sigma remittance JSON lines |
| POST | /billing/sigma/statement | Store Sigma remittance PDF only (no payment posting) |
| GET | /billing/sigma/statements | List stored Sigma PDFs |
| GET | /billing/sigma/statements/{id}/download | Download a stored Sigma PDF |

Full Sigma contract (CSV vs PDF, samples, curl): see [SIGMA_IMPORT_API.md](./SIGMA_IMPORT_API.md). Requires agent permission `edit_billing_claims_audit`.

### POST /activity
{"action": "Filed signed DHS-390", "status": "success|miss|escalated", "minutes_saved": 12, "detail": "...", "client_id": 156}
- Do not log "escalated" for items raised through /queue-items; Velora logs those itself.
- Auto-pause: with 20+ actions in 7 days and a miss rate over the ceiling (Settings), Velora pauses the agent, returns "paused": true, and puts a problem in the owner's queue.

### POST /queue-items
{
  "type": "approval | exception | human_task",
  "title": "Send DHS-390 packet for e-signature",
  "summary": "Client name · 6 pages ready",
  "severity": "normal | high | urgent",
  "due_in_hours": 6,
  "client_id": 156, "employee_id": null,
  "facts": [{"label": "Form", "value": "DHS-390"}],
  "evidence": "Why the agent is asking",
  "on_approve": "What the agent will do if approved",
  "on_reject": "What the agent will do if rejected",
  "action": {"key": "task.create | task.complete | <agent-side key>", "payload": {}},
  "external_ref": "your-unique-id",
  "link_url": "https://...", "link_label": "Open packet"
}
- external_ref makes the call idempotent (same ref → same item, 200 instead of 201).
- client_id must belong to the agency and be inside the agent's client scope.
- Velora runs task.create and task.complete itself on approval. Any other action key is carried out by the agent after it reads /decisions.

### GET /decisions
Each decision: id, type, status (approved | rejected | completed | dismissed), title, external_ref, action, resolved_at, decision {status, note, by, at, execution}.
Poll every 1–5 minutes with since = the last server_time you received.

## Recommended agent loop
1. POST /heartbeat every 5 minutes.
2. GET /tasks → claim → work → complete (with note).
3. Log each unit of work to /activity.
4. Need a human? POST /queue-items with a stable external_ref.
5. GET /decisions?since=… and act on approved/rejected items (rejected items carry the owner's note).
## Instant decisions (webhook)
Set AGENT_DECISION_WEBHOOK_URL and AGENT_WEBHOOK_SECRET in Velora's .env. After every owner decision Velora POSTs (right after its response, 5-second timeout):

    {"event":"decision","agent_slug":"forms","item":{...same shape as /decisions...},"sent_at":"..."}

Headers: X-Velora-Event: decision, X-Velora-Signature: sha256=<hex HMAC-SHA256 of the raw body with AGENT_WEBHOOK_SECRET>. Verify the signature, then act. Keep polling /decisions every 5–15 minutes as a safety net; decisions are safe to process twice (use item.id).

## Slack approvals
Set SLACK_APPROVALS_BOT_TOKEN (bot with chat:write), SLACK_APPROVALS_CHANNEL (channel ID), SLACK_SIGNING_SECRET and SLACK_APPROVER_MAP ("SlackUserId:VeloraUserId,..."). In the Slack app, turn on Interactivity with Request URL {APP_URL}/api/slack/interactions.
New agent approvals and problems are posted with Approve / Reject (problems: Mark fixed) buttons. Only mapped Slack users can decide; the decision is recorded as their Velora user, the Slack post is updated, and the agent gets the same webhook/decision as from the inbox.
