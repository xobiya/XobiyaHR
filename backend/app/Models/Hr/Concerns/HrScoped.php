<?php

namespace App\Models\Hr\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/**
 * Applies tenant isolation to every query and create for an HR model.
 * Super admins are unscoped (they may filter explicitly by company_id).
 */
trait HrScoped
{
    public static function bootHrScoped(): void
    {
        static::addGlobalScope('hr_company_scope', function (Builder $builder) {
            $user = Auth::user();
            if ($user && ! $user->is_super_admin && $user->company_id) {
                $builder->where($builder->getModel()->getTable().'.company_id', $user->company_id);
            }
        });

        static::creating(function ($model) {
            if (empty($model->company_id)) {
                $user = Auth::user();
                if ($user && $user->company_id) {
                    $model->company_id = $user->company_id;
                }
            }
        });
    }
}
