<?php

namespace App\Models;

use App\Filter\WalletFilter;
use Illuminate\Database\Eloquent\Model;

class Wallet extends Model
{
    protected $guarded = ['id', 'created_at', 'updated_at', 'deleted_at'];

    public function scopeFilter($query, WalletFilter $filter)
    {
        return $filter->apply($query);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function transactions()
    {
        return $this->hasMany(WalletTransaction::class);
    }
}
