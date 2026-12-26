<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use App\Models\User;
use App\Models\Company;
use App\Services\Hr\HrAccess;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Http\JsonResponse;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

        $user = User::where('email', $request->email)->first();

        if (!$user || !Hash::check($request->password, $user->password)) {
            return response()->json([
                'message' => 'Invalid credentials',
            ], 401);
        }

        $token = $user->createToken('xobiya-token')->plainTextToken;

        return response()->json([
            'user' => $this->userPayload($user),
            'token' => $token,
        ]);
    }

    public function register(Request $request): JsonResponse
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => ['required', 'string', Password::min(8)],
        ]);

        $company = Company::firstOrCreate(
            ['code' => 'XOBIYA'],
            ['name' => 'Xobiya Default Company', 'currency_code' => 'ETB', 'is_active' => true]
        );

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'role' => 'employee',
            'company_id' => $company->id,
        ]);

        $token = $user->createToken('xobiya-token')->plainTextToken;

        return response()->json([
            'user' => $this->userPayload($user),
            'token' => $token,
        ], 201);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json($this->userPayload($request->user()));
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'message' => 'Successfully logged out',
        ]);
    }

    public function dashboardStats(Request $request): JsonResponse
    {
        $user = $request->user();
        $companyId = $user->company_id;

        $totalEmployees = \App\Models\Hr\HrEmployee::withoutGlobalScopes()
            ->where('company_id', $companyId)->count();
        $activeEmployees = \App\Models\Hr\HrEmployee::withoutGlobalScopes()
            ->where('company_id', $companyId)->where('employment_status', 'active')->count();
        $pendingAbsences = \App\Models\Hr\HrLeaveRequest::withoutGlobalScopes()
            ->where('company_id', $companyId)->whereIn('status', ['submitted', 'manager_approved'])->count();
        $openRequisitions = \App\Models\Hr\HrRequisition::withoutGlobalScopes()
            ->where('company_id', $companyId)->whereIn('status', ['approved', 'published'])->count();
        $departments = \App\Models\Hr\HrDepartment::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->withCount(['employees as active_employees_count' => fn ($q) => $q->where('employment_status', 'active')])
            ->get()->map(fn ($d) => ['id' => $d->id, 'name' => $d->name, 'count' => $d->active_employees_count]);

        return response()->json([
            'totalWorkers' => $totalEmployees,
            'activeWorkers' => $activeEmployees,
            'vacantPositions' => max(0, $totalEmployees - $activeEmployees),
            'totalPositions' => $totalEmployees,
            'pendingAbsences' => $pendingAbsences,
            'openRequisitions' => $openRequisitions,
            'totalAssignments' => 0,
            'departmentDistribution' => $departments,
            'recentPendingAbsences' => [],
        ]);
    }

    private function userPayload(User $user): array
    {
        return [
            'id' => $user->id,
            'email' => $user->email,
            'displayName' => $user->name,
            'role' => $user->role,
            'companyId' => $user->company_id,
            'isSuperAdmin' => (bool) $user->is_super_admin,
            'permissions' => HrAccess::permissionsFor($user),
        ];
    }
}
