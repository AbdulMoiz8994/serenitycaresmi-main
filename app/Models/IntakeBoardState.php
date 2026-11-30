<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Pending clients → Intake board: where one pending client is (see IntakeBoardService). */
class IntakeBoardState extends Model
{
    protected $fillable = [
        'organization_id', 'client_id', 'step', 'flags', 'history', 'visit_date',
        'packet_sent_at', 'step_started_at', 'last_activity_at', 'done_at',
    ];

    protected $casts = [
        'flags' => 'array',
        'history' => 'array',
        'visit_date' => 'date',
        'packet_sent_at' => 'datetime',
        'step_started_at' => 'datetime',
        'last_activity_at' => 'datetime',
        'done_at' => 'datetime',
    ];

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function flag(string $key, $default = null)
    {
        return ($this->flags ?? [])[$key] ?? $default;
    }

    public function setFlag(string $key, $value): void
    {
        $f = $this->flags ?? [];
        if ($value === null) {
            unset($f[$key]);
        } else {
            $f[$key] = $value;
        }
        $this->flags = $f;
    }
}