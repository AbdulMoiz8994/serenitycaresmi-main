<?php

namespace App\Services\Inbox;

use App\Models\AgentDraft;
use App\Models\Client;
use App\Models\Communication;
use App\Models\Contact;
use App\Models\Employee;
use App\Models\MailMessage;
use App\Models\SecureMessage;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Reports › Communications (Sep 28 2026). Replaces the old Communications tab:
 * one searchable log of every call, email, text, app message and fax, with
 * who it was with, who handled it and what happened — plus volume stats.
 * Reads the Communications log, Gmail messages that never went through the log,
 * and caregiver-app messages. Read only.
 */
class CommunicationsReportService
{
    public const RANGES = ['1' => 'This month', '3' => '3 months', '6' => '6 months', '12' => '12 months'];

    public const CHANNELS = ['Call' => 'Calls', 'Email' => 'Email', 'Text' => 'Texts', 'App' => 'Caregiver app', 'Fax' => 'Fax'];

    public const PARTIES = ['client' => 'Clients & families', 'caregiver' => 'Caregivers', 'contact' => 'ASWs, MCOs & contacts', 'unknown' => 'Unknown'];

    public const HANDLERS = ['agent' => 'Agents', 'staff' => 'Staff', 'none' => 'Not handled yet'];

    public function __construct(protected ConversationService $conv) {}

    public function window(string $range): array
    {
        $n = (int) (array_key_exists($range, self::RANGES) ? $range : '1');

        return [now()->startOfMonth()->subMonthsNoOverflow($n - 1), now()];
    }

    /** Normalised rows (newest first) for [$from, $to]. */
    public function rows(?int $orgId, Carbon $from, Carbon $to, array $f = []): Collection
    {
        $rows = collect();
        $cgUsers = Employee::withoutGlobalScopes()->whereNotNull('user_id')->get(['id', 'user_id', 'first_name', 'last_name'])->keyBy('user_id');

        // 1) The Communications log (calls, texts, faxes, logged email).
        Communication::query()->with('sender')->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->whereIn('channel', [Communication::CHANNEL_CALL, Communication::CHANNEL_SMS, Communication::CHANNEL_FAX, Communication::CHANNEL_EMAIL])
            ->whereRaw('COALESCE(sent_at, created_at) BETWEEN ? AND ?', [$from->toDateTimeString(), $to->toDateTimeString()])
            ->orderByDesc('id')->limit(20000)->get()
            ->each(function (Communication $c) use ($rows) {
                $m = (array) ($c->metadata ?? []);
                $ch = match ($c->channel) { Communication::CHANNEL_CALL => 'Call', Communication::CHANNEL_SMS => 'Text', Communication::CHANNEL_FAX => 'Fax', default => 'Email' };
                // Who it was WITH: the recipient/contact first (an email to a coordinator about a client is "contact").
                $party = match (true) {
                    $c->recipient_type === Contact::class, in_array($m['party_type'] ?? null, ['case_coordinator', 'mco_portal', 'contact'], true) => 'contact',
                    $c->recipient_type === Employee::class, ($m['party_type'] ?? null) === 'caregiver' => 'caregiver',
                    $c->recipient_type === Client::class, ($m['party_type'] ?? null) === 'client' => 'client',
                    $c->related_type === Client::class => 'client',
                    $c->related_type === Employee::class => 'caregiver',
                    default => 'unknown',
                };
                $agentKey = $m['agent_key'] ?? null;
                $isAgent = $agentKey || ($m['provider'] ?? null) === 'Retell' || in_array($m['source'] ?? null, ['retell_webhook', 'wellness_scheduler'], true) || ! empty($m['filed_by_agent'])
                    || ($c->channel === Communication::CHANNEL_CALL && $this->conv->callFrom($c) === 'agent');
                $in = $c->direction === Communication::DIRECTION_INBOUND;
                $staff = ($m['handled_by'] ?? null) === 'staff' || (! $in && $c->sender_id);
                $handledBy = $isAgent ? ($agentKey ? AgentDraft::agentName($agentKey) : ($c->channel === Communication::CHANNEL_CALL ? 'AI Secretary' : 'Agent'))
                    : ($staff ? ($m['handled_by_name'] ?? $c->sender?->name ?? 'Staff') : null);
                $concern = $c->channel === Communication::CHANNEL_CALL ? $this->conv->callConcern($c) : ($c->concern_flagged && empty($m['handled_at']));
                $needs = ! $concern && (($m['handled_by'] ?? null) === 'needs_review' || ($c->channel === Communication::CHANNEL_CALL && $this->conv->callNeedsFollowUp($c)));
                [$status, $tone] = match (true) {
                    $concern => ['Concern', 'crit'],
                    ! empty($m['test_mode']) => ['Test mode', 'soft'],
                    $c->status === Communication::STATUS_FAILED && ! $in => [$c->failure_reason ?: 'Not delivered', 'warn'],
                    $needs => [$c->channel === Communication::CHANNEL_CALL ? 'Needs follow-up' : 'Needs reply', 'warn'],
                    $c->status === Communication::STATUS_QUEUED => ['Queued', 'soft'],
                    $in && $c->channel === Communication::CHANNEL_FAX => ['Received', 'good'],
                    $in => ['Handled', 'good'],
                    default => ['Sent', 'good'],
                };
                if ($needs && $in) {
                    $handledBy = null; // waiting on someone — nobody has handled it yet
                }
                $wellness = ! empty($m['wellness_call']) || ($c->channel === Communication::CHANNEL_CALL && str_contains(mb_strtolower((string) $c->subject), 'wellness'));
                $summary = trim((string) ($m['ai_summary'] ?? '')) ?: ($c->channel === Communication::CHANNEL_CALL ? $this->conv->callTitle($c).($c->body ? ' — '.$c->body : '') : ($c->subject ?: (string) $c->body));
                $rows->push([
                    'at' => $c->sent_at ?? $c->created_at, 'with' => (string) ($m['party_name'] ?? $c->recipient_name ?? '') ?: ($in ? ($m['inbound_from'] ?? 'Unknown') : 'Unknown'),
                    'party' => $party, 'ch' => $ch, 'dir' => $in ? 'in' : 'out', 'summary' => Str::limit(trim(preg_replace('/\s+/', ' ', $summary)), 220),
                    'handled' => $handledBy, 'agent' => $isAgent && $handledBy !== null, 'staff' => ! $isAgent && $staff && $handledBy !== null, 'status' => $status, 'tone' => $tone, 'concern' => $concern, 'needs' => $needs,
                    'wellness' => $wellness, 'missed' => $c->channel === Communication::CHANNEL_CALL && $in && $this->conv->callNeedsFollowUp($c) && ! $concern,
                    'person' => $c->related_type && $c->related_id ? ($c->related_type === Client::class ? 'client:' : 'employee:').$c->related_id : null,
                    'link' => url('/communications/'.$c->id),
                ]);
            });

        // 2) Gmail messages that were never in the log (synced from info@).
        if (class_exists(MailMessage::class)) {
            MailMessage::query()->whereNull('communication_id')->whereBetween('sent_at', [$from, $to])->orderByDesc('id')->limit(20000)->get()
                ->each(function (MailMessage $mm) use ($rows) {
                    $in = $mm->direction === 'in';
                    $first = trim((string) explode(',', (string) $mm->to_emails)[0]);
                    $to = trim(preg_replace('/\s*<[^>]*>\s*/', '', $first), " \"'") ?: trim($first, '<> ');
                    $who = $in ? ($mm->from_name ?: $mm->from_email) : ($to ?: 'Recipient');
                    [$status, $tone] = match ($mm->status) {
                        'failed' => ['Not delivered', 'warn'], 'test' => ['Test mode', 'soft'], 'draft' => ['Draft', 'soft'],
                        default => [$in ? 'Received' : 'Sent', 'good'],
                    };
                    $rows->push([
                        'at' => $mm->sent_at, 'with' => (string) $who, 'party' => 'unknown', 'ch' => 'Email', 'dir' => $in ? 'in' : 'out',
                        'summary' => Str::limit((string) ($mm->subject ?: '(no subject)'), 220), 'handled' => $in ? null : 'Staff', 'agent' => false, 'staff' => ! $in,
                        'status' => $status, 'tone' => $tone, 'concern' => false, 'needs' => false, 'wellness' => false, 'missed' => false, 'person' => null,
                        'link' => route('communications.inbox', ['thread' => $mm->thread_id]),
                    ]);
                });
        }

        // 3) Caregiver app messages.
        SecureMessage::query()->with(['sender', 'thread.participants'])->whereBetween('created_at', [$from, $to])
            ->when($orgId, fn ($q) => $q->whereHas('thread', fn ($t) => $t->where('organization_id', $orgId)))
            ->orderByDesc('id')->limit(20000)->get()
            ->each(function (SecureMessage $sm) use ($rows, $cgUsers) {
                $cgUserId = $sm->thread?->participants?->pluck('user_id')->first(fn ($id) => $cgUsers->has($id));
                if (! $cgUserId) {
                    return;
                }
                $emp = $cgUsers[$cgUserId];
                $in = (int) $sm->sender_id === (int) $cgUserId;
                $meta = is_array($sm->metadata) ? $sm->metadata : (json_decode((string) $sm->metadata, true) ?: []);
                $agent = $meta['agent'] ?? null;
                $rows->push([
                    'at' => $sm->created_at, 'with' => trim($emp->first_name.' '.$emp->last_name), 'party' => 'caregiver', 'ch' => 'App', 'dir' => $in ? 'in' : 'out',
                    'summary' => Str::limit(trim(preg_replace('/\s+/', ' ', (string) $sm->body)), 220), 'handled' => $in ? null : ($agent ? AgentDraft::agentName($agent) : ($sm->sender?->name ?? 'Staff')),
                    'agent' => ! $in && (bool) $agent, 'staff' => ! $in && ! $agent, 'status' => $in ? 'Received' : 'Sent', 'tone' => 'good', 'concern' => false, 'needs' => false,
                    'wellness' => false, 'missed' => false, 'person' => 'employee:'.$emp->id, 'link' => route('msgs.index', ['tab' => 'app']),
                ]);
            });

        return $this->filter($rows->filter(fn ($r) => $r['at'])->sortByDesc(fn ($r) => Carbon::parse($r['at'])->timestamp)->values(), $f);
    }

    public function filter(Collection $rows, array $f): Collection
    {
        $q = mb_strtolower(trim((string) ($f['q'] ?? '')));

        return $rows
            ->when(! empty($f['ch']) && isset(self::CHANNELS[$f['ch']]), fn ($c) => $c->where('ch', $f['ch']))
            ->when(! empty($f['party']) && isset(self::PARTIES[$f['party']]), fn ($c) => $c->where('party', $f['party']))
            ->when(($f['by'] ?? '') === 'agent', fn ($c) => $c->where('agent', true))
            ->when(($f['by'] ?? '') === 'staff', fn ($c) => $c->where('staff', true))
            ->when(($f['by'] ?? '') === 'none', fn ($c) => $c->filter(fn ($r) => ! $r['agent'] && ! $r['staff']))
            ->when(! empty($f['person']), fn ($c) => $c->where('person', $f['person']))
            ->when(($f['only'] ?? '') === 'open', fn ($c) => $c->filter(fn ($r) => $r['concern'] || $r['needs']))
            ->when($q !== '', fn ($c) => $c->filter(fn ($r) => str_contains(mb_strtolower($r['with'].' '.$r['summary'].' '.$r['handled'].' '.$r['status']), $q)))
            ->values();
    }

    public function kpis(Collection $rows): array
    {
        $total = $rows->count();
        $agent = $rows->where('agent', true)->count();
        $missed = $rows->where('missed', true);
        $calls = $rows->where('ch', 'Call');
        $returned = $missed->filter(function ($m) use ($calls) {
            $at = Carbon::parse($m['at']);

            return $calls->contains(fn ($c) => $c['dir'] === 'out' && $c['with'] === $m['with'] && Carbon::parse($c['at'])->isSameDay($at) && Carbon::parse($c['at'])->gte($at));
        })->count();

        return [
            'total' => $total,
            'agent_pct' => $total ? (int) round($agent / $total * 100) : 0,
            'open' => $rows->filter(fn ($r) => $r['needs'])->count(),
            'concerns' => $rows->where('concern', true)->count(),
            'missed' => $missed->count(),
            'returned_pct' => $missed->count() ? (int) round($returned / $missed->count() * 100) : null,
            'wellness' => $rows->where('wellness', true)->count(),
        ];
    }

    public function byChannel(Collection $rows): array
    {
        $out = array_fill_keys(array_keys(self::CHANNELS), 0);
        foreach ($rows as $r) {
            $out[$r['ch']] = ($out[$r['ch']] ?? 0) + 1;
        }
        arsort($out);

        return $out;
    }

    public function byMonth(Collection $rows, int $months): array
    {
        $out = [];
        for ($i = $months - 1; $i >= 0; $i--) {
            $out[now()->startOfMonth()->subMonthsNoOverflow($i)->format('Y-m')] = 0;
        }
        foreach ($rows as $r) {
            $k = Carbon::parse($r['at'])->format('Y-m');
            if (isset($out[$k])) {
                $out[$k]++;
            }
        }

        return $out;
    }

    public function personLabel(?string $person): ?string
    {
        if (! $person || ! str_contains($person, ':')) {
            return null;
        }
        [$t, $id] = explode(':', $person, 2);
        $p = $this->conv->person($t === 'client' ? Client::class : Employee::class, (int) $id);

        return $p ? $this->conv->nameOf($p) : null;
    }
}
