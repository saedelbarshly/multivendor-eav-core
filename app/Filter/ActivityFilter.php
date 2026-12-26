<?php

namespace App\Filter;

class ActivityFilter extends Filter
{
    protected $var_filters = ['model','model_id','user_id','event','date','dashboard','from','to','period'];
    public function model($model)
    {
        return $this->builder->where('model', 'LIKE', "%{$model}%");
    }
    public function model_id($model_id)
    {
        return $this->builder->where('model_id',$model_id);
    }

    public function user_id($user_id)
    {
        return $this->builder->where('user_id',$user_id);
    }

    public function event($event)
    {
        return $this->builder->where('event',$event);
    }
    public function date($date)
    {
        return $this->builder->whereDate('created_at',$date);
    }
    public function dashboard($dashboard)
    {
        return $this->builder->where('dashboard',$dashboard);
    }

    public function period($period)
    {
        $date = getDateRangeFilter($period);
        return $this->builder->whereBetween('created_at', [$date['from'], $date['to']]);
    }

    public function from($from)
    {
        return $this->builder->where('created_at', '>=', $from . ' 00:00:00');
    }

    public function to($to)
    {
        return $this->builder->where('created_at', '<=', $to . ' 23:59:59');
    }
}
