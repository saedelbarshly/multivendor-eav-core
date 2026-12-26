<?php

namespace App\Filter;

class UserFilter extends Filter
{
    protected $var_filters = [
        'name',
        'keyword',
        'email',
        'user_type',
        'phone',
        'service_type',
        'service',
        'online',
        'company',
        'active',
        'is_active',
        'order',
        'period',
        'status'
    ];

    public function name($name)
    {
        $this->builder->where('name', 'like', "%$name%");
    }

    public function keyword($keyword)
    {
        $escaped = preg_quote($keyword, '/');
        $pattern = '(^|[[:space:]])' . $escaped;

        return $this->builder->where(function ($query) use ($keyword, $pattern) {
            $query->where('name', 'REGEXP', $pattern)
                ->orWhere('email', 'REGEXP', $pattern)
                ->orWhere('phone', 'like', "%$keyword%")
                ->orWhereRelation('clientOrders', 'number', 'like', "%$keyword%")
                ->orWhereRelation('vendorOrders', 'number', 'like', "%$keyword%");
        });
    }

    public function active($active)
    {
        return $this->builder->where('is_active', filter_var($active, FILTER_VALIDATE_BOOLEAN));
    }
    public function is_active($is_active)
    {
        return $this->builder->where('is_active', filter_var($is_active, FILTER_VALIDATE_BOOLEAN));
    }

    public function email($email)
    {
        return $this->builder->where('email', $email);
    }

    public function user_type($user_type)
    {
        return $this->builder->where('user_type', $user_type);
    }

    public function company($company)
    {
        return $this->builder->where('company_id', $company);
    }

    public function online($online)
    {
        return $this->builder->where('online', $online);
    }

    public function service($service)
    {
        return $this->builder->whereHas('classification', function ($q) use ($service) {
            $q->where('driver_service.service_id', $service);
        });
    }

    public function status($status)
    {
        return $this->builder->where('status', $status);
    }
}
