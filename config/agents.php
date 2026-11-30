<?php

/*
| AI agent integration settings. Everything here is OFF until the values are set
| in .env, so staging and production behave safely before the agents go live.
*/
return [

    // Instant decisions: app POSTs each owner decision to the orchestrator.
    // Body is JSON; header X-Serenitycaresmi-Signature (and legacy X-Velora-Signature)
    // = "sha256=" . HMAC-SHA256(body, secret).
    'decision_webhook_url' => env('AGENT_DECISION_WEBHOOK_URL'),
    'webhook_secret' => env('AGENT_WEBHOOK_SECRET'),
    'webhook_timeout' => (int) env('AGENT_WEBHOOK_TIMEOUT', 5),

    // Slack approvals: new agent approvals/problems are posted to a channel with
    // Approve / Reject buttons. Interactivity URL: {APP_URL}/api/slack/interactions
    'slack' => [
        'bot_token' => env('SLACK_APPROVALS_BOT_TOKEN'),
        'channel' => env('SLACK_APPROVALS_CHANNEL'),
        'signing_secret' => env('SLACK_SIGNING_SECRET'),
        // Who may decide from Slack: "SlackUserId:VeloraUserId,SlackUserId:VeloraUserId"
        'approvers' => env('SLACK_APPROVER_MAP', ''),
    ],
];