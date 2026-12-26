<?php

namespace App\Models\Hr;

use App\Models\Hr\Concerns\HrScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * HR domain model for the hr_appraisal_criteria table.
 *
 * Company isolation is enforced by the HrScoped global scope.
 */
class HrAppraisalCriteria extends Model
{
    use HrScoped;

    protected $table = 'hr_appraisal_criteria';

    protected $guarded = [];

    protected $casts = [
        'weight' => 'integer',
        'sequence' => 'integer',
    ];

    public function template()
    {
        return $this->belongsTo(HrAppraisalTemplate::class, 'template_id');
    }

}
