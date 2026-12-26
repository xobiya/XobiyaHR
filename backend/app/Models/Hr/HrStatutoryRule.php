<?php

namespace App\Models\Hr;

use App\Models\Hr\Concerns\HrScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * HR domain model for the hr_statutory_rules table.
 *
 * Company isolation is enforced by the HrScoped global scope.
 */
class HrStatutoryRule extends Model
{
    use HrScoped;

    protected $table = 'hr_statutory_rules';

    protected $guarded = [];

    protected $casts = [
        'rate_percent' => 'decimal:4',
        'fixed_amount' => 'decimal:2',
        'effective_from' => 'date:Y-m-d',
        'requires_verification' => 'boolean',
        'active' => 'boolean',
    ];

}
