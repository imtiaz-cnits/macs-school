<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

class EnsureSuperAdmin
{
    /**
     * Strictly restrict route access to active Super Admin accounts only.
     */
    public function handle(Request $request, Closure $next): Response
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

        if ($user->suspended_at !== null || !method_exists($user, 'isSuperAdmin') || !$user->isSuperAdmin()) {
            if ($this->expectsJsonResponse($request)) {
                return response()->json([
                    'status'  => 'error',
                    'success' => false,
                    'message' => 'This action is restricted to Super Admin only.',
                ], 403);
            }

            abort(403, 'This area is restricted to Super Admin only.');
        }

        return $next($request);
    }

    protected function expectsJsonResponse(Request $request): bool
    {
        return $request->expectsJson()
            || $request->wantsJson()
            || $request->ajax()
            || $request->is('ajax/*');
    }
}
