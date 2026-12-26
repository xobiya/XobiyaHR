<?php

namespace App\Models\Hr;

use App\Models\Hr\Concerns\HrScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * HR domain model for the hr_notifications table.
 *
 * Company isolation is enforced by the HrScoped global scope.
 */
class HrNotification extends Model
{
    use HrScoped;

    protected $table = 'hr_notifications';

    protected $guarded = [];

    protected $casts = [
        'read_at' => 'datetime',
    ];

}
