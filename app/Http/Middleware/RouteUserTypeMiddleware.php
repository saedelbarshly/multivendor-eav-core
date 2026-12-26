<?php

namespace App\Http\Middleware;

use App\Enums\UserType;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * /clients/{client} accepts clients only, and so on. All of them load the same User
 * model, so without this "edit clients" is enough to change the password of an admin.
 */
class RouteUserTypeMiddleware
{
    private const TYPES = [
        'client'     => UserType::CLIENT,
        'vendor'     => UserType::VENDOR,
        'driver'     => UserType::DRIVER,
        'supervisor' => UserType::ADMIN,
    ];

    public function handle(Request $request, Closure $next): Response
    {
        foreach (self::TYPES as $parameter => $type) {
            $user = $request->route($parameter);

            if (! $user instanceof User) {
                continue;
            }

            // Only a super admin can touch another super admin
            $isProtected = $user->is_super && ! $request->user('api')?->is_super;

            if ($user->user_type !== $type || $isProtected) {
                return json(__('Data not found'), status: 'fail', headerStatus: 404);
            }
        }

        return $next($request);
    }
}
