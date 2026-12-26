<?php

namespace App\Models\Hr;

use App\Models\Hr\Concerns\HrScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * HR domain model for the hr_employment_contracts table.
 *
 * Company isolation is enforced by the HrScoped global scope.
 */
class HrEmploymentContract extends Model
{
    use HrScoped;
    use SoftDeletes;

    protected $table = 'hr_employment_contracts';

    protected $guarded = [];

    protected $casts = [
        'date_start' => 'date:Y-m-d',
        'date_end' => 'date:Y-m-d',
        'trial_date_end' => 'date:Y-m-d',
        'wage' => 'decimal:2',
    ];

    public function employee()
    {
        return $this->belongsTo(HrEmployee::class, 'employee_id');
    }

    public function contractType()
    {
        return $this->belongsTo(HrContractType::class, 'contract_type_id');
    }

    public function schedule()
    {
        return $this->belongsTo(HrWorkSchedule::class, 'schedule_id');
    }

    public function renewedFrom()
    {
        return $this->belongsTo(self::class, 'renewed_from_id');
    }

}
