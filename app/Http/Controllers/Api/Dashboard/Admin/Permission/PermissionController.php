<?php

namespace App\Http\Controllers\Api\Dashboard\Admin\Permission;

use App\Models\Permission;
use Illuminate\Support\Facades\Cache;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Dashboard\Admin\Permission\PermissionRequest;
use App\Http\Resources\Api\Dashboard\Admin\Permission\PermissionResource;
use App\Http\Resources\Api\Dashboard\Admin\Permission\PermissionDetailsResource;

class PermissionController extends Controller
{
    public function index()
    {
        $permissions = Permission::where('prefix', 'admin')->paginate(10);
        PermissionDetailsResource::wrap('permissions');
        return json(PermissionDetailsResource::collection($permissions)->response()->getData(true), trans('Retrieved successfully'), status: 'success', headerStatus: 200);
    }
    public function list()
    {
        $dataArr = Cache::store('redis')->remember('permissions_list', 86400, function () {
            $user = auth('api')->user();
            $prefix = $user->role->prefix;

            // Fetch all permissions in ONE query
            $allPermissions = Permission::where('prefix', $prefix)->get();

            // Group permissions by their base name (first part before the dot)
            $data = [];
            foreach ($allPermissions as $permission) {
                $baseName = explode('.', $permission->back_route_name)[0];

                if (!isset($data[$baseName])) {
                    $data[$baseName] = collect();
                }
                $data[$baseName]->push($permission);
            }

            // Convert to resources
            foreach ($data as $key => $permissions) {
                $data[$key] = PermissionResource::collection($permissions);
            }

            return $data;
        });

        return json($dataArr, trans('Retrieved successfully'));
    }

    public function sideBarPermissions()
    {
        $user = auth('api')->user();

        $permissions = $user->is_super
            ? Permission::pluck('back_route_name')
            : $user->role?->permissions()->pluck('back_route_name') ?? [];

        return json($user->getPermissions($permissions), trans('Retrieved successfully'));
    }

    public function show($id)
    {
        $permission = Permission::findOrFail($id);
        return json(PermissionDetailsResource::make($permission), trans('Retrieved successfully'));
    }

    public function update(PermissionRequest $request, $id)
    {
        $permission = Permission::findOrFail($id);
        $permission->update($request->validated());

        // The list is cached for a day, so drop it to show the new name.
        // A Redis problem must not fail an update that is already saved.
        rescue(fn() => Cache::store('redis')->forget('permissions_list'));

        return json(PermissionDetailsResource::make($permission), trans('Updated successfully'));
    }
}
