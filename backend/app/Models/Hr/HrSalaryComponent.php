<?php

namespace App\Models\Hr;

use App\Models\Hr\Concerns\HrScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * HR domain model for the hr_salary_components table.
 *
 * Company isolation is enforced by the HrScoped global scope.
 */
class HrSalaryComponent extends Model
{
    use HrScoped;

    protected $table = 'hr_salary_components';

    protected $guarded = [];

    protected $casts = [
        'amount' => 'decimal:2',
        'percent' => 'decimal:4',
        'is_statutory' => 'boolean',
        'active' => 'boolean',
    ];

    public function structure()
    {
        return $this->belongsTo(HrSalaryStructure::class, 'structure_id');
    }

}
