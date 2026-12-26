<?php

namespace App\Models\Hr;

use App\Models\Hr\Concerns\HrScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * HR domain model for the hr_job_positions table.
 *
 * Company isolation is enforced by the HrScoped global scope.
 */
class HrJobPosition extends Model
{
    use HrScoped;
    use SoftDeletes;

    protected $table = 'hr_job_positions';

    protected $guarded = [];

    protected $casts = [
        'budgeted_seats' => 'integer',
        'no_of_recruitment' => 'integer',
        'active' => 'boolean',
    ];

    public function department()
    {
        return $this->belongsTo(HrDepartment::class, 'department_id');
    }

    public function reportsTo()
    {
        return $this->belongsTo(HrEmployee::class, 'reports_to_id');
    }

    public function manager()
    {
        return $this->belongsTo(HrEmployee::class, 'manager_id');
    }

}
