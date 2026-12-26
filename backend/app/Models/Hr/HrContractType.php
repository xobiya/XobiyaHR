<?php

namespace App\Models\Hr;

use App\Models\Hr\Concerns\HrScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * HR domain model for the hr_contract_types table.
 *
 * Company isolation is enforced by the HrScoped global scope.
 */
class HrContractType extends Model
{
    use HrScoped;

    protected $table = 'hr_contract_types';

    protected $guarded = [];

    protected $casts = [
        'is_default' => 'boolean',
        'active' => 'boolean',
    ];

}
