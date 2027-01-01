<?php

namespace App\Http\Controllers\Api\Dashboard\Admin\DriverCash;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Dashboard\Admin\DriverCash\HandoverRequest;
use App\Http\Resources\Api\Dashboard\Admin\DriverCash\DriverCashResource;
use App\Http\Resources\Api\Dashboard\Admin\Wallet\SimpleUserResource;
use App\Http\Resources\Api\General\DriverCashMovementResource;
use App\Models\User;
use App\Services\General\DriverCashService;
use Illuminate\Http\JsonResponse;

class DriverCashController extends Controller
{
    public function __construct(private readonly DriverCashService $cash) {}

    /**
     * The drivers who ever held cash, the highest balance first
     */
    public function index(): JsonResponse
    {
        $drivers = $this->cash->drivers()->paginate(request('per_page', 15));

        DriverCashResource::wrap('drivers');

        return json(
            DriverCashResource::collection($drivers)->response()->getData(true),
            __('Driver cash retrieved successfully')
        );
    }

    public function show(User $driver): JsonResponse
    {
        $movements = $driver->cashMovements()
            ->with(['orderGroup', 'recordedBy'])
            ->latest('id')
            ->paginate(request('per_page', 15));

        return json([
            'driver'    => SimpleUserResource::make($driver),
            'balance'   => $this->cash->balance($driver),
            'max_debt'  => $this->cash->limit(),
            'movements' => DriverCashMovementResource::collection($movements)->response()->getData(true),
        ], __('Driver cash retrieved successfully'));
    }

    public function handover(HandoverRequest $request, User $driver): JsonResponse
    {
        try {
            $movement = $this->cash->handOver(
                $driver,
                (float) $request->validated('amount'),
                $request->user('api'),
                $request->validated('note'),
            );
        } catch (\DomainException $e) {
            return json(null, $e->getMessage(), 'fail', 422);
        }

        return json([
            'movement' => DriverCashMovementResource::make($movement),
            'balance'  => $this->cash->balance($driver),
        ], __('Handover recorded successfully'), 'success', 201);
    }
}
