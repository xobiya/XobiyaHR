<?php

namespace App\Models\Hr;

use App\Models\Hr\Concerns\HrScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * HR domain model for the hr_public_holidays table.
 *
 * Company isolation is enforced by the HrScoped global scope.
 */
class HrPublicHoliday extends Model
{
    use HrScoped;

    protected $table = 'hr_public_holidays';

    protected $guarded = [];

    protected $casts = [
        'holiday_date' => 'date:Y-m-d',
        'active' => 'boolean',
    ];

}
