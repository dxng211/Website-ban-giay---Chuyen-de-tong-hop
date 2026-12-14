<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserHasRole
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Chưa đăng nhập.'], 401);
            }

            return $request->is('admin', 'admin/*')
                ? redirect()->route('admin.login')
                : redirect()->route('account');
        }

        if (empty($roles)) {
            return $next($request);
        }

        $userRole = $user->role instanceof \BackedEnum
            ? (string) $user->role->value
            : (string) ($user->role ?? '');

        if (! in_array($userRole, $roles, true)) {
            abort(403, 'Bạn không có quyền truy cập khu vực này.');
        }

        return $next($request);
    }
}
