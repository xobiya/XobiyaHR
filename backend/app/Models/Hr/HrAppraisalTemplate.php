<?php

namespace App\Models\Hr;

use App\Models\Hr\Concerns\HrScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * HR domain model for the hr_appraisal_templates table.
 *
 * Company isolation is enforced by the HrScoped global scope.
 */
class HrAppraisalTemplate extends Model
{
    use HrScoped;

    protected $table = 'hr_appraisal_templates';

    protected $guarded = [];

    protected $casts = [
        'active' => 'boolean',
    ];

    public function criteria()
    {
        return $this->hasMany(HrAppraisalCriteria::class, 'template_id')->orderBy('sequence');
    }

}
