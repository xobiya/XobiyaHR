<?php

namespace App\Models\Hr;

use App\Models\Hr\Concerns\HrScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * HR domain model for the hr_performance_goals table.
 *
 * Company isolation is enforced by the HrScoped global scope.
 */
class HrPerformanceGoal extends Model
{
    use HrScoped;

    protected $table = 'hr_performance_goals';

    protected $guarded = [];

    protected $casts = [
        'due_date' => 'date:Y-m-d',
        'weight' => 'integer',
        'progress_percent' => 'decimal:2',
    ];

    public function employee()
    {
        return $this->belongsTo(HrEmployee::class, 'employee_id');
    }

    public function cycle()
    {
        return $this->belongsTo(HrAppraisalCycle::class, 'cycle_id');
    }

}
