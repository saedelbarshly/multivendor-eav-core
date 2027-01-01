<?php

namespace App\Models;

use App\Enums\DriverCashType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DriverCashMovement extends Model
{
    protected $guarded = ['id', 'created_at', 'updated_at'];

    protected $casts = [
        'type'   => DriverCashType::class,
        'amount' => 'decimal:2',
    ];

    public function driver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'driver_id');
    }

    public function orderGroup(): BelongsTo
    {
        return $this->belongsTo(OrderGroup::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /** What was collected minus what was handed over, as the column "balance" */
    public function scopeSelectBalance($query)
    {
        return $query->selectRaw(
            'coalesce(sum(case when type = ? then amount else -amount end), 0) as balance',
            [DriverCashType::COLLECTED->value]
        );
    }
}
