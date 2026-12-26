<?php

namespace App\Models;

use App\Enums\BillingType;
use App\Enums\DeliveryType;
use Modules\Media\Traits\MediaTrait;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Astrotomic\Translatable\Translatable;
use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;

class Merchant extends Model implements TranslatableContract
{
    /** @use HasFactory<\Database\Factories\MerchantFactory> */
    use HasFactory, Translatable, MediaTrait;
    protected $guarded = ['id', 'created_at', 'updated_at', 'deleted_at'];
    public $translatedAttributes = ['name', 'description'];

    protected $casts = [
        'delivery_type' => DeliveryType::class,
        'billing_type' => BillingType::class,
        'billing_value' => 'decimal:2',
        'can_change_categories' => 'boolean',
    ];
    protected array $mediaColumns = [
        'logo' => [
            'is_single'  => true,
            'type'       => 'image',
            'option'     => 'logo',
            'default'    => null,
        ],
        'banner' => [
            'is_single'  => true,
            'type'       => 'image',
            'option'     => 'banner',
            'default'    => null,
        ],
        'commercial_register_file' => [
            'is_single'  => true,
            'type'       => 'file',
            'option'     => 'commercial_register_file',
            'default'    => null,
        ],
    ];

    protected $with = [
        'translations',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function categories()
    {
        return $this->belongsToMany(Category::class, 'merchant_categories', 'merchant_id', 'category_id')
            ->where('level', 1); // Only main categories
    }

    public function cities()
    {
        return $this->hasManyThrough(
            City::class,
            MerchantCity::class,
            'user_id',
            'id',
            'user_id',
            'city_id'
        );
    }

    public function deliveryCities()
    {
        return $this->hasMany(MerchantCity::class, 'user_id', 'user_id');
    }
}
