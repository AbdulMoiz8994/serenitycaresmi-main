<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BackgroundCheck extends Model
{
    protected $guarded = [];

    /** A screening that never ran is saved as Submitted (not screened), never Clear — whatever wrote it (Sep 28 2026). */
    protected static function booted(): void
    {
        static::saving(function (self $m) {
            if (in_array($m->status, ['Clear', 'On file'], true) && \App\Support\BackgroundCheckTypes::isUnscreened($m->result)) {
                $m->status = 'Submitted';
                $m->next_due = null;
                $m->approved_at = null;
            }
        });
    }

    protected $casts = [
        'last_run'    => 'date',
        'next_due'    => 'date',
        'approved_at' => 'date',
        'is_exempt'   => 'boolean',
        'is_custom'   => 'boolean',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    /** A cleared check is "expired" once its next-due (expiration) date has passed. */
    public function getIsExpiredAttribute(): bool
    {
        return $this->next_due
            && $this->next_due->isPast()
            && in_array($this->status, ['Clear', 'On file'], true);
    }

    /** Status to show — an expired clear check reads "Due for renewal", not "Clear". */
    public function getEffectiveStatusAttribute(): string
    {
        return $this->is_expired ? 'Due for renewal' : (string) ($this->status ?? '—');
    }
}
