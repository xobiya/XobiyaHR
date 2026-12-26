<?php

namespace App\Models\Hr;

use App\Models\Hr\Concerns\HrScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * HR domain model for the hr_recruitment_stages table.
 *
 * Company isolation is enforced by the HrScoped global scope.
 */
class HrRecruitmentStage extends Model
{
    use HrScoped;

    protected $table = 'hr_recruitment_stages';

    protected $guarded = [];

    protected $casts = [
        'sequence' => 'integer',
        'is_hired' => 'boolean',
        'is_refused' => 'boolean',
        'is_folded' => 'boolean',
    ];

    public function applicants()
    {
        return $this->hasMany(HrApplicant::class, 'stage_id');
    }

}
