<?php

namespace App\Http\Requests\Api\Dashboard\Admin\Product;

use App\Enums\UnitType;
use App\Enums\ProductType;
use App\Models\Category;
use App\Traits\ValidatesVariantFeatures;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\Rule;
use App\Http\Requests\ApiMasterRequest;

class ProductRequest extends ApiMasterRequest
{
    use ValidatesVariantFeatures;

    public function authorize()
    {
        return true;
    }
    public function rules(): array
    {
        $productId = $this->route('product'); // Get the product ID from route
        $isCreate = !$productId;
        $isSimple = $this->input('product_type') === ProductType::SIMPLE->value;
        $isVariant = $this->input('product_type') === ProductType::VARIANT->value;

        return array_merge(
            $this->baseRules($isCreate, $isSimple, $isVariant),
            $this->offerRules($isCreate, $isSimple),
            $this->inventoryRules($isCreate, $isSimple),
            $this->variantRules($isCreate, $isVariant),
            $this->translatableRules(),
        );
    }


    protected function baseRules(bool $isCreate, bool $isSimple, bool $isVariant): array
    {
        // $mediaRule =  ($isCreate && $isSimple) ? 'required' : 'nullable';
        $mediaRule = $isCreate ? 'required' : 'nullable';
        // Gallery is only required for simple products, not for variant products
        $galleryRule = ($isCreate && $isSimple) ? 'required' : 'nullable';

        $rules = [
            'user_id'   => ['required', 'exists:users,id'],
            'product_type' => ['required', Rule::in(ProductType::values())],
            'unit_type' => ['sometimes', Rule::in(UnitType::values())],

            // Price only for simple products
            'price'     => [$isSimple && $isCreate ? 'required' : ($isSimple ? 'sometimes' : 'prohibited'), 'numeric', 'min:0'],

            'main'      => [$mediaRule, 'exists:media,id'],
            'gallery'   => [$galleryRule, 'array'],
            'gallery.*' => [$galleryRule, 'exists:media,id'],

            'brand_id' => ['required', Rule::exists('brands', 'id')],
            'category_id' => [
                'required',
                Rule::exists('categories', 'id')->where('level', 1),
            ],
            'sub_category_id' => [
                'nullable',
                Rule::exists('categories', 'id')->where('level', 2),
            ],


            'is_returnable'   => ['sometimes', 'boolean'],
            'is_exchangeable' => ['sometimes', 'boolean'],
            'is_active'       => ['required', 'boolean'],
        ];

        // Add unique validation only on create
        if ($isCreate) {
            $rules['sku'] = ['nullable', 'string', 'max:255', Rule::unique('products', 'sku')->whereNull('deleted_at')];
            $rules['barcode'] = ['nullable', 'string', 'max:255', Rule::unique('products', 'barcode')->whereNull('deleted_at')];
        } else {
            $rules['sku'] = ['nullable', 'string', 'max:255'];
            $rules['barcode'] = ['nullable', 'string', 'max:255'];
        }

        return $rules;
    }

    protected function offerRules(bool $isCreate, bool $isSimple): array
    {
        // Only simple products can have product-level offers
        return ($isCreate && $isSimple)
            ? [
                'offer.discount' => ['required_with:offer', 'numeric', 'between:0,99.99'],
                'offer.start_at' => ['required_with:offer', 'date_format:Y-m-d', 'after_or_equal:today'],
                'offer.end_at'   => ['required_with:offer', 'date_format:Y-m-d', 'after:offer.start_at'],
                'offer.quantity' => ['sometimes', 'integer', 'min:1', 'max:100000'],
            ]
            : [
                'offer' => ['prohibited'],
            ];
    }

    protected function inventoryRules(bool $isCreate, bool $isSimple): array
    {
        // Only simple products can have product-level inventory
        return ($isCreate && $isSimple)
            ? [
                'inventory.initial_quantity' => ['required', 'integer', 'min:1', 'max:100000'],
                'inventory.batch_number'     => ['required', 'min:1', 'max:100000'],
                'inventory.expiry_date'      => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],

            ]
            : [
                'inventory' => ['prohibited'],
            ];
    }

    protected function variantRules(bool $isCreate, bool $isVariant): array
    {
        $mediaRule = $isCreate ? 'required' : 'nullable';

        return ($isCreate && $isVariant)
            ? [
                'variants' => ['required', 'array', 'min:1'],
                // 'variants.*.variant_main'      => [$mediaRule, 'exists:media,id'],
                'variants.*.variant_gallery'   => [$mediaRule, 'array'],
                'variants.*.variant_gallery.*' => [$mediaRule, 'exists:media,id'],

                // FEATURES
                'variants.*.features' => ['required', 'array', 'min:1'],
                'variants.*.features.*.feature_id' => [
                    'required',
                    'exists:features,id',
                ],
                'variants.*.features.*.feature_value_id' => [
                    'required',
                    'exists:feature_values,id',
                ],

                // VARIANT BASIC DATA
                'variants.*.sku' => ['nullable', 'string', 'max:255'],
                'variants.*.barcode' => ['nullable', 'string', 'max:255'],
                'variants.*.price' => ['required', 'numeric', 'min:0'],

                // OFFER
                'variants.*.offer' => ['nullable', 'array'],
                'variants.*.offer.discount' => ['required_with:variants.*.offer', 'numeric', 'between:0,99.99'],
                'variants.*.offer.start_at' => ['required_with:variants.*.offer', 'date_format:Y-m-d', 'after_or_equal:today'],
                'variants.*.offer.end_at' => ['required_with:variants.*.offer', 'date_format:Y-m-d', 'after:variants.*.offer.start_at'],
                'variants.*.offer.quantity' => ['sometimes', 'integer', 'min:1', 'max:100000'],

                // INVENTORY
                'variants.*.inventory' => ['required', 'array'],
                'variants.*.inventory.initial_quantity' => ['required', 'integer', 'min:1'],
                'variants.*.inventory.batch_number' => ['required', 'min:1'],
                'variants.*.inventory.expiry_date' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:today'],
            ]
            : [
                'variants' => ['prohibited'],
            ];
    }


    protected function translatableRules(): array
    {
        return collect(config('translatable.locales'))
            ->flatMap(fn($locale) => [
                "{$locale}.name"        => ['required', 'string', 'max:255'],
                "{$locale}.description" => ['required', 'string', 'max:2500'],
            ])
            ->toArray();
    }

    public function messages(): array
    {
        $messages = [];

        foreach (config('translatable.locales') as $locale) {
            $messages["{$locale}.name.required"] = __("name :locale is required", ['locale' => $locale]);
            $messages["{$locale}.name.max"] = __("name :locale must not exceed 255 characters", ['locale' => $locale]);
            $messages["{$locale}.description.required"] = __("description :locale is required", ['locale' => $locale]);
            $messages["{$locale}.description.max"] = __("description :locale must not exceed 2500 characters", ['locale' => $locale]);
        }

        return array_merge($messages, [
            'inventory.expiry_date.after_or_equal'            => trans('The expiry date must be today or a future date.'),
            'inventory.expiry_date.date_format'               => trans('The expiry date must be in Y-m-d format.'),
            'variants.*.inventory.expiry_date.after_or_equal' => trans('The expiry date must be today or a future date.'),
            'variants.*.inventory.expiry_date.date_format'    => trans('The expiry date must be in Y-m-d format.'),
        ]);
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            // If the selected category has sub-categories, sub_category_id is required
            $categoryId = $this->input('category_id');
            if ($categoryId && !$validator->errors()->has('category_id')) {
                $hasChildren = Category::where('parent_id', $categoryId)->exists();
                if ($hasChildren && !$this->input('sub_category_id')) {
                    $validator->errors()->add('sub_category_id', __('The sub category field is required for this category.'));
                }
            }

            if ($this->input('product_type') !== ProductType::VARIANT->value) {
                return;
            }

            $variants = $this->input('variants', []);

            if (!is_array($variants) || empty($variants)) {
                return;
            }

            $seenCombinations = [];
            $featureRows = [];

            foreach ($variants as $variantIndex => $variant) {
                $features = $variant['features'] ?? [];

                if (!is_array($features) || empty($features)) {
                    continue;
                }

                $normalizedFeatures = [];
                $featureIds = [];

                foreach ($features as $featureIndex => $feature) {
                    $featureId = $feature['feature_id'] ?? null;
                    $featureValueId = $feature['feature_value_id'] ?? null;

                    if (!$featureId || !$featureValueId) {
                        continue;
                    }

                    $featureRows["variants.$variantIndex.features.$featureIndex"] = $feature;

                    if (isset($featureIds[$featureId])) {
                        $validator->errors()->add(
                            "variants.$variantIndex.features.$featureIndex.feature_id",
                            __('Each feature can only be selected once per variant.')
                        );
                    }

                    $featureKey = (string) $featureId;

                    if (isset($normalizedFeatures[$featureKey]) && $normalizedFeatures[$featureKey] === (string) $featureValueId) {
                        $validator->errors()->add(
                            "variants.$variantIndex.features.$featureIndex.feature_id",
                            __('This feature/value combination is duplicated in the same variant.')
                        );
                    }

                    $featureIds[$featureId] = true;
                    $normalizedFeatures[$featureKey] = (string) $featureValueId;
                }

                if (empty($normalizedFeatures)) {
                    continue;
                }

                ksort($normalizedFeatures);

                $combinationKey = collect($normalizedFeatures)
                    ->map(fn($featureValueId, $featureId) => $featureId . ':' . $featureValueId)
                    ->implode('|');

                if (isset($seenCombinations[$combinationKey])) {
                    $validator->errors()->add(
                        "variants.$variantIndex.features",
                        __('This variant is duplicated. Variant feature combinations must be unique.')
                    );
                    continue;
                }

                $seenCombinations[$combinationKey] = $variantIndex;
            }

            $this->validateFeatureValues($validator, $featureRows);
        });
    }
}
