<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'sku', 'name', 'category', 'brand',
    'price', 'cost', 'stock', 'reorder_level', 'sellable',
    'unit', 'content_amount', 'content_unit', 'description',
])]
class Product extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'cost' => 'decimal:2',
            'stock' => 'decimal:3',
            'reorder_level' => 'decimal:3',
            'sellable' => 'boolean',
            'content_amount' => 'decimal:3',
        ];
    }

    /* ------------------------------------------------------------------ */
    /* Scopes */
    /* ------------------------------------------------------------------ */
    public function scopeSellable($query)
    {
        return $query->where('sellable', true);
    }

    public function scopeLowStock($query)
    {
        return $query->whereColumn('stock', '<=', 'reorder_level')
            ->where('stock', '>', 0);
    }

    public function scopeOutOfStock($query)
    {
        return $query->where('stock', 0);
    }

    public function scopeSearch($query, ?string $term)
    {
        if (! $term) {
            return $query;
        }

        $term = '%'.trim($term).'%';

        return $query->where(function ($q) use ($term) {
            $q->where('name', 'like', $term)
                ->orWhere('sku', 'like', $term)
                ->orWhere('brand', 'like', $term)
                ->orWhere('category', 'like', $term);
        });
    }

    public function movements()
    {
        return $this->hasMany(StockMovement::class)->orderByDesc('created_at');
    }
}
