<?php

namespace App\Filter;

use App\Enums\ReturnStatus;

class ReturnOrderFilter extends Filter
{
    protected $var_filters = [
        'keyword',
        'number',
        'status',
        'type',
        'period',
        'client',
        'from',
        'to'
    ];

    public function number(string $number)
    {
        $number = strtoupper(trim($number));
        $cleanNumber = str_replace(['RET-', 'EXC-'], '', $number);
        return $this->builder->where(function ($query) use ($number, $cleanNumber) {
            $query->whereRaw('UPPER(number) LIKE ?', ["%{$number}%"]);
            $query->orWhereRaw(
                "UPPER(
                REPLACE(
                    REPLACE(number, 'RET-', ''),
                    'EXC-', ''
                )
            ) LIKE ?",
                ["%{$cleanNumber}%"]
            );
        });
    }



    public function type($type)
    {
        return $this->builder->where('type', $type);
    }

    public function client($client)
    {
        return $this->builder->where('user_id', $client);
    }

    public function status($status)
    {
        $groups = [
            'active' => [
                ReturnStatus::PENDING,
                ReturnStatus::APPROVED,
                ReturnStatus::PICKED,
            ],
            'cancelled' => [
                ReturnStatus::REJECTED,
            ],

            'completed' => [
                ReturnStatus::DELIVERED,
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
            $q->where('number', 'like', "%{$keyword}%")
                ->orWhereRelation('client', 'name', 'like', "%{$keyword}%");
        });
    }
}
