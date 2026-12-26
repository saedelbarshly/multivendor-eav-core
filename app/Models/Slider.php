<?php

namespace App\Models;

use App\Filter\SliderFilter;
use Modules\Media\Traits\MediaTrait;
use Illuminate\Database\Eloquent\Model;
use Astrotomic\Translatable\Translatable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;

use function Symfony\Component\Clock\now;

class Slider extends Model implements TranslatableContract
{
    use  Translatable, MediaTrait;
    
    protected $guarded = ['id', 'created_at', 'updated_at', 'deleted_at'];
    
    public $translatedAttributes = ['title', 'description'];

    protected array $mediaColumns = [
        'image' => [
            'is_single'  => true,
            'type'       => 'image',
            'option'     => 'image',
            'default'    => null,
        ]
    ];

    protected $with = [
        'translations',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'start_at' => 'datetime',
        'end_at' => 'datetime',
    ];

    // Scopes
    public function scopeActive($query)
    {
        return $query->where('is_active', 1)
            ->where('start_at', '<=', now())
            ->where('end_at', '>=', now());
    }

    public function scopeForVendor($query, $vendorId)
    {
        return $query->where('vendor_id', $vendorId);
    }

    public function scopeForCategory($query, $categoryId)
    {
        return $query->where('category_id', $categoryId);
    }

    public function scopeFilter($query, SliderFilter $filter)
    {
        return $filter->apply($query);
    }

    // Relations
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'vendor_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }
}
