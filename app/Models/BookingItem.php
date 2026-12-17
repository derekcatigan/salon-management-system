<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'booking_id', 'service_id', 'service_name',
    'service_category', 'service_price', 'service_duration',
])]
class BookingItem extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return [
            'service_price' => 'decimal:2',
            'service_duration' => 'integer',
        ];
    }

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }

    public function service()
    {
        return $this->belongsTo(Service::class);
    }
}
