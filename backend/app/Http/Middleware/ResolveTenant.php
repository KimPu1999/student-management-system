<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class ResolveTenant
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $tenantId = (string) $request->header('X-Tenant-Id', '');

        if ($tenantId === '') {
            return response()->json([
                'success' => false,
                'message' => 'Select an authorized school workspace before continuing.',
                'code' => 'TENANT_CONTEXT_REQUIRED',
            ], 400);
        }

        // "platform" is a frontend workspace selector value, not a school
        // tenant UUID. Platform routes have their own middleware and must not
        // reach this school-tenant resolver.
        if ($tenantId === 'platform') {
            return response()->json([
                'success' => false,
                'message' => 'Select an authorized school workspace before using this endpoint.',
                'code' => 'SCHOOL_TENANT_REQUIRED',
            ], 400);
        }

        $isMember = DB::table('tenant_memberships')
            ->where('tenant_id', $tenantId)
            ->where('user_id', $user->getAuthIdentifier())
            ->where('status', 'active')
            ->exists();

        if (!$isMember) {
            return response()->json([
                'success' => false,
                'message' => 'You are not authorized for this school workspace.',
                'code' => 'TENANT_ACCESS_DENIED',
            ], 403);
        }

        $request->attributes->set('tenant_id', $tenantId);
        $branchId = (string) $request->header('X-Branch-Id', '');
        if ($branchId !== '') {
            $branchExists = DB::table('branches')->where('id', $branchId)->where('tenant_id', $tenantId)->exists();
            if (!$branchExists) {
                return response()->json([
                    'success' => false,
                    'message' => 'The selected branch is not part of this school workspace.',
                    'code' => 'BRANCH_ACCESS_DENIED',
                ], 403);
            }
            $request->attributes->set('branch_id', $branchId);
        }
        return $next($request);
    }
}
