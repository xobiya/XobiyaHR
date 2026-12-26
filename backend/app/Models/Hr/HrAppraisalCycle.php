<?php

namespace App\Models\Hr;

use App\Models\Hr\Concerns\HrScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * HR domain model for the hr_appraisal_cycles table.
 *
 * Company isolation is enforced by the HrScoped global scope.
 */
class HrAppraisalCycle extends Model
{
    use HrScoped;

    protected $table = 'hr_appraisal_cycles';

    protected $guarded = [];

    protected $casts = [
        'date_start' => 'date:Y-m-d',
        'date_end' => 'date:Y-m-d',
    ];

}
