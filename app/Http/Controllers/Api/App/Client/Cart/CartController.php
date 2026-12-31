<?php

namespace App\Http\Controllers\Api\App\Client\Cart;

use App\Enums\DeliveryMethod;
use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\App\Cart\CartRequest;
use App\Models\Product;
use App\Models\User;
use App\Models\Variant;
use App\Services\App\CartService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Enum;

class CartController extends Controller
{
    private $user;
    public function __construct(private readonly CartService $cartService)
    {
        $this->user  = User::getUserOrGuest();
    }
    public function index(Request $request)
    {
        $user = $this->user;

        $cart = $user->cart;
        if (!$cart || $cart->items->isEmpty()) {
            return response()->json([
                'status'  => 'success',
                'message' => __('Cart is empty'),
                'data'    => []
            ]);
        }

        // Validate delivery_method if provided
        $request->validate([
            'delivery_method' => ['nullable', new Enum(DeliveryMethod::class)],
            'payment_method' => ['nullable', new Enum(PaymentMethod::class)],
            'distance' => ['nullable', 'numeric', 'min:0'],
        ]);

        // Get delivery method from request, default to 'delivery' if not provided
        $deliveryMethod = $request->delivery_method ?? 'delivery';

        // Get payment method from request
        $paymentMethod = $request->payment_method;

        $location = auth('api')->check()
            ? $user->locations()->find($request->location_id)
            ?? $user->locations()->where('is_default', 1)->first()
            : null;

        $details = $this->cartService->calculate($cart->items, $user, $location, $request->code, $deliveryMethod, $paymentMethod, (float) $request->distance);

        // Add delivery method to response
        $details['delivery_method'] = $deliveryMethod;

        return json($details, trans('Done successfully ✅'));
    }


    public function handle(CartRequest $request)
    {
        $user = User::getUserOrGuest();
        $product = Product::findOrFail($request->product_id);

        // Get variant if provided
        $variant = $request->variant_id
            ? Variant::findOrFail($request->variant_id)
            : null;

        $cart = $user->cart()->firstOrCreate(
            $user instanceof User
                ? ['user_id' => $user->id]
                : ['guest_id' => $user->id]
        );

        // Find cart item by product_id AND variant_id
        $cartItem = $cart->items()
            ->where('product_id', $product->id)
            ->where('variant_id', $request->variant_id)
            ->first();

        if ($request->action === 'increment') {
            // Increment: Add to cart if not exists, or increase quantity
            if ($cartItem) {
                $cartItem->update([
                    'quantity' => $cartItem->quantity + $request->quantity,
                ]);
            } else {
                // Add new item to cart
                $cart->items()->create([
                    'product_id'    => $product->id,
                    'variant_id'    => $request->variant_id,
                    'vendor_id'     => $product->user_id,
                    'quantity'      => $request->quantity,
                ]);
            }
        } else {
            // Decrement: Reduce quantity or remove if reaches 0
            $newQuantity = $cartItem->quantity - $request->quantity;

            if ($newQuantity <= 0) {
                $cartItem->delete();
                return json(null, __('Item removed from cart ✅'));
            } else {
                $cartItem->update([
                    'quantity' => $newQuantity,
                ]);
            }
        }

        return $this->index($request);
    }

    public function update(Request $request, $id)
    {
        $request->validate([
            'type'   => ['required', 'in:increment,decrement'],
            'quantity' => ['required', 'integer', 'min:1'],
        ]);

        $user = $this->user;

        $cartItem = $user->items()
            ->where('cart_items.id', $id)
            ->firstOrFail();

        if ($request->type === 'increment') {
            $cartItem->update([
                'quantity' => $cartItem->quantity + $request->quantity,
            ]);
        } else {
            $newQuantity = $cartItem->quantity - $request->quantity;

            if ($newQuantity <= 0) {
                $cartItem->delete();
                return json(null, __('Item removed from cart ✅'));
            }

            $cartItem->update(['quantity' => $newQuantity]);
        }

        return $this->index($request);
    }

    public function destroy(Request $request, $id)
    {
        $cartItem = $this->user
            ->items()
            ->where('cart_items.product_id', $id)
            ->firstOrFail();

        $cartItem->delete();
        return $this->index($request);
    }

    public function clear()
    {
        $this->user->items()->delete();
        return json(null, __('Cart cleared successfully ✅'));
    }
}
