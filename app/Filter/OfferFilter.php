<?php

namespace App\Filter;

class OfferFilter extends Filter
{
    protected $var_filters = ['product', 'vendor', 'is_active', 'expired', 'from', 'to', 'keyword'];

    public function product($product)
    {
        return $this->builder->where('model_id', $product)
            ->where('model_type', 'App\Models\Product');
    }

    public function vendor($vendor)
    {
        if (is_array($vendor)) {
            return $this->builder->whereHasMorph('model', ['App\Models\Product'], function ($query) use ($vendor) {
                $query->whereIn('user_id', $vendor);
            });
        }

        return $this->builder->whereHasMorph('model', ['App\Models\Product'], function ($query) use ($vendor) {
            $query->where('user_id', $vendor);
        });
    }

    public function is_active($is_active)
    {
        $isActive = filter_var($is_active, FILTER_VALIDATE_BOOLEAN);
        
        if ($isActive) {
            return $this->builder->where('is_active', true)
                ->where(function ($q) {
                    $q->whereNull('start_at')
                        ->orWhere('start_at', '<=', now());
                })
                ->where(function ($q) {
                    $q->whereNull('end_at')
                        ->orWhere('end_at', '>=', now());
                });
        }

        return $this->builder->where('is_active', false);
    }

    public function expired($expired)
    {
        $isExpired = filter_var($expired, FILTER_VALIDATE_BOOLEAN);
        
        if ($isExpired) {
            return $this->builder->where(function ($q) {
                $q->where('is_active', false)
                    ->orWhere(function ($query) {
                        $query->whereNotNull('end_at')
                            ->where('end_at', '<', now());
                    });
            });
        }

        return $this->builder->where('is_active', true)
            ->where(function ($q) {
                $q->whereNull('end_at')
                    ->orWhere('end_at', '>=', now());
            });
    }

    public function from($from)
    {
        return $this->builder->where(function ($query) use ($from) {
            $query->where('start_at', '>=', $from)
                ->orWhere('end_at', '>=', $from);
        });
    }

    public function to($to)
    {
        return $this->builder->where(function ($query) use ($to) {
            $query->where('start_at', '<=', $to)
                ->orWhere('end_at', '<=', $to);
        });
    }

    public function keyword($keyword)
    {
        return $this->builder->whereHasMorph('model', ['App\Models\Product', 'App\Models\Variant'], function ($query, $type) use ($keyword) {
            if ($type === 'App\Models\Product') {
                // Search in product translations
                $query->whereHas('translations', function ($q) use ($keyword) {
                    $q->where('name', 'like', "%{$keyword}%");
                });
            } elseif ($type === 'App\Models\Variant') {
                // Search in variant's product translations
                $query->whereHas('product.translations', function ($q) use ($keyword) {
                    $q->where('name', 'like', "%{$keyword}%");
                });
            }
        });
    }
}
