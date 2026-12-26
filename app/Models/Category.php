<?php

namespace App\Models;

use App\Filter\CategoryFilter;
use Modules\Media\Traits\MediaTrait;
use Illuminate\Database\Eloquent\Model;
use Astrotomic\Translatable\Translatable;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model implements TranslatableContract
{
    use Translatable,MediaTrait;
    protected $guarded   = ['id', 'deleted_at','created_at', 'updated_at'];
    protected $casts = [
        'is_active' => 'boolean',
    ];
    public $translatedAttributes = ['name'];

     protected array $mediaColumns = [
        'image' => [
            'is_single'  => true,
            'type'       => 'image',
            'option'     => 'image',
            'default'    => null,
        ]
    ];

    protected $with = [
        'translations'
    ];

    protected static function booted(): void
    {
        // When a category is updated
        static::updating(function (Category $category) {
            // Check if parent_id has changed
            if ($category->isDirty('parent_id')) {
                $oldParentId = $category->getOriginal('parent_id');
                $newParentId = $category->parent_id;
                
                // Update all products that have this category as sub_category_id
                // Set their category_id to the new parent_id
                if ($newParentId) {
                    Product::where('sub_category_id', $category->id)
                        ->update(['category_id' => $newParentId]);
                }
            }
        });
    }

    // scopes
    public function scopeActive($query){
        return $query->where('is_active', 1);
    }

    public function scopeParent($query){
        return $query->where('is_active', 1)->where('level', 1);
    }

    public function scopeChild($query){
        return $query->where('is_active', 1)->where('level', 2);
    }


    public function scopeFilter($query, CategoryFilter $filter)
    {
        return $filter->apply($query);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'specialties');
    }

    public function products(): HasMany {
        return $this->hasMany(Product::class, 'category_id');
    }

    public function subProducts(): HasMany {
        return $this->hasMany(Product::class, 'sub_category_id');
    }

    /**
     * Parent category relationship (self-referencing)
     */
    public function parentCategory()
    {
        return $this->belongsTo(Category::class, 'parent_id');
    }

    /**
     * Children categories relationship (self-referencing)
     */
    public function children(): HasMany
    {
        return $this->hasMany(Category::class, 'parent_id');
    }

    public function sliders(): HasMany
    {
        return $this->hasMany(Slider::class, 'category_id');
    }
}
