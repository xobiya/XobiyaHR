<?php

namespace App\Models\Hr;

use App\Models\Hr\Concerns\HrScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * HR domain model for the hr_leave_allocations table.
 *
 * Company isolation is enforced by the HrScoped global scope.
 */
class HrLeaveAllocation extends Model
{
    use HrScoped;

    protected $table = 'hr_leave_allocations';

    protected $guarded = [];

    protected $casts = [
        'days' => 'decimal:2',
        'accrual_rate_per_month' => 'decimal:2',
        'valid_from' => 'date:Y-m-d',
        'valid_to' => 'date:Y-m-d',
        'approved_at' => 'datetime',
    ];

    public function employee()
    {
        return $this->belongsTo(HrEmployee::class, 'employee_id');
    }

    public function leaveType()
    {
        return $this->belongsTo(HrLeaveType::class, 'leave_type_id');
    }

}
