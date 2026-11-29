<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InventoryBatch extends Model
{
    protected $fillable = [
        'inventory_id',
        'quantity',
        'available_quantity',
        'unit_purchase_price',
        'mrp',
        'discount_on_purchase',
        'batch_number',
        'mfg_date',
        'expiry_date',
        'status',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'available_quantity' => 'integer',
        'unit_purchase_price' => 'decimal:2',
        'mrp' => 'decimal:2',
        'discount_on_purchase' => 'decimal:2',
        'mfg_date' => 'date',
        'expiry_date' => 'date',
    ];

    /**
     * @return BelongsTo<Inventory, $this>
     */
    public function inventory(): BelongsTo
    {
        return $this->belongsTo(Inventory::class);
    }

    /**
     * @return HasMany<InventoryLog, $this>
     */
    public function logs(): HasMany
    {
        return $this->hasMany(InventoryLog::class);
    }

    /**
     * @param  Builder<InventoryBatch>  $query
     * @return Builder<InventoryBatch>
     */
    public function scopeAvailable(Builder $query): Builder
    {
        return $query->where('available_quantity', '>', 0);
    }

    /**
     * @param  Builder<InventoryBatch>  $query
     * @return Builder<InventoryBatch>
     */
    public function scopeNotExpired(Builder $query): Builder
    {
        return $query->where(function ($query) {
            $query->whereNull('expiry_date')
                ->orWhere('expiry_date', '>=', now()->toDateString());
        });
    }
}
