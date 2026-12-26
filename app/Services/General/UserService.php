<?php

namespace App\Services\General;

use App\Models\User;
use App\Enums\UserType;
use App\Filter\UserFilter;
use Illuminate\Support\Facades\DB;
use App\Services\General\RateService;
use App\Services\General\MerchantService;
use App\Services\Dashboard\Report\{
    ProductService,
    SubOrderService,
    NavbarService
};

class UserService
{
    public function __construct(
        readonly protected RateService $rateService,
        readonly protected ProductService $productService,
        readonly protected SubOrderService $orderService,
        readonly protected NavbarService $navbarService,
        readonly protected MerchantService $merchantService
    ) {}
    public function list(UserFilter $filter, UserType $type)
    {
        return User::where('user_type', $type)
            ->where('is_super', false)
            ->filter($filter)
            ->orderByDesc('created_at')
            ->paginate(15);
    }

    public function listAll(UserFilter $filter, UserType $type)
    {
        return User::where('user_type', $type)
            ->where('is_super', false)
            ->filter($filter)
            ->orderByDesc('created_at')
            ->get();
    }

    public function show($id, UserType $type, array $relations = []): User
    {
        return User::where('user_type', $type)
            ->where('is_super', false)
            ->with($relations)
            ->findOrFail($id);
    }

    public function create(array $data): User
    {
        return DB::transaction(function () use ($data) {
            // Generate credentials for vendor if not provided
            $plainPassword = null;
            $shouldSendEmail = false;

            if (isset($data['user_type']) && $data['user_type'] === UserType::VENDOR->value) {
                // Generate username if not provided
                if (!isset($data['username']) || empty($data['username'])) {
                    $data['username'] = $this->merchantService->generateUsername($data['name']);
                    $shouldSendEmail = true;
                }

                // Generate password if not provided
                if (!isset($data['password']) || empty($data['password'])) {
                    $plainPassword = $this->merchantService->generatePassword();
                    $data['password'] = $plainPassword;
                    $shouldSendEmail = true;
                }
            }

            $user = User::create($data + [
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
                'is_active' => true
            ]);

            $this->handleVendorData($user, $data);

            // Send credentials email for vendor only if credentials were auto-generated
            if ($user->user_type === UserType::VENDOR && $shouldSendEmail && $plainPassword) {
                $this->merchantService->sendCredentials($user, $plainPassword);
            }

            return $user;
        });
    }

    public function update(User $user, array $data): User
    {
        return DB::transaction(function () use ($user, $data) {
            if (isset($data['password']) && !filled($data['password'])) {
                unset($data['password']);
            }

            $user->update($data);

            $this->handleVendorData($user, $data);

            return $user;
        });
    }

    protected function handleVendorData(User $user, array $data): void
    {
        if ($user->user_type !== UserType::VENDOR) {
            return;
        }

        // Create or update merchant record with all vendor-specific data
        $this->merchantService->createOrUpdateMerchant($user, $data);

        // Handle location if provided and has city_id
        if (isset($data['location']) && !empty($data['location']) && !empty($data['location']['city_id'])) {
            $user->locations()->updateOrCreate(
                ['user_id' => $user->id],
                $data['location']
            );
        }

        // Handle specialties (kept for backward compatibility)
        if (isset($data['category_ids']) && !empty($data['category_ids'])) {
            $user->specialties()->sync($data['category_ids']);
        }
    }

    public function delete(User $user): bool
    {
        return $user->delete();
    }

    public function toggle(User $user, string $field): User
    {
        // Map friendly field names to database column names
        $fieldMap = [
            'active' => 'is_active',
            'banned' => 'is_banned',
        ];

        if (isset($fieldMap[$field])) {
            $dbField = $fieldMap[$field];
            $user->update([
                $dbField => ! $user->{$dbField}
            ]);
        }

        return $user->refresh();
    }


    public function vendorStatistics(User $user): array
    {
        return [
            'navbar'        => $this->navbarService->vendorNavbar($user->id),
            'rates'         => $this->rateService->showRates('vendor', $user->id),
            'best_selling'  => $this->productService->bestSelling($user->id),
            'order_donut'   => $this->orderService->StatusDonutWithMoney($user->id),
            'order_growth'  => $this->orderService->growth($user->id),
            'order_trends'  => $this->orderService->line($user->id),
        ];
    }

    public function driverStatistics(User $user): array
    {
        return [
            'navbar'          => $this->navbarService->driverNavbar($user->id),
            'rates'           => $this->rateService->showRates('driver', $user->id),
            'delivery_donut'  => $this->orderService->driverDeliveryDonut($user->id),
            'delivery_growth' => $this->orderService->driverGrowth($user->id),
            'delivery_trends' => $this->orderService->driverLine($user->id),
        ];
    }
}
