<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class VariantFeature extends Model
{
    use HasFactory;

    protected $guarded = ['id', 'created_at', 'updated_at', 'deleted_at'];

    protected $with = [
        'feature',
        'featureValue',
    ];

    public function variant()
    {
        return $this->belongsTo(Variant::class);
    }

    public function feature()
    {
        return $this->belongsTo(Feature::class);
    }

    public function featureValue()
    {
        return $this->belongsTo(FeatureValue::class);
    }
}
