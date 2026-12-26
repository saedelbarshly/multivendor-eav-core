<?php

namespace App\Models;

use App\Services\Sluggable;
use Illuminate\Database\Eloquent\Model;


class FeatureValueTranslation extends Model
{
    public $timestamps = false;
    protected $guarded = ['id', 'created_at', 'updated_at', 'deleted_at'];
}
