<?php

namespace App\Filter;

class SliderFilter extends Filter
{
    protected $var_filters = ['keyword', 'vendor', 'category', 'is_active', 'type', 'start_date', 'end_date'];

    public function keyword($keyword)
    {
        return $this->builder->whereTranslationLike('title', "%{$keyword}%")
            ->orWhereTranslationLike('description', "%{$keyword}%");
    }

    public function vendor($vendor)
    {
        if (is_array($vendor)) {
            return $this->builder->whereIn('vendor_id', $vendor);
        }
        return $this->builder->where('vendor_id', $vendor);
    }

    public function category($category)
    {
        if (is_array($category)) {
            return $this->builder->whereIn('category_id', $category);
        }
        return $this->builder->where('category_id', $category);
    }

    public function is_active($is_active)
    {
        return $this->builder->where('is_active', $is_active);
    }

    public function type($type)
    {
        return $this->builder->where('type', $type);
    }

    public function start_date($start_date)
    {
        return $this->builder->whereDate('start_at', '>=', $start_date);
    }

    public function end_date($end_date)
    {
        return $this->builder->whereDate('end_at', '<=', $end_date);
    }
}
