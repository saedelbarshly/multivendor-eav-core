<?php

namespace App\Http\Middleware;

use App\Enums\UserType;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AdminMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = auth('api')->user();

        if (auth('api')->check() && in_array($user->user_type, [UserType::ADMIN])) {
            // Super admins can do anything, bypass all checks
            if ($user->is_super) {
                return $next($request);
            }

            // Regular admins must be active and not banned
            if ($user->is_active && !$user->is_banned) {
                return $next($request);
            }
        }

        return json(null, trans('You are not authorized to make this action'), 'fail', 403);
    }
}
