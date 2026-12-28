<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/**
 * Applies strict tenant isolation to every query and create for a company-scoped
 * model, including super admins (who can only act inside their own company
 * unless a service explicitly bypasses the scope for a named operation).
 */
trait CompanyScoped
{
    public static function bootCompanyScoped(): void
    {
        static::addGlobalScope('company_scope', function (Builder $builder) {
            $user = Auth::user();
            if ($user && $user->company_id) {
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
