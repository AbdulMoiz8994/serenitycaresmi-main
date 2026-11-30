<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Models\Communication;
use App\Models\Contact;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Demo hardening: seed a handful of realistic "Sent" communications so the
 * Communications hub and client histories are not empty during a demo.
 *
 * Raw DB writes (bypasses global scopes). Encrypted columns
 * (recipient_email/phone/fax) are left null on purpose so a raw insert can't
 * corrupt decryption; recipient_name + the recipient morph carry the display.
 * Idempotent via a DEMO-SEED provider_message_id marker.
 */
class DemoCommunicationsSeeder extends Seeder
{
    public function run(): void
    {
        if (DB::table('communications')->where('provider_message_id', 'like', 'DEMO-SEED%')->exists()) {
            $this->command->info('DemoCommunicationsSeeder: demo communications already present; skipping.');
            return;
        }

        $senderId = DB::table('users')->orderBy('id')->value('id');

        $tplId = DB::table('communication_templates')
            ->where('channel', 'email')
            ->where(function ($q) {
                $q->where('slug', 'like', '%reass%')->orWhere('name', 'like', '%eassess%');
            })
            ->value('id');

        $rows = DB::table('clients as c')
            ->join('client_contact as cc', 'cc.client_id', '=', 'c.id')
            ->join('contacts as ct', 'ct.id', '=', 'cc.contact_id')
            ->where('ct.type', Contact::TYPE_CASE_COORDINATOR)
            ->select(
                'c.id as client_id',
                'c.organization_id',
                'c.first_name',
                'c.last_name',
                'ct.id as coord_id',
                'ct.name as coord_name'
            )
            ->orderBy('c.id')
            ->limit(8)
            ->get();

        if ($rows->isEmpty()) {
            $this->command->warn('DemoCommunicationsSeeder: no client has a coordinator yet; run DemoCaseCoordinatorsSeeder first.');
            return;
        }

        $agency  = 'Serenity Cares';
        $records = [];
        $i       = 0;

        foreach ($rows as $r) {
            $client  = trim($r->first_name . ' ' . $r->last_name);
            $sentAt  = now()->subDays(2 + ($i * 2))->setTime(9 + ($i % 6), 15, 0);
            $i++;

            $records[] = $this->row(
                $r,
                Communication::CHANNEL_EMAIL,
                Communication::STATUS_SENT,
                $sentAt,
                "Updated authorization request — {$client}",
                "Hello {$r->coord_name},\n\nThe current authorization for {$client} is coming up for its 6-month review. "
                    . "Could you please send the updated authorization so we can keep services in place without interruption?\n\n"
                    . "Please let us know if you need anything further from us to complete the review.\n\nThank you,\n{$agency}",
                $senderId,
                $tplId
            );
        }

        // A little channel variety on the first two clients.
        if ($rows->count() >= 2) {
            $a = $rows[0];
            $b = $rows[1];
            $an = trim($a->first_name . ' ' . $a->last_name);
            $bn = trim($b->first_name . ' ' . $b->last_name);

            $records[] = $this->row(
                $a,
                Communication::CHANNEL_FAX,
                Communication::STATUS_SENT,
                now()->subDays(1)->setTime(14, 5, 0),
                "Prior authorization request (eFax) — {$an}",
                "Faxed prior authorization request to the case coordinator for {$an}. Cover sheet attached; awaiting the updated PA.",
                $senderId,
                null
            );

            $records[] = $this->row(
                $b,
                Communication::CHANNEL_CALL,
                Communication::STATUS_SENT,
                now()->subDays(3)->setTime(11, 40, 0),
                "Wellness check call — {$bn}",
                "Completed the monthly wellness check call for {$bn}. Client reports doing well with no new concerns; confirmed morning-visit preference.",
                $senderId,
                null
            );
        }

        DB::table('communications')->insert($records);

        $this->command->info('DemoCommunicationsSeeder: inserted ' . count($records) . ' demo communication(s).');
    }

    private function row($r, string $channel, string $status, $sentAt, string $subject, string $body, $senderId, $tplId): array
    {
        return [
            'organization_id'     => $r->organization_id,
            'sender_id'           => $senderId,
            'template_id'         => $tplId,
            'related_type'        => Client::class,
            'related_id'          => $r->client_id,
            'recipient_type'      => Contact::class,
            'recipient_id'        => $r->coord_id,
            'recipient_name'      => $r->coord_name,
            'channel'             => $channel,
            'direction'           => Communication::DIRECTION_OUTBOUND,
            'status'              => $status,
            'subject'             => $subject,
            'body'                => $body,
            'provider_message_id' => 'DEMO-SEED-' . $r->client_id . '-' . $channel,
            'sent_at'             => $sentAt,
            'created_at'          => $sentAt,
            'updated_at'          => $sentAt,
        ];
    }
}
