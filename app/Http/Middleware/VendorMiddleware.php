<?php

namespace App\Http\Middleware;

use App\Enums\UserType;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VendorMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = auth('api')->user();

        if (auth('api')->check() && in_array($user->user_type, [UserType::VENDOR])) {
            // Vendors must be active and not banned
            if ($user->is_active && !$user->is_banned) {
                return $next($request);
            }
        }

        return json(null, trans('You are not authorized to make this action'), 'fail', 403);
    }
}
