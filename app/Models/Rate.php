<?php

namespace App\Models;

use App\Casts\ModelCast;
use App\Filter\RateFilter;
use App\Traits\RelationResolver;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\BelongsTo;


class Rate extends Model
{
    use RelationResolver;
    protected $guarded = ['id', 'created_at', 'updated_at'];
    protected $casts = [
        'user_data'  => ModelCast::class . ':' . \App\Models\User::class,
        'is_published' => 'boolean',
    ];

    protected array $resolvedRelations = [
        'user'        => 'user_data',
    ];

    public function scopePublished($query)
    {
        return $query
            ->where('is_published', true)
            ->orderByDesc('rating');
    }

    public function scopeFilter($query, RateFilter $filter)
    {
        return $filter->apply($query);
    }

    public function rateable(): MorphTo
    {
        return $this->morphTo();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function orderGroup(): BelongsTo
    {
        return $this->belongsTo(OrderGroup::class);
    }
}
