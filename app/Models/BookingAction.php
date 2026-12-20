<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'booking_id', 'user_id', 'action', 'reason', 'notes', 'meta',
])]
class BookingAction extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return [
            'meta' => 'array',
        ];
    }

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
