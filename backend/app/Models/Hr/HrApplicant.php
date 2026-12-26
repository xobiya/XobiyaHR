<?php

namespace App\Models\Hr;

use App\Models\Hr\Concerns\HrScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * HR domain model for the hr_applicants table.
 *
 * Company isolation is enforced by the HrScoped global scope.
 */
class HrApplicant extends Model
{
    use HrScoped;
    use SoftDeletes;

    protected $table = 'hr_applicants';

    protected $guarded = [];

    protected $casts = [
        'rating' => 'integer',
        'closed_at' => 'datetime',
    ];

    public function requisition()
    {
        return $this->belongsTo(HrRequisition::class, 'requisition_id');
    }

    public function jobPosition()
    {
        return $this->belongsTo(HrJobPosition::class, 'job_position_id');
    }

    public function stage()
    {
        return $this->belongsTo(HrRecruitmentStage::class, 'stage_id');
    }

    public function owner()
    {
        return $this->belongsTo(\App\Models\User::class, 'owner_id');
    }

    public function employee()
    {
        return $this->belongsTo(HrEmployee::class, 'employee_id');
    }

    public function interviews()
    {
        return $this->hasMany(HrInterview::class, 'applicant_id');
    }

    public function offers()
    {
        return $this->hasMany(HrOffer::class, 'applicant_id');
    }

}
