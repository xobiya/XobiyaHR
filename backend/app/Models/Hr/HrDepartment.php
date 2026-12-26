<?php

namespace App\Models\Hr;

use App\Models\Hr\Concerns\HrScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * HR domain model for the hr_departments table.
 *
 * Company isolation is enforced by the HrScoped global scope.
 */
class HrDepartment extends Model
{
    use HrScoped;
    use SoftDeletes;

    protected $table = 'hr_departments';

    protected $guarded = [];

    protected $casts = [
        'active' => 'boolean',
    ];

    public function parent()
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function manager()
    {
        return $this->belongsTo(HrEmployee::class, 'manager_id');
    }

    public function children()
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function employees()
    {
        return $this->hasMany(HrEmployee::class, 'department_id');
    }

}
