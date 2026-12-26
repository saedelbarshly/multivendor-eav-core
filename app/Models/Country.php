<?php

namespace App\Models;

use App\Filter\CountryFilter;
use Illuminate\Database\Eloquent\Model;
use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use Modules\Media\Traits\MediaTrait;

class Country extends Model implements TranslatableContract
{
    use  Translatable, MediaTrait;
    protected $guarded = ['id', 'created_at', 'updated_at', 'deleted_at'];
    public $translatedAttributes = ['name'];


    protected array $mediaColumns = [
        'flag' => [
            'is_single'  => true,
            'type'       => 'image',
            'option'     => 'flag',
            'default'    => null,
        ]
    ];

    protected $with = [
        'translations',
        'media'
    ];

    public function scopeActive($query){
        return $query->where('is_active', 1);
    }

    public function scopeFilter($query, CountryFilter $filter)
    {
        return $filter->apply($query);
    }

}
