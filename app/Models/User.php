<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;

use App\Models\Role;
use App\Models\Device;
use App\Enums\UserType;
use App\Enums\OrderStatus;
use App\Enums\UserStatus;
use App\Models\Category;
use App\Models\Location;
use App\Filter\UserFilter;
use Modules\Media\Traits\MediaTrait;
use Tymon\JWTAuth\Contracts\JWTSubject;
use Illuminate\Notifications\Notifiable;
use App\Models\AuthenticationVerification;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class User extends Authenticatable implements JWTSubject
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable, MediaTrait;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $guarded = ['id', 'created_at', 'updated_at', 'deleted_at'];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at'     => 'datetime',
            'reset_code_expires_at' => 'datetime',
            'phone_verified_at'     => 'datetime',
            'password'              => 'hashed',
            'is_notify'             => 'boolean',
            'is_banned'             => 'boolean',
            'is_active'             => 'boolean',
            'is_super'              => 'boolean',
            'user_type'             => UserType::class,
            'status'                => UserStatus::class,
        ];
    }

    public static $ADMINS = ['admin' => 'Admin'];

    protected array $mediaColumns = [
        'avatar' => [
            'is_single'  => true,
            'type'       => 'image',
            'option'     => 'avatar',
        ]
    ];

    public function mediaOwnerId(): ?int
    {
        return $this->id;
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function __construct(array $attributes = [])
    {
        $this->mediaColumns['avatar']['default'] = asset('assets/images/default/avatar.jpg');
        parent::__construct($attributes);
    }


    public static function getUserOrGuest()
    {
        $guestToken = request()->header('Agent-Token');

        if (auth('api')->check()) {
            return auth('api')->user();
        }

        if ($guestToken) {
            return Guest::firstOrCreate(
                ['token' => $guestToken],
                ['token' => $guestToken]
            );
        }

        throw new HttpResponseException(response()->json([
            'status' => 'fail',
            'message' => trans('Unauthorized guest token'),
            'data' => [],
        ], 422));
    }

    // attributes

    protected function country(): Attribute
    {
        return Attribute::make(
            get: fn($value) => Country::wherePhoneCode($this->phone_code)->first(),
        );
    }

    protected function permissions(): Attribute
    {
        return Attribute::make(
            get: function () {
                $role = $this->role;

                if (!$role) {
                    return [];
                }

                $permissions = $role->permissions()->pluck('back_route_name')->toArray();
                return $this->getPermissions($permissions);
            }
        );
    }


    protected function avgRate(): Attribute
    {
        return Attribute::make(
            get: fn() => round($this->ratings()->published()->avg('rating'), 1)
        );
    }

    protected function isHasLocation(): Attribute
    {
        return Attribute::make(
            get: fn() => $this->locations()->exists()
        );
    }

    protected function isHasBank(): Attribute
    {
        return Attribute::make(
            get: fn() => $this->banks()->exists()
        );
    }

    protected function isHasCategory(): Attribute
    {
        return Attribute::make(
            get: fn() => $this->specialties()->exists()
        );
    }

    protected function hasChosenDeliveryType(): Attribute
    {
        return Attribute::make(
            get: fn() => $this->merchant && $this->merchant->delivery_type !== null
        );
    }

    protected function hasChosenBillingType(): Attribute
    {
        return Attribute::make(
            get: fn() => $this->merchant && $this->merchant->billing_type !== null
        );
    }

    protected function hasCompletedOnboarding(): Attribute
    {
        return Attribute::make(
            get: fn() => $this->user_type !== UserType::VENDOR || (
                $this->is_has_location &&
                $this->is_has_category &&
                $this->has_chosen_delivery_type &&
                $this->has_chosen_billing_type
            )
        );
    }

    protected function canUseDeferredInvoice(): Attribute
    {
        return Attribute::make(
            get: fn() => $this->deferredInvoices()
                ->where('status', \App\Enums\DeferredInvoiceStatus::ACCEPTED)
                ->exists()
        );
    }
    


    // scopes
    public function scopeFilter($query, UserFilter $filter)
    {
        return $filter->apply($query);
    }
    // relations
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    public function authenticationVerifications(): HasMany
    {
        return $this->hasMany(AuthenticationVerification::class);
    }

    public function devices(): HasMany
    {
        return $this->hasMany(Device::class);
    }

    public function locations(): HasMany
    {
        return $this->hasMany(Location::class);
    }



    public function location(): HasOne
    {
        return $this->hasOne(Location::class);
    }

    public function specialties(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'specialties');
    }

    public function shipping(): HasMany
    {
        return $this->hasMany(MerchantCity::class, 'user_id');
    }

    public function merchant(): HasOne
    {
        return $this->hasOne(Merchant::class, 'user_id');
    }

    public function driver(): HasOne
    {
        return $this->hasOne(Driver::class, 'user_id');
    }


    public function ratings()
    {
        return $this->morphMany(Rate::class, 'rateable');
    }

    public function favorites(): HasMany
    {
        return $this->hasMany(Favorite::class, 'user_id');
    }

    public function favoriteProducts()
    {
        return $this->morphedByMany(
            Product::class,
            'favoritable',
            'favorites'
        );
    }

    public function clientOrders()
    {
        return $this->hasMany(OrderGroup::class, 'client_id');
    }

    /** The cash that a driver holds */
    public function cashMovements(): HasMany
    {
        return $this->hasMany(DriverCashMovement::class, 'driver_id');
    }

    /** An order whose payment failed does not count as a first order */
    public function hasPlacedOrder(): bool
    {
        return $this->clientOrders()->whereNot('status', OrderStatus::FAILED)->exists();
    }

    public function vendorOrders()
    {
        return $this->hasMany(Order::class, 'vendor_id');
    }

    public function driverOrders()
    {
        return $this->hasMany(OrderGroup::class, 'driver_id');
    }

    public function sliders(): HasMany
    {
        return $this->hasMany(Slider::class, 'vendor_id');
    }

    public function search(): HasMany
    {
        return $this->hasMany(Search::class);
    }

    public function cart(): HasOne
    {
        return $this->hasOne(Cart::class, 'user_id');
    }

    public function items(): HasManyThrough
    {
        return $this->hasManyThrough(CartItem::class, Cart::class, 'user_id', 'cart_id');
    }

    public function wallet(): HasOne
    {
        return $this->hasOne(Wallet::class, 'user_id');
    }

    public function clientCredit(): HasOne
    {
        return $this->hasOne(ClientCredit::class, 'user_id');
    }

    public function deferredInvoices(): HasMany
    {
        return $this->hasMany(DeferredInvoice::class, 'user_id');
    }

    public function creditTransactions(): HasMany
    {
        return $this->hasMany(CreditTransaction::class, 'user_id');
    }

    public function profile(): HasOne
    {
        // Profile is an alias for merchant relationship
        return $this->merchant();
    }

    public function subscription(): HasOne
    {
        return $this->hasOne(Subscription::class, 'user_id');
    }

    public function banks(): HasMany
    {
        return $this->hasMany(Bank::class, 'user_id');
    }

    public function defaultBank(): HasOne
    {
        return $this->hasOne(Bank::class, 'user_id')->where('is_default', true);
    }

    public function withdrawalRequests(): HasMany
    {
        return $this->hasMany(WithdrawalRequest::class, 'user_id');
    }

    public function getPermissions($permissions)
    {
        $groupedPermissions = [];

        foreach ($permissions as $permission) {
            // Skip empty permissions
            if (empty($permission)) continue;

            // Check if permission contains a dot
            if (strpos($permission, '.') === false) {
                // Permission without action, add to 'other' or skip
                continue;
            }

            // Split the permission into resource and action
            $parts = explode('.', $permission, 2);
            $resource = $parts[0];
            $action = $parts[1] ?? null;

            if (!$action) continue;

            // Group by resource
            if (!isset($groupedPermissions[$resource])) {
                $groupedPermissions[$resource] = [];
            }
            $groupedPermissions[$resource][] = $action;
        }

        return $groupedPermissions;
    }
    // funcations
    public function isBanned(): bool
    {
        if (!$this->is_banned) {
            return false;
        }

        if ($this->banned_until && $this->banned_until->isPast()) {
            $this->update(['is_banned' => false, 'banned_until' => null, 'ban_reason' => null]);
            return false;
        }

        return true;
    }


    public function routeNotificationForFcm(): array
    {

        // return $this->devices->where('status', true)->whereNotNull('device_token')->pluck('device_token', 'device_type')->toArray();
        return $this->devices
            ->where('status', true)
            ->whereNotNull('device_token')
            ->groupBy('device_type')
            ->map(fn($devices) => $devices->pluck('device_token')->values()->toArray())
            ->toArray();
    }
    /**
     * Get the identifier that will be stored in the subject claim of the JWT.
     *
     * @return mixed
     */
    public function getJWTIdentifier()
    {
        return $this->getKey();
    }

    /**
     * Return a key value array, containing any custom claims to be added to the JWT.
     *
     * @return array
     */
    public function getJWTCustomClaims()
    {
        return [
            'last_login_at' => now(),
            'timezone'      => config('app.timezone')
        ];
    }
}
