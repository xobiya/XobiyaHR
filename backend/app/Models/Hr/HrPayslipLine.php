<?php

namespace App\Models\Hr;

use App\Models\Hr\Concerns\HrScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * HR domain model for the hr_payslip_lines table.
 *
 * Company isolation is enforced by the HrScoped global scope.
 */
class HrPayslipLine extends Model
{
    use HrScoped;

    protected $table = 'hr_payslip_lines';

    protected $guarded = [];

    protected $casts = [
        'amount' => 'decimal:2',
        'quantity' => 'decimal:2',
        'rate' => 'decimal:4',
    ];

    public function payslip()
    {
        return $this->belongsTo(HrPayslip::class, 'payslip_id');
    }

    public function component()
    {
        return $this->belongsTo(HrSalaryComponent::class, 'component_id');
    }

    public function statutoryRule()
    {
        return $this->belongsTo(HrStatutoryRule::class, 'statutory_rule_id');
    }

}
