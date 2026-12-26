<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IncompleteRegistration extends Model
{
    protected $guarded = [];
    protected array $dates = [
        'expires_at',
        'last_updated_at',
    ];

    protected function casts(): array
    {
        return [
            'steps_done' => 'array',
        ];
    }
}
