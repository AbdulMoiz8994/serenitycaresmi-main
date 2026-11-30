<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CaregiverDeductionApplication extends Model
{
    protected $fillable = ['caregiver_deduction_id', 'pay_record_id', 'period_key', 'hours', 'status', 'decided_by', 'decided_at'];

    protected $casts = ['hours' => 'decimal:2'];

    public function deduction()
    {
        return $this->belongsTo(CaregiverDeduction::class, 'caregiver_deduction_id');
    }

    public function payRecord()
    {
        return $this->belongsTo(PayRecord::class);
    }
}
