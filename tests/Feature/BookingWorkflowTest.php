<?php

namespace Tests\Feature;

use App\Mail\BookingConfirmedMail;
use App\Models\Booking;
use App\Models\Enquiry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class BookingWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Http::preventStrayRequests();
        config(['whatsapp.driver' => 'log', 'whatsapp.owners_opted_in' => false]);
        $this->actingAs(User::factory()->create());
    }

    public function test_enquiry_pending_confirm_edit_and_cancel_use_the_same_booking_and_row(): void
    {
        $enquiry = $this->enquiry();
        $payload = $this->payload();
        $this->post("/admin/enquiries/{$enquiry->id}/bookings", $payload)->assertSessionHasNoErrors();
        $booking = Booking::sole();
        Mail::assertNothingSent();
        $this->assertDatabaseCount('whatsapp_messages', 0);
        $this->assertSame('Pending Confirmation', $booking->status);

        $this->get('/admin')->assertOk()->assertViewHas('recordPayloads', fn ($records) => $records['enquiry-'.$enquiry->id]['bookingId'] === $booking->id
            && $records['enquiry-'.$enquiry->id]['originalMessage'] === 'Original customer request'
        )->assertViewHas('adminRows', fn ($rows) => $rows->count() === 1);

        $this->patch("/admin/bookings/{$booking->id}", $payload + ['booking_action' => 'confirm'])
            ->assertSessionHasNoErrors()->assertSessionHas('open_record', 'enquiry-'.$enquiry->id);
        $this->assertSame('Confirmed', $booking->fresh()->status);
        $this->assertSame('Booked', $enquiry->fresh()->status);
        $this->assertDatabaseCount('bookings', 1);
        $this->assertDatabaseCount('whatsapp_messages', 1);
        Mail::assertSent(BookingConfirmedMail::class, 1);

        $this->patch("/admin/bookings/{$booking->id}", array_replace($payload, ['status' => 'Confirmed', 'total_amount' => 22000, 'admin_notes' => 'Updated quote']))
            ->assertSessionHasNoErrors();
        $this->assertSame('22000.00', $booking->fresh()->total_amount);
        Mail::assertSent(BookingConfirmedMail::class, 1);
        $this->assertDatabaseCount('whatsapp_messages', 1);
        $this->get('/admin')->assertViewHas('adminRows', fn ($rows) => $rows->count() === 1 && $rows->first()['status'] === 'Confirmed');

        $this->patch("/admin/bookings/{$booking->id}", array_replace($payload, ['status' => 'Cancelled']))->assertSessionHasNoErrors();
        $this->assertSame('In Discussion', $enquiry->fresh()->status);
        $this->assertDatabaseCount('bookings', 1);
        Http::assertNothingSent();
    }

    public function test_duplicate_enquiry_submission_cannot_create_or_overwrite_a_booking(): void
    {
        $enquiry = $this->enquiry();
        $this->post("/admin/enquiries/{$enquiry->id}/bookings", $this->payload() + ['booking_action' => 'confirm'])->assertSessionHasNoErrors();
        $this->post("/admin/enquiries/{$enquiry->id}/bookings", $this->payload())->assertSessionHasErrors('booking');
        $this->assertDatabaseCount('bookings', 1);
        $this->assertSame('Confirmed', Booking::sole()->status);
        Mail::assertSent(BookingConfirmedMail::class, 1);
    }

    public function test_manual_booking_remains_editable_and_is_counted_when_confirmed(): void
    {
        $this->post('/admin/bookings', $this->payload() + $this->customer())->assertSessionHasNoErrors();
        $booking = Booking::sole();
        $this->patch("/admin/bookings/{$booking->id}", $this->payload() + ['booking_action' => 'confirm'])->assertSessionHasNoErrors();
        $this->get('/admin')->assertOk()->assertViewHas('recordPayloads', fn ($records) => $records['booking-'.$booking->id]['bookingId'] === $booking->id)
            ->assertViewHas('stats', fn ($stats) => $stats['booked'] === 1)
            ->assertViewHas('adminRows', fn ($rows) => $rows->count() === 1);
        $this->assertDatabaseCount('enquiries', 0);
        $this->assertDatabaseCount('bookings', 1);
    }

    public function test_shared_pending_dates_do_not_block_but_confirmation_does_and_cancellation_releases(): void
    {
        $payload = array_replace($this->payload(), ['services' => ['banquet'], 'banquet_event_date' => '2031-01-10', 'banquet_hall' => 'Main Banquet Hall']);
        $this->post('/admin/bookings', $payload + $this->customer())->assertSessionHasNoErrors();
        $first = Booking::sole();
        $this->post('/admin/bookings', $payload + $this->customer())->assertSessionHasNoErrors();
        $second = Booking::latest('id')->first();
        $this->getJson('/banquet-hall/availability?date=2031-01-10')->assertJson(['available' => true]);
        $this->patch("/admin/bookings/{$first->id}", $payload + ['booking_action' => 'confirm'])->assertSessionHasNoErrors();
        $this->getJson('/banquet-hall/availability?date=2031-01-10')->assertJson(['available' => false]);
        $this->patch("/admin/bookings/{$second->id}", $payload + ['booking_action' => 'confirm'])->assertSessionHasErrors('banquet_event_date');
        $this->assertSame('Pending Confirmation', $second->fresh()->status);
        $this->patch("/admin/bookings/{$first->id}", array_replace($payload, ['status' => 'Confirmed', 'banquet_event_time' => '12:30']))->assertSessionHasNoErrors();
        $this->patch("/admin/bookings/{$first->id}", array_replace($payload, ['status' => 'Cancelled']))->assertSessionHasNoErrors();
        $this->patch("/admin/bookings/{$second->id}", $payload + ['booking_action' => 'confirm'])->assertSessionHasNoErrors();
        $this->assertSame('Confirmed', $second->fresh()->status);
    }

    public function test_confirmation_requires_dates_and_invalid_saves_preserve_input(): void
    {
        $enquiry = $this->enquiry();
        $payload = array_replace($this->payload(), ['services' => ['banquet'], 'booking_action' => 'confirm', '_record_key' => 'enquiry-'.$enquiry->id]);
        $this->from('/admin')->post("/admin/enquiries/{$enquiry->id}/bookings", $payload)
            ->assertRedirect('/admin')->assertSessionHasErrors('banquet_event_date')
            ->assertSessionHasInput('_record_key', 'enquiry-'.$enquiry->id);
        $this->assertDatabaseCount('bookings', 0);
        Mail::assertNothingSent();
    }

    public function test_room_confirmation_and_edits_recheck_category_capacity_and_exclude_self(): void
    {
        $payload = $this->roomPayload('2031-01-10', '2031-01-12', 2);
        $this->post('/admin/bookings', $payload + $this->customer())->assertSessionHasNoErrors();
        $first = Booking::sole();
        $this->patch("/admin/bookings/{$first->id}", $payload)->assertSessionHasNoErrors();
        $this->post('/admin/bookings', $payload + $this->customer())->assertSessionHasErrors('rooms_needed');
        $this->assertDatabaseCount('bookings', 1);
        $this->post('/admin/bookings', array_replace($payload, ['room_category' => 'Cottage']) + $this->customer())->assertSessionHasNoErrors();
        $this->post('/admin/bookings', $this->roomPayload('2031-01-12', '2031-01-14', 2) + $this->customer())->assertSessionHasNoErrors();
        $this->patch("/admin/bookings/{$first->id}", array_replace($payload, ['rooms_check_out' => '2031-01-13']))->assertSessionHasErrors('rooms_needed');
        $this->assertSame('2031-01-12', $first->fresh()->details['rooms_check_out']);
        $this->getJson('/rooms/availability?check_in=2031-01-10&check_out=2031-01-14&room_type=Twin%20Bed%20Room')
            ->assertJson(['available' => false, 'available_rooms' => 0]);
    }

    public function test_room_availability_uses_peak_occupancy_and_zero_night_stays_are_rejected(): void
    {
        $this->post('/admin/bookings', $this->roomPayload('2031-01-10', '2031-01-12', 1) + $this->customer())->assertSessionHasNoErrors();
        $this->post('/admin/bookings', $this->roomPayload('2031-01-12', '2031-01-14', 1) + $this->customer())->assertSessionHasNoErrors();
        $this->getJson('/rooms/availability?check_in=2031-01-10&check_out=2031-01-14&room_type=Twin%20Bed%20Room')
            ->assertJson(['available' => true, 'available_rooms' => 1]);
        $this->post('/admin/bookings', $this->roomPayload('2031-01-10', '2031-01-10', 1) + $this->customer())
            ->assertSessionHasErrors('rooms_check_out');
    }

    public function test_all_services_and_payment_details_survive_editing_and_hidden_service_fields_are_ignored(): void
    {
        $payload = array_replace($this->roomPayload('2031-01-10', '2031-01-12', 1), [
            'services' => ['banquet', 'rooms', 'decoration', 'catering'],
            'banquet_event_date' => '2031-01-10', 'banquet_event_time' => '12:30', 'banquet_hall' => 'Main Banquet Hall', 'banquet_guests' => 120,
            'decoration_area' => 'Garden Area', 'decoration_theme' => 'White flowers', 'decoration_guests' => 120,
            'food_type' => 'Non-Vegetarian', 'meal_type' => 'Dinner', 'menu_style' => 'Standard Lunch / Dinner Format', 'catering_guests' => 120, 'menu_notes' => 'No nuts',
        ]);
        $this->post('/admin/bookings', $payload + $this->customer())->assertSessionHasNoErrors();
        $booking = Booking::sole();
        $this->patch("/admin/bookings/{$booking->id}", $payload)->assertSessionHasNoErrors();
        $this->assertSame('12:30', $booking->fresh()->details['banquet_event_time']);
        $this->assertSame('No nuts', $booking->fresh()->details['menu_notes']);
        $this->get('/admin')->assertOk()->assertViewHas('recordPayloads', fn ($records) => $records['booking-'.$booking->id]['details']['selected_services'] === $payload['services']
            && $records['booking-'.$booking->id]['paymentStatus'] === 'Advance Received'
        );
        $this->patch("/admin/bookings/{$booking->id}", array_replace($payload, ['services' => ['catering'], 'rooms_check_out' => 'invalid']))->assertSessionHasNoErrors();
        $this->assertNull($booking->fresh()->banquet_event_date);
        $this->assertArrayNotHasKey('rooms_check_out', $booking->fresh()->details);
    }

    public function test_followup_cannot_mark_an_unconfirmed_booking_as_booked_and_updates_require_auth(): void
    {
        $enquiry = $this->enquiry();
        $this->patch("/admin/enquiries/{$enquiry->id}", ['status' => 'Booked'])->assertSessionHasErrors('status');
        $this->assertSame('New', $enquiry->fresh()->status);
        $this->post('/admin/bookings', $this->payload() + $this->customer())->assertSessionHasNoErrors();
        $booking = Booking::sole();
        $this->post('/logout');
        $this->patch("/admin/bookings/{$booking->id}", $this->payload())->assertRedirect('/login');
    }

    private function enquiry(): Enquiry
    {
        return Enquiry::create([
            ...$this->customer(), 'service' => 'Decoration', 'message' => 'Original customer request',
            'whatsapp_consented_at' => now(), 'whatsapp_consent_source' => 'website_form_v1',
            'details' => ['theme' => 'White flowers'],
        ]);
    }

    private function customer(): array
    {
        return ['customer_name' => 'Workflow Test Guest', 'phone' => '9876543210', 'email' => 'guest@example.test'];
    }

    private function payload(): array
    {
        return ['services' => ['decoration'], 'status' => 'Pending Confirmation', 'total_amount' => 20000, 'advance_amount' => 5000, 'payment_status' => 'Advance Received'];
    }

    private function roomPayload(string $start, string $end, int $rooms): array
    {
        return array_replace($this->payload(), [
            'services' => ['rooms'], 'status' => 'Confirmed', 'rooms_check_in' => $start, 'rooms_check_out' => $end,
            'room_category' => 'Twin Bed Room', 'rooms_needed' => $rooms,
        ]);
    }
}
