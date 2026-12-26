<?php

namespace App\Filter;

use Illuminate\Support\Carbon;

class SubscriptionFilter extends Filter
{
    protected $var_filters = ['keyword', 'status', 'start', 'end'];

    public function keyword($keyword)
    {
        return $this->builder->whereRelation('user', 'users.name', 'LIKE', "{$keyword}%");
    }

    public function status($status)
    {
        return $this->builder->where('status', $status);
    }

    public function start($start)
    {
        return $this->builder->where('start_at', '>=', Carbon::parse($start)->startOfDay());
    }

    public function end($end)
    {
        return $this->builder->where('end_at', '<=', Carbon::parse($end)->endOfDay());
    }
}
