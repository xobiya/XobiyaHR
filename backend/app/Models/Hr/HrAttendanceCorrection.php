<?php

namespace App\Models\Hr;

use App\Models\Hr\Concerns\HrScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * HR domain model for the hr_attendance_corrections table.
 *
 * Company isolation is enforced by the HrScoped global scope.
 */
class HrAttendanceCorrection extends Model
{
    use HrScoped;

    protected $table = 'hr_attendance_corrections';

    protected $guarded = [];

    protected $casts = [
        'proposed_check_in' => 'datetime',
        'proposed_check_out' => 'datetime',
        'reviewed_at' => 'datetime',
    ];

    public function attendance()
    {
        return $this->belongsTo(HrAttendance::class, 'attendance_id');
    }

    public function employee()
    {
        return $this->belongsTo(HrEmployee::class, 'employee_id');
    }

}
