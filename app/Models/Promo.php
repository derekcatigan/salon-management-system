<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

#[Fillable([
    'code', 'title', 'description', 'type', 'value', 'min_amount',
    'max_discount', 'applies_to', 'starts_at', 'ends_at',
    'is_active', 'usage_limit', 'used_count', 'created_by',
])]
class Promo extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return [
            'value' => 'decimal:2',
            'min_amount' => 'decimal:2',
            'max_discount' => 'decimal:2',
            'starts_at' => 'date:Y-m-d',
            'ends_at' => 'date:Y-m-d',
            'is_active' => 'boolean',
            'usage_limit' => 'integer',
            'used_count' => 'integer',
        ];
    }

    public function targets()
    {
        return $this->hasMany(PromoTarget::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeActive($query)
    {
        $today = Carbon::today()->toDateString();

        return $query->where('is_active', true)
            ->whereDate('starts_at', '<=', $today)
            ->whereDate('ends_at', '>=', $today)
            ->where(function ($q) {
                $q->whereNull('usage_limit')
                    ->orWhereColumn('used_count', '<', 'usage_limit');
            });
    }

    public function scopeExpired($query)
    {
        return $query->whereDate('ends_at', '<', Carbon::today()->toDateString());
    }

    public function scopeUpcoming($query)
    {
        return $query->whereDate('starts_at', '>', Carbon::today()->toDateString());
    }

    public function isLive(): bool
    {
        $today = Carbon::today()->toDateString();

        return $this->is_active
            && $this->starts_at?->toDateString() <= $today
            && $this->ends_at?->toDateString() >= $today
            && ($this->usage_limit === null || $this->used_count < $this->usage_limit);
    }

    public function appliesToService(?string $serviceId): bool
    {
        if ($this->applies_to === 'product') {
            return false;
        }
        if ($this->applies_to === 'all') {
            return true;
        }

        return $this->targets->contains(fn ($t) => $t->target_type === 'service' && $t->target_id === $serviceId
        );
    }

    public function appliesToProduct(?string $productId): bool
    {
        if ($this->applies_to === 'service') {
            return false;
        }
        if ($this->applies_to === 'all') {
            return true;
        }

        return $this->targets->contains(fn ($t) => $t->target_type === 'product' && $t->target_id === $productId
        );
    }

    public function discountFor(float $amount): float
    {
        if ($this->min_amount && $amount < (float) $this->min_amount) {
            return 0.0;
        }

        $discount = $this->type === 'percentage'
            ? $amount * ((float) $this->value / 100)
            : (float) $this->value;

        if ($this->max_discount) {
            $discount = min($discount, (float) $this->max_discount);
        }

        return round(min($discount, $amount), 2);
    }
}
