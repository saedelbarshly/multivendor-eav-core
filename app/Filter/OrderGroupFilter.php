<?php

namespace App\Filter;

use App\Enums\OrderStatus;

class OrderGroupFilter extends Filter
{
    protected $var_filters = [
        'keyword',
        'number',
        'status',
        'period',
        'client',
        'from',
        'to',
        'vendor'
    ];

    public function number($number)
    {
        $number = strtoupper($number);

        return $this->builder->where(function ($query) use ($number) {

            // لو المستخدم كتب ORDG (بأي case)
            if (str_starts_with($number, 'ORDG')) {
                $query->whereRaw('UPPER(number) LIKE ?', ["%{$number}%"]);
            } else {
                // لو كتب أي حاجة تانية → قارن بعد ORDG-
                $query->whereRaw(
                    "UPPER(REPLACE(number, 'ORDG-', '')) LIKE ?",
                    ["%{$number}%"]
                );
            }
        });
    }


    public function client($client)
    {
        return $this->builder->where('user_id', $client);
    }

    public function status($status)
    {
        $groups = [
            'active' => [
                OrderStatus::ACCEPTED,
                OrderStatus::PROCESSING,
                OrderStatus::IN_THE_WAY,
            ],
            'cancelled' => [
                OrderStatus::CANCELLED,
            ],

            'completed' => [
                OrderStatus::RECEIVED,
            ],
        ];

        return $this->builder->when(
            isset($groups[$status]),
            fn($q) => $q->whereIn('status', $groups[$status]),
            fn($q) => $q->when($status, fn($q) => $q->where('status', $status))
        );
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

    public function keyword($keyword)
    {
        $upper = strtoupper($keyword);

        return $this->builder->where(function ($q) use ($keyword, $upper) {
            if (str_starts_with($upper, 'ORDG')) {
                $q->whereRaw('UPPER(number) LIKE ?', ["{$upper}%"]);
            } else {
                $q->whereRaw("UPPER(REPLACE(number, 'ORDG-', '')) LIKE ?", ["{$upper}%"]);
            }

            $q->orWhereRelation('client', 'name', 'like', "%{$keyword}%")
              ->orWhereHas('orders.vendor', function ($q) use ($keyword) {
                  $q->where('name', 'like', "%{$keyword}%");
              });
        });
    }

    public function vendor($vendor)
    {
        return $this->builder->whereHas('orders', function ($query) use ($vendor) {
            $query->where('vendor_id', $vendor);
        });
    }
}
