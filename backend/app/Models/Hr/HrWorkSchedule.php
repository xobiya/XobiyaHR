<?php

namespace App\Models\Hr;

use App\Models\Hr\Concerns\HrScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * HR domain model for the hr_work_schedules table.
 *
 * Company isolation is enforced by the HrScoped global scope.
 */
class HrWorkSchedule extends Model
{
    use HrScoped;

    protected $table = 'hr_work_schedules';

    protected $guarded = [];

    protected $casts = [
        'hours_per_day' => 'decimal:2',
        'working_days' => 'array',
        'is_default' => 'boolean',
        'active' => 'boolean',
    ];

}
