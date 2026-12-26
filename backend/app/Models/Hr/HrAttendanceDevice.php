<?php

namespace App\Models\Hr;

use App\Models\Hr\Concerns\HrScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * HR domain model for the hr_attendance_devices table.
 *
 * Company isolation is enforced by the HrScoped global scope.
 */
class HrAttendanceDevice extends Model
{
    use HrScoped;

    protected $table = 'hr_attendance_devices';

    protected $guarded = [];

    protected $casts = [
        'active' => 'boolean',
        'last_seen_at' => 'datetime',
    ];

    protected $hidden = [
        'token_hash',
    ];

}
