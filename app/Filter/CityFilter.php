<?php

namespace App\Filter;


class CityFilter extends Filter
{
    protected $var_filters = ['keyword','country'];

    public function keyword($keyword)
    {
        return $this->builder->whereTranslationLike('name', "{$keyword}%");
    }
    
    public function country($country)
    {
        return $this->builder->where('country_id', $country);
    }

}
