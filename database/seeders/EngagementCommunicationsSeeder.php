<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Models\Communication;
use App\Models\Employee;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\Concerns\SeedsOrganizationContext;
use Illuminate\Database\Seeder;

/**
 * Populate the Communications module with realistic, BIDIRECTIONAL demo traffic so
 * the unified log and the new Gmail-style Inbox both look alive: email threads that
 * go out AND come back, SMS in/out, an eFax exchange with a physician's office, and
 * wellness calls carrying AI summaries.
 *
 * Demo-safe: every row is a stored record only (no channel is dispatched), and every
 * external address uses a *.example / example.com sink so nothing can reach a real
 * inbox or a government mailbox. Idempotent via provider_message_id = "seed-eng-*".
 *
 * Also dedupes stale exact-duplicate outbound rows (same subject + party + channel)
 * that earlier sessions left behind — e.g. the doubled "Home Help Invoice" entries.
 */
class EngagementCommunicationsSeeder extends Seeder
{
    use SeedsOrganizationContext;

    public function run(): void
    {
        // Resolve the org from real data rather than by name — the demo's clients may
        // live under an org whose name doesn't match, and a firstOrCreate-by-name would
        // otherwise spin up an empty org. Pick the org that actually owns clients.
        $orgId = Client::query()
            ->selectRaw('organization_id, COUNT(*) as c')
            ->whereNotNull('organization_id')
            ->groupBy('organization_id')
            ->orderByDesc('c')
            ->value('organization_id');

        if ($orgId === null) {
            $this->command?->warn('EngagementCommunications skipped: no clients found.');

            return;
        }

        $staff = User::where('email', 'staff@serenitycaresmi.com')->first()
            ?? User::where('organization_id', $orgId)->first();
        $senderId = $staff?->id;

        // Pull a few real parties so the threads reference actual records (and the
        // "related" chip links back to the client/caregiver profile).
        $clients = Client::query()
            ->where('organization_id', $orgId)
            ->orderBy('id')
            ->limit(6)
            ->get();
        $employees = Employee::query()
            ->where('organization_id', $orgId)
            ->orderBy('id')
            ->limit(6)
            ->get();

        if ($clients->isEmpty()) {
            $this->command?->warn('EngagementCommunications skipped: no clients found.');

            return;
        }

        $c1 = $clients->get(0);
        $c2 = $clients->get(1) ?? $c1;
        $c3 = $clients->get(2) ?? $c1;
        $e1 = $employees->get(0);
        $e2 = $employees->get(1) ?? $e1;

        $threads = $this->threadDefinitions($c1, $c2, $c3, $e1, $e2);

        $created = 0;
        foreach ($threads as $t) {
            foreach ($t['messages'] as $idx => $m) {
                $ref = 'seed-eng-'.$t['key'].'-'.$idx;
                $inbound = $m['dir'] === Communication::DIRECTION_INBOUND;

                $attrs = [
                    'organization_id' => $orgId,
                    'related_type' => $t['related_type'],
                    'related_id' => $t['related_id'],
                    'channel' => $t['channel'],
                    'direction' => $m['dir'],
                    'subject' => $t['subject'],
                    'body' => $m['body'],
                    'status' => $m['status'],
                    'sender_id' => $inbound ? null : $senderId,
                    'recipient_type' => $t['recipient_type'],
                    'recipient_id' => $t['recipient_id'],
                    'recipient_name' => $t['party'],
                    'recipient_email' => $t['party_email'] ?? null,
                    'recipient_phone' => $t['party_phone'] ?? null,
                    'recipient_fax' => $t['party_fax'] ?? null,
                    'sent_at' => Carbon::parse($m['at']),
                    'read_at' => $inbound ? ($m['read'] ?? null) : Carbon::parse($m['at']),
                    'metadata' => array_filter([
                        'seed_ref' => $ref,
                        'ai_summary' => $m['ai_summary'] ?? null,
                        'party_type' => $t['party_type'] ?? null,
                    ], fn ($v) => $v !== null),
                ];

                if (! empty($m['triage_category'])) {
                    $attrs['ai_triage_category'] = $m['triage_category'];
                }
                if (! empty($m['triage_priority'])) {
                    $attrs['ai_triage_priority'] = $m['triage_priority'];
                }
                if (! empty($m['concern'])) {
                    $attrs['concern_flagged'] = true;
                }

                Communication::updateOrCreate(['provider_message_id' => $ref], $attrs);
                $created++;
            }
        }

        $deduped = $this->dedupeStaleDuplicates($orgId);

        $this->command?->info("EngagementCommunications — seeded {$created} bidirectional rows across "
            .count($threads)." threads (email, SMS, eFax, calls); deduped {$deduped} stale duplicate rows.");
    }

    /**
     * Soft-delete exact-duplicate outbound rows left by earlier sessions: same
     * subject + party + channel + direction, keep the most recent. Never touches
     * rows this seeder owns (they have unique provider_message_id values).
     */
    protected function dedupeStaleDuplicates(int $orgId): int
    {
        $rows = Communication::query()
            ->where('organization_id', $orgId)
            ->where('direction', Communication::DIRECTION_OUTBOUND)
            ->whereNull('provider_message_id')
            ->get(['id', 'subject', 'recipient_name', 'channel', 'created_at']);

        $deleted = 0;
        $rows
            ->groupBy(fn ($r) => strtolower(trim((string) $r->subject)).'|'
                .strtolower(trim((string) $r->recipient_name)).'|'.$r->channel)
            ->each(function ($group) use (&$deleted) {
                if ($group->count() < 2 || trim((string) $group->first()->subject) === '') {
                    return;
                }
                // Keep the newest; soft-delete the rest.
                $group->sortByDesc('created_at')->slice(1)->each(function ($r) use (&$deleted) {
                    Communication::whereKey($r->id)->delete();
                    $deleted++;
                });
            });

        return $deleted;
    }

    protected function threadDefinitions($c1, $c2, $c3, $e1, $e2): array
    {
        $c1name = $this->clientName($c1);
        $c2name = $this->clientName($c2);
        $c3name = $this->clientName($c3);
        $e1name = $e1 ? trim((string) $e1->name) : 'Amina Yusuf';
        $e2name = $e2 ? trim((string) $e2->name) : 'Layla Hassan';
        $e1name = $e1name !== '' ? $e1name : 'Amina Yusuf';
        $e2name = $e2name !== '' ? $e2name : 'Layla Hassan';

        $agency = 'Supportive Solutions Home Care';

        return [
            // 1) DHS / MDHHS Adult Services worker — the manual Home Help correspondence.
            [
                'key' => 'mdhhs-worker-'.$c1->id,
                'channel' => Communication::CHANNEL_EMAIL,
                'subject' => 'Home Help authorization — '.$c1name.' (case renewal)',
                'party' => 'D. Okafor · MDHHS Adult Services',
                'party_email' => 'asw.okafor@demo.mdhhs.example',
                'party_type' => 'agency',
                'related_type' => Client::class,
                'related_id' => $c1->id,
                'recipient_type' => Client::class,
                'recipient_id' => $c1->id,
                'messages' => [
                    [
                        'dir' => Communication::DIRECTION_OUTBOUND,
                        'status' => Communication::STATUS_SENT,
                        'at' => now()->subDays(9)->setTime(9, 12),
                        'body' => "Hi Ms. Okafor,\n\nAttached is the signed DHS-390 and the updated care plan for {$c1name} for the upcoming authorization period. Monthly Home Help hours requested: 116. Please let us know if anything else is needed for the renewal.\n\nThank you,\nOffice Coordinator\n{$agency}",
                    ],
                    [
                        'dir' => Communication::DIRECTION_INBOUND,
                        'status' => Communication::STATUS_RECEIVED,
                        'at' => now()->subDays(8)->setTime(14, 3),
                        'read' => now()->subDays(8)->setTime(15, 0),
                        'body' => "Received, thank you. The care plan looks complete. I've routed the reauthorization for supervisor sign-off — you should see the updated authorization in the portal within 5–7 business days. I approved 112 hours/month (slightly under your request; see the functional assessment).\n\nD. Okafor",
                        'triage_category' => Communication::TRIAGE_CATEGORY_BILLING,
                    ],
                    [
                        'dir' => Communication::DIRECTION_OUTBOUND,
                        'status' => Communication::STATUS_SENT,
                        'at' => now()->subDays(8)->setTime(16, 20),
                        'body' => "Understood — 112 hours/month works. We'll adjust the schedule accordingly and watch the portal for the authorization letter. Appreciate the quick turnaround.",
                    ],
                ],
            ],

            // 2) Family member — daughter checking in (inbound-led, needs reply then resolved).
            [
                'key' => 'family-'.$c2->id,
                'channel' => Communication::CHANNEL_EMAIL,
                'subject' => 'Question about mom\'s Thursday visit',
                'party' => 'Sara (daughter of '.$c2name.')',
                'party_email' => 'sara.family@example.com',
                'party_type' => 'family',
                'related_type' => Client::class,
                'related_id' => $c2->id,
                'recipient_type' => Client::class,
                'recipient_id' => $c2->id,
                'messages' => [
                    [
                        'dir' => Communication::DIRECTION_INBOUND,
                        'status' => Communication::STATUS_RECEIVED,
                        'at' => now()->subDays(2)->setTime(19, 41),
                        'read' => now()->subDays(2)->setTime(20, 5),
                        'body' => "Hi, quick question — will {$e1name} still be coming Thursday morning? Mom has a doctor's appointment at 11 and I want to make sure the timing works. Also she mentioned the shower chair is loose. Thanks so much for everything.",
                        'triage_category' => Communication::TRIAGE_CATEGORY_SCHEDULING,
                    ],
                    [
                        'dir' => Communication::DIRECTION_OUTBOUND,
                        'status' => Communication::STATUS_SENT,
                        'at' => now()->subDays(2)->setTime(21, 2),
                        'body' => "Hi Sara,\n\nYes — {$e1name} is scheduled 8:00–10:30 Thursday, so she'll be finished well before the 11:00 appointment. I've also added a note to check and tighten the shower chair during the visit, and we'll flag it for maintenance if it needs a part. Please don't hesitate to reach out.\n\nWarm regards,\n{$agency}",
                    ],
                    [
                        'dir' => Communication::DIRECTION_INBOUND,
                        'status' => Communication::STATUS_READ,
                        'at' => now()->subDays(1)->setTime(8, 15),
                        'read' => now()->subDays(1)->setTime(8, 30),
                        'body' => "Perfect, thank you! That's a relief. You all are wonderful.",
                    ],
                ],
            ],

            // 3) Caregiver — outbound reminder + inbound reply (unread → shows in Inbox as new).
            [
                'key' => 'caregiver-'.($e1->id ?? 0),
                'channel' => Communication::CHANNEL_EMAIL,
                'subject' => 'August compliance form + timesheet reminder',
                'party' => $e1name,
                'party_email' => 'caregiver.'.strtolower(explode(' ', $e1name)[0]).'@example.com',
                'party_type' => 'caregiver',
                'related_type' => $e1 ? Employee::class : Client::class,
                'related_id' => $e1->id ?? $c1->id,
                'recipient_type' => $e1 ? Employee::class : Client::class,
                'recipient_id' => $e1->id ?? $c1->id,
                'messages' => [
                    [
                        'dir' => Communication::DIRECTION_OUTBOUND,
                        'status' => Communication::STATUS_SENT,
                        'at' => now()->subDays(3)->setTime(10, 0),
                        'body' => "Hi {$e1name},\n\nFriendly reminder to submit your August compliance form for {$c1name} through the caregiver portal by the 5th so payroll stays on schedule. If any hospital or facility days need to be excluded this month, note them on the form.\n\nThank you!\n{$agency}",
                    ],
                    [
                        'dir' => Communication::DIRECTION_INBOUND,
                        'status' => Communication::STATUS_RECEIVED,
                        'at' => now()->subHours(20)->setTime(7, 48),
                        'read' => null, // unread → surfaces as a new conversation in the Inbox
                        'body' => "Good morning — submitted just now. One note: client was in the hospital Aug 3–4, so I excluded those two days. Total came to 108 hours. Let me know if you need anything else.",
                        'triage_category' => Communication::TRIAGE_CATEGORY_BILLING,
                    ],
                ],
            ],

            // 4) SMS — caregiver running late (in/out, quick back-and-forth).
            [
                'key' => 'sms-caregiver-'.($e2->id ?? 0),
                'channel' => Communication::CHANNEL_SMS,
                'subject' => 'SMS · '.$e2name,
                'party' => $e2name,
                'party_phone' => '+13135550142',
                'party_type' => 'caregiver',
                'related_type' => $e2 ? Employee::class : Client::class,
                'related_id' => $e2->id ?? $c2->id,
                'recipient_type' => $e2 ? Employee::class : Client::class,
                'recipient_id' => $e2->id ?? $c2->id,
                'messages' => [
                    [
                        'dir' => Communication::DIRECTION_INBOUND,
                        'status' => Communication::STATUS_RECEIVED,
                        'at' => now()->subHours(6)->setTime(7, 52),
                        'read' => now()->subHours(6)->setTime(7, 55),
                        'body' => "Running about 15 min behind for {$c2name} — traffic on Michigan Ave. Will clock in as soon as I arrive.",
                        'triage_category' => Communication::TRIAGE_CATEGORY_SCHEDULING,
                    ],
                    [
                        'dir' => Communication::DIRECTION_OUTBOUND,
                        'status' => Communication::STATUS_SENT,
                        'at' => now()->subHours(6)->setTime(7, 54),
                        'body' => "Thanks for the heads up — no problem. Drive safe. I'll let the family know you'll be there shortly.",
                    ],
                ],
            ],

            // 5) eFax — physician office returning a signed plan of care.
            [
                'key' => 'efax-poc-'.$c3->id,
                'channel' => Communication::CHANNEL_FAX,
                'subject' => 'Plan of Care — signed (Dr. Nawal Clinic)',
                'party' => 'Dearborn Family Medicine',
                'party_fax' => '+13135550170',
                'party_type' => 'provider',
                'related_type' => Client::class,
                'related_id' => $c3->id,
                'recipient_type' => Client::class,
                'recipient_id' => $c3->id,
                'messages' => [
                    [
                        'dir' => Communication::DIRECTION_OUTBOUND,
                        'status' => Communication::STATUS_SENT,
                        'at' => now()->subDays(5)->setTime(11, 30),
                        'body' => "Fax cover — 3 pages. Please review and sign the enclosed Plan of Care for {$c3name} and return at your convenience. Thank you, {$agency}.",
                    ],
                    [
                        'dir' => Communication::DIRECTION_INBOUND,
                        'status' => Communication::STATUS_RECEIVED,
                        'at' => now()->subDays(4)->setTime(15, 12),
                        'read' => now()->subDays(4)->setTime(16, 0),
                        'body' => "Incoming fax received — 3 pages. Plan of Care for {$c3name} signed by Dr. Nawal and returned. Filed to the client's document vault.",
                        'triage_category' => Communication::TRIAGE_CATEGORY_CLINICAL,
                    ],
                ],
            ],

            // 6) Wellness call — AI Secretary, carries an ai_summary.
            [
                'key' => 'call-wellness-'.$c1->id,
                'channel' => Communication::CHANNEL_CALL,
                'subject' => 'Monthly wellness call — '.$c1name,
                'party' => $c1name,
                'party_phone' => '+13135550188',
                'party_type' => 'client',
                'related_type' => Client::class,
                'related_id' => $c1->id,
                'recipient_type' => Client::class,
                'recipient_id' => $c1->id,
                'messages' => [
                    [
                        'dir' => Communication::DIRECTION_OUTBOUND,
                        'status' => Communication::STATUS_SENT,
                        'at' => now()->subDays(6)->setTime(13, 20),
                        'body' => "AI Secretary placed the monthly wellness check-in call (Arabic + English). Duration 4m 38s. Confirmed services delivered as scheduled; client reports feeling well; no new concerns. Reminded caregiver to submit the monthly form.",
                        'ai_summary' => 'Wellness call completed. Client confirms scheduled visits are happening and reports no new issues. No red flags; routine follow-up only. Caregiver reminded to submit the monthly compliance form.',
                        'triage_category' => Communication::TRIAGE_CATEGORY_WELLNESS,
                    ],
                ],
            ],

            // 7) Wellness call — flagged concern (inbound, urgent, needs review).
            [
                'key' => 'call-concern-'.$c2->id,
                'channel' => Communication::CHANNEL_CALL,
                'subject' => 'Wellness call — follow-up needed ('.$c2name.')',
                'party' => $c2name,
                'party_phone' => '+13135550191',
                'party_type' => 'client',
                'related_type' => Client::class,
                'related_id' => $c2->id,
                'recipient_type' => Client::class,
                'recipient_id' => $c2->id,
                'messages' => [
                    [
                        'dir' => Communication::DIRECTION_INBOUND,
                        'status' => Communication::STATUS_RECEIVED,
                        'at' => now()->subDays(1)->setTime(10, 5),
                        'read' => null,
                        'body' => "AI Secretary wellness call. Duration 6m 02s. Client mentioned increased dizziness over the past week and a near-fall on Monday. No injury reported. AI flagged for nurse/coordinator follow-up and suggested notifying the family and physician.",
                        'ai_summary' => 'Client reports increased dizziness and a near-fall (no injury). Flagged for follow-up: recommend coordinator call the family and notify the physician; consider a fall-risk review at the next visit.',
                        'triage_category' => Communication::TRIAGE_CATEGORY_CONCERN,
                        'triage_priority' => Communication::TRIAGE_PRIORITY_URGENT,
                        'concern' => true,
                    ],
                ],
            ],
        ];
    }

    protected function clientName($client): string
    {
        if (! $client) {
            return 'Client';
        }
        $name = trim(($client->first_name ?? '').' '.($client->last_name ?? ''));

        return $name !== '' ? $name : ('Client #'.$client->id);
    }
}
