<?php

namespace App\Filter;


class CategoryFilter extends Filter
{
    protected $var_filters = ['keyword', 'level', 'parent', 'user'];

    public function keyword($keyword)
    {
        return $this->builder->whereTranslationLike('name', "{$keyword}%");
    }

    public function level($level)
    {
        return $this->builder->where('level', $level);
    }

    public function parent($parent)
    {
        return $this->builder->where('parent_id', $parent);
    }

    public function user(int $userId)
    {
        return $this->builder->whereRelation('users', 'users.id', $userId);
    }
}
