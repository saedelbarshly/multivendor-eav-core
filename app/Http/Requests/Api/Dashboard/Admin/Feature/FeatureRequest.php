<?php

namespace App\Http\Requests\Api\Dashboard\Admin\Feature;

use Illuminate\Validation\Rule;;

use App\Http\Requests\ApiMasterRequest;

class FeatureRequest extends ApiMasterRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        return $this->getMethod() == 'POST' ? $this->onCreate() : $this->onUpdate();
    }

    public function onCreate()
    {
        $rules = [
            'feature_values'    => ['required', 'array'],
            'feature_values.*.id' => ['sometimes'],
            // 'feature_values.*.is_active' => ['required', 'in:0,1'],
        ];
        foreach (config('translatable.locales') as $locale) {
            $rules[$locale . '.name'] = [
                'required',
                'string',
                'between:2,100',
                Rule::unique('feature_translations', 'name')
            ];

            $rules["feature_values.*.$locale.value"] = [
                'required',
                'string',
                'between:2,100',
                Rule::unique('feature_value_translations', 'value')

            ];
        }
        return $rules;
    }

    public function onUpdate()
    {
        $rules = [
            // 'is_active' => 'required|in:0,1',
            'category_ids' => ['nullable', 'array'],
            'category_ids.*' => [
                'required',
                'integer',
                Rule::exists('categories', 'id')->where('level', 1),
            ],

            'feature_values' => ['required', 'array'],
            'feature_values.*.id' => ['sometimes'],
            'feature_values.*.hex_color' => ['sometimes', 'regex:/^#([A-Fa-f0-9]{6}|[A-Fa-f0-9]{3})$/'],
            // 'feature_values.*.is_active' => ['required', 'in:0,1'],
        ];
        foreach (config('translatable.locales') as $locale) {
            $rules[$locale . '.name'] = [
                'required',
                'string',
                'between:2,100',
                Rule::unique('feature_translations', 'name')
                    ->where('feature_id', $this->feature->id ?? null)
                    ->where('locale', $locale)
                    ->ignore($this->featureTranslation->id ?? null)
            ];

            $rules["feature_values.*.$locale.value"] = [
                'required',
                'string',
                'between:2,100',
                // Uniqueness within request is handled by withValidator
                // Database uniqueness is too complex for nested updates with mixed new/existing items
            ];
        }
        return $rules;
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            $locales = config('translatable.locales');
            foreach ($locales as $locale) {
                $values = [];

                foreach ($this->input('feature_values', []) as $index => $featureValue) {
                    $value = $featureValue[$locale]['value'] ?? null;

                    if ($value) {
                        if (in_array($value, $values)) {
                            $validator->errors()->add(
                                "feature_values.$index.$locale.value",
                                __('The :attribute must be unique within the list.', ['attribute' => $locale . ' value'])
                            );
                        } else {
                            $values[] = $value;
                        }
                    }
                }
            }
        });
    }


    public function messages()
    {
        $messages = [
            'category_ids.required' => __('The category IDs field is required.'),
            'category_ids.array' => __('The category IDs must be an array.'),
            'category_ids.*.required' => __('Each category ID is required.'),
            'category_ids.*.integer' => __('Each category ID must be a valid integer.'),
            'category_ids.*.exists' => __('Some selected categories do not available.'),

            // Translatable field messages
            '*.name.required' => __('The name field is required for all languages.'),
            '*.name.string' => __('The name must be a valid string.'),
            '*.name.between' => __('The name must be between 2 and 100 characters.'),
            '*.name.unique'  => __('The name already taken must be unique'),

            // feature value messages
            'feature_values.required' => __('Feature values are required.'),
            'feature_values.array' => __('Feature values must be an array.'),

            // 'feature_values.*.is_active.required' => __('The status (is_active) is required for each feature value.'),
            // 'feature_values.*.is_active.in' => __('The status (is_active) must be either 0 (inactive) or 1 (active).'),
        ];

        foreach (config('translatable.locales') as $locale) {
            $messages["feature_values.*.$locale.value.required"] = __("The value for the '$locale' language is required.");
            $messages["feature_values.*.$locale.value.string"] = __("The value for the '$locale' language must be a string.");
            $messages["feature_values.*.$locale.value.between"] = __("The value for the '$locale' language must be between 2 and 100 characters.");
            $messages["feature_values.*.$locale.value.unique"] = __("The value for the '$locale' language already exists. Please choose a unique value.");
        }

        return $messages;
    }
}
