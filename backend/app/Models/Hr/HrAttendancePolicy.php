<?php

namespace App\Models\Hr;

use App\Models\Hr\Concerns\HrScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * HR domain model for the hr_attendance_policies table.
 *
 * Company isolation is enforced by the HrScoped global scope.
 */
class HrAttendancePolicy extends Model
{
    use HrScoped;

    protected $table = 'hr_attendance_policies';

    protected $guarded = [];

    protected $casts = [
        'grace_minutes' => 'integer',
        'early_departure_grace_minutes' => 'integer',
        'overtime_enabled' => 'boolean',
        'overtime_min_minutes' => 'integer',
        'is_default' => 'boolean',
    ];

}
