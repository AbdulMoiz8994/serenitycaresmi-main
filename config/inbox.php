<?php

/*
| Inbox + Messages (Sep 30 2026). Safe by default: nothing is transmitted and
| Gmail is read-only until these are turned on for production.
*/
return [
    // Send email / texts / faxes for real. false = saved and shown as "Test mode", not transmitted.
    'live_send' => (bool) env('INBOX_LIVE_SEND', false),
    // Email alone (Gmail API). Defaults to INBOX_LIVE_SEND so nothing changes until it is set, but lets email go
    // live while texts and faxes (RingCentral) stay in test mode.
    'email_live' => (bool) env('INBOX_EMAIL_LIVE', env('INBOX_LIVE_SEND', false)),
    // Write label / read / star / archive / trash changes back to Gmail.
    'gmail_write' => (bool) env('INBOX_GMAIL_WRITE', false),
    // Texts/calls older than this many days that are imported for the first time are filed as Addressed (history), not as work to do.
    'history_days' => (int) env('INBOX_HISTORY_DAYS', 7),
    'mailbox' => env('GOOGLE_WORKSPACE_DELEGATED_USER', ''),
    'agency_name' => env('INBOX_AGENCY_NAME', env('AGENCY_NAME', 'Serenity Cares LLC')),
    'sms_number' => env('INBOX_SMS_NUMBER', ''),
    'fax_number' => env('INBOX_FAX_NUMBER', ''),
    'office_signature' => env('INBOX_OFFICE_SIGNATURE', env('AGENCY_NAME', 'Serenity Cares LLC')),
    'confidentiality' => 'CONFIDENTIALITY NOTICE: This email may contain protected health information. If you received it in error, please delete it and notify the sender.',
    'initial_sync_days' => (int) env('INBOX_INITIAL_SYNC_DAYS', 30),
    'sync_max_messages' => (int) env('INBOX_SYNC_MAX', 200),
    // Messages: flag "Needs a reply" red after this many minutes; follow up "Waiting" after this many hours.
    'late_minutes' => (int) env('INBOX_LATE_MINUTES', 240),
    'followup_hours' => (int) env('INBOX_FOLLOWUP_HOURS', 48),
    'urgent_words' => ['fell', 'fall ', 'fallen', 'slipped', 'injur', 'hurt', 'bleed', 'hospital', 'emergency', ' er ', '911', 'ambulance', 'abuse', 'neglect', 'unsafe', "can't breathe", 'chest pain', 'unresponsive', 'passed out'],
];
