<?php

namespace App\Models;

use App\Enums\DeferredInvoiceStatus;
use App\Filter\DeferredInvoiceFilter;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Media\Traits\MediaTrait;

class DeferredInvoice extends Model
{
    use HasFactory, MediaTrait;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<string>
     */
    protected $guarded = ['id', 'created_at', 'updated_at', 'deleted_at'];

    /**
     * The attributes that should be hidden.
     *
     * @var array<string>
     */
    protected $hidden = ['rejection_note'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => DeferredInvoiceStatus::class,
            'total_amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'remaining_amount' => 'decimal:2',
            'due_date' => 'date',
            'paid_at' => 'date',
        ];
    }
    
    protected array $mediaColumns = [
        'identity' => [
            'is_single'  => true,
            'type'       => 'image',
            'option'     => 'identity',
            'default'    => null,
        ]
    ];

    /**
     * Scope to filter pending invoices
     */
    public function scopePending($query)
    {
        return $query->where('status', DeferredInvoiceStatus::PENDING);
    }

    /**
     * Scope to filter accepted invoices
     */
    public function scopeAccepted($query)
    {
        return $query->where('status', DeferredInvoiceStatus::ACCEPTED);
    }

    /**
     * Scope to filter rejected invoices
     */
    public function scopeRejected($query)
    {
        return $query->where('status', DeferredInvoiceStatus::REJECTED);
    }

    /**
     * Get the user that owns the invoice
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the client credits associated with this invoice
     */
    public function clientCredits(): HasMany
    {
        return $this->hasMany(ClientCredit::class);
    }

    public function scopeFilter($query, DeferredInvoiceFilter $filter)
    {
        return $filter->apply($query);
    }
}
