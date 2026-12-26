<?php

namespace App\Models\Hr;

use App\Models\Hr\Concerns\HrScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * HR domain model for the hr_leave_types table.
 *
 * Company isolation is enforced by the HrScoped global scope.
 */
class HrLeaveType extends Model
{
    use HrScoped;

    protected $table = 'hr_leave_types';

    protected $guarded = [];

    protected $casts = [
        'is_paid' => 'boolean',
        'requires_allocation' => 'boolean',
        'allow_negative' => 'boolean',
        'approval_levels' => 'integer',
        'include_public_holidays' => 'boolean',
        'max_days_per_request' => 'decimal:2',
        'active' => 'boolean',
    ];

}
