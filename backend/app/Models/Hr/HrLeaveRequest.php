<?php

namespace App\Models\Hr;

use App\Models\Hr\Concerns\HrScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * HR domain model for the hr_leave_requests table.
 *
 * Company isolation is enforced by the HrScoped global scope.
 */
class HrLeaveRequest extends Model
{
    use HrScoped;

    protected $table = 'hr_leave_requests';

    protected $guarded = [];

    protected $casts = [
        'date_from' => 'date:Y-m-d',
        'date_to' => 'date:Y-m-d',
        'duration_days' => 'decimal:2',
        'manager_approved_at' => 'datetime',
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
