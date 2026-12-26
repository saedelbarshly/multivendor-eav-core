<?php

namespace App\Http\Controllers\Api\Dashboard\Admin\Order;

use App\Enums\ReturnStatus;
use App\Models\ReturnOrder;
use App\Filter\ReturnOrderFilter;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;
use App\Services\General\ReturnService;
use App\Http\Resources\Api\Dashboard\Admin\Return\ReturnResource;
use App\Http\Requests\Api\Dashboard\Admin\Order\UpdateReturnRequest;
use App\Http\Requests\Api\Dashboard\Admin\Order\ApproveReturnRequest;
use App\Http\Resources\Api\Dashboard\Admin\Return\SimpleReturnResource;

class ReturnController extends Controller
{
    protected $vendorId;
    public function __construct(private readonly ReturnService $returnService)
    {
        $this->vendorId = auth('api')->id();
    }
    public function index(ReturnOrderFilter $filter)
    {
        $orders = ReturnOrder::query()
            ->filter($filter)
            ->latest()
            ->paginate(request('per_page', 15));

        SimpleReturnResource::wrap('orders');
        return json(
            SimpleReturnResource::collection($orders)->response()->getData(true),
            __('Returns retrieved successfully')
        );
    }

    public function all(ReturnOrderFilter $filter)
    {
        $orders = ReturnOrder::query()
            ->filter($filter)
            ->latest()
            ->get();

        return json(
            SimpleReturnResource::collection($orders),
            __('Returns retrieved successfully')
        );
    }

    public function show($id)
    {
        $order = ReturnOrder::findOrFail($id);
        return json(
            new ReturnResource($order),
            __('Return retrieved successfully')
        );
    }

    public function approve(ApproveReturnRequest $request, $id)
    {
        $returnOrder = ReturnOrder::findOrFail($id);

        DB::beginTransaction();
        try {
            $isAdminApproved = $request->validated('is_admin_approved');
            $status = $request->validated('status');
            $adminNote = $request->validated('admin_note');
            $shippingCostBy = $request->validated('shipping_cost_by');

            if ($status) {
                if ($status == ReturnStatus::APPROVED->value) {
                    // For EXCHANGE orders, validate inventory availability before approving
                    if ($returnOrder->type == \App\Enums\ReturnType::EXCHANGE) {
                        $insufficientItems = [];
                        
                        foreach ($returnOrder->items as $item) {
                            // Get the model (variant or product)
                            $model = $item->orderItem->variant ?? $item->orderItem->product;
                            
                            if (!$model) {
                                continue;
                            }
                            
                            // Check if there's enough inventory for the exchange
                            $requiredQuantity = $item->quantity;
                            $availableQuantity = $model->available_quantity;
                            
                            if ($availableQuantity < $requiredQuantity) {
                                $productName = $model->name ?? $item->orderItem->product->name;
                                $insufficientItems[] = [
                                    'product' => $productName,
                                    'required' => $requiredQuantity,
                                    'available' => $availableQuantity,
                                ];
                            }
                        }
                        
                        // If any items don't have sufficient inventory, return error
                        if (!empty($insufficientItems)) {
                            DB::rollBack();
                            $errorMessage = __('Insufficient inventory for exchange') . ': ';
                            $details = [];
                            foreach ($insufficientItems as $item) {
                                $details[] = sprintf(
                                    '%s (%s: %d, %s: %d)',
                                    $item['product'],
                                    __('Required'),
                                    $item['required'],
                                    __('Available'),
                                    $item['available']
                                );
                            }
                            return json(null, $errorMessage . implode(', ', $details), 'error', 400);
                        }
                    }
                    
                    $returnOrder->update([
                        'status'      => ReturnStatus::APPROVED,
                        'admin_note'  => $adminNote,
                    ]);
                    $returnOrder->items()->update([
                        'shipping_cost_by' => $shippingCostBy,
                        'shipping_cost'    => setting('shipping_cost')
                    ]);

                    $returnOrder->updateStatus(ReturnStatus::APPROVED);
                    $returnOrder->startState(ReturnStatus::APPROVED);
                } elseif ($status == ReturnStatus::REJECTED->value) {
                    $returnOrder->update([
                        'status'      => ReturnStatus::REJECTED,
                        'admin_note'  => $adminNote,
                    ]);

                    $returnOrder->updateStatus(ReturnStatus::REJECTED);
                    $returnOrder->startState(ReturnStatus::REJECTED);
                }
            } 
            $returnOrder->update(['is_admin_approved' => $isAdminApproved, 'admin_note' => $adminNote]);

            DB::commit();

            return json(
                ReturnResource::make($returnOrder->fresh()),
                __('Return order updated successfully')
            );
        } catch (\Throwable $e) {
            DB::rollBack();
            log_activity('error', [
                'message' => 'Admin Approve Return Order update failed',
                'error'   => $e->getMessage(),
            ]);
            return json(null, $e->getMessage(), 'error', 400);
        }
    }

    
    public function update(UpdateReturnRequest $request, $id)
    {
        $returnOrder = ReturnOrder::findOrFail($id);
        DB::beginTransaction();
        try {
            $inventoryType = $request->validated('inventory_type');
            $result = match ($returnOrder->status) {
                ReturnStatus::APPROVED => $returnOrder->picked(),
                ReturnStatus::PICKED   => $returnOrder->delivered($inventoryType),
                default              => false,
            };
            if (! $result) {
                DB::rollBack();
                return json(null, trans('Return cannot be changed in current state'), 'error', 400);
            }

            DB::commit();
            return json(null, __('Return updated successfully'));
        } catch (\Throwable $e) {
            DB::rollBack();
             log_activity('error', [
                'message' => 'Admin Return Order update failed',
                'error'   => $e->getMessage(),
            ]);
            return json(null, __('Something went wrong, Please try again later'), 'error', 400);
        }
    }
}
