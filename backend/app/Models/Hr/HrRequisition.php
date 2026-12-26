<?php

namespace App\Models\Hr;

use App\Models\Hr\Concerns\HrScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * HR domain model for the hr_requisitions table.
 *
 * Company isolation is enforced by the HrScoped global scope.
 */
class HrRequisition extends Model
{
    use HrScoped;
    use SoftDeletes;

    protected $table = 'hr_requisitions';

    protected $guarded = [];

    protected $casts = [
        'headcount' => 'integer',
        'target_date' => 'date:Y-m-d',
        'approved_at' => 'datetime',
    ];

    public function jobPosition()
    {
        return $this->belongsTo(HrJobPosition::class, 'job_position_id');
    }

    public function department()
    {
        return $this->belongsTo(HrDepartment::class, 'department_id');
    }

    public function hiringManager()
    {
        return $this->belongsTo(HrEmployee::class, 'hiring_manager_id');
    }

    public function creator()
    {
        return $this->belongsTo(\App\Models\User::class, 'created_by');
    }

    public function applicants()
    {
        return $this->hasMany(HrApplicant::class, 'requisition_id');
    }

}
