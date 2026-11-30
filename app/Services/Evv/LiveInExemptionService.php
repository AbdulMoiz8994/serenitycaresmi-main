<?php

namespace App\Services\Evv;

use App\Models\CaregiverAssignment;
use App\Models\Client;
use App\Models\ClientRequest;
use App\Models\Employee;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Live-in exemption audit (Ali, Sep 28 2026).
 *
 * A caregiver is EVV-exempt for a client ONLY once the live-in exemption is
 * approved (DHS: the ASW · MICH / ICO: the Case Coordinator · DAAA: the care
 * manager), and only until the renewal date (6 months). The caregiver-client
 * pair (caregiver_assignments) is the source of truth; the client and
 * caregiver flags are mirrored from it.
 *
 * Only pairs with a reason to be here are listed: marked live-in, an exemption
 * already sent / approved / denied, a caregiver flagged exempt, or the same
 * address as the client. Pairs at different addresses with no live-in flag
 * never appear. An address match answered "not live-in" stays hidden unless
 * either address changes.
 */
class LiveInExemptionService
{
    public const LABELS = [
        'no_proof' => 'No approval on file',
        'not_sent' => 'Not requested',
        'address' => 'Same address',
        'expired' => 'Expired',
        'waiting' => 'Waiting on reply',
        'renew' => 'Renew soon',
        'denied' => 'Denied',
        'approved' => 'Exempt',
    ];

    public const GROUP = [
        'no_proof' => 'action', 'not_sent' => 'action', 'address' => 'action', 'expired' => 'action',
        'waiting' => 'waiting', 'renew' => 'renew', 'denied' => 'denied', 'approved' => 'approved',
    ];

    public function __construct(protected EvvRuleService $rules) {}

    /** @return Collection<int, array> */
    public function rows(): Collection
    {
        $today = Carbon::today();

        return CaregiverAssignment::query()
            ->where('status', 'Active')->whereNull('ended_at')
            ->with(['employee', 'client.careDetails', 'client.coverageType', 'client.contacts'])
            ->get()
            ->filter(fn ($a) => $a->employee && $a->client)
            ->map(fn ($a) => $this->row($a, $today))
            ->filter()
            ->values();
    }

    public function row(CaregiverAssignment $a, ?Carbon $today = null): ?array
    {
        $today = $today ?? Carbon::today();
        $c = $a->client;
        $e = $a->employee;
        $state = $this->state($a, $today);
        if (! $state) {
            return null;
        }

        [$approved, $renew, $source] = $this->approval($a);
        $program = $this->rules->programFor($a->program, $this->rules->activeCareDetail($c), $c);
        [$role, $contact] = $this->approver($c, $program);
        $followups = $this->followups($a);
        $sent = $a->live_in_exemption_submitted_at;
        $since = match ($state) {
            'waiting' => $sent ?: $a->updated_at,
            'expired' => $renew,
            default => $a->updated_at && in_array($state, ['no_proof', 'not_sent', 'address'], true) ? ($a->assigned_since ?: $a->created_at) : null,
        };
        $days = $since ? (int) Carbon::parse($since)->startOfDay()->diffInDays($today) : null;

        $why = match ($state) {
            'no_proof' => 'Marked exempt, but no approval date or letter on file',
            'not_sent' => 'Lives with the client; exemption request never sent',
            'address' => 'Same address as the client, not marked live-in',
            'expired' => 'Expired '.$renew->format('M j').($a->exemption_letter_doc_id ? '' : ' · needs a new signed form'),
            'waiting' => ($approved ? 'Renewal' : 'Request').' sent'.($sent ? ' '.Carbon::parse($sent)->format('M j') : '').', no reply'.($followups ? ' · '.count($followups).' follow-up'.(count($followups) > 1 ? 's' : '') : ''),
            'renew' => 'Expires '.$renew->format('M j, Y'),
            'denied' => 'Denied'.($a->exemption_denied_at ? ' '.Carbon::parse($a->exemption_denied_at)->format('M j') : '').($a->exemption_denied_reason ? ': '.$a->exemption_denied_reason : ''),
            'approved' => 'Approved'.($approved ? ' '.$approved->format('M j, Y') : '').($source === 'client' ? ' (from the client record)' : ''),
        };

        $ini = fn ($p) => strtoupper(mb_substr((string) $p->first_name, 0, 1).mb_substr((string) $p->last_name, 0, 1));

        return [
            'id' => $a->id,
            'client_id' => $c->id,
            'client' => trim($c->first_name.' '.$c->last_name),
            'initials' => $ini($c),
            'photo' => method_exists($c, 'photoUrl') ? $c->photoUrl() : null,
            'caregiver' => trim($e->first_name.' '.$e->last_name),
            'caregiver_id' => $e->id,
            'rel' => $a->relationship,
            'program' => $program,
            'payer' => $c->program_display ?? null,
            'approver_role' => $role,
            'approver' => $contact?->name,
            'approver_email' => $a->exemption_sent_to ?: $contact?->email,
            'state' => $state,
            'group' => self::GROUP[$state],
            'label' => self::LABELS[$state],
            'why' => $why,
            'days' => $days,
            'sent' => $sent ? Carbon::parse($sent)->format('M j, Y') : null,
            'followups' => array_map(fn ($d) => Carbon::parse($d)->format('M j, Y'), $followups),
            'approved' => $approved?->format('M j, Y'),
            'renew' => $renew?->format('M j, Y'),
            'renew_left' => $renew ? (int) $today->diffInDays($renew, false) : null,
            'denied' => $a->exemption_denied_at ? Carbon::parse($a->exemption_denied_at)->format('M j, Y') : null,
            'exempt' => $state === 'approved' || $state === 'renew',
            'caddr' => $this->addressLine($c->address, $c->city, $c->state, $c->zip),
            'gaddr' => $this->addressLine($e->address, $e->city, $e->state, $e->zip_code),
            'same' => $this->sameAddress($c, $e),
            'has_letter' => (bool) $a->exemption_letter_doc_id,
            'has_approval' => (bool) $a->exemption_approval_doc_id,
            'urls' => [
                'client' => route('clients.show', ['id' => $c->id, 'tab' => 'caregiver']),
                'send' => route('clients.live-in-exemption.send', $c->id),
                'approve' => route('live-in.approve', $a->id),
                'deny' => route('live-in.deny', $a->id),
                'follow' => route('live-in.follow-up', $a->id),
                'confirm' => route('live-in.confirm', $a->id),
                'not_live_in' => route('live-in.not-live-in', $a->id),
            ],
        ];
    }

    /** Which bucket a pair is in, or null when it has no reason to be listed. */
    public function state(CaregiverAssignment $a, Carbon $today): ?string
    {
        $status = strtolower(trim((string) $a->live_in_exemption));
        [$approved, $renew] = $this->approval($a);
        $sent = $a->live_in_exemption_submitted_at ? Carbon::parse($a->live_in_exemption_submitted_at) : null;
        $deniedAt = $a->exemption_denied_at ? Carbon::parse($a->exemption_denied_at) : null;

        if ($status === 'denied' && (! $sent || ! $deniedAt || $sent->lte($deniedAt))) {
            return 'denied';
        }
        if ($approved) {
            $renewalSent = $sent && $sent->gt($approved);
            if ($renew && $renew->lt($today)) {
                return $renewalSent ? 'waiting' : 'expired';
            }
            if ($renew && $renew->lte($today->copy()->addDays(30))) {
                return $renewalSent ? 'waiting' : 'renew';
            }

            return 'approved';
        }
        if (str_contains($status, 'pending') || $sent) {
            return 'waiting';
        }
        $e = $a->employee;
        $c = $a->client;
        if ($e?->evv_exempt || str_starts_with(strtolower((string) $a->evv_status), 'exempt')) {
            return 'no_proof';
        }
        if ($a->live_in || $e?->live_in || $e?->lives_with_client || $c?->lives_with_caregiver) {
            return 'not_sent';
        }
        if ($this->sameAddress($c, $e)) {
            $dismissed = $a->address_review === 'not_live_in' && $a->address_review_key === $this->addressKey($c, $e);

            return $dismissed ? null : 'address';
        }

        return null;
    }

    /** @return array{0:?Carbon, 1:?Carbon, 2:?string} approved, renews, source */
    public function approval(CaregiverAssignment $a): array
    {
        $status = strtolower(trim((string) $a->live_in_exemption));
        if ($status === 'approved' || $a->live_in_exemption_approved_at) {
            if ($status !== 'denied' && $a->live_in_exemption_approved_at) {
                $ap = Carbon::parse($a->live_in_exemption_approved_at);

                return [$ap, $a->exemption_renew_at ? Carbon::parse($a->exemption_renew_at) : $ap->copy()->addMonths(6), 'pair'];
            }
        }
        $c = $a->client;
        if ($status === '' && $c && strcasecmp((string) $c->live_in_exemption_status, 'approved') === 0 && $c->live_in_exemption_approved_at) {
            $ap = Carbon::parse($c->live_in_exemption_approved_at);

            return [$ap, $c->live_in_exemption_expires_at ? Carbon::parse($c->live_in_exemption_expires_at) : $ap->copy()->addMonths(6), 'client'];
        }

        return [null, null, null];
    }

    /** @return array{0:string, 1:mixed} role label, contact */
    public function approver(Client $c, string $program): array
    {
        return match ($program) {
            'DHS' => ['ASW', $c->aswContact()],
            'DAAA' => ['Care manager', $c->caseCoordinator()],
            default => ['Case Coordinator', $c->caseCoordinator()],
        };
    }

    public function followups(CaregiverAssignment $a): array
    {
        $v = json_decode((string) $a->exemption_followups, true);

        return is_array($v) ? array_values($v) : [];
    }

    // ---------------- addresses ----------------

    public function addressLine(?string $street, ?string $city, ?string $state, ?string $zip): ?string
    {
        $line = trim(implode(', ', array_filter([trim((string) $street), trim((string) $city), trim(trim((string) $state).' '.trim((string) $zip))])));

        return $line !== '' ? $line : null;
    }

    /** Street number + street name (unit numbers ignored) + 5-digit ZIP. */
    public function normalized(?string $street, ?string $zip): ?string
    {
        $s = strtolower((string) $street);
        $s = preg_replace('/\b(apt|apartment|unit|suite|ste|fl|floor|#)\b.*$/', '', $s);
        $s = preg_replace('/[^a-z0-9 ]/', ' ', $s);
        $map = [' street' => ' st', ' avenue' => ' ave', ' road' => ' rd', ' boulevard' => ' blvd', ' drive' => ' dr', ' lane' => ' ln', ' court' => ' ct', ' place' => ' pl', ' north' => ' n', ' south' => ' s', ' east' => ' e', ' west' => ' w'];
        $s = ' '.preg_replace('/\s+/', ' ', trim($s));
        $s = trim(str_replace(array_keys($map), array_values($map), $s));
        $z = substr(preg_replace('/\D/', '', (string) $zip), 0, 5);
        if ($s === '' || ! preg_match('/^\d/', $s) || strlen($z) < 5) {
            return null;
        }

        return $s.'|'.$z;
    }

    public function sameAddress(?Client $c, ?Employee $e): bool
    {
        if (! $c || ! $e) {
            return false;
        }
        $a = $this->normalized($c->address, $c->zip);
        $b = $this->normalized($e->address, $e->zip_code);

        return $a !== null && $a === $b;
    }

    public function addressKey(?Client $c, ?Employee $e): string
    {
        return sha1(strtolower(trim((string) $c?->address).'|'.trim((string) $c?->zip).'#'.trim((string) $e?->address).'|'.trim((string) $e?->zip_code)));
    }

    // ---------------- actions ----------------

    public function approve(CaregiverAssignment $a, Carbon $approvedOn, ?Carbon $renewOn, ?\Illuminate\Http\UploadedFile $file): void
    {
        $renewOn = $renewOn ?: $approvedOn->copy()->addMonths(6);
        $c = $a->client;
        $fields = [
            'live_in_exemption' => 'Approved',
            'live_in' => true,
            'evv_status' => 'Exempt (live-in)',
            'live_in_exemption_approved_at' => $approvedOn->toDateString(),
            'exemption_renew_at' => $renewOn->toDateString(),
            'exemption_denied_at' => null,
            'exemption_denied_reason' => null,
        ];
        if (! $a->live_in_exemption_submitted_at) {
            $fields['live_in_exemption_submitted_at'] = $approvedOn->toDateString();
        }
        if ($file) {
            $doc = app(\App\Services\DocumentStorageService::class)->storeUploadedFile($file, $c, 'Live-In Exemption — approval reply', 'Live-In Exemption');
            $fields['exemption_approval_doc_id'] = $doc->id;
        }
        $a->update($fields);
        // Mirror (same as the client chart's exemption panel).
        $c->update([
            'evv_status' => 'Exempt — no clock in / out required',
            'lives_with_caregiver' => true,
            'live_in_exemption_status' => 'approved',
            'live_in_exemption_approved_at' => $approvedOn->toDateString(),
            'live_in_exemption_expires_at' => $renewOn->toDateString(),
        ]);
        $a->employee?->update(['evv_exempt' => true, 'live_in' => true, 'lives_with_client' => true]);
    }

    public function deny(CaregiverAssignment $a, Carbon $deniedOn, ?string $reason): void
    {
        $a->update([
            'live_in_exemption' => 'Denied',
            'live_in' => false,
            'evv_status' => 'Active',
            'exemption_denied_at' => $deniedOn->toDateString(),
            'exemption_denied_reason' => $reason,
        ]);
        $a->client?->update(['evv_status' => 'Required — clock in / out', 'live_in_exemption_status' => 'Not exempt']);
        $a->employee?->update(['evv_exempt' => false]);
    }

    /** Address match answered "yes, they live together": now it needs a request. */
    public function confirmLiveIn(CaregiverAssignment $a): void
    {
        $a->client?->update(['lives_with_caregiver' => true]);
        $a->employee?->update(['lives_with_client' => true]);
        $a->update(['address_review' => 'live_in', 'address_review_key' => $this->addressKey($a->client, $a->employee), 'address_reviewed_at' => now()]);
    }

    public function notLiveIn(CaregiverAssignment $a): void
    {
        $a->update(['address_review' => 'not_live_in', 'address_review_key' => $this->addressKey($a->client, $a->employee), 'address_reviewed_at' => now()]);
    }

    /** Stage a follow-up email to the approver (draft until email delivery is set up). */
    public function followUp(CaregiverAssignment $a, ?int $userId, string $by = 'you'): array
    {
        $c = $a->client;
        $program = $this->rules->programFor($a->program, $this->rules->activeCareDetail($c), $c);
        [$role, $contact] = $this->approver($c, $program);
        $email = $a->exemption_sent_to ?: $contact?->email;
        if (! $email) {
            return ['ok' => false, 'message' => 'No '.$role.' email on file for '.trim($c->first_name.' '.$c->last_name).'. Add one on the chart first.'];
        }
        $clName = trim($c->first_name.' '.$c->last_name);
        $cgName = trim($a->employee->first_name.' '.$a->employee->last_name);
        $sent = $a->live_in_exemption_submitted_at ? Carbon::parse($a->live_in_exemption_submitted_at)->format('F j, Y') : 'recently';

        ClientRequest::create([
            'organization_id' => $c->organization_id,
            'client_id' => $c->id,
            'coordinator_id' => $contact?->id,
            'template' => 'LiveInExemptionFollowUp',
            'method' => 'Email',
            'delivery_method' => 'email',
            'recipient_type' => $program === 'DHS' ? 'asw' : 'case_coordinator',
            'recipient_email' => $email,
            'subject' => 'Follow-up: Live-In Caregiver Exemption — '.$clName,
            'body_snapshot' => 'Hello'.($contact?->name ? ' '.$contact->name : '').",\n\nFollowing up on the Live-In Caregiver Exemption request for {$clName} (caregiver {$cgName}) sent {$sent}. Could you let us know whether it has been approved, or if anything else is needed?\n\nThank you.",
            'status' => ClientRequest::STATUS_DRAFT,
            'sent_by' => $userId,
            'notes' => 'Live-in exemption follow-up ('.$by.') to '.$role.' <'.$email.'>. Staged as a draft; nothing sends until email delivery is configured.',
        ]);

        $list = $this->followups($a);
        $list[] = now()->toDateString();
        $a->update(['exemption_followups' => json_encode($list)]);

        return ['ok' => true, 'message' => 'Follow-up to the '.$role.($contact?->name ? ' ('.$contact->name.')' : '').' is ready in Communications. It sends once email delivery is set up.'];
    }

    /** AI follow-ups at 7 and 14 days with no answer. */
    public function autoFollowUps(bool $dry = false): array
    {
        $done = [];
        foreach ($this->rows()->where('state', 'waiting') as $r) {
            $n = count($r['followups']);
            $due = ($r['days'] ?? 0) >= 14 ? 2 : (($r['days'] ?? 0) >= 7 ? 1 : 0);
            if ($n < $due) {
                $a = CaregiverAssignment::with(['client.contacts', 'employee'])->find($r['id']);
                $label = $r['client'].' ('.$r['days'].' days)';
                if (! $r['approver_email']) {
                    $done[] = $label.' — skipped: no '.$r['approver_role'].' email on file';
                    continue;
                }
                if (! $dry && $a) {
                    $res = $this->followUp($a, null, 'AI · '.($due === 1 ? '7' : '14').'-day follow-up');
                    if (! $res['ok']) {
                        $done[] = $label.' — skipped: '.$res['message'];
                        continue;
                    }
                }
                $done[] = $label;
            }
        }

        return $done;
    }
}
