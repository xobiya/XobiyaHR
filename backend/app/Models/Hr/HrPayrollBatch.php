<?php

namespace App\Models\Hr;

use App\Models\Hr\Concerns\HrScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * HR domain model for the hr_payroll_batches table.
 *
 * Company isolation is enforced by the HrScoped global scope.
 */
class HrPayrollBatch extends Model
{
    use HrScoped;

    protected $table = 'hr_payroll_batches';

    protected $guarded = [];

    public function period()
    {
        return $this->belongsTo(HrPayrollPeriod::class, 'period_id');
    }

    public function structure()
    {
        return $this->belongsTo(HrSalaryStructure::class, 'structure_id');
    }

    public function payslips()
    {
        return $this->hasMany(HrPayslip::class, 'batch_id');
    }

}
