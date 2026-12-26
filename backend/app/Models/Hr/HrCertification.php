<?php

namespace App\Models\Hr;

use App\Models\Hr\Concerns\HrScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * HR domain model for the hr_certifications table.
 *
 * Company isolation is enforced by the HrScoped global scope.
 */
class HrCertification extends Model
{
    use HrScoped;

    protected $table = 'hr_certifications';

    protected $guarded = [];

    protected $casts = [
        'issued_on' => 'date:Y-m-d',
        'expires_on' => 'date:Y-m-d',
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
