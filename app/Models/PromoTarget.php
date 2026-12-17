<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['promo_id', 'target_id', 'target_type'])]
class PromoTarget extends Model
{
    use HasUuids;

    public function promo()
    {
        return $this->belongsTo(Promo::class);
    }
}
