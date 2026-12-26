<?php

namespace App\Models\Hr;

use App\Models\Hr\Concerns\HrScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * HR domain model for the hr_employee_history table.
 *
 * Company isolation is enforced by the HrScoped global scope.
 */
class HrEmployeeHistory extends Model
{
    use HrScoped;

    protected $table = 'hr_employee_history';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'effective_date' => 'date:Y-m-d',
        'created_at' => 'datetime',
    ];

    public function employee()
    {
        return $this->belongsTo(HrEmployee::class, 'employee_id');
    }

}
