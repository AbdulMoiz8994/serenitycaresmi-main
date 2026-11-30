<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AgentDraft extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['decided_at' => 'datetime'];

    public const AGENTS = [
        'payroll' => 'Payroll Agent', 'front' => 'Front Desk Agent', 'intake' => 'Intake Agent', 'docs' => 'Document Agent',
        'document' => 'Document Agent', 'evv' => 'EVV Agent', 'auth' => 'Authorizations Agent', 'authorizations' => 'Authorizations Agent',
        'billing' => 'Billing Agent', 'communications' => 'Communications Agent', 'compliance' => 'Compliance Agent', 'forms' => 'Forms Agent',
    ];

    public static function agentName(?string $key): string
    {
        return self::AGENTS[$key] ?? ($key ? ucfirst($key).' Agent' : 'Agent');
    }
}
