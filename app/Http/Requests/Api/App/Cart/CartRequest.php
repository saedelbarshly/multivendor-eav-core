<?php

namespace App\Http\Requests\Api\App\Cart;

use App\Enums\ProductType;
use App\Models\User;
use App\Models\Product;
use App\Models\Variant;
use Illuminate\Validation\Validator;
use App\Http\Requests\ApiMasterRequest;

class CartRequest extends ApiMasterRequest
{
    private $user;

    protected function prepareForValidation(): void
    {
        $this->user = User::getUserOrGuest();
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'product_id' => ['required', 'exists:products,id'],
            'variant_id' => [
                'nullable',
                'exists:variants,id',
                function ($attribute, $value, $fail) {
                    $product = Product::find($this->product_id);
                    if ($product && $product->product_type === ProductType::VARIANT && !$value) {
                        $fail(__('Variant ID is required for variant products'));
                    }
                },
            ],
            'quantity'   => ['required', 'integer', 'min:1'],
            'action'     => ['required', 'in:increment,decrement'],
        ];
    }

    public function withValidator(Validator $validator)
    {
        $validator->after(function ($validator) {
            $product = Product::find($this->product_id);
            if (!$product) {
                return;
            }

            // Validate variant requirements based on product type
            if ($product->product_type === ProductType::VARIANT) {
                if (!$this->variant_id) {
                    $validator->errors()->add('variant_id', __('Variant ID is required for variant products'));
                    return;
                }

                // Validate variant belongs to the product
                $variant = Variant::where('id', $this->variant_id)
                    ->where('product_id', $this->product_id)
                    ->first();

                if (!$variant) {
                    $validator->errors()->add('variant_id', __('Variant does not belong to this product'));
                    return;
                }
            } elseif ($this->variant_id) {
                // Simple products should not have variant_id
                $validator->errors()->add('variant_id', __('Simple products cannot have a variant'));
                return;
            }

            $cart = $this->user->cart;
            $cartItem = $cart?->items()
                ->where('product_id', $this->product_id)
                ->where('variant_id', $this->variant_id)
                ->first();

            $currentQty = $cartItem?->quantity ?? 0;

            // For decrement, item must exist in cart
            if ($this->action === 'decrement' && !$cartItem) {
                $validator->errors()->add('action', __('Cannot decrement item not in cart'));
                return;
            }

            $finalQty = match ($this->action) {
                'increment' => $currentQty + $this->quantity,
                'decrement' => $currentQty - $this->quantity,
            };

            // For decrement, don't allow going below 0 (will be deleted in controller)
            if ($this->action === 'decrement' && $finalQty < 0) {
                $validator->errors()->add('quantity', __('Cannot decrement below zero'));
                return;
            }

            // Check available stock (variant or product)
            if ($this->variant_id) {
                $variant = Variant::find($this->variant_id);
                $availableStock = $variant->available_quantity;
            } else {
                $availableStock = $product->available_quantity;
            }

            if ($finalQty > $availableStock) {
                $validator->errors()->add('quantity', __('Requested quantity exceeds available stock'));
            }
        });
    }
}
