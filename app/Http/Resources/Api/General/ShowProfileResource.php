<?php

namespace App\Http\Resources\Api\General;

use App\Enums\BillingType;
use App\Enums\DeliveryType;
use App\Enums\UserType;
use App\Http\Resources\Api\Dashboard\Admin\Role\RoleResource;
use App\Http\Resources\Api\General\LocationResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ShowProfileResource extends JsonResource
{

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return match ($this->user_type) {
            UserType::CLIENT   => $this->clientResource(),
            UserType::DRIVER   => $this->driverResource(),
            UserType::VENDOR   => $this->vendorResource(),
            UserType::ADMIN    => $this->adminResource(),
            default            => $this->baseUserData(),
        };
    }

    private function baseUserData(): array
    {
        return [
            'id'        => $this->id,
            'name'      => $this->name,
            'user_type' => $this->user_type,
            'email'     => $this->email,
            'phone_code'=> $this->phone_code,
            'phone'     => $this->phone,
            'avatar'    => $this->avatar,
            'locale'    => $this->locale,
            'is_active' => $this->is_active,
            'is_notify' => $this->is_notify,
            'token'     => $this->when($this->token, $this->token),

        ];
    }

    private function clientResource(): array
    {
        return array_merge($this->baseUserData(), [
            'can_use_deferred_invoice' => $this->can_use_deferred_invoice,
            'balance'           => round($this->wallet?->balance, 2),
            'birthday'          => $this->birthday ? date('Y-m-d', strtotime($this->birthday)) : null,
            'is_today_birthday' => $this->birthday ? (date('m-d', strtotime($this->birthday)) == now()->format('m-d')) : false,
            'is_verified'       => !is_null($this->phone_verified_at),
            'country'           => SimpleCountryResource::make($this->country),
        ]);
    }

    private function driverResource(): array
    {
    $driver = $this->driver;
        return array_merge($this->baseUserData(), [
            'status'               => $this->status,
            'status_translation'   => $this->status->getLabel(),
            'national_id'          =>  $driver?->national_id,
            'license'              =>  $driver?->license,
            'vehicle_registration' =>  $driver?->vehicle_registration,
            'plate_number'         =>  $driver?->plate_number,
            'vehicle_image'        =>  $driver?->vehicle_image,
            'balance'              => round($this->wallet?->balance, 2),
            'bank'                 => SimpleBankResource::make($this->defaultBank),

        ]);
    }

    private function vendorResource(): array
    {
        $locales = [];

        foreach (config('translatable.locales') as $locale) {
            $translation = $this->merchant?->translate($locale);

            $locales[$locale] = [
                'name'        => $translation?->name,
                'description' => $translation?->description,
            ];
        }
        return array_merge($this->baseUserData(), [
            'username'                   => $this->username,
            'is_has_bank'                => $this->is_has_bank,
            'is_has_location'            => $this->is_has_location,
            'is_has_category'            => $this->is_has_category,
            'has_chosen_delivery_type'   => $this->has_chosen_delivery_type,
            'has_chosen_billing_type'    => $this->has_chosen_billing_type,
            'has_completed_onboarding'   => $this->has_completed_onboarding,
            'bank'                       => SimpleBankResource::make($this->defaultBank),
            'location'                   => LocationResource::collection($this->locations),
            'is_verified'                => !is_null($this->email_verified_at),
            'merchant'                   => array_merge([
                'logo'                       => $this->merchant?->logo,
                'banner'                     => $this->merchant?->banner,
                'commercial_register_number' => $this->merchant?->commercial_register_number,
                'commercial_register_file'   => $this->merchant?->commercial_register_file,
                'stock_alert_threshold'      => $this->merchant?->stock_alert_threshold,    
                'stock_alert_threshold'      => $this->merchant?->stock_alert_threshold,    
                'expiry_alert_before_days'   => $this->merchant?->expiry_alert_before_days,    
                'billing_type'               => $this->merchant?->billing_type,            
                'billing_type_translation'   => $this->merchant?->billing_type?->getLabel(),            
                'delivery_type'              => $this->merchant?->delivery_type,            
                'delivery_type_translation'  => $this->merchant?->delivery_type?->getLabel(),
                'delivery_cities'            => $this->when($this->merchant?->delivery_type == DeliveryType::MERCHANT, DeliveryCitiesResource::collection($this->merchant?->deliveryCities)),  
                'categories'                 => SimpleCategoryResource::collection($this->specialties),
                'subscription_amount'        => $this->when($this->merchant?->billing_type == BillingType::SUBSCRIPTION,setting('merchant_monthly_subscription_fee')), 
                'subscription'               => $this->when($this->merchant?->billing_type == BillingType::SUBSCRIPTION, SubscriptionResource::make($this->subscription)),
            ], $locales),
        ]);
    }
    private function adminResource(): array
    {
        return array_merge($this->baseUserData(), [
            'is_active'     => $this->is_active,
            'role'          => RoleResource::make($this->role),
            'permissions'   => $this->permissions,
        ]);
    }
}
