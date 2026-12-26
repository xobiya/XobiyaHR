<?php

namespace App\Models\Hr;

use App\Models\Hr\Concerns\HrScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * HR domain model for the hr_attendances table.
 *
 * Company isolation is enforced by the HrScoped global scope.
 */
class HrAttendance extends Model
{
    use HrScoped;

    protected $table = 'hr_attendances';

    protected $guarded = [];

    protected $casts = [
        'attendance_date' => 'date:Y-m-d',
        'check_in' => 'datetime',
        'check_out' => 'datetime',
        'worked_minutes' => 'integer',
        'late_minutes' => 'integer',
        'early_departure_minutes' => 'integer',
        'overtime_minutes' => 'integer',
    ];

    public function employee()
    {
        return $this->belongsTo(HrEmployee::class, 'employee_id');
    }

}
