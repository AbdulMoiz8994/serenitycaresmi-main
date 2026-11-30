<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\CareDetail;
use App\Models\Client;
use App\Models\Contact;
use App\Models\Schedule;
use Illuminate\Support\Collection;

/**
 * Assembles a client's real audit trail from the append-only activity_logs
 * table (the client record itself plus its owned contacts, authorizations and
 * schedule events) and the client status history. Replaces the previously
 * hard-coded sample rows on the client Audit tab with genuine records.
 */
class ClientAuditTrailService
{
    /** Attribute changes that are noise or must never be surfaced. */
    protected array $hiddenKeys = [
        'updated_at', 'created_at', 'ssn_encrypted', 'ssn_last4',
        'password', 'remember_token', 'onboarding_steps',
    ];

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function forClient(Client $client): Collection
    {
        $rows = collect();

        $contactIds = $client->contacts->pluck('id')->all();
        $careIds = $client->careDetails->pluck('id')->all();
        $schedIds = $client->schedules->pluck('id')->all();

        $logs = ActivityLog::query()
            ->with('user')
            ->where(function ($q) use ($client, $contactIds, $careIds, $schedIds) {
                $q->where(fn ($x) => $x->where('subject_type', Client::class)->where('subject_id', $client->id));
                if (! empty($contactIds)) {
                    $q->orWhere(fn ($x) => $x->where('subject_type', Contact::class)->whereIn('subject_id', $contactIds));
                }
                if (! empty($careIds)) {
                    $q->orWhere(fn ($x) => $x->where('subject_type', CareDetail::class)->whereIn('subject_id', $careIds));
                }
                if (! empty($schedIds)) {
                    $q->orWhere(fn ($x) => $x->where('subject_type', Schedule::class)->whereIn('subject_id', $schedIds));
                }
            })
            ->latest()
            ->limit(300)
            ->get();

        foreach ($logs as $log) {
            $rows->push($this->fromActivityLog($log));
        }

        // Status transitions are inherently audit events — merge them in.
        foreach ($client->statusHistories as $history) {
            $ts = $history->created_at ?? $history->effective_date;
            $change = trim(($history->from_status ?: '—').' → '.($history->to_status ?: '—'));
            if ($history->reason) {
                $change .= ' · '.$history->reason;
            }
            $rows->push([
                'ts' => $ts,
                'actor' => $history->changed_by_name ?: 'System',
                'role' => $history->changed_by_name ? 'Staff' : 'System',
                'atype' => $history->changed_by_name ? 'human' : 'system',
                'action' => 'Status changed',
                'entity' => 'Status',
                'change' => $change,
                'source' => 'App (web)',
                'sort' => $ts?->timestamp ?? 0,
            ]);
        }

        return $rows
            ->sortByDesc('sort')
            ->values();
    }

    protected function fromActivityLog(ActivityLog $log): array
    {
        $user = $log->user;
        $isSystem = $user === null;

        return [
            'ts' => $log->created_at,
            'actor' => $isSystem ? 'System' : (trim(($user->first_name ?? '').' '.($user->last_name ?? '')) ?: ($user->name ?? 'User')),
            'role' => $isSystem ? 'System' : 'Staff',
            'atype' => $isSystem ? 'system' : 'human',
            'action' => $this->friendlyAction($log->action),
            'entity' => $this->entityLabel($log->subject_type),
            'change' => $this->changeSummary($log),
            'source' => $log->ip_address ? 'App (web) · '.$log->ip_address : 'System',
            'sort' => $log->created_at?->timestamp ?? 0,
        ];
    }

    protected function friendlyAction(?string $action): string
    {
        $action = (string) $action;

        return match (true) {
            str_starts_with($action, 'Created') => 'Record created',
            str_starts_with($action, 'Deleted') => 'Record deleted',
            str_starts_with($action, 'Updated') => 'Field edited',
            default => $action !== '' ? $action : 'Change',
        };
    }

    protected function entityLabel(?string $subjectType): string
    {
        return match ($subjectType) {
            Client::class => 'Client record',
            Contact::class => 'Contact / Directory link',
            CareDetail::class => 'Authorization',
            Schedule::class => 'Schedule event',
            default => class_basename((string) $subjectType) ?: 'Record',
        };
    }

    /**
     * Human-readable "field: old → new" summary from the stored old/new diff.
     */
    protected function changeSummary(ActivityLog $log): string
    {
        $props = $log->properties ?? [];
        $old = $props['old'] ?? [];
        $new = $props['new'] ?? [];

        if (! is_array($new) || empty($new)) {
            return '';
        }

        $parts = [];
        foreach ($new as $key => $newVal) {
            if (in_array($key, $this->hiddenKeys, true)) {
                continue;
            }
            $oldVal = $old[$key] ?? null;
            $label = \Illuminate\Support\Str::headline($key);
            $from = $this->scalar($oldVal);
            $to = $this->scalar($newVal);
            $parts[] = $from !== '' ? "{$label}: {$from} → {$to}" : "{$label}: {$to}";
            if (count($parts) >= 4) {
                $parts[] = '…';
                break;
            }
        }

        return implode(' · ', $parts);
    }

    protected function scalar(mixed $value): string
    {
        if (is_null($value)) {
            return '';
        }
        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }
        if (is_array($value)) {
            return '['.count($value).' items]';
        }

        $str = (string) $value;

        return \Illuminate\Support\Str::limit($str, 40);
    }
}
