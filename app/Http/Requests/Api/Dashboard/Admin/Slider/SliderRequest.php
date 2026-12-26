<?php

namespace App\Http\Requests\Api\Dashboard\Admin\Slider;

use App\Http\Requests\ApiMasterRequest;

class SliderRequest extends ApiMasterRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        $status = $this->getMethod() == 'POST' ? 'required' : 'nullable';
        
        $rules = [
            'is_active'     => 'required|in:0,1',
            'image'         => "$status|string",
            'start_at'      => 'required|date_format:Y-m-d|after_or_equal:today',
            'end_at'        => 'required|date_format:Y-m-d|after:start_at',
            'order'         => 'required|numeric|min:0|max:100',
            'vendor_id'     => 'nullable|exists:users,id',
            'category_id'   => 'nullable|exists:categories,id',
            'discount'      => 'nullable|numeric|min:0|max:100',
            'type'          => 'nullable|string|max:50',
        ];

        foreach (config('translatable.locales') as $locale) {
            $rules[$locale . '.title']       = 'sometimes|string|between:2,100';
            $rules[$locale . '.description'] = 'sometimes|string|max:255';
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'start_at.required'       => trans('Start date is required'),
            'start_at.date_format'    => trans('Start date must be in Y-m-d format'),
            'start_at.after_or_equal' => trans('Start date cannot be in the past'),
            'end_at.required'         => trans('End date is required'),
            'end_at.date_format'      => trans('End date must be in Y-m-d format'),
            'end_at.after'            => trans('End date must be after start date'),
            'vendor_id.exists'        => trans('Selected vendor does not exist'),
            'category_id.exists'      => trans('Selected category does not exist'),
            'discount.numeric'        => trans('Discount must be a number'),
            'discount.min'            => trans('Discount cannot be less than 0'),
            'discount.max'            => trans('Discount cannot be more than 100'),
        ];
    }
}
