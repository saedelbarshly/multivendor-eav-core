<?php

namespace App\Filter;


class DeferredInvoiceFilter extends Filter
{
    protected $var_filters = ['keyword', 'user','status'];

    public function keyword($keyword)
    {
        return $this->builder->whereRelation('user', 'users.name', 'like', "%{$keyword}%");
    }

    public function user(int $userId)
    {
        return $this->builder->whereRelation('user', 'users.id', $userId);
    }

    public function status($status)
    {
        return $this->builder->where('status', $status);
    }
}
