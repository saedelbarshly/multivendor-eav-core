<?php

namespace App\Models;

use App\Filter\ActivityFilter;
use Illuminate\Database\Eloquent\Model;

class Activity extends Model
{
    protected $guarded = ['id', 'created_at', 'updated_at', 'deleted_at'];

    protected $casts = [
        'changes' => 'array',
    ];


    public function scopeFilter($query, ActivityFilter $filter)
    {
        return $filter->apply($query);
    }
}
