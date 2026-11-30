<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One write the AI-agent orchestrator made through the software API: the audit trail and the
 * review queue. `outcome` says what happened to it:
 *   recorded       logged only (nothing in the app changed)
 *   applied        an effect was created in the app (a task, a note on a client / caregiver, an approved change)
 *   pending_review a proposed change to real data that waits for a person to approve it
 *   rejected       a person declined the proposal
 *   failed         approved but could not be applied (see apply_error)
 */
class AgentAction extends Model
{
    public const OUTCOME_RECORDED = 'recorded';

    public const OUTCOME_APPLIED = 'applied';

    public const OUTCOME_PENDING_REVIEW = 'pending_review';

    public const OUTCOME_REJECTED = 'rejected';

    public const OUTCOME_FAILED = 'failed';

    protected $guarded = [];

    protected $casts = [
        'fields' => 'array',
        'reviewed_at' => 'datetime',
    ];

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
