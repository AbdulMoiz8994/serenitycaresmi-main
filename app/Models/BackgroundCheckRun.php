<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Append-only history of individual background-check runs. Each recorded or
 * automated screening becomes one row here (never overwritten), while the
 * BackgroundCheck row holds the current/summary status per type. Every finished
 * result carries its own report attachment.
 */
class BackgroundCheckRun extends Model
{
    protected $guarded = [];

    /** A screening that never ran is saved as Submitted (not screened), never Clear — whatever wrote it (Sep 28 2026). */
    protected static function booted(): void
    {
        static::saving(function (self $m) {
            if (in_array($m->status, ['Clear', 'On file'], true) && \App\Support\BackgroundCheckTypes::isUnscreened($m->result)) {
                $m->status = 'Submitted';
                $m->next_due = null;
            }
        });
    }

    protected $casts = [
        'run_date' => 'date',
        'next_due' => 'date',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function reportDocument()
    {
        return $this->belongsTo(Document::class, 'report_document_id');
    }

    /** Human-facing label for the check type. */
    public function getLabelAttribute(): string
    {
        return [
            'CHAMPS' => 'CHAMPS Enrollment',
            'ICHAT'  => 'ICHAT',
            'SAM'    => 'SAM.gov',
            'OIG'    => 'OIG LEIE',
        'NSOPW'  => 'Sex-Offender Registry',
            'TB'     => 'TB Test',
            'MVR'    => 'Motor Vehicle Record',
        ][$this->type] ?? $this->type;
    }
}
