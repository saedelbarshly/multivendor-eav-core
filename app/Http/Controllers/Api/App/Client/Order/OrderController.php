<?php

namespace App\Http\Controllers\Api\App\Client\Order;

use App\Models\User;
use App\Models\Order;

use App\Enums\OrderStatus;
use App\Models\OrderGroup;
use App\Filter\OrderGroupFilter;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;
use App\Services\General\OrderService;
use App\Http\Resources\Api\App\Order\OrderResource;
use App\Http\Resources\Api\App\Order\SubOrderResource;
use App\Http\Requests\Api\App\Order\CancelOrderRequest;
use App\Http\Requests\Api\App\Order\CreateOrderRequest;
use App\Http\Requests\Api\App\Order\RateingOrderRequest;
use App\Http\Resources\Api\App\Order\SimpleOrderResource;

class OrderController extends Controller
{

    protected $user;
    public function __construct(private readonly OrderService $orderService)
    {
        $this->user = User::getUserOrGuest();
    }
    public function index(OrderGroupFilter $filter)
    {
        $orders = OrderGroup::query()
            ->with('orderItems')
            ->where('client_id', $this->user->id)
            ->filter($filter)
            ->latest()
            ->paginate(request('per_page', 15));

        SimpleOrderResource::wrap('orders');
        return json(
            SimpleOrderResource::collection($orders)->response()->getData(true),
            __('Orders retrieved successfully')
        );
    }

    public function show($id)
    {
        $order = OrderGroup::loadRelations()->where('client_id', $this->user->id)->findOrFail($id);
        return json(OrderResource::make($order), trans('Order retrieved successfully'));
    }

    public function store(CreateOrderRequest $request)
    {
        try {
            $this->orderService->createOrder($this->user, $request->validated());
            return json(null, trans('order created successfully'), 'success', 201);
        } catch (\Throwable $e) {
            log_activity('error', [
                'message' => 'Create order error',
                'error' => $e->getMessage(),
            ]);
            return json(null, $e->getMessage() ?: trans('order created failed'), 'fail', 400);
        }
    }

    public function cancel(CancelOrderRequest $request, int $id)
    {
        $order = Order::whereRelation('orderGroup', 'client_id', $this->user->id)->findOrFail($id);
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


    public function reOrder($id)
    {
        $orderGroup = OrderGroup::where('client_id', $this->user->id)
            ->where('id', $id)
            ->with(['orders.items'])
            ->firstOrFail();

        DB::beginTransaction();
        try {
            $this->orderService->reOrder($this->user, $orderGroup);
            DB::commit();
            return json(null, trans('Order items added to cart successfully'));
        } catch (\Throwable $th) {
            DB::rollBack();
            log_activity('error', [
                'message' => 'Failed to reorder',
                'error' => $th->getMessage(),
            ]);
            return json(null, $th->getMessage(), 'error', 400);
        }
    }
}
