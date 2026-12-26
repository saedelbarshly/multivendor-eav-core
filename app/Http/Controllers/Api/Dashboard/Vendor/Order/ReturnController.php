<?php

namespace App\Http\Controllers\Api\Dashboard\Vendor\Order;

use App\Enums\ReturnStatus;
use App\Models\ReturnOrder;
use App\Filter\ReturnOrderFilter;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;
use App\Services\General\ReturnService;
use App\Http\Resources\Api\Dashboard\Vendor\Return\ReturnResource;
use App\Http\Requests\Api\Dashboard\Vendor\Return\UpdateReturnRequest;
use App\Http\Resources\Api\Dashboard\Vendor\Return\SimpleReturnResource;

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
            ->where('vendor_id', $this->vendorId)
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
            ->where('vendor_id', $this->vendorId)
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
        $order = ReturnOrder::where('vendor_id', $this->vendorId)
            ->findOrFail($id);
        return json(
            new ReturnResource($order),
            __('Return retrieved successfully')
        );
    }

    public function update(UpdateReturnRequest $request, $id)
    {
        $returnOrder = ReturnOrder::where('vendor_id', $this->vendorId)->findOrFail($id);
        DB::beginTransaction();
        try {
            $note = $request->validated('note');
            $status = $request->validated('status');
            // $shippingCostBy = $request->validated('shipping_cost_by');
            $inventoryType = $request->validated('inventory_type');
            
            // For EXCHANGE orders being approved, validate inventory availability first
            if ($returnOrder->status == ReturnStatus::PENDING && 
                $status == ReturnStatus::APPROVED->value && 
                $returnOrder->type == \App\Enums\ReturnType::EXCHANGE) {
                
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
            
            $result = match ($returnOrder->status) {
                ReturnStatus::PENDING => $status == ReturnStatus::APPROVED->value
                    ? $returnOrder->approved($note)
                    : $returnOrder->rejected($note),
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
                'message' => 'Vendor Return Order approval/rejection failed',
                'error'   => $e->getMessage(),
            ]);
            return json(null, $e->getMessage(), 'error', 400);
        }
    }
}
