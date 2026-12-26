<?php

namespace App\Services\Hr;

use App\Models\User;

/**
 * Central role -> permission matrix for the HR module.
 * Mirrors the RBAC table in docs/HR_REQUIREMENTS.md and is enforced server-side.
 */
class HrAccess
{
    public const ALL = '*';

    private const ROLE_PERMISSIONS = [
        'admin' => [self::ALL],
        'super-admin' => [self::ALL],
        'super_admin' => [self::ALL],
        'hr_admin' => [self::ALL],
        'hr_manager' => [self::ALL],
        'manager' => [self::ALL],
        'hr_officer' => [
            'employee.view', 'employee.manage', 'employee.self',
            'recruitment.manage', 'attendance.manage', 'attendance.self',
            'leave.manage', 'leave.approve', 'leave.request',
            'contract.manage', 'contract.view',
            'expense.submit', 'expense.approve',
            'appraisal.manage', 'appraisal.self',
            'training.manage', 'training.self',
            'report.view', 'document.download', 'document.upload',
        ],
        'recruitment_officer' => [
            'employee.view', 'employee.self', 'recruitment.manage',
            'report.view', 'document.download', 'document.upload',
            'leave.request', 'attendance.self', 'expense.submit',
            'appraisal.self', 'training.self', 'contract.view',
        ],
        'attendance_officer' => [
            'employee.view', 'employee.self', 'attendance.manage', 'attendance.self',
            'leave.request', 'report.view', 'document.download', 'document.upload',
            'expense.submit', 'appraisal.self', 'training.self', 'contract.view',
        ],
        'payroll_officer' => [
            'payroll.configure',
            'employee.view', 'employee.self', 'compensation.view', 'payroll.manage',
            'contract.view', 'report.view', 'document.download',
            'leave.request', 'attendance.self', 'expense.submit',
            'appraisal.self', 'training.self', 'payslip.self',
        ],
        'department_manager' => [
            'employee.view', 'employee.self', 'attendance.manage', 'attendance.self',
            'leave.approve', 'leave.request', 'expense.submit', 'expense.approve',
            'appraisal.manage', 'appraisal.self', 'training.self', 'report.view',
            'document.download', 'document.upload', 'contract.view',
        ],
        'accountant' => [
            'employee.view', 'employee.self', 'compensation.view', 'expense.post',
            'expense.submit', 'report.view', 'payslip.self',
        ],
        'employee' => [
            'employee.self', 'attendance.self', 'leave.request', 'expense.submit',
            'appraisal.self', 'training.self', 'contract.view', 'payslip.self',
        ],
    ];

    public static function can(?User $user, string $permission): bool
    {
        if (! $user) {
            return false;
        }
        $role = strtolower((string) ($user->role ?? 'employee'));
        $permissions = self::ROLE_PERMISSIONS[$role] ?? self::ROLE_PERMISSIONS['employee'];
        if (in_array(self::ALL, $permissions, true)) {
            return true;
        }
        return in_array($permission, $permissions, true);
    }

    /** Effective permissions list exposed to the frontend navigation. */
    public static function permissionsFor(?User $user): array
    {
        if (! $user) {
            return [];
        }
        $role = strtolower((string) ($user->role ?? 'employee'));
        $permissions = self::ROLE_PERMISSIONS[$role] ?? self::ROLE_PERMISSIONS['employee'];
        if (in_array(self::ALL, $permissions, true)) {
            return ['*'];
        }
        return array_values(array_unique($permissions));
    }

    public static function isDepartmentScoped(?User $user): bool
    {
        return strtolower((string) ($user?->role ?? '')) === 'department_manager';
    }

    public static function isSuperAdmin(?User $user): bool
    {
        return (bool) ($user?->is_super_admin ?? false)
            || in_array(strtolower((string) ($user?->role ?? '')), ['admin', 'super-admin', 'super_admin'], true);
    }
}

