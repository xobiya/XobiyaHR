<?php

namespace App\Models\Hr;

use App\Models\Hr\Concerns\HrScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * HR domain model for the hr_skills table.
 *
 * Company isolation is enforced by the HrScoped global scope.
 */
class HrSkill extends Model
{
    use HrScoped;

    protected $table = 'hr_skills';

    protected $guarded = [];

    protected $casts = [
        'active' => 'boolean',
    ];

}
