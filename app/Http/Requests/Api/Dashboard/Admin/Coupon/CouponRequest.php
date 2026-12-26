<?php

namespace App\Http\Requests\Api\Dashboard\Admin\Coupon;

use App\Models\Coupon;
use App\Enums\ClientType;
use App\Enums\CouponType;
use App\Enums\CouponApplyOn;
use Illuminate\Validation\Rule;
use App\Http\Requests\ApiMasterRequest;

class CouponRequest extends ApiMasterRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        $status = isset($this->coupon) ? 'nullable' : 'required';
        $rules = [
            'apply_on'                => ['required', Rule::in(CouponApplyOn::values())],
            'code'                    => [$status, 'string', 'max:20', Rule::unique('coupons', 'code')->ignore($this->coupon ?? null)],
            'type'                    => ['required', 'string', Rule::in(CouponType::values())],
            'value'                   => ['required', 'numeric', 'min:1', Rule::when($this->type === 'percentage', 'max:100')],
            'min_order_total'         => [
                Rule::requiredIf($this->type == CouponType::FIXED),
                'nullable',
                'numeric',
                'min:1',
                'max:1000000',
                function ($attribute, $value, $fail) {
                    if ($this->type !== CouponType::FIXED->value) {
                        return;
                    }

                    if ($this->value && $value <= $this->value) {
                        $fail(__('The minimum order total must be greater than the coupon value.'));
                    }
                    if ($this->max_order_total && $value >= $this->max_order_total) {
                        $fail(__('The minimum order total must be less than the maximum order total.'));
                    }
                },
            ],
            'max_order_total'         => [
                'sometimes',
                'nullable',
                'numeric',
                'min:1',
                'max:1000000',
                function ($attribute, $value, $fail) {
                    if ($value && $this->min_order_total && $value <= $this->min_order_total) {
                        $fail(__('The maximum order total must be greater than the minimum order total.'));
                    }
                },
            ],
            'start_at' => [
                'required',
                Rule::when($this->isMethod('POST'), 'after_or_equal:today'),
            ],
            'end_at'                  => ['required', 'date', 'after:start_at', 'after:today'],
            'limit'                   => ['required', 'numeric', 'min:2'],
            'limit_for_user'          => ['required', 'numeric', 'min:1', 'lte:limit'],
            'is_active'               => ['required', 'boolean'],
            'is_first_order'          => ['sometimes', 'boolean'],
            
            // Polymorphic applicable_id and applicable_type
            'applicable_id'           => [
                Rule::requiredIf(in_array($this->apply_on, [
                    CouponApplyOn::VENDOR->value,
                    CouponApplyOn::CATEGORY->value,
                    CouponApplyOn::BRAND->value
                ])),
                'nullable',
                'numeric',
                function ($attribute, $value, $fail) {
                    if (!$value) return;
                    
                    // Validate based on apply_on type
                    if ($this->apply_on === CouponApplyOn::VENDOR->value) {
                        if (!\App\Models\User::where('id', $value)->exists()) {
                            $fail(__('The selected vendor does not exist.'));
                        }
                    } elseif ($this->apply_on === CouponApplyOn::CATEGORY->value) {
                        if (!\App\Models\Category::where('id', $value)->exists()) {
                            $fail(__('The selected category does not exist.'));
                        }
                    } elseif ($this->apply_on === CouponApplyOn::BRAND->value) {
                        if (!\App\Models\Brand::where('id', $value)->exists()) {
                            $fail(__('The selected brand does not exist.'));
                        }
                    }
                }
            ],
            'applicable_type'         => [
                Rule::requiredIf(in_array($this->apply_on, [
                    CouponApplyOn::VENDOR->value,
                    CouponApplyOn::CATEGORY->value,
                    CouponApplyOn::BRAND->value
                ])),
                'nullable',
                'string',
                Rule::in([
                    \App\Models\User::class,
                    \App\Models\Category::class,
                    \App\Models\Brand::class,
                ]),
            ],
        ];
        foreach (config('translatable.locales') as $locale) {
            $rules[$locale . '.name']          = $status . '|string|between:2,100';
            $rules[$locale . '.description']   = 'sometimes|string|between:2,1000';
        }

        return $rules;
    }

    public function messages()
    {
        return [
            'min_order_total.min' => __('The minimum order total must be equal to or greater than :min.'),
            'max_order_total.min' => __('The maximum order total must be equal to or greater than :min.'),
            'start_at.after_or_equal' => __('Start date cannot be in the past'),
        ];
    }

    /**
     * Prepare data for validation
     */
    protected function prepareForValidation()
    {
        // Auto-set applicable_type based on apply_on
        if ($this->has('apply_on') && $this->has('applicable_id')) {
            $applicableType = match ($this->apply_on) {
                CouponApplyOn::VENDOR->value => \App\Models\User::class,
                CouponApplyOn::CATEGORY->value => \App\Models\Category::class,
                CouponApplyOn::BRAND->value => \App\Models\Brand::class,
                default => null
            };
            
            if ($applicableType) {
                $this->merge([
                    'applicable_type' => $applicableType
                ]);
            }
        }
    }
}
