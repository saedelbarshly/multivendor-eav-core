<?php

namespace App\Filter;


class ProductFilter extends Filter
{
    protected $var_filters = ['keyword', 'category', 'sub_category', 'brand', 'vendor', 'min_price', 'max_price', 'rate', 'product_type'];

    public function keyword($keyword)
    {
        return $this->builder->whereTranslationLike('name', "%{$keyword}%");
    }

    public function category($category)
    {
        if (is_array($category)) {
            return $this->builder->whereIn('category_id', $category);
        }

        return $this->builder->where('category_id', $category);
    }
    public function sub_category($sub_category)
    {
        if (is_array($sub_category)) {
            return $this->builder->whereIn('sub_category_id', $sub_category);
        }
        return $this->builder->where('sub_category_id', $sub_category);
    }

    public function brand($brand)
    {
        if (is_array($brand)) {
            return $this->builder->whereIn('brand_id', $brand);
        }
        return $this->builder->where('brand_id', $brand);
    }

    public function vendor($vendor)
    {
        if (is_array($vendor)) {
            return $this->builder->whereIn('user_id', $vendor);
        }
        return $this->builder->where('user_id', $vendor);
    }

    public function min_price($min_price)
    {
        $max_price = $this->request->input('filters.max_price');

        return $this->builder->where(function ($query) use ($min_price, $max_price) {
            $query->whereHas('prices', function ($q) use ($min_price, $max_price) {
                $q->active()->where('price', '>=', $min_price);
                if ($max_price !== null && $max_price !== '') {
                    $q->where('price', '<=', $max_price);
                }
            })->orWhereHas('variants', function ($q) use ($min_price, $max_price) {
                $q->active()->whereHas('prices', function ($q) use ($min_price, $max_price) {
                    $q->active()->where('price', '>=', $min_price);
                    if ($max_price !== null && $max_price !== '') {
                        $q->where('price', '<=', $max_price);
                    }
                });
            });
        });
    }

    public function max_price($max_price)
    {
        // If min_price is also present, the range was already fully applied there.
        $min_price = $this->request->input('filters.min_price');
        if ($min_price !== null && $min_price !== '') {
            return $this->builder;
        }

        return $this->builder->where(function ($query) use ($max_price) {
            $query->whereHas('prices', function ($q) use ($max_price) {
                $q->active()->where('price', '<=', $max_price);
            })->orWhereHas('variants', function ($q) use ($max_price) {
                $q->active()->whereHas('prices', function ($q) use ($max_price) {
                    $q->active()->where('price', '<=', $max_price);
                });
            });
        });
    }

    public function rate($rate)
    {
        $min = (float) $rate;
        $max = (float) 5;

        return $this->builder->whereRaw('(
            SELECT AVG(rating)
            FROM rates
            WHERE rates.rateable_type = ?
            AND rates.rateable_id = products.id
            AND rates.is_published = 1
        ) BETWEEN ? AND ?', ['App\\Models\\Product', $min, $max]);
    }

    public function product_type($product_type)
    {
        return $this->builder->where('product_type', $product_type);
    }
}
