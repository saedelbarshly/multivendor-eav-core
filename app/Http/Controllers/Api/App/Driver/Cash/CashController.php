<?php

namespace App\Http\Controllers\Api\App\Driver\Cash;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\General\DriverCashMovementResource;
use App\Services\General\DriverCashService;
use Illuminate\Http\JsonResponse;

class CashController extends Controller
{
    /**
     * The cash that the driver holds and has to hand over
     */
    public function index(DriverCashService $cash): JsonResponse
    {
        $driver = auth('api')->user();
        $movements = $driver->cashMovements()
            ->with(['orderGroup', 'recordedBy'])
            ->latest('id')
            ->paginate(request('per_page', 15));

        return json([
            'balance'   => $cash->balance($driver),
            'max_debt'  => $cash->limit(),
            'movements' => DriverCashMovementResource::collection($movements)->response()->getData(true),
        ], __('Driver cash retrieved successfully'));
    }
}
