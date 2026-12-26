<?php

namespace App\Models\Hr;

use App\Models\Hr\Concerns\HrScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * HR domain model for the hr_overtime_records table.
 *
 * Company isolation is enforced by the HrScoped global scope.
 */
class HrOvertimeRecord extends Model
{
    use HrScoped;

    protected $table = 'hr_overtime_records';

    protected $guarded = [];

    protected $casts = [
        'work_date' => 'date:Y-m-d',
        'minutes' => 'integer',
        'include_in_payroll' => 'boolean',
    ];

    public function employee()
    {
        return $this->belongsTo(HrEmployee::class, 'employee_id');
    }

    public function attendance()
    {
        return $this->belongsTo(HrAttendance::class, 'attendance_id');
    }

}
