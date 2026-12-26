<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Observers\FeatureObserver;
use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;


class Feature extends Model implements TranslatableContract
{
    use  Translatable, HasFactory;
    protected $guarded = ['id', 'created_at', 'updated_at', 'deleted_at'];
    public $translatedAttributes = ['name'];
    public function scopeActive($query)
    {
        return $query->where('is_active', 1);
    }

    protected $with = ['translations', 'featureValues'];
    public function featureValues(): hasMany
    {
        return $this->hasMany(FeatureValue::class);
    }
}
