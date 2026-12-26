<?php

namespace App\Models\Hr;

use App\Models\Hr\Concerns\HrScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * HR domain model for the hr_salary_structures table.
 *
 * Company isolation is enforced by the HrScoped global scope.
 */
class HrSalaryStructure extends Model
{
    use HrScoped;

    protected $table = 'hr_salary_structures';

    protected $guarded = [];

    protected $casts = [
        'is_default' => 'boolean',
        'active' => 'boolean',
    ];

    public function components()
    {
        return $this->hasMany(HrSalaryComponent::class, 'structure_id');
    }

}
