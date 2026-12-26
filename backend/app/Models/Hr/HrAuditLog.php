<?php

namespace App\Models\Hr;

use App\Models\Hr\Concerns\HrScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * HR domain model for the hr_audit_logs table.
 *
 * Company isolation is enforced by the HrScoped global scope.
 */
class HrAuditLog extends Model
{
    use HrScoped;

    protected $table = 'hr_audit_logs';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'before' => 'array',
        'after' => 'array',
    ];

    public function user()
    {
        return $this->belongsTo(\App\Models\User::class, 'user_id');
    }

}
