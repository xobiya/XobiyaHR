<?php

namespace App\Models\Hr;

use App\Models\Hr\Concerns\HrScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * HR domain model for the hr_employee_skills table.
 *
 * Company isolation is enforced by the HrScoped global scope.
 */
class HrEmployeeSkill extends Model
{
    use HrScoped;

    protected $table = 'hr_employee_skills';

    protected $guarded = [];

    protected $casts = [
        'proficiency_level' => 'integer',
        'validated_years' => 'decimal:1',
    ];

    public function skill()
    {
        return $this->belongsTo(HrSkill::class, 'skill_id');
    }

    public function employee()
    {
        return $this->belongsTo(HrEmployee::class, 'employee_id');
    }

}
