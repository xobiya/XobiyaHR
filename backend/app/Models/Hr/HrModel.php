<?php

namespace App\Models\Hr;

use App\Models\Hr\Concerns\HrScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * Base Eloquent model for all HR domain tables.
 * Tenant isolation is enforced through the HrScoped global scope.
 */
abstract class HrModel extends Model
{
    use HrScoped;

    protected $guarded = [];

    protected function serializedDate($value): ?string
    {
        return $value ? \Carbon\Carbon::parse($value)->toDateString() : null;
    }
}
