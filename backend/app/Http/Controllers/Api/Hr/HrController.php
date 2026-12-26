<?php

namespace App\Http\Controllers\Api\Hr;

use App\Http\Controllers\Api\ApiController;
use App\Models\Hr\HrEmployee;
use App\Services\Hr\HrAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Base controller for all HR endpoints: company scoping, pagination,
 * validation error shaping, and ownership helpers.
 */
abstract class HrController extends ApiController
{
    protected function companyId(Request $request): int
    {
        $user = $request->user();
        if (HrAccess::isSuperAdmin($user) && $request->filled('company_id')) {
            return (int) $request->input('company_id');
        }
        return (int) ($user?->company_id ?? 1);
    }

    protected function assertCompany(Request $request, $model): void
    {
        $user = $request->user();
        if (! HrAccess::isSuperAdmin($user) && (int) $model->company_id !== (int) $user->company_id) {
            abort(403, 'Access denied: company scope mismatch.');
        }
    }

    protected function mergeCompany(Request $request, array $data): array
    {
        $data['company_id'] = $this->companyId($request);
        return $data;
    }

    protected function paginate(Builder $query, Request $request, array $searchable = [], array $sortable = [], string $defaultSort = 'id'): array
    {
        if ($request->filled('search') && $searchable) {
            $term = '%'.$request->input('search').'%';
            $query->where(function ($q) use ($searchable, $term) {
                foreach ($searchable as $column) {
                    $q->orWhere($column, 'like', $term);
                }
            });
        }
        $sortBy = $request->input('sort_by', $defaultSort);
        if ($sortable && ! in_array($sortBy, $sortable, true)) {
            $sortBy = $defaultSort;
        }
        $sortDir = strtolower($request->input('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';
        $query->orderBy($sortBy, $sortDir);

        $perPage = min(100, max(1, (int) $request->input('per_page', 20)));
        return $query->paginate($perPage)->toArray();
    }

    protected function currentEmployee(Request $request): ?HrEmployee
    {
        return HrEmployee::where('company_id', $this->companyId($request))
            ->where('user_id', $request->user()?->id)
            ->first();
    }

    /**
     * For department_manager roles returns the department IDs they manage.
     * Returns null for unrestricted roles.
     */
    protected function managedDepartmentIds(Request $request): ?array
    {
        $user = $request->user();
        if (! HrAccess::isDepartmentScoped($user)) {
            return null;
        }
        $employee = $this->currentEmployee($request);
        if (! $employee) {
            return [];
        }
        $ids = \App\Models\Hr\HrDepartment::where('company_id', $this->companyId($request))
            ->where('manager_id', $employee->id)
            ->pluck('id')->all();
        if ($employee->department_id) {
            $ids[] = $employee->department_id;
        }
        return array_values(array_unique($ids));
    }

    protected function scopedEmployeeIds(Request $request): ?array
    {
        $deptIds = $this->managedDepartmentIds($request);
        if ($deptIds === null) {
            return null;
        }
        return HrEmployee::where('company_id', $this->companyId($request))
            ->where(function ($q) use ($deptIds) {
                $q->whereIn('department_id', $deptIds);
                if ($this->currentEmployee($request)) {
                    $q->orWhere('id', $this->currentEmployee($request)->id);
                }
            })->pluck('id')->all();
    }

    protected function generateCode(string $modelClass, string $column, string $prefix, int $companyId, int $width = 4): string
    {
        $year = now()->format('Y');
        $base = "{$prefix}-{$year}-";
        $count = $modelClass::withoutGlobalScopes()->where('company_id', $companyId)
            ->where($column, 'like', $base.'%')->count();
        do {
            $count++;
            $code = $base.str_pad((string) $count, $width, '0', STR_PAD_LEFT);
        } while ($modelClass::withoutGlobalScopes()->where('company_id', $companyId)->where($column, $code)->exists());
        return $code;
    }

    protected function denySelfService(Request $request): ?JsonResponse
    {
        if (HrAccess::can($request->user(), 'payslip.self') && ! HrAccess::can($request->user(), 'employee.manage')) {
            return $this->error('Forbidden: insufficient permission for this operation.', 403);
        }
        return null;
    }
}
