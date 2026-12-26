<?php

namespace App\Services\General;

use App\Enums\BillingType;
use App\Enums\DeliveryType;
use App\Mail\GeneralMail;
use App\Models\Merchant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class MerchantService
{
    /**
     * Create or update merchant data for a vendor
     */
    public function createOrUpdateMerchant(User $user, array $data): Merchant
    {
        return DB::transaction(function () use ($user, $data) {
            $merchant = $user->merchant()->firstOrNew(['user_id' => $user->id]);

            // Update merchant basic fields
            $merchant->commercial_register_number = $data['commercial_register'] ?? $merchant->commercial_register_number;
            $merchant->iban = $data['bank_account'] ?? $merchant->iban;
            $merchant->delivery_type = $data['delivery_type'] ?? $merchant->delivery_type;
            $merchant->billing_type = $data['billing_type'] ?? $merchant->billing_type;
            $merchant->billing_value = $data['billing_value'] ?? $merchant->billing_value;
            $merchant->can_change_categories = $data['can_change_categories'] ?? false;

            // Handle translations
            foreach (config('translatable.locales') as $locale) {
                if (isset($data[$locale])) {
                    $merchant->translateOrNew($locale)->fill($data[$locale]);
                }
            }

            $merchant->save();

            // Handle main categories (only if allowed or first time)
            if (isset($data['category_ids'])) {
                if (!$merchant->exists || $merchant->can_change_categories) {
                    $merchant->categories()->sync($data['category_ids']);
                }
            }

            // Handle delivery cities (only if delivery_by_vendor)
            if ($merchant->delivery_type === DeliveryType::MERCHANT && isset($data['delivery_cities'])) {
                $this->syncDeliveryCities($user, $data['delivery_cities']);
            }

            return $merchant->fresh();
        });
    }

    /**
     * Sync delivery cities for vendor
     */
    public function syncDeliveryCities(User $user, array $cities): void
    {
        // Delete existing cities
        $user->shipping()->delete();

        // Create new cities with delivery fees
        foreach ($cities as $cityData) {
            $user->shipping()->create([
                'country_id' => $cityData['country_id'],
                'city_id' => $cityData['city_id'],
                'delivery_price' => $cityData['delivery_price'] ?? 0,
            ]);
        }
    }

    /**
     * Generate random username for vendor
     */
    public function generateUsername(string $name): string
    {
        $baseUsername = Str::slug($name);
        $username = $baseUsername;
        $counter = 1;

        while (User::where('username', $username)->exists()) {
            $username = $baseUsername . $counter;
            $counter++;
        }

        return $username;
    }

    /**
     * Generate random password
     */
    public function generatePassword(): string
    {
        return Str::random(12);
    }

    /**
     * Send credentials to vendor email
     */
    public function sendCredentials(User $vendor, string $plainPassword): void
    {
        if (!$vendor->email) {
            return;
        }

        $mailData = [
            'name' => $vendor->name,
            'username' => $vendor->username,
            'password' => $plainPassword,
        ];

        try {
            Mail::to($vendor->email)->send(new GeneralMail(
                $mailData,
                'vendor-credentials-mail',
                'Your vendor account details'
            ));
        } catch (\Throwable $e) {
            // A failed email must not cancel creating the vendor
            Log::error('Failed to send vendor credentials email: ' . $e->getMessage());
        }
    }

    /**
     * Check if vendor can update categories
     */
    public function canUpdateCategories(Merchant $merchant): bool
    {
        return $merchant->can_change_categories;
    }

    /**
     * Get vendor's available subcategories based on selected main categories
     */
    public function getAvailableSubcategories(Merchant $merchant)
    {
        $mainCategoryIds = $merchant->categories()->pluck('categories.id');
        
        return \App\Models\Category::whereIn('parent_id', $mainCategoryIds)
            ->active()
            ->get();
    }

    /**
     * Validate delivery configuration
     */
    public function validateDeliveryConfig(array $data): array
    {
        $errors = [];

        if (!isset($data['delivery_type'])) {
            $errors[] = 'Delivery type is required';
            return $errors;
        }

        // If delivery by vendor, cities must be provided
        if ($data['delivery_type'] === DeliveryType::MERCHANT->value) {
            if (!isset($data['delivery_cities']) || empty($data['delivery_cities'])) {
                $errors[] = 'Delivery cities are required when delivery is handled by vendor';
            }
        }

        return $errors;
    }

    /**
     * Calculate commission for an order
     */
    public function calculateCommission(Merchant $merchant, float $orderTotal): float
    {
        if ($merchant->billing_type === BillingType::COMMISSION) {
            return ($orderTotal * $merchant->billing_value) / 100;
        }

        return 0; // Subscription-based vendors don't pay per-order commission
    }
}
