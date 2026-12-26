<?php

namespace App\Models\Hr;

use App\Models\Hr\Concerns\HrScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * HR domain model for the hr_appraisals table.
 *
 * Company isolation is enforced by the HrScoped global scope.
 */
class HrAppraisal extends Model
{
    use HrScoped;

    protected $table = 'hr_appraisals';

    protected $guarded = [];

    protected $casts = [
        'scores' => 'array',
        'self_score' => 'decimal:2',
        'manager_score' => 'decimal:2',
        'final_score' => 'decimal:2',
        'self_submitted_at' => 'datetime',
        'manager_submitted_at' => 'datetime',
        'finalized_at' => 'datetime',
    ];

    public function employee()
    {
        return $this->belongsTo(HrEmployee::class, 'employee_id');
    }

    public function cycle()
    {
        return $this->belongsTo(HrAppraisalCycle::class, 'cycle_id');
    }

    public function manager()
    {
        return $this->belongsTo(HrEmployee::class, 'manager_id');
    }

    public function template()
    {
        return $this->belongsTo(HrAppraisalTemplate::class, 'template_id');
    }

}
