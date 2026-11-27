<?php

namespace App\Services\WhatsApp;

use App\Models\Booking;
use App\Models\Enquiry;
use App\Models\WhatsAppMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class BookingNotifications
{
    public function enquiryReceived(Enquiry $enquiry): void
    {
        $this->recordSafely(function () use ($enquiry): void {
            $parameters = [$enquiry->customer_name, 'ENQ-'.$enquiry->id, $enquiry->service, $enquiry->preferred_date?->format('d M Y') ?? 'To be discussed'];
            if ($enquiry->whatsapp_consented_at) {
                $this->record('customer_enquiry', $enquiry->phone, $parameters, $enquiry->id);
            }
            foreach ($this->owners() as $phone) {
                $this->record('owner_enquiry', $phone, [...$parameters, $enquiry->phone], $enquiry->id);
            }
        }, ['event' => 'enquiry_received', 'enquiry_id' => $enquiry->id]);
    }

    public function bookingConfirmed(Booking $booking): void
    {
        if ($booking->status !== 'Confirmed') {
            return;
        }

        $this->recordSafely(function () use ($booking): void {
            $services = collect($booking->services)->map(fn ($service) => match ($service) {
                'banquet' => 'Banquet Hall', 'rooms' => 'Rooms/Cottage',
                'decoration' => 'Decoration', 'catering' => 'Catering', default => $service,
            })->implode(', ');
            $dates = [];
            if ($booking->banquet_event_date) {
                $dates[] = 'Event: '.$booking->banquet_event_date->format('d M Y');
            }
            if (in_array('rooms', $booking->services ?? [], true)) {
                $dates[] = 'Stay: '.($booking->details['rooms_check_in'] ?? 'To be discussed').' to '.($booking->details['rooms_check_out'] ?? 'To be discussed');
            }
            $parameters = [$booking->customer_name, 'BK-'.$booking->id, $services, implode('; ', $dates) ?: 'As agreed with the team', 'INR '.number_format((float) $booking->total_amount, 2), 'INR '.number_format((float) $booking->advance_amount, 2)];
            if ($booking->whatsapp_consented_at) {
                $this->record('customer_booking', $booking->phone, $parameters, $booking->enquiry_id, $booking->id);
            }
            foreach ($this->owners() as $phone) {
                $this->record('owner_booking', $phone, [...$parameters, $booking->phone], $booking->enquiry_id, $booking->id);
            }
        }, ['event' => 'booking_confirmed', 'booking_id' => $booking->id]);
    }

    private function owners(): array
    {
        return config('whatsapp.owners_opted_in') ? config('whatsapp.owner_numbers', []) : [];
    }

    private function record(string $event, string $phone, array $parameters, ?int $enquiryId, ?int $bookingId = null): void
    {
        $recipient = PhoneNumber::normalize($phone);
        if (! $recipient) {
            Log::warning('WhatsApp notification skipped: invalid recipient.', ['event' => $event, 'enquiry_id' => $enquiryId, 'booking_id' => $bookingId]);

            return;
        }

        WhatsAppMessage::firstOrCreate([
            'deduplication_key' => hash('sha256', implode('|', [$event, $enquiryId, $bookingId, $recipient])),
        ], [
            'enquiry_id' => $enquiryId,
            'booking_id' => $bookingId,
            'event' => $event,
            'audience' => str_starts_with($event, 'owner_') ? 'owner' : 'customer',
            'recipient' => $recipient,
            'driver' => config('whatsapp.driver'),
            'template' => config('whatsapp.templates.'.$event),
            'language' => config('whatsapp.language'),
            'parameters' => array_map(fn ($value) => mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $value)), 0, 500), $parameters),
            'status' => DB::table('whatsapp_opt_outs')->where('phone', $recipient)->exists() ? 'cancelled' : 'pending',
            'available_at' => now(),
        ]);
    }

    private function recordSafely(callable $callback, array $context): void
    {
        if (config('whatsapp.driver') === 'disabled') {
            return;
        }
        try {
            $callback();
        } catch (Throwable $exception) {
            // Do not log message content, phone numbers, or API credentials.
            Log::error('WhatsApp notification could not be recorded; booking/enquiry remains saved.', [...$context, 'exception_type' => get_class($exception)]);
        }
    }
}
