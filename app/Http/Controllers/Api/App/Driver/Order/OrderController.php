<?php

namespace App\Http\Controllers\Api\App\Driver\Order;

use App\Enums\DeliveryMethod;
use App\Enums\PaymentMethod;
use App\Models\User;
use App\Models\Order;
use App\Enums\OrderStatus;
use App\Models\OrderGroup;
use App\Filter\OrderGroupFilter;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;
use App\Services\General\DriverCashService;
use App\Services\General\OrderService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use App\Http\Requests\Api\App\Order\CancelOrderRequest;
use App\Http\Requests\Api\App\Order\CreateOrderRequest;
use App\Http\Requests\Api\App\Order\RateingOrderRequest;
use App\Http\Resources\Api\App\DriverOrder\OrderResource;
use App\Http\Resources\Api\App\DriverOrder\SubOrderResource;
use App\Http\Resources\Api\App\DriverOrder\SimpleOrderResource;

class OrderController extends Controller
{

    protected User $user;
    
    public function __construct()
    {
        $this->user = auth('api')->user();
    }

    public function index(OrderGroupFilter $filter)
    {
        $driver = $this->user;
        
        // Check if driver has any active orders
        $hasActiveOrder = OrderGroup::where('driver_id', $driver->id)
            ->whereIn('status', OrderStatus::driverActiveStatuses())
            ->exists();

        
        // If driver has active orders, return empty (don't show any orders)
        // If driver has no active orders, show available PENDING orders
        if ($hasActiveOrder) {
            // Driver is busy - return empty list
            SimpleOrderResource::wrap('orders');
            return json(
                ['data' => [], 'meta' => ['total' => 0, 'per_page' => 15, 'current_page' => 1]],
                __('Orders retrieved successfully')
            );
        }
        
        // Driver is free - show available PENDING orders
        $orders = OrderGroup::query()
            ->with('orderItems')
            ->where('delivery_method',DeliveryMethod::DELIVERY)
            ->where('status', OrderStatus::PENDING)
            ->whereNull('driver_id')
            ->filter($filter)
            ->latest()
            ->paginate(request('per_page', 15));

        SimpleOrderResource::wrap('orders');
        return json(
            SimpleOrderResource::collection($orders)->response()->getData(true),
            __('Orders retrieved successfully')
        );
    }
    public function myOrder(OrderGroupFilter $filter)
    {
        $orders = OrderGroup::query()
            ->with('orderItems')
            ->where('driver_id', $this->user->id)
            ->filter($filter)
            ->latest()
            ->paginate(request('per_page', 15));

        SimpleOrderResource::wrap('orders');
        return json(
            SimpleOrderResource::collection($orders)->response()->getData(true),
            __('Orders retrieved successfully')
        );
    }

    public function myActiveOrder()
    {
        $driver = $this->user;
        
        // Get driver's active order
        $order = OrderGroup::query()
            ->with('orderItems')
            ->where('driver_id', $driver->id)
            ->whereIn('status', OrderStatus::driverActiveStatuses())
            ->latest()
            ->first();

        if (!$order) {
            return json(null, __('No active order found'), 'success', 200);
        }

        return json(OrderResource::make($order), __('Active order retrieved successfully'));
    }

    public function show(int $id)
    {
        $order = OrderGroup::loadRelations()->where('id', $id)->firstOrFail();
        return json(OrderResource::make($order), trans('Order retrieved successfully'));
    }

    public function update(DriverCashService $cash, $id)
    {
        DB::beginTransaction();
        try {
            $orderGroup = $this->lockOwnOrNewOrder($id);

            if ($orderGroup->status === OrderStatus::PENDING
                && $orderGroup->payment?->payment_method === PaymentMethod::COD
                && $cash->hasReachedLimit($this->user)) {
                DB::rollBack();
                return json(null, trans('Hand over the cash you hold before you accept a new cash order.'), 'error', 400);
            }

            $canMove = match ($orderGroup->status) {
                OrderStatus::PENDING         => $orderGroup->accept($this->user->id),
                OrderStatus::ACCEPTED        => $orderGroup->process(),
                OrderStatus::PROCESSING      => $orderGroup->inTheWay(),
                OrderStatus::IN_THE_WAY      => $orderGroup->delivered(),
                OrderStatus::DELIVERED       => $orderGroup->completed(),
                default                      => false,
            };
            if (!$canMove) {
                DB::rollBack();
                return json(null, trans('Order cannot move to this state'), 'error', 400);
            }

            DB::commit();
            return json(new SimpleOrderResource($orderGroup), trans('Order moved to :state successfully', ['state' => $orderGroup->status->getLabel()]), 'success', 200);
        } catch (ModelNotFoundException $e) {
            DB::rollBack();
            throw $e;
        } catch (\Exception $e) {
            DB::rollBack();
            log_activity('error', [
                'message' => 'Driver update order failed',
                'error' => $e->getMessage(),
            ]);
            return json(null, __('Something went wrong. Please try again later.'), 'error', 404);
        }
    }

    /**
     * An order of this driver, or a new one that no driver has taken. Locked,
     * so two drivers cannot take it and it cannot be closed twice.
     */
    private function lockOwnOrNewOrder($id): OrderGroup
    {
        return OrderGroup::query()
            ->where(fn ($query) => $query
                ->where('driver_id', $this->user->id)
                ->orWhere(fn ($query) => $query->whereNull('driver_id')->where('status', OrderStatus::PENDING)))
            ->lockForUpdate()
            ->findOrFail($id);
    }

    public function cancel(CancelOrderRequest $request, int $id)
    {
        $order = Order::whereRelation('orderGroup', 'driver_id', $this->user->id)->findOrFail($id);
        DB::beginTransaction();
        try {
            $reason = $request->validated('reason');
            $result = match ($order->status) {
                OrderStatus::PENDING    => $order->cancel($reason),
                default                 => false,
            };

            if (! $result) {
                DB::rollBack();
                return json(null, trans('Order cannot be canceled in current state'), 'error', 400);
            }

            DB::commit();
            return json(new SubOrderResource($order), trans('Order for vendor canceled successfully'), 'success', 200);
        } catch (\Exception $e) {
            DB::rollBack();
            log_activity('error', [
                'message' => 'Client cancel order failed',
                'error' => $e->getMessage(),
            ]);
            return json(null, __('Something went wrong. Please try again later.'), 'error', 404);
        }
    }


    public function rate(RateingOrderRequest $request)
    {
        try {
            DB::beginTransaction();
            $this->orderService->rateOrder($this->user, $request->validated());
            DB::commit();
            return json(null, trans('Done successfully, will be visible after admin approval 😉'));
        } catch (\Throwable $e) {
            DB::rollBack();
            log_activity('error', [
                'message' => 'Failed to submit rating',
                'error' => $e->getMessage(),
            ]);
            return json(null, __('Something went wrong, Please try again later'), 'error', 400);
        }
    }

}
