<?php

namespace App\Http\Controllers\Api\App\Client\Order;

use App\Models\User;
use App\Models\ReturnOrder;
use App\Filter\ReturnOrderFilter;
use App\Http\Controllers\Controller;
use App\Services\General\ReturnService;
use App\Http\Resources\Api\App\Return\ReturnResource;
use App\Http\Resources\Api\App\Return\SimpleReturnResource;
use App\Http\Requests\Api\App\Return\CreateReturnOrderRequest;

class ReturnController extends Controller
{
    protected User $user;
    public function __construct(private readonly ReturnService $returnService){
        $this->user = User::getUserOrGuest();
    }
    public function index(ReturnOrderFilter $filter)
    {
        $orders = ReturnOrder::query()
        ->where('client_id', $this->user->id)
        ->filter($filter)
        ->latest()
        ->paginate(request('per_page', 15));
        
        SimpleReturnResource::wrap('orders');
        return json(
            SimpleReturnResource::collection($orders)->response()->getData(true),
            __('Returns retrieved successfully')
        );
    }

    public function show($id)
    {
        $order = ReturnOrder::where('client_id', $this->user->id)
        ->findOrFail($id);
        return json(
            new ReturnResource($order),
            __('Return retrieved successfully')
        );
    }
    public function store(CreateReturnOrderRequest $request)
    {
        return $this->returnService->create($this->user, $request->validated());
    }
}