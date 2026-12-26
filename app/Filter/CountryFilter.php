<?php

namespace App\Filter;


class CountryFilter extends Filter
{
    protected $var_filters = ['keyword'];

    public function keyword($keyword)
    {
        return $this->builder->whereTranslationLike('name', "{$keyword}%");
    }

}
