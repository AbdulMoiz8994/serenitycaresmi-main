<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One EVV issue for a caregiver + client and its app -> text -> call ladder. */
class EvvReminder extends Model
{
    public const STEP_APP = 1;
    public const STEP_TEXT = 2;
    public const STEP_CALL = 3;

    protected $fillable = [
        'organization_id', 'employee_id', 'client_id', 'issue_type', 'issue_key', 'title', 'detail',
        'step', 'app_sent_at', 'app_status', 'text_sent_at', 'text_status',
        'call_placed_at', 'call_status', 'call_id', 'resolved_at', 'resolved_reason',
    ];

    protected $casts = [
        'app_sent_at' => 'datetime',
        'text_sent_at' => 'datetime',
        'call_placed_at' => 'datetime',
        'resolved_at' => 'datetime',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function isOpen(): bool
    {
        return $this->resolved_at === null;
    }
}
