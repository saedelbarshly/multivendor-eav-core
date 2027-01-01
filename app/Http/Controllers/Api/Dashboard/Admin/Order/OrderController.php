<?php

namespace App\Http\Controllers\Api\Dashboard\Admin\Order;

use App\Models\Order;
use App\Enums\OrderStatus;
use App\Models\OrderGroup;
use App\Filter\OrderGroupFilter;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\Dashboard\Admin\Order\OrderResource;
use App\Http\Resources\Api\Dashboard\Admin\Order\SubOrderResource;
use App\Http\Requests\Api\Dashboard\Admin\Order\UpdateOrderRequest;
use App\Http\Resources\Api\Dashboard\Admin\Order\SimpleOrderResource;
use App\Http\Requests\Api\Dashboard\Admin\Order\CancelSubOrderRequest;

class OrderController extends Controller
{
    public function index(OrderGroupFilter $filter)
    {
        $orders = OrderGroup::with(['orders', 'client', 'orderItems'])->latest()->filter($filter)->latest()->paginate(request()->per_page ?? 15);
        SimpleOrderResource::wrap('orders');
        return json(SimpleOrderResource::collection($orders)->response()->getData(true), trans('Orders retrieved successfully'));
    }

    public function all(OrderGroupFilter $filter)
    {
        $orders = OrderGroup::with(['orders', 'client', 'orderItems'])->latest()->filter($filter)->get();
        return json(SimpleOrderResource::collection($orders), trans('Orders retrieved successfully'));
    }

    public function show($id)
    {
        $orderGroup = OrderGroup::loadRelations()->where('id', $id)->firstOrFail();
        return json(new OrderResource($orderGroup), trans('Order retrieved successfully'));
    }

    public function showSubOrder($id)
    {
        $order = Order::loadRelations()->where('id', $id)->firstOrFail();
        return json(new SubOrderResource($order), trans('Sub order retrieved successfully'));
    }

    public function update(UpdateOrderRequest $request, $id)
    {
        $orderGroup = OrderGroup::findOrFail($id);
        DB::beginTransaction();
        try {
            // Read again under a lock, so the order cannot be closed twice
            $orderGroup = OrderGroup::query()->lockForUpdate()->findOrFail($orderGroup->id);

            if ($request->status === OrderStatus::CANCELLED->value) {
                if (!$orderGroup->cancel($request->validated('reason'))) {
                    DB::rollBack();
                    return json(null, trans('Order cannot be canceled in current state'), 'error', 400);
                }
                DB::commit();
                return json(
                    new SimpleOrderResource($orderGroup),
                    trans('Order canceled successfully'),
                );
            }
            $hasPendingSubOrders = $orderGroup->orders()
                ->where('status', OrderStatus::PENDING)
                ->exists();

            $hasProcessingSubOrder = $orderGroup->orders()
                ->where('status', OrderStatus::PROCESSING)
                ->exists();

            if ($hasPendingSubOrders) {
                DB::rollBack();
                return json(null, __('Cannot proceed: Some sub-orders are still pending'), 'error', 400);
            }

            if (!$hasProcessingSubOrder) {
                DB::rollBack();
                return json(null, __('Cannot proceed: At least one sub-order must be in processing status'), 'error', 400);
            }

            $canMove = match ($orderGroup->status) {
                OrderStatus::PENDING         => $orderGroup->process(),
                OrderStatus::PROCESSING      => $orderGroup->inWarehouse(),
                OrderStatus::IN_WAREHOUSE    => $orderGroup->shipped(),
                OrderStatus::SHIPPED         => $orderGroup->delivered(),
                OrderStatus::DELIVERED       => $orderGroup->received(),
                default                      => false,
            };
            if (!$canMove) {
                DB::rollBack();
                return json(null, trans('Order cannot move to this state'));
            }

            DB::commit();
            return json(new SimpleOrderResource($orderGroup), trans('Order moved to :state successfully', ['state' => $orderGroup->status->getLabel()]), 'success', 200);
        } catch (\Exception $e) {
            DB::rollBack();
            log_activity('error', [
                'message' => 'Admin update order failed',
                'error' => $e->getMessage(),
            ]);
            return json(null, __('Something went wrong. Please try again later.'), 'error', 404);
        }
    }


    public function cancelSubOrder(CancelSubOrderRequest  $request, $id)
    {
        $order = Order::findOrFail($id);
        DB::beginTransaction();
        try {
            $order->cancel($request->validated('reason'));
            DB::commit();
            return json(new SubOrderResource($order), trans('Order canceled successfully'));
        } catch (\Exception $e) {
            DB::rollBack();
            log_activity('error', [
                'message' => 'Admin cancel sub order failed',
                'error' => $e->getMessage(),
            ]);
            return json(null, __('Something went wrong. Please try again later.'), 'error', 404);
        }
    }

    public function destroy($id)
    {
        $orderGroup = OrderGroup::findOrFail($id);
        if (!in_array($orderGroup->status, [
            OrderStatus::CANCELLED,
            OrderStatus::RECEIVED
        ])) {
            return json(null, trans('Order cannot be deleted in current state'), 'error', 400);
        }
        $orderGroup->delete();
        return json(null, trans(key: 'Order deleted successfully'));
    }
}
