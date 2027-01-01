<?php

namespace App\Http\Requests\Api\App\Return;

use Carbon\Carbon;
use App\Enums\ReturnMode;
use App\Enums\ReturnType;
use App\Models\OrderItem;
use App\Enums\OrderStatus;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use App\Http\Requests\ApiMasterRequest;

class CreateReturnOrderRequest extends ApiMasterRequest
{
    public function prepareForValidation()
    {
        $this->merge([
            'mode' => $this->mode ?? ReturnMode::SAME->value,
        ]);
    }
    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        return [
            'location_id'       => [
                'required',
                Rule::exists('locations', 'id')->where(function ($query) {
                    $query->where('user_id', auth('api')->id());
                }),
            ],
            'type'              => ['required', Rule::in(ReturnType::values())],
            'mode'              => ['required', Rule::in(ReturnMode::values())],
            'order_item_id'     => ['required', Rule::exists('order_items', 'id')],
            'reason'            => ['required', 'string'],
            'quantity'          => ['sometimes', 'integer', 'min:1'],
            'return_images'     => ['sometimes', 'array'],
            'return_images.*'   => ['string','exists:media,id'],

            'exchange_product_id' => [
                Rule::requiredIf(function () {
                    return $this->input('mode') === ReturnMode::REPLACEMENT->value
                        && $this->input('type') === ReturnType::EXCHANGE->value
                        && !$this->input('exchange_variant_id');
                }),
                'nullable',
                Rule::exists('products', 'id'),
            ],
            'exchange_variant_id' => [
                Rule::requiredIf(function () {
                    return $this->input('mode') === ReturnMode::REPLACEMENT->value
                        && $this->input('type') === ReturnType::EXCHANGE->value
                        && !$this->input('exchange_product_id');
                }),
                'nullable',
                Rule::exists('variants', 'id'),
            ],
        ];
    }

    public function withValidator(Validator $validator)
    {
        $validator->after(function ($validator) {
            $period = setting('return_period');
            $orderItemId = $this->input('order_item_id');
            $type = $this->input('type');

            $orderItem = OrderItem::find($orderItemId);

            if ($orderItem) {
                $product = $orderItem->product;

                if ($orderItem->order->orderGroup->client_id !== auth('api')->id()) {
                    $validator->errors()->add('order_item_id', __('Order item not found'));
                    return;
                }

                if (!$orderItem->order->orderGroup->can_cancel) {
                    $validator->errors()->add('order_item_id', __('This order cannot be returned because a coupon or deferred payment was used'));
                    return;
                }

                if ($this->integer('quantity', $orderItem->quantity) > $orderItem->returnableQuantity()) {
                    $validator->errors()->add('quantity', __('The quantity is more than what is left to return.'));
                }

                if ($type == ReturnType::RETURN->value && !$product->is_returnable) {
                    $validator->errors()->add('order_item_id', trans('This Product is not returnable.'));
                }

                if ($type == ReturnType::EXCHANGE->value && !$product->is_exchangeable) {
                    $validator->errors()->add('order_item_id', trans('This Product is not exchangeable.'));
                }

                if ($orderItem->order->updated_at && now()->greaterThan(Carbon::parse($orderItem->order->updated_at)->addDays($period))) {
                    $validator->errors()->add('order_item_id', trans('The return period for this item has expired.'));
                }

                if ($orderItem->order->status != OrderStatus::COMPLETED) {
                    $validator->errors()->add('order_item_id', trans('This order is not completed.'));
                }
                return;
            }
        });
    }

    public function messages()
    {
        return [
            'location_id.required'     => trans('Location is required'),
            'type.required'            => trans('Type is required'),
            'order_item_id.required'   => trans('Order Item is required'),
            'reason.required'          => trans('Reason is required'),
        ];
    }
}
