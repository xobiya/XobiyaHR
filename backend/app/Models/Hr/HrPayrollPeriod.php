<?php

namespace App\Models\Hr;

use App\Models\Hr\Concerns\HrScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * HR domain model for the hr_payroll_periods table.
 *
 * Company isolation is enforced by the HrScoped global scope.
 */
class HrPayrollPeriod extends Model
{
    use HrScoped;

    protected $table = 'hr_payroll_periods';

    protected $guarded = [];

    protected $casts = [
        'date_start' => 'date:Y-m-d',
        'date_end' => 'date:Y-m-d',
    ];

    public function company()
    {
        return $this->belongsTo(\App\Models\Company::class, 'company_id');
    }

    public function payslips()
    {
        return $this->hasMany(HrPayslip::class, 'period_id');
    }

    public function batches()
    {
        return $this->hasMany(HrPayrollBatch::class, 'period_id');
    }

}
