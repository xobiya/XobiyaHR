<?php

namespace App\Models\Hr;

use App\Models\Hr\Concerns\HrScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * HR domain model for the hr_training_programs table.
 *
 * Company isolation is enforced by the HrScoped global scope.
 */
class HrTrainingProgram extends Model
{
    use HrScoped;

    protected $table = 'hr_training_programs';

    protected $guarded = [];

    protected $casts = [
        'date_start' => 'date:Y-m-d',
        'date_end' => 'date:Y-m-d',
        'capacity' => 'integer',
        'duration_hours' => 'integer',
    ];

    public function enrollments()
    {
        return $this->hasMany(HrTrainingEnrollment::class, 'program_id');
    }

}
