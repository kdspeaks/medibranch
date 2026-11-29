<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Purchase extends Model
{
    use BelongsToBranch;
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'branch_id',
        'supplier_id',
        'invoice_number',
        'purchase_date',
        'total_amount',
        'status',
        'notes',
        'ref_code_prefix',
        'ref_code_count',
        'total_mrp',
        'total_discount',
    ];

    protected function casts(): array
    {
        return [
            'purchase_date' => 'date',
            'total_amount' => 'decimal:2',
            'total_mrp' => 'decimal:2',
            'total_discount' => 'decimal:2',
        ];
    }

    /**
     * Next reference number. `ref_code_count` is a string column, so it is cast to a
     * number (a plain MAX compares text, ranking '9' above '10'). Soft-deleted
     * purchases are included so numbers are never reused.
     */
    public static function nextRefCodeCount(): int
    {
        $highest = static::withTrashed()
            ->selectRaw('MAX(CAST(ref_code_count AS UNSIGNED)) as highest')
            ->value('highest');

        return (int) $highest + 1;
    }

    public function scopeForBranch($query, int $branchId): mixed
    {
        return $query->where('branch_id', $branchId);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseItem::class);
    }
}
