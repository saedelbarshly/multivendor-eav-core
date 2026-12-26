<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class CreditTransaction extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<string>
     */
    protected $guarded = ['id', 'created_at', 'updated_at'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'credit_before' => 'decimal:2',
            'credit_after' => 'decimal:2',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * Scope to filter by transaction type
     */
    public function scopeOfType($query, string $type)
    {
        return $query->where('type', $type);
    }

    /**
     * Scope to filter debit transactions
     */
    public function scopeDebit($query)
    {
        return $query->where('type', 'debit');
    }

    /**
     * Scope to filter credit transactions
     */
    public function scopeCredit($query)
    {
        return $query->where('type', 'credit');
    }

    /**
     * Scope to filter completed transactions
     */
    public function scopeCompleted($query)
    {
        return $query->where('status', 'completed');
    }

    /**
     * Get the client credit that owns the transaction
     */
    public function clientCredit(): BelongsTo
    {
        return $this->belongsTo(ClientCredit::class);
    }

    /**
     * Get the user that owns the transaction
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the parent transactionable model (Order, Payment, etc.)
     */
    public function transactionable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Get the deferred invoice associated with the transaction
     */
    public function deferredInvoice(): BelongsTo
    {
        return $this->belongsTo(DeferredInvoice::class);
    }

    /**
     * Get the transaction that reversed this transaction
     */
    public function reversedByTransaction(): BelongsTo
    {
        return $this->belongsTo(CreditTransaction::class, 'reversed_by');
    }

    /**
     * Get transactions that were reversed by this transaction
     */
    public function reversedTransactions(): HasMany
    {
        return $this->hasMany(CreditTransaction::class, 'reversed_by');
    }
}
