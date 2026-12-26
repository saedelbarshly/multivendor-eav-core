<?php

namespace App\Filter;

use App\Models\User;
use App\Models\Product;

class RateFilter extends Filter
{
    protected $var_filters = ['type', 'rateable_id', 'rating', 'user', 'published'];

    /**
     * Map of friendly type names to model classes
     */
    protected $rateableTypes = [
        'product' => Product::class,
        'vendor'  => User::class,
    ];

    public function type($type)
    {
        $rateableType = $this->rateableTypes[$type] ?? $type;

        return $this->builder->where('rateable_type', $rateableType);
    }

    public function rateable_id($rateable_id)
    {
        return $this->builder->where('rateable_id', $rateable_id);
    }

    public function rating($rating)
    {
        return $this->builder->where('rating', $rating);
    }

    public function user($user)
    {
        return $this->builder->where('user_id', $user);
    }

    public function published($published)
    {
        $isPublished = filter_var($published, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        return match ($isPublished) {
            true  => $this->builder->where('is_published', true),
            false => $this->builder->where('is_published', false),
            default => $this->builder,
        };
    }
}
