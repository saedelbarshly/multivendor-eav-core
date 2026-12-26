<?php

namespace App\Http\Middleware;

use Closure;
use App\Models\User;
use App\Enums\UserType;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PermissionMiddleware
{
    /**
     * Handle an incoming request.
     *
     * The permission is the name of the route. A route that shows the same data as
     * another one names it: ->middleware('permission:orders.index').
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next, ?string $permission = null): Response
    {
        // 1️⃣ Check authentication
        if (! auth('api')->check()) {
            return response()->json([
                'status'  => 'fail',
                'message' => trans('You must log in first.'),
                'data'    => null,
            ], 401);
        }

        /** @var User $user */
        $user = auth('api')->user();

        // 2️⃣ Get current route permission name
        $permission ??= $request->route()?->getName();

        // 3️⃣ Super users bypass all permissions
        if ($this->isSuperUser($user)) {
            return $next($request);
        }

        // 4️⃣ If route has no permission name → allow
        // (cached routes without a name get a random one, such as generated::x1Y2)
        if (! $permission || str_contains($permission, 'generated::')) {
            return $next($request);
        }

        // 5️⃣ Check the permissions of the user's role
        // (the "prefix" scope depends on the controller, so it would hide some)
        $allowed = $user->role?->permissions()
            ->withoutGlobalScope('prefix')
            ->where('back_route_name', $permission)
            ->exists();

        if ($allowed) {
            return $next($request);
        }

        // 6️⃣ Unauthorized
        return response()->json([
            'status'  => 'fail',
            'message' => 'Unauthorized',
            'data'    => null,
        ], 403);
    }

    protected function isSuperUser(User $user): bool
    {
        return $user->is_super
            && in_array($user->user_type, [
                UserType::ADMIN,
                UserType::VENDOR,
            ], true);
    }
}
