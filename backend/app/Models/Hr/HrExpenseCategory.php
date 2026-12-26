<?php

namespace App\Models\Hr;

use App\Models\Hr\Concerns\HrScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * HR domain model for the hr_expense_categories table.
 *
 * Company isolation is enforced by the HrScoped global scope.
 */
class HrExpenseCategory extends Model
{
    use HrScoped;

    protected $table = 'hr_expense_categories';

    protected $guarded = [];

    protected $casts = [
        'requires_receipt' => 'boolean',
        'max_amount' => 'decimal:2',
        'active' => 'boolean',
    ];

}
