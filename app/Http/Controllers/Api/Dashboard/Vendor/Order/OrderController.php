<?php

namespace App\Http\Controllers\Api\Dashboard\Vendor\Order;

use App\Enums\DeliveryMethod;
use App\Models\Order;
use App\Enums\OrderStatus;
use App\Filter\OrderFilter;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;
use App\Services\NotificationMessages;
use Illuminate\Support\Facades\Notification;
use App\Notifications\General\GeneralNotification;
use Symfony\Component\HttpFoundation\JsonResponse;
use App\Http\Resources\Api\Website\Order\BuyerOrderResource;
use App\Http\Requests\Api\Dashboard\Supplier\Order\OrderRequest;
use App\Http\Resources\Api\Dashboard\Vendor\Order\OrderResource;
use App\Http\Requests\Api\Dashboard\Vendor\Order\CancelOrderRequest;
use App\Http\Resources\Api\Dashboard\Vendor\Order\SimpleOrderResource;

class OrderController extends Controller
{
    protected $vendorId;
    public function __construct()
    {
        $this->vendorId = auth('api')->id();
    }
    public function index(OrderFilter $filter)
    {
        $orders = Order::query()
            ->where('vendor_id', $this->vendorId)
            ->loadRelations()
            ->filter($filter)
            ->latest()
            ->paginate(request('per_page', 15));
        SimpleOrderResource::wrap('orders');
        return json(
            SimpleOrderResource::collection($orders)->response()->getData(true),
            __('Orders retrieved successfully')
        );
    }

    public function all(OrderFilter $filter)
    {
        $orders = Order::query()
            ->where('vendor_id', $this->vendorId)
            ->loadRelations()
            ->filter($filter)
            ->latest()
            ->get();
        return json(
            SimpleOrderResource::collection($orders),
            __('Orders retrieved successfully')
        );
    }

    public function show($id)
    {
        $order = Order::loadRelations()
            ->where('id', $id)
            ->where('vendor_id', $this->vendorId)
            ->firstOrFail();

        return response()->json([
            'message' => __('Order retrieved successfully'),
            'data' => new OrderResource($order),
        ]);
    }

    public function process($id)
    {
        $order = Order::where('vendor_id', $this->vendorId)->where('id', $id)->firstOrFail();
        DB::beginTransaction();
        try {
            // Check if OrderGroup is still PENDING (not accepted by driver yet and delivery method)
            if ($order->orderGroup->status === OrderStatus::PENDING && $order->orderGroup->delivery_method === DeliveryMethod::DELIVERY ) {
                return json(null, trans('Cannot process order. Waiting for driver to accept the order group.'), 'error', 400);
            }

            $result = match ($order->status) {
                OrderStatus::PENDING => $order->process(),
                default              => false,
            };
            if (! $result) {
                DB::rollBack();
                return json(null, trans('Order cannot be processed in current state'), 'error', 400);
            }
            DB::commit();
            return json(null, trans(key: 'Order processed successfully'));
        } catch (\Exception $e) {
            DB::rollBack();
            log_activity('error', [
                'message' => 'Vendor Order processing failed',
                'error'   => $e->getMessage(),
            ]);
            return json(null, trans(key: 'Something went wrong, Please try again later !'), 'error', 400);
        }
    }

    public function deliver($id)
    {
        $order = Order::where('vendor_id', $this->vendorId)->where('id', $id)->firstOrFail();
        DB::beginTransaction();
        try {
            $result = match ($order->status) {
                OrderStatus::PROCESSING => $order->deliver(),
                default                 => false,
            };
            if (! $result) {
                DB::rollBack();
                return json(null, trans('Order cannot be marked as delivered in current state'), 'error', 400);
            }
            DB::commit();
            return json(null, trans(key: 'Order marked as delivered successfully'));
        } catch (\Exception $e) {
            DB::rollBack();
            log_activity('error', [
                'message' => 'Vendor Order delivery failed',
                'error'   => $e->getMessage(),
            ]);
            return json(null, trans(key: 'Something went wrong, Please try again later !'), 'error', 400);
        }
    }

    public function cancel(CancelOrderRequest $request, $id)
    {
        $order = Order::where('vendor_id', $this->vendorId)
            ->where('id', $id)
            ->firstOrFail();
        DB::beginTransaction();
        try {
            $reason = $request->validated('reason');
            $result = match ($order->status) {
                OrderStatus::PENDING => $order->cancel($reason),
                default              => false,
            };
            if (! $result) {
                DB::rollBack();
                return json(null, trans('Order cannot be canceled in current state'), 'error', 400);
            }
            DB::commit();
            return json(null, trans(key: 'Order cancelled successfully'));
        } catch (\Throwable $e) {
            DB::rollBack();
            log_activity('error', [
                'message' => 'Vendor Order cancelation failed',
                'error'   => $e->getMessage(),
            ]);
            return json(null, trans(key: 'Something went wrong, Please try again later !'), 'error', 400);
        }
    }

    public function destroy($id)
    {
        $order = Order::where('vendor_id', $this->vendorId)->where('id', $id)->firstOrFail();
        if (!in_array($order->status, [
            OrderStatus::CANCELLED,
            OrderStatus::COMPLETED
        ])) {
            return json(null, trans('Order cannot be deleted in current state'), 'error', 400);
        }
        $order->delete();
        return json(null, trans(key: 'Order deleted successfully'));
    }
}
