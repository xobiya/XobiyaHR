<?php

namespace App\Models\Hr;

use App\Models\Hr\Concerns\HrScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * HR domain model for the hr_payslips table.
 *
 * Company isolation is enforced by the HrScoped global scope.
 */
class HrPayslip extends Model
{
    use HrScoped;

    protected $table = 'hr_payslips';

    protected $guarded = [];

    protected $casts = [
        'basic_wage' => 'decimal:2',
        'gross_pay' => 'decimal:2',
        'total_deductions' => 'decimal:2',
        'net_pay' => 'decimal:2',
        'worked_days' => 'decimal:2',
        'unpaid_leave_days' => 'decimal:2',
        'overtime_hours' => 'decimal:2',
        'validated_at' => 'datetime',
        'approved_at' => 'datetime',
        'posted_at' => 'datetime',
    ];

    public function employee()
    {
        return $this->belongsTo(HrEmployee::class, 'employee_id');
    }

    public function period()
    {
        return $this->belongsTo(HrPayrollPeriod::class, 'period_id');
    }

    public function batch()
    {
        return $this->belongsTo(HrPayrollBatch::class, 'batch_id');
    }

    public function contract()
    {
        return $this->belongsTo(HrEmploymentContract::class, 'contract_id');
    }

    public function lines()
    {
        return $this->hasMany(HrPayslipLine::class, 'payslip_id');
    }

}
