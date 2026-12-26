<?php

namespace App\Http\Middleware;

use App\Services\Hr\HrAccess;
use App\Services\Hr\HrAudit;
use Closure;
use Illuminate\Http\Request;

/**
 * Enforces the HR role permission matrix on every HR route and records denials.
 */
class EnsureHrPermission
{
    public function handle(Request $request, Closure $next, string $permission)
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        }
        $allowed = false;
        foreach (explode('|', $permission) as $candidate) {
            if (HrAccess::can($user, trim($candidate))) {
                $allowed = true;
                break;
            }
        }
        if (! $allowed) {
            try {
                HrAudit::log('permission_denied', 'permission', null, null, [
                    'permission' => $permission,
                    'path' => $request->path(),
                    'method' => $request->method(),
                ]);
            } catch (\Throwable $e) {
                // Never block the 403 response if audit persistence fails.
            }
            return response()->json([
                'success' => false,
                'message' => "Forbidden: missing permission '{$permission}'.",
            ], 403);
        }
        return $next($request);
    }
}
