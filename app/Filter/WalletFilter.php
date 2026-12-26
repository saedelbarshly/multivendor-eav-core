<?php

namespace App\Filter;

use Illuminate\Support\Carbon;

class WalletFilter extends Filter
{
    protected $var_filters = ['keyword','type','user','status','period','from','to'];

    public function keyword($keyword)
    {
        return $this->builder->whereRelation('user', 'users.name', 'LIKE', "{$keyword}%");
    }

    public function type($type)
    {
        return $this->builder->whereRelation('user', 'users.user_type', $type);
    }

    public function user($user)
    {
        return $this->builder->where('user_id', $user);
    }

    public function period($period)
    {
        $date = getDateRangeFilter($period);
        return $this->builder->whereBetween('created_at', [$date['from'], $date['to']]);
    }

    public function from($from)
    {
        return $this->builder->where('created_at', '>=', Carbon::parse($from)->startOfDay());
    }

    public function to($to)
    {
        return $this->builder->where('created_at', '<=', Carbon::parse($to)->endOfDay());
    }

}
