<?php

namespace App\Models\Hr;

use App\Models\Hr\Concerns\HrScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * HR domain model for the hr_expenses table.
 *
 * Company isolation is enforced by the HrScoped global scope.
 */
class HrExpense extends Model
{
    use HrScoped;
    use SoftDeletes;

    protected $table = 'hr_expenses';

    protected $guarded = [];

    protected $casts = [
        'amount' => 'decimal:2',
        'expense_date' => 'date:Y-m-d',
        'approved_at' => 'datetime',
        'posted_at' => 'datetime',
        'reimbursed_at' => 'datetime',
    ];

    public function employee()
    {
        return $this->belongsTo(HrEmployee::class, 'employee_id');
    }

    public function category()
    {
        return $this->belongsTo(HrExpenseCategory::class, 'category_id');
    }

    public function receipt()
    {
        return $this->belongsTo(HrAttachment::class, 'receipt_attachment_id');
    }

}
