<?php

namespace App\Models\Hr;

use App\Models\Hr\Concerns\HrScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * HR domain model for the hr_leave_ledger table.
 *
 * Company isolation is enforced by the HrScoped global scope.
 */
class HrLeaveLedger extends Model
{
    use HrScoped;

    protected $table = 'hr_leave_ledger';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'delta_days' => 'decimal:2',
        'balance_after_days' => 'decimal:2',
        'created_at' => 'datetime',
    ];

    public function employee()
    {
        return $this->belongsTo(HrEmployee::class, 'employee_id');
    }

    public function leaveType()
    {
        return $this->belongsTo(HrLeaveType::class, 'leave_type_id');
    }

}
