<?php

namespace App\Models\Hr;

use App\Models\Hr\Concerns\HrScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * HR domain model for the hr_training_enrollments table.
 *
 * Company isolation is enforced by the HrScoped global scope.
 */
class HrTrainingEnrollment extends Model
{
    use HrScoped;

    protected $table = 'hr_training_enrollments';

    protected $guarded = [];

    protected $casts = [
        'score' => 'decimal:2',
        'completed_at' => 'datetime',
    ];

    public function employee()
    {
        return $this->belongsTo(HrEmployee::class, 'employee_id');
    }

    public function program()
    {
        return $this->belongsTo(HrTrainingProgram::class, 'program_id');
    }

}
