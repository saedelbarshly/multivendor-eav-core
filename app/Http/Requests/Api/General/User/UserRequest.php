<?php

namespace App\Http\Requests\Api\General\User;

use App\Enums\DeliveryType;
use App\Enums\UserType;
use App\Http\Requests\ApiMasterRequest;
use App\Models\Country;
use Illuminate\Validation\Rule;

class UserRequest extends ApiMasterRequest
{
    public function authorize(): bool
    {
        return true;
    }


    public function prepareForValidation()
    {
        // The page decides the type. From the body, "add a client" could add an admin.
        foreach (['client', 'vendor', 'driver', 'admin' => 'supervisor'] as $type => $page) {
            if ($this->is("api/dashboard/admin/{$page}s*")) {
                $this->merge(['user_type' => is_string($type) ? $type : $page]);
            }
        }

        $this->merge([
            'location.country_id' => Country::wherePhoneCode($this->input('phone_code'))->first()?->id,
        ]);
    }
    public function rules(): array
    {
        $userId = $this->getUserId();
        $isUpdate = !is_null($userId);

        $rules = $this->baseRules($userId, $isUpdate);

        // Only merge type-specific rules if user_type is provided
        if ($this->has('user_type') && !is_null($this->input('user_type'))) {
            $rules = array_merge($rules, $this->rulesByType($this->input('user_type')));
        }

        return $rules;
    }

    protected function baseRules(?int $userId, bool $isUpdate): array
    {
        return [
            'user_type'   => ['required', Rule::in(UserType::values())],

            'name'        => ['required', 'string', 'max:255'],

            'email'       => [
                'required',
                'email:rfc,dns',
                Rule::unique('users', 'email')->ignore($userId),
            ],

            'username' => ['nullable', 'string', 'unique:users,username'],

            'phone'       => [
                'required',
                'string',
                Rule::unique('users', 'phone')->ignore($userId),
            ],

            'phone_code'  => ['required', 'string'],

            'password'    => [
                $isUpdate ? 'nullable' : 'required',
                'string',
                'min:6',
                'confirmed',
            ],

            'avatar'      => ['nullable', 'exists:media,id'],
        ];
    }

    protected function rulesByType(string $userType): array
    {
        return match ($userType) {
            UserType::DRIVER->value => $this->driverRules(),
            UserType::VENDOR->value => $this->vendorRules(),
            UserType::ADMIN->value  => $this->adminRules(),
            default                 => [],
        };
    }

    protected function driverRules(): array
    {
        $userId = $this->getUserId();

        return [

            'national_id'          =>  ['sometimes', 'string', 'exists:media,id'],
            'license'              =>  ['sometimes', 'string', 'exists:media,id'],
            'vehicle_registration' =>  ['sometimes', 'string', 'exists:media,id'],
            'plate_number'         =>  [
                'sometimes',
                'string',
                Rule::unique('users', 'plate_number')->ignore($userId),
            ],
            'vehicle_image'        =>  ['sometimes', 'string', 'exists:media,id'],
        ];
    }

    protected function vendorRules(): array
    {
        $rules = [
            'logo'                      => ['nullable', 'exists:media,id'],
            'banner'                    => ['nullable', 'exists:media,id'],

            'location.country_id'       => ['nullable', 'exists:countries,id'],
            'location.city_id'          => ['nullable', 'exists:cities,id'],

            'location.lat'              => ['nullable', 'numeric'],
            'location.lng'              => ['nullable', 'numeric'],

            'location.name'             => ['nullable', 'string'],

            'location.property_number'  => ['nullable', 'string'],
            'location.details'          => ['nullable', 'string'],
            'location.url'              => ['nullable', 'string'],

            'commercial_register_number' => ['nullable', 'string'],
            'commercial_register_file'   => ['nullable', 'exists:media,id'],

            'category_ids'              => ['nullable', 'array'],
            'category_ids.*'            => ['nullable', 'exists:categories,id'],


            'delivery_type' => ['sometimes', Rule::in(DeliveryType::values())],
            'delivery_cities' => ['required_if:delivery_type,' . DeliveryType::MERCHANT->value, 'array'],
            'delivery_cities.*.country_id' => ['required_with:delivery_cities', 'exists:countries,id'],
            'delivery_cities.*.city_id' => ['required_with:delivery_cities', 'exists:cities,id'],
            'delivery_cities.*.delivery_price' => ['required_with:delivery_cities', 'numeric', 'min:0'],
        ];

        foreach (config('translatable.locales') as $locale) {
            $rules[$locale . '.name']          = 'sometimes|string|between:2,100';
            $rules[$locale . '.description']   = 'sometimes|string|between:2,1000';
        }

        return $rules;
    }

    protected function adminRules(): array
    {
        return [
            'role_id' => ['required', 'exists:roles,id'],
        ];
    }

    protected function getUserId(): ?int
    {
        return (int) $this->route('vendor')?->id
            ?: (int) $this->route('client')?->id
            ?: (int) $this->route('supervisor')?->id
            ?: (int) $this->route('driver')?->id;
    }
}
