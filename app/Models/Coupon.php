<?php

namespace App\Models;

use App\Enums\CouponType;
use App\Enums\CouponApplyOn;
use Illuminate\Database\Eloquent\Model;
use Astrotomic\Translatable\Translatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;

class Coupon extends Model implements TranslatableContract
{
    use Translatable;
    protected $guarded = ['id', 'created_at', 'updated_at', 'deleted_at'];
    public $translatedAttributes = ['name', 'description'];
    protected $casts   = [
        'is_active' => 'boolean',
        'is_first_order' => 'boolean',
        'start_at'  => 'datetime',
        'end_at'    => 'datetime',
        'type'      => CouponType::class,
        'apply_on' => CouponApplyOn::class,
    ];

    protected $with = ['translations'];

    protected $appends = ['used_count'];

    public function scopeActive($query)
    {
        $userId = auth('api')->id();
        $now = now();

        return $query->where('is_active', true)
            ->where(function ($q) use ($now) {
                $q->whereNull('start_at')->orWhere('start_at', '<=', $now);
            })
            ->where(function ($q) use ($now) {
                $q->whereNull('end_at')->orWhere('end_at', '>=', $now);
            })
            // Check Global Limit: limit > count(coupon_users)
            ->whereRaw('`limit` > (SELECT COUNT(*) FROM coupon_users WHERE coupon_users.coupon_id = coupons.id)')
            // Check Per-User Limit: limit_for_user > count(coupon_users for this user)
            ->when($userId, function ($q) use ($userId) {
                $q->where(function ($subQ) use ($userId) {
                    $subQ->whereNull('limit_for_user')
                        ->orWhereRaw('limit_for_user > (SELECT COUNT(*) FROM coupon_users WHERE coupon_users.coupon_id = coupons.id AND coupon_users.user_id = ?)', [$userId]);
                });
            });
    }

    public function scopeActiveForReport()
    {
        $now = now();
        return $this->where('is_active', true)
            ->where(function ($q) use ($now) {
                $q->whereNull('start_at')->orWhere('start_at', '<=', $now);
            })
            ->where(function ($q) use ($now) {
                $q->whereNull('end_at')->orWhere('end_at', '>=', $now);
            });
    }



    public function isValid(User $user): bool
    {
        $now = now();

        if (!$this->is_active) {
            return false;
        }

        if ($this->start_at && $now->lt($this->start_at)) {
            return false;
        }

        if ($this->end_at && $now->gt($this->end_at)) {
            return false;
        }

        // Total usage limit
        if ($this->couponUsed()->count() >= $this->limit) {
            return false;
        }

        // Per-user usage limit
        if ($this->limit_for_user) {
            $userUsedCount = $this->couponUsed()->where('user_id', operator: $user->id)->count();
            if ($userUsedCount >= $this->limit_for_user) {
                return false;
            }
        }

        // Check first order restriction
        if ($this->is_first_order) {
            if ($user->hasPlacedOrder()) {
                return false;
            }
        }

        return true;
    }

    /**
     * Check if coupon is applicable to the given cart items
     * 
     * @param \Illuminate\Support\Collection $cartItems
     * @return array [bool $isApplicable, ?string $errorMessage]
     */
    public function isApplicableToCart($cartItems): array
    {
        // General coupons apply to all items
        if ($this->apply_on === CouponApplyOn::GENERAL) {
            return [true, null];
        }

        // First order coupons apply to all items (user validation is done in isValid)
        if ($this->apply_on === CouponApplyOn::FIRST_ORDER) {
            return [true, null];
        }

        // Vendor-specific coupon
        if ($this->apply_on === CouponApplyOn::VENDOR && $this->applicable_id && $this->applicable_type === User::class) {
            $hasVendorItems = $cartItems->contains('vendor_id', $this->applicable_id);
            if (!$hasVendorItems) {
                return [false, trans('This coupon is only valid for products from :vendor', [
                    'vendor' => $this->applicable?->profile?->name ?? 'specific vendor'
                ])];
            }
            
            // Check if ALL items are from this vendor
            $allFromVendor = $cartItems->every(fn($item) => $item->vendor_id == $this->applicable_id);
            if (!$allFromVendor) {
                return [false, trans('This coupon requires all cart items to be from :vendor', [
                    'vendor' => $this->applicable?->profile?->name ?? 'specific vendor'
                ])];
            }
            
            return [true, null];
        }

        // Category-specific coupon
        if ($this->apply_on === CouponApplyOn::CATEGORY && $this->applicable_id && $this->applicable_type === Category::class) {
            $hasCategoryItems = $cartItems->contains(function ($item) {
                return $item->product->category_id == $this->applicable_id;
            });
            
            if (!$hasCategoryItems) {
                return [false, trans('This coupon is only valid for products from :category category', [
                    'category' => $this->applicable?->name ?? 'specific category'
                ])];
            }
            
            // Check if ALL items are from this category
            $allFromCategory = $cartItems->every(function ($item) {
                return $item->product->category_id == $this->applicable_id;
            });
            
            if (!$allFromCategory) {
                return [false, trans('This coupon requires all cart items to be from :category category', [
                    'category' => $this->applicable?->name ?? 'specific category'
                ])];
            }
            
            return [true, null];
        }

        // Brand-specific coupon
        if ($this->apply_on === CouponApplyOn::BRAND && $this->applicable_id && $this->applicable_type === Brand::class) {
            $hasBrandItems = $cartItems->contains(function ($item) {
                return $item->product->brand_id == $this->applicable_id;
            });
            
            if (!$hasBrandItems) {
                return [false, trans('This coupon is only valid for products from :brand brand', [
                    'brand' => $this->applicable?->name ?? 'specific brand'
                ])];
            }
            
            // Check if ALL items are from this brand
            $allFromBrand = $cartItems->every(function ($item) {
                return $item->product->brand_id == $this->applicable_id;
            });
            
            if (!$allFromBrand) {
                return [false, trans('This coupon requires all cart items to be from :brand brand', [
                    'brand' => $this->applicable?->name ?? 'specific brand'
                ])];
            }
            
            return [true, null];
        }

        return [false, trans('Invalid coupon configuration')];
    }

    public function couponUsed(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'coupon_users', 'coupon_id', 'user_id');
    }

    /**
     * Polymorphic relationship to applicable model (Vendor, Category, Brand)
     */
    public function applicable()
    {
        return $this->morphTo();
    }

    /**
     * Vendor relationship (for backward compatibility and eager loading)
     */
    public function vendor(): ?User
    {
        return $this->applicable_type === User::class ? $this->applicable : null;
    }

    /**
     * Category relationship (for backward compatibility and eager loading)
     */
    public function category(): ?Category
    {
        return $this->applicable_type === Category::class ? $this->applicable : null;
    }

    /**
     * Brand relationship (for backward compatibility and eager loading)
     */
    public function brand(): ?Brand
    {
        return $this->applicable_type === Brand::class ? $this->applicable : null;
    }

    /**
     * Mark coupon as used by a user for a specific payment
     */
    public function markAsUsed(User $user, $modelable = null): void
    {
        $data = [
            'coupon_id' => $this->id,
            'user_id'   => $user->id,
            'modelable_id' => $modelable->id,
            'modelable_type' => $modelable::class,
        ];

        DB::table('coupon_users')->insert(array_merge($data, [
            'created_at' => now(),
            'updated_at' => now(),
        ]));
    }

    /**
     * Make the coupon of a failed order usable again
     */
    public static function release(Model $modelable): void
    {
        DB::table('coupon_users')
            ->where('modelable_type', $modelable::class)
            ->where('modelable_id', $modelable->id)
            ->delete();
    }

    /**
     * Get the count of how many times this coupon has been used
     */
    protected function usedCount(): Attribute
    {
        return Attribute::make(
            get: fn() => $this->couponUsed()->count()
        );
    }
}
