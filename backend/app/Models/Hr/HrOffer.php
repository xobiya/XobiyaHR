<?php

namespace App\Models\Hr;

use App\Models\Hr\Concerns\HrScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * HR domain model for the hr_offers table.
 *
 * Company isolation is enforced by the HrScoped global scope.
 */
class HrOffer extends Model
{
    use HrScoped;

    protected $table = 'hr_offers';

    protected $guarded = [];

    protected $casts = [
        'offered_wage' => 'decimal:2',
        'proposed_start_date' => 'date:Y-m-d',
        'sent_at' => 'datetime',
        'responded_at' => 'datetime',
    ];

    public function applicant()
    {
        return $this->belongsTo(HrApplicant::class, 'applicant_id');
    }

}
