<?php

namespace App\Filter;

class ContactFilter extends Filter
{
    protected $var_filters = ['type', 'ticket_type', 'ticket_number', 'subject', 'name', 'email', 'read', 'status', 'priority', 'archived'];

    public function type($type)
    {
        return $this->builder->where('type', $type);
    }
    public function ticket_type($ticket_type)
    {
        return $this->builder->where('ticket_type', $ticket_type);
    }
    public function ticket_number($ticket_number)
    {
        return $this->builder->where('ticket_number', 'like', "{$ticket_number}%");
    }

    public function name($name)
    {
        return $this->builder->where('name', 'like', "{$name}%");
    }

    public function email($email)
    {
        return $this->builder->where('email', 'like', "{$email}%");
    }

    public function read($read)
    {
        $read = filter_var($read, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        return match ($read) {
            true  => $this->builder->whereNotNull('read_at'),
            false => $this->builder->whereNull('read_at'),
            default => $this->builder,
        };
    }

    public function status($status)
    {
        return $this->builder->where('status', $status);
    }

    public function priority($priority)
    {
        return $this->builder->where('priority', $priority);
    }

    public function archived($archived)
    {
        $archived = filter_var($archived, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        return match ($archived) {
            true  => $this->builder->onlyTrashed(),
            false => $this->builder->whereNull('deleted_at'),
            default => $this->builder,
        };
    }
}
