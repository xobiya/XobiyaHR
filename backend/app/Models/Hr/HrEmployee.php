<?php

namespace App\Models\Hr;

use App\Models\Hr\Concerns\HrScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * HR domain model for the hr_employees table.
 *
 * Company isolation is enforced by the HrScoped global scope.
 */
class HrEmployee extends Model
{
    use HrScoped;
    use SoftDeletes;

    protected $table = 'hr_employees';

    protected $guarded = [];

    protected $casts = [
        'hire_date' => 'date:Y-m-d',
        'departure_date' => 'date:Y-m-d',
        'birth_date' => 'date:Y-m-d',
    ];

    public function department()
    {
        return $this->belongsTo(HrDepartment::class, 'department_id');
    }

    public function jobPosition()
    {
        return $this->belongsTo(HrJobPosition::class, 'job_position_id');
    }

    public function manager()
    {
        return $this->belongsTo(self::class, 'manager_id');
    }

    public function reportsTo()
    {
        return $this->belongsTo(self::class, 'reports_to_id');
    }

    public function user()
    {
        return $this->belongsTo(\App\Models\User::class, 'user_id');
    }

    public function schedule()
    {
        return $this->belongsTo(HrWorkSchedule::class, 'schedule_id');
    }

    public function contracts()
    {
        return $this->hasMany(HrEmploymentContract::class, 'employee_id');
    }

    public function documents()
    {
        return $this->hasMany(HrAttachment::class, 'employee_id');
    }

    public function skills()
    {
        return $this->hasMany(HrEmployeeSkill::class, 'employee_id');
    }

    public function certifications()
    {
        return $this->hasMany(HrCertification::class, 'employee_id');
    }

}
