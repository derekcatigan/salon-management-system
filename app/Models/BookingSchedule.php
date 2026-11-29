<?php

namespace App\Models;

use App\Enum\BookingStatusEnum;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['date', 'time_slot', 'is_available', 'max_bookings', 'note', 'updated_by'])]
class BookingSchedule extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return [
            'date' => 'date:Y-m-d',
            'is_available' => 'boolean',
            'max_bookings' => 'integer',
        ];
    }

    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function scopeDate($query, string $date)
    {
        return $query->whereDate('date', $date);
    }

    public function scopeAvailable($query)
    {
        return $query->where('is_available', true);
    }

    /**
     * Number of non-cancelled bookings currently on this date/slot.
     */
    public function activeBookingsCount(): int
    {
        return Booking::query()
            ->whereDate('booking_date', $this->date->toDateString())
            ->where('time_slot', $this->time_slot)
            ->whereIn('status', [
                BookingStatusEnum::Pending->value,
                BookingStatusEnum::Confirmed->value,
                BookingStatusEnum::Completed->value,
            ])
            ->count();
    }
}
