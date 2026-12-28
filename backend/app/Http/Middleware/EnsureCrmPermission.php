<?php

namespace App\Http\Middleware;

use App\Services\Crm\CrmAccess;
use App\Services\Crm\CrmAudit;
use Closure;
use Illuminate\Http\Request;

/**
 * Enforces the CRM role permission matrix on every CRM route and records denials.
 */
class EnsureCrmPermission
{
    public function handle(Request $request, Closure $next, string $permission)
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        }

        $allowed = false;
        foreach (explode('|', $permission) as $candidate) {
            if (CrmAccess::can($user, trim($candidate))) {
                $allowed = true;
                break;
            }
        }

        if (! $allowed) {
            try {
                CrmAudit::log('permission_denied', 'permission', null, null, [
                    'permission' => $permission,
                    'path' => $request->path(),
                    'method' => $request->method(),
                ]);
            } catch (\Throwable $e) {
                // Never block the 403 response if audit persistence fails.
            }

            return response()->json([
                'success' => false,
                'message' => "Forbidden: missing CRM permission '{$permission}'.",
            ], 403);
        }

        return $next($request);
    }
}
