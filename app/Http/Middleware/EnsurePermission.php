<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

class EnsurePermission
{
    /**
     * Enforce granular MACS RBAC permission(s) using OR semantics (`macs.permission:perm1|perm2`).
     */
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user();

        if (!$user) {
            if ($this->expectsJsonResponse($request)) {
                return response()->json([
                    'status'  => 'error',
                    'success' => false,
                    'message' => 'Unauthenticated.',
                ], 401);
            }

            $loginUrl = Route::has('login') ? route('login') : '/login';

            return redirect()->guest($loginUrl);
        }

        $required = $this->parsePermissions($permissions);

        if ($user->suspended_at !== null || (!empty($required) && !$user->hasAnyAccess($required))) {
            if ($this->expectsJsonResponse($request)) {
                return response()->json([
                    'status'  => 'error',
                    'success' => false,
                    'message' => 'You do not have permission to perform this action.',
                ], 403);
            }

            abort(403, 'You do not have permission to access this resource.');
        }

        return $next($request);
    }

    /**
     * @param  array<int, string>  $rawPermissions
     * @return list<string>
     */
    protected function parsePermissions(array $rawPermissions): array
    {
        $parsed = [];
        foreach ($rawPermissions as $chunk) {
            foreach (preg_split('/[|,]/', $chunk) ?: [] as $slug) {
                $trimmed = trim($slug);
                if ($trimmed !== '') {
                    $parsed[] = $trimmed;
                }
            }
        }

        return array_values(array_unique($parsed));
    }

    protected function expectsJsonResponse(Request $request): bool
    {
        return $request->expectsJson()
            || $request->wantsJson()
            || $request->ajax()
            || $request->is('ajax/*');
    }
}
