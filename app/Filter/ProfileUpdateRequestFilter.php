<?php

namespace App\Filter;

class ProfileUpdateRequestFilter extends Filter
{
    protected array $filters = [
        'status',
        'vendor_id',
        'search',
    ];

    protected function status($value)
    {
        return $this->builder->where('status', $value);
    }

    protected function vendor_id($value)
    {
        return $this->builder->where('vendor_id', $value);
    }

    protected function search($value)
    {
        return $this->builder->whereHas('vendor', function ($query) use ($value) {
            $query->where('name', 'like', "%{$value}%")
                  ->orWhere('email', 'like', "%{$value}%");
        });
    }
}
