<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Enquiry;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BookingWorkflow
{
    public function save(array $details, array $customer = [], ?int $enquiryId = null, ?int $bookingId = null): array
    {
        return DB::transaction(function () use ($details, $customer, $enquiryId, $bookingId): array {
            // All admin booking writes share this lock so two confirmations cannot claim the same capacity.
            DB::table('booking_write_locks')->where('id', 1)->lockForUpdate()->firstOrFail();
            $booking = $bookingId ? Booking::query()->lockForUpdate()->findOrFail($bookingId) : null;
            $enquiryId = $booking?->enquiry_id ?? $enquiryId;
            $enquiry = $enquiryId ? Enquiry::query()->lockForUpdate()->findOrFail($enquiryId) : null;

            if (! $booking && $enquiry) {
                $booking = $enquiry->bookings()->latest('id')->lockForUpdate()->first();
                if ($booking) {
                    throw ValidationException::withMessages(['booking' => 'This enquiry already has a booking. Reopen its row to update the existing booking.']);
                }
                $customer = $enquiry->only(['customer_name', 'phone', 'email', 'whatsapp_consented_at', 'whatsapp_consent_source']);
            }

            $booking ??= new Booking(['enquiry_id' => $enquiryId, ...$customer]);
            $wasConfirmed = $booking->status === 'Confirmed';
            $banquet = in_array('banquet', $details['services'], true);
            $hall = $banquet ? ($details['banquet_hall'] ?? 'Main Banquet Hall') : null;

            if ($details['status'] === 'Confirmed') {
                if ($banquet && Booking::query()->where('status', 'Confirmed')
                    ->whereDate('banquet_event_date', $details['banquet_event_date'])
                    ->where('banquet_hall', $hall)->when($booking->exists, fn ($query) => $query->where('id', '!=', $booking->id))->exists()) {
                    throw ValidationException::withMessages(['banquet_event_date' => 'The selected banquet hall is already booked on this date.']);
                }

                if (in_array('rooms', $details['services'], true)) {
                    $available = app(RoomAvailability::class)->available($details['rooms_check_in'], $details['rooms_check_out'], $details['room_category'], $booking->id);
                    if ((int) $details['rooms_needed'] > $available) {
                        throw ValidationException::withMessages(['rooms_needed' => "Only {$available} unit(s) are available for these dates and category."]);
                    }
                }
            }

            $booking->fill([
                'services' => $details['services'],
                'details' => $details,
                'banquet_event_date' => $banquet ? ($details['banquet_event_date'] ?? null) : null,
                'banquet_hall' => $hall,
                'status' => $details['status'],
                'total_amount' => $details['total_amount'],
                'advance_amount' => $details['advance_amount'] ?? null,
                'payment_status' => $details['payment_status'],
                'admin_notes' => $details['admin_notes'] ?? null,
            ])->save();

            if ($enquiry) {
                $enquiry->update(['status' => $enquiry->bookings()->where('status', 'Confirmed')->exists() ? 'Booked' : 'In Discussion']);
            }

            return [$booking, ! $wasConfirmed && $booking->status === 'Confirmed'];
        }, 3);
    }
}
