<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MailThread extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'label_ids' => 'array',
        'agent_summary' => 'array',
        'is_unread' => 'boolean',
        'is_starred' => 'boolean',
        'needs_person' => 'boolean',
        'is_fax_copy' => 'boolean',
        'last_message_at' => 'datetime',
        'follow_up_at' => 'datetime',
        'viewing_at' => 'datetime',
    ];

    public function messages(): HasMany
    {
        return $this->hasMany(MailMessage::class, 'thread_id')->orderBy('sent_at')->orderBy('id');
    }

    public function related()
    {
        return $this->morphTo();
    }
}
