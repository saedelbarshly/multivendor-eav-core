<?php

namespace App\Filter;

use App\Enums\OrderStatus;


class OrderFilter extends Filter
{
    protected $var_filters = [
        'keyword',
        'number',
        'status',
        'period',
        'vendor',
        'from',
        'to'
    ];

    public function number($number)
    {
        $number = strtoupper($number);
        return $this->builder->where(function ($query) use ($number) {
            if (str_starts_with($number, 'ORDG')) {
                $query->whereRaw('UPPER(number) LIKE ?', ["%{$number}%"]);
            } else {
                $query->whereRaw(
                    "UPPER(REPLACE(number, 'ORDG-', '')) LIKE ?",
                    ["%{$number}%"]
                );
            }
        });
    }


    public function vendor($vendor)
    {
        return $this->builder->where('vendor_id', $vendor);
    }

    public function status($status)
    {
        $groups = [
            'active' => [
                OrderStatus::PENDING,
                OrderStatus::PROCESSING,
            ],
            'cancelled' => [
                OrderStatus::CANCELLED,
            ],

            'completed' => [
                OrderStatus::COMPLETED,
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
        return $this->builder->where(function ($q) use ($keyword) {
            $q->where('number', 'like', "{$keyword}%")
                ->orWhereRelation('orderGroup.client', 'name', 'like', "%{$keyword}%");
        });
    }
}
