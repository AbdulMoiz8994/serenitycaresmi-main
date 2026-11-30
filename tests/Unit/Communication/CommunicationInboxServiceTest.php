<?php

use App\Models\Client;
use App\Models\Communication;
use App\Models\User;
use App\Services\Communication\CommunicationInboxService;

beforeEach(function () {
    seedModuleBasics();
});

test('inbox groups communications by related party and exposes needs-reply queue', function () {
    $org = $this->createOrganization();
    $admin = $this->createUser(User::ROLE_ADMIN, ['organization_id' => $org->id]);
    $client = $this->createClient($org->id, ['first_name' => 'Oscar', 'last_name' => 'Holloway', 'phone' => '5550001111']);

    Communication::withoutGlobalScopes()->create([
        'organization_id' => $org->id,
        'related_type' => Client::class,
        'related_id' => $client->id,
        'channel' => Communication::CHANNEL_SMS,
        'direction' => Communication::DIRECTION_INBOUND,
        'status' => Communication::STATUS_RECEIVED,
        'recipient_name' => 'Oscar Holloway',
        'body' => 'Please call me back.',
        'metadata' => ['party_name' => 'Oscar Holloway', 'handled_by' => 'needs_review'],
        'sent_at' => now(),
    ]);

    $inbox = app(CommunicationInboxService::class)->conversations($admin, now()->startOfMonth(), null);

    $names = collect($inbox['directs'])->pluck('name');
    expect($names)->toContain('Oscar Holloway');

    $needsReply = collect($inbox['groups'])->firstWhere('key', 'queue:need_reply');
    expect($needsReply)->not->toBeNull()
        ->and($needsReply['unread'])->toBeGreaterThan(0);

    $selected = app(CommunicationInboxService::class)->selected(
        $admin,
        'party:client:'.$client->id,
        $inbox,
        now()->startOfMonth(),
        null
    );

    expect($selected['can_reply'])->toBeTrue()
        ->and($selected['messages'])->not->toBeEmpty()
        ->and($selected['messages'][0]['body'])->toContain('Please call me back.');
});
