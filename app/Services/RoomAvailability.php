<?php

namespace App\Services;

use App\Models\Booking;

class RoomAvailability
{
    public const INVENTORY = ['Cottage' => 4, 'Semi Deluxe Room' => 4, 'Twin Bed Room' => 2];

    public function available(string $checkIn, string $checkOut, string $category, ?int $exceptBooking = null): int
    {
        $changes = [$checkIn => 0];
        $bookings = Booking::query()->where('status', 'Confirmed')
            ->when($exceptBooking, fn ($query) => $query->where('id', '!=', $exceptBooking))->get();

        foreach ($bookings as $booking) {
            $details = $booking->details ?? [];
            $start = $details['rooms_check_in'] ?? null;
            $end = $details['rooms_check_out'] ?? null;
            $type = $details['room_category'] ?? $details['room_type'] ?? 'Semi Deluxe Room';

            if (! in_array('rooms', $booking->services ?? [], true) || $type !== $category
                || ! $start || ! $end || $start >= $checkOut || $end <= $checkIn) {
                continue;
            }

            $start = max($start, $checkIn);
            $end = min($end, $checkOut);
            $units = (int) ($details['rooms_needed'] ?? 1);
            $changes[$start] = ($changes[$start] ?? 0) + $units;
            $changes[$end] = ($changes[$end] ?? 0) - $units;
        }

        // Checkout releases rooms that day; use peak occupancy, not the sum of all overlapping stays.
        ksort($changes);
        $occupied = $peak = 0;
        foreach ($changes as $change) {
            $occupied += $change;
            $peak = max($peak, $occupied);
        }

        return max(0, (self::INVENTORY[$category] ?? 0) - $peak);
    }
}
