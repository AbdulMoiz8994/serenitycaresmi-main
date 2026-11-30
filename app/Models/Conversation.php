<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Conversation extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'urgent' => 'boolean',
        'last_message_at' => 'datetime',
        'last_inbound_at' => 'datetime',
        'last_outbound_at' => 'datetime',
        'status_changed_at' => 'datetime',
        'followup_sent_at' => 'datetime',
    ];

    public const LABELS = ['need' => 'Needs a reply', 'wait' => 'Waiting on them', 'done' => 'Addressed'];

    public function person()
    {
        return $this->morphTo();
    }
}
