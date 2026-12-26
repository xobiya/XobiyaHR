<?php

namespace App\Models\Hr;

use App\Models\Hr\Concerns\HrScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * HR domain model for the hr_interviews table.
 *
 * Company isolation is enforced by the HrScoped global scope.
 */
class HrInterview extends Model
{
    use HrScoped;

    protected $table = 'hr_interviews';

    protected $guarded = [];

    protected $casts = [
        'scheduled_at' => 'datetime',
        'score' => 'integer',
    ];

    public function applicant()
    {
        return $this->belongsTo(HrApplicant::class, 'applicant_id');
    }

    public function interviewer()
    {
        return $this->belongsTo(\App\Models\User::class, 'interviewer_id');
    }

}
