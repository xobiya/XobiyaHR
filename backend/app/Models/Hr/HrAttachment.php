<?php

namespace App\Models\Hr;

use App\Models\Hr\Concerns\HrScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * HR domain model for the hr_attachments table.
 *
 * Company isolation is enforced by the HrScoped global scope.
 */
class HrAttachment extends Model
{
    use HrScoped;
    use SoftDeletes;

    protected $table = 'hr_attachments';

    protected $guarded = [];

    protected $casts = [
        'is_confidential' => 'boolean',
        'size_bytes' => 'integer',
    ];

    protected $hidden = [
        'stored_name',
    ];

    public function employee()
    {
        return $this->belongsTo(HrEmployee::class, 'employee_id');
    }

}
