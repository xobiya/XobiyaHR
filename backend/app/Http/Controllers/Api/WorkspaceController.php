<?php

namespace App\Http\Controllers\Api;

use App\Models\Company;
use App\Models\CompanyModule;
use App\Models\Hr\HrDepartment;
use App\Models\Hr\HrNotification;
use App\Services\Crm\CrmAccess;
use App\Services\Hr\HrAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WorkspaceController extends ApiController
{
    public function bootstrap(Request $request): JsonResponse
    {
        $user = $request->user();
        $company = Company::find($user->company_id);

        $modules = CompanyModule::where('company_id', $user->company_id)
            ->orderBy('module_id')
            ->get(['module_id', 'status', 'activated_at']);

        $hasDepartments = HrDepartment::withoutGlobalScopes()
            ->where('company_id', $user->company_id)
            ->exists();

        $onboardingComplete = $modules->where('status', 'active')->isNotEmpty()
            && ($hasDepartments || $modules->count() > 3);

        $unreadNotifications = HrNotification::withoutGlobalScopes()
            ->where('company_id', $user->company_id)
            ->where(fn ($q) => $q->where('user_id', $user->id)->orWhereNull('user_id'))
            ->where('is_read', false)
            ->count();

        $mergedPermissions = array_values(array_unique(array_merge(
            HrAccess::permissionsFor($user),
            CrmAccess::permissionsFor($user)
        )));

        return $this->success([
            'user' => [
                'id' => $user->id,
                'email' => $user->email,
                'displayName' => $user->name,
                'role' => $user->role,
                'companyId' => $user->company_id,
                'isSuperAdmin' => (bool) $user->is_super_admin,
                'permissions' => $mergedPermissions,
            ],
            'company' => $company ? [
                'id' => $company->id,
                'name' => $company->name,
                'code' => $company->code,
                'currency_code' => $company->currency_code,
                'is_active' => (bool) $company->is_active,
            ] : null,
            'onboardingComplete' => $onboardingComplete,
            'activatedModules' => $modules,
            'unreadNotificationsCount' => $unreadNotifications,
        ]);
    }

    public function toggleModule(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! HrAccess::isSuperAdmin($user) && ! in_array(strtolower((string) $user->role), ['admin', 'hr_admin', 'crm_admin'], true)) {
            return $this->error('Forbidden: administrator role required to manage module activation.', 403);
        }

        $validated = $request->validate([
            'module_id' => 'required|string|max:60',
            'status' => 'required|in:active,pending_config,disabled',
        ]);

        $record = CompanyModule::updateOrCreate(
            ['company_id' => $user->company_id, 'module_id' => $validated['module_id']],
            [
                'status' => $validated['status'],
                'activated_at' => $validated['status'] === 'active' ? now() : null,
                'activated_by' => $user->id,
            ]
        );

        return $this->success($record, 'Module activation updated');
    }

    public function completeOnboarding(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! HrAccess::isSuperAdmin($user) && ! in_array(strtolower((string) $user->role), ['admin', 'hr_admin', 'crm_admin'], true)) {
            return $this->error('Forbidden: administrator role required.', 403);
        }

        $validated = $request->validate([
            'company_name' => 'nullable|string|max:200',
            'currency_code' => 'nullable|string|max:10',
            'modules' => 'nullable|array',
            'modules.*' => 'string|max:60',
        ]);

        $company = Company::findOrFail($user->company_id);
        $company->update(array_filter([
            'name' => $validated['company_name'] ?? null,
            'currency_code' => $validated['currency_code'] ?? null,
        ]));

        foreach ($validated['modules'] ?? ['dashboard', 'employees', 'crm', 'accounting', 'settings'] as $moduleId) {
            CompanyModule::updateOrCreate(
                ['company_id' => $company->id, 'module_id' => $moduleId],
                ['status' => 'active', 'activated_at' => now(), 'activated_by' => $user->id]
            );
        }

        return $this->success(['onboardingComplete' => true, 'company' => $company->fresh()]);
    }
}
