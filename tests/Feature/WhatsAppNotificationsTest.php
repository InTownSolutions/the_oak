<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Enquiry;
use App\Models\User;
use App\Models\WhatsAppMessage;
use App\Services\WhatsApp\BookingNotifications;
use App\Services\WhatsApp\MessageSender;
use App\Services\WhatsApp\PhoneNumber;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class WhatsAppNotificationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'whatsapp.driver' => 'log',
            'whatsapp.ca_bundle' => null,
            'whatsapp.live' => false,
            'whatsapp.owners_opted_in' => false,
            'whatsapp.owner_numbers' => [],
            'whatsapp.test_recipients' => [],
            'whatsapp.language' => 'en',
            'whatsapp.app_secret' => 'test-app-secret',
            'whatsapp.verify_token' => 'test-verification-token',
            'whatsapp.phone_number_id' => '123456789',
        ]);
        Mail::fake();
        Http::preventStrayRequests();
    }

    public function test_phone_normalization_is_explicit_and_does_not_guess_foreign_numbers(): void
    {
        foreach (['98765 43210', '+91 98765-43210', '919876543210', '00919876543210'] as $phone) {
            $this->assertSame('919876543210', PhoneNumber::normalize($phone));
        }
        $this->assertSame('447700900123', PhoneNumber::normalize('+44 7700 900123'));
        foreach (['', 'call 9876543210', '123', '447700900123', '+012345678', '1+919876543210'] as $phone) {
            $this->assertNull(PhoneNumber::normalize($phone));
        }
    }

    public function test_every_public_service_records_consent_and_an_acknowledgement(): void
    {
        foreach (['Banquet Hall', 'Rooms', 'Decoration', 'Catering', 'Combined Enquiry'] as $service) {
            $this->post('/enquiries', [
                'service' => $service, 'name' => 'Test Guest', 'phone' => '9876543210',
                'whatsapp_consent' => '1', 'event_date' => '2030-01-15',
                'check_in' => '2030-01-15', 'check_out' => '2030-01-16',
                'rooms' => 1, 'room_type' => 'Cottage',
            ])->assertSessionHasNoErrors()->assertRedirect();
        }
        $this->assertDatabaseCount('enquiries', 5);
        $this->assertDatabaseCount('whatsapp_messages', 5);
        $this->assertNotNull(Enquiry::first()->whatsapp_consented_at);
        $this->assertSame('website_form_v1', Enquiry::first()->whatsapp_consent_source);
        Http::assertNothingSent();
    }

    public function test_no_customer_notification_without_consent_and_no_owner_without_permission(): void
    {
        config(['whatsapp.owner_numbers' => ['+919876543211']]);
        $this->post('/enquiries', ['service' => 'Catering', 'name' => 'Guest', 'phone' => '9876543210'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseCount('whatsapp_messages', 0);
        $this->assertNull(Enquiry::first()->whatsapp_consented_at);
    }

    public function test_opted_in_owners_receive_alerts_even_when_customer_does_not_opt_in(): void
    {
        config(['whatsapp.owners_opted_in' => true, 'whatsapp.owner_numbers' => ['+919876543211', '919876543211']]);
        $this->post('/enquiries', ['service' => 'Catering', 'name' => 'Guest', 'phone' => '9876543210'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseCount('whatsapp_messages', 1);
        $this->assertDatabaseHas('whatsapp_messages', ['audience' => 'owner', 'recipient' => '919876543211']);
    }

    public function test_invalid_whatsapp_phone_is_rejected_only_when_opted_in(): void
    {
        $payload = ['service' => 'Decoration', 'name' => 'Guest', 'phone' => 'call me'];
        $this->post('/enquiries', $payload + ['whatsapp_consent' => '1'])->assertSessionHasErrors('phone');
        $this->assertDatabaseCount('enquiries', 0);
        $this->post('/enquiries', $payload)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('enquiries', 1);
    }

    public function test_confirmed_booking_inherits_enquiry_consent_and_deduplicates_notifications(): void
    {
        $enquiry = $this->enquiry();
        $this->actingAs(User::factory()->create())->post('/admin/enquiries/'.$enquiry->id.'/bookings', $this->bookingPayload())
            ->assertSessionHasNoErrors();
        $booking = Booking::first();
        $this->assertSame('Confirmed', $booking->status);
        $this->assertSame('Booked', $enquiry->fresh()->status);
        $this->assertNotNull($booking->whatsapp_consented_at);
        app(BookingNotifications::class)->bookingConfirmed($booking);
        app(BookingNotifications::class)->bookingConfirmed($booking);
        $this->assertDatabaseCount('whatsapp_messages', 1);
        $this->assertDatabaseHas('whatsapp_messages', ['event' => 'customer_booking']);
    }

    public function test_pending_booking_and_enquiry_status_change_do_not_send_confirmation(): void
    {
        $enquiry = $this->enquiry();
        $this->actingAs(User::factory()->create());
        $this->post('/admin/enquiries/'.$enquiry->id.'/bookings', array_replace($this->bookingPayload(), ['status' => 'Awaiting Advance']))
            ->assertSessionHasNoErrors();
        $this->patch('/admin/enquiries/'.$enquiry->id, ['status' => 'Booked'])->assertSessionHasErrors('status');
        $this->assertDatabaseCount('whatsapp_messages', 0);
    }

    public function test_manual_booking_requires_explicit_consent_for_customer_confirmation(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $payload = $this->bookingPayload() + ['customer_name' => 'Manual Guest', 'phone' => '9876543210'];
        $this->post('/admin/bookings', $payload)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('whatsapp_messages', 0);
        $this->post('/admin/bookings', $payload + ['whatsapp_consent' => '1'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('whatsapp_messages', 1);
        $this->assertDatabaseHas('bookings', ['whatsapp_consent_source' => 'admin_recorded_v1:user:'.$user->id]);
    }

    public function test_disabled_mode_does_not_record_messages(): void
    {
        config(['whatsapp.driver' => 'disabled']);
        app(BookingNotifications::class)->enquiryReceived($this->enquiry());
        $this->assertDatabaseCount('whatsapp_messages', 0);
    }

    public function test_notification_storage_failure_does_not_undo_enquiry(): void
    {
        WhatsAppMessage::creating(function (): void {
            throw new \RuntimeException('Storage unavailable');
        });
        try {
            $this->post('/enquiries', ['service' => 'Decoration', 'name' => 'Guest', 'phone' => '9876543210', 'whatsapp_consent' => '1'])
                ->assertSessionHasNoErrors()->assertRedirect();
            $this->assertDatabaseCount('enquiries', 1);
        } finally {
            WhatsAppMessage::flushEventListeners();
        }
    }

    public function test_simulation_never_sends_even_if_mode_changes_and_never_processes_twice(): void
    {
        $message = $this->message();
        $this->metaMode();
        $this->artisan('whatsapp:send-pending')->assertSuccessful();
        $this->artisan('whatsapp:send-pending')->assertSuccessful();
        $this->assertSame('simulated', $message->fresh()->status);
        $this->assertSame(1, $message->fresh()->attempts);
        Http::assertNothingSent();
    }

    public function test_real_sending_is_blocked_without_allowlist_or_credentials(): void
    {
        $this->metaMode();
        config(['whatsapp.test_recipients' => []]);
        $message = $this->message();
        app(MessageSender::class)->send($message);
        $this->assertSame('blocked', $message->fresh()->status);
        $message->update(['status' => 'pending']);
        config(['whatsapp.test_recipients' => ['+919876543210'], 'whatsapp.access_token' => null]);
        app(MessageSender::class)->send($message);
        $this->assertSame('blocked', $message->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_meta_payload_and_idempotent_processing(): void
    {
        $this->metaMode();
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.test']]])]);
        $message = $this->message();
        app(MessageSender::class)->send($message);
        app(MessageSender::class)->send($message);
        $this->assertSame('accepted', $message->fresh()->status);
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request->url() === 'https://graph.facebook.com/v25.0/123456789/messages'
            && $request->hasHeader('Authorization', 'Bearer test-token')
            && $request['to'] === '919876543210'
            && $request['type'] === 'template'
            && $request['biz_opaque_callback_data'] === $message->deduplication_key
            && count($request['template']['components'][0]['parameters']) === 4);
    }

    public function test_custom_ca_bundle_is_passed_to_http_without_disabling_tls(): void
    {
        $this->metaMode();
        config(['whatsapp.ca_bundle' => __FILE__]);
        Http::fake(function ($request, array $options) {
            $this->assertSame(__FILE__, $options['verify']);

            return Http::response(['messages' => [['id' => 'wamid.ca-test']]]);
        });
        $message = $this->message();
        app(MessageSender::class)->send($message);
        $this->assertSame('accepted', $message->fresh()->status);
    }

    public function test_missing_ca_bundle_blocks_delivery(): void
    {
        $this->metaMode();
        config(['whatsapp.ca_bundle' => '/nonexistent/ca.pem']);
        $message = $this->message();
        app(MessageSender::class)->send($message);
        $this->assertSame('blocked', $message->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_certificate_failure_is_recorded_as_pre_send_failure(): void
    {
        $this->metaMode();
        $cause = new ConnectException('Private transport details', new Request('POST', 'https://graph.facebook.com'), null, ['errno' => 60]);
        Http::fake(fn () => throw new ConnectionException('Connection failed', 0, $cause));
        $message = $this->message();
        app(MessageSender::class)->send($message);
        $this->assertSame('failed', $message->fresh()->status);
        $this->assertStringContainsString('TLS certificate verification failed', $message->fresh()->last_error);
    }

    public function test_permanent_rejection_does_not_retry_or_store_sensitive_response(): void
    {
        $this->metaMode();
        Http::fake(['*' => Http::response(['error' => ['code' => 100, 'message' => 'private-token-and-phone']], 400)]);
        $message = $this->message();
        app(MessageSender::class)->send($message);
        app(MessageSender::class)->send($message);
        $this->assertSame('failed', $message->fresh()->status);
        $this->assertSame('Meta HTTP 400; code 100.', $message->fresh()->last_error);
        Http::assertSentCount(1);
    }

    public function test_rate_limit_retries_are_delayed_and_bounded(): void
    {
        $this->metaMode();
        Http::fake(['*' => Http::response(['error' => ['code' => 4]], 429, ['Retry-After' => '120'])]);
        $message = $this->message();
        for ($i = 1; $i <= 3; $i++) {
            app(MessageSender::class)->send($message);
            if ($i < 3) {
                $this->assertSame('pending', $message->fresh()->status);
                app(MessageSender::class)->send($message);
                Http::assertSentCount($i);
                $this->travel(5)->minutes();
            }
        }
        $this->assertSame('failed', $message->fresh()->status);
        Http::assertSentCount(3);
    }

    public function test_network_timeout_is_unknown_and_never_automatically_resent(): void
    {
        $this->metaMode();
        Http::fake(fn () => throw new ConnectionException('Sensitive connection details'));
        $message = $this->message();
        app(MessageSender::class)->send($message);
        $this->assertSame('unknown', $message->fresh()->status);
        $this->artisan('whatsapp:send-pending')->assertSuccessful();
        $this->assertSame(1, $message->fresh()->attempts);
    }

    public function test_server_error_and_malformed_success_are_unknown(): void
    {
        $this->metaMode();
        foreach ([500, 200] as $code) {
            Http::fake(['*' => Http::response([], $code)]);
            $message = $this->message();
            app(MessageSender::class)->send($message);
            $this->assertSame('unknown', $message->fresh()->status);
        }
    }

    public function test_stale_messages_expire_and_interrupted_messages_require_review(): void
    {
        $expired = $this->message();
        $expired->update(['created_at' => now()->subDays(2)]);
        $interrupted = $this->message();
        $interrupted->update(['status' => 'processing', 'updated_at' => now()->subMinutes(11)]);
        $this->artisan('whatsapp:send-pending')->assertSuccessful();
        $this->assertSame('expired', $expired->fresh()->status);
        $this->assertSame('unknown', $interrupted->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_revoked_owner_permission_cancels_pending_notification(): void
    {
        config(['whatsapp.owners_opted_in' => true, 'whatsapp.owner_numbers' => ['+919876543211']]);
        app(BookingNotifications::class)->enquiryReceived($this->enquiry());
        $owner = WhatsAppMessage::where('audience', 'owner')->firstOrFail();
        config(['whatsapp.owners_opted_in' => false]);
        app(MessageSender::class)->send($owner);
        $this->assertSame('cancelled', $owner->fresh()->status);
    }

    public function test_cancelled_booking_does_not_send_stale_confirmation(): void
    {
        $this->actingAs(User::factory()->create())->post('/admin/bookings', $this->bookingPayload() + [
            'customer_name' => 'Guest', 'phone' => '9876543210', 'whatsapp_consent' => '1',
        ])->assertSessionHasNoErrors();
        Booking::first()->update(['status' => 'Cancelled']);
        $this->artisan('whatsapp:send-pending')->assertSuccessful();
        $this->assertSame('cancelled', WhatsAppMessage::first()->status);
    }

    public function test_webhook_handshake_requires_the_configured_secret(): void
    {
        $this->get('/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=test-verification-token&hub.challenge=123')
            ->assertOk()->assertSeeText('123');
        $this->get('/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=wrong&hub.challenge=123')->assertForbidden();
        config(['whatsapp.verify_token' => null]);
        $this->get('/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=&hub.challenge=123')->assertForbidden();
    }

    public function test_unsigned_and_tampered_webhooks_are_rejected(): void
    {
        $this->postJson('/webhooks/whatsapp', ['object' => 'whatsapp_business_account'])->assertForbidden();
        $this->postJson('/webhooks/whatsapp', ['object' => 'whatsapp_business_account'], ['X-Hub-Signature-256' => 'sha256=wrong'])->assertForbidden();
        $this->assertDatabaseCount('whatsapp_opt_outs', 0);
    }

    public function test_webhook_reconciles_unknown_delivery_and_does_not_downgrade_read(): void
    {
        $this->metaMode();
        $message = $this->message();
        $message->update(['status' => 'unknown']);
        foreach (['read', 'delivered', 'sent', 'failed', 'read'] as $state) {
            $this->webhook(['statuses' => [[
                'id' => 'wamid.reconciled', 'recipient_id' => $message->recipient, 'status' => $state,
                'biz_opaque_callback_data' => $message->deduplication_key,
            ]]]);
        }
        $this->assertSame('read', $message->fresh()->status);
        $this->assertSame('wamid.reconciled', $message->fresh()->provider_message_id);
    }

    public function test_webhook_ignores_another_sender_or_recipient(): void
    {
        $this->metaMode();
        $message = $this->message();
        $message->update(['status' => 'accepted', 'provider_message_id' => 'wamid.expected']);
        $status = ['id' => 'wamid.expected', 'recipient_id' => $message->recipient, 'status' => 'delivered'];
        $this->webhook(['metadata' => ['phone_number_id' => '999'], 'statuses' => [$status]]);
        $status['recipient_id'] = '919876543211';
        $this->webhook(['statuses' => [$status]]);
        $this->assertSame('accepted', $message->fresh()->status);
    }

    public function test_stop_cancels_pending_and_suppresses_future_messages(): void
    {
        $message = $this->message();
        $this->webhook(['messages' => [['from' => $message->recipient, 'type' => 'text', 'text' => ['body' => ' STOP ']]]]);
        $this->assertSame('cancelled', $message->fresh()->status);
        $this->assertDatabaseHas('whatsapp_opt_outs', ['phone' => $message->recipient]);
        $future = $this->message();
        $this->assertSame('cancelled', $future->status);
        Http::assertNothingSent();
    }

    public function test_admin_delivery_page_and_retry_are_authenticated_and_restricted(): void
    {
        $message = $this->message();
        $this->get('/admin/whatsapp')->assertRedirect('/login');
        $this->post('/admin/whatsapp/'.$message->id.'/retry')->assertRedirect('/login');
        $this->actingAs(User::factory()->create());
        $this->get('/admin/whatsapp')->assertOk()->assertSee('Simulation - no messages sent')->assertSee('Message details');
        $message->update(['status' => 'blocked']);
        $this->post('/admin/whatsapp/'.$message->id.'/retry')->assertRedirect();
        $this->assertSame('pending', $message->fresh()->status);
        foreach (['accepted', 'delivered', 'read', 'unknown', 'simulated'] as $state) {
            $message->update(['status' => $state]);
            $this->post('/admin/whatsapp/'.$message->id.'/retry')->assertRedirect();
            $this->assertSame($state, $message->fresh()->status);
        }
    }

    public function test_public_forms_render_unchecked_consent(): void
    {
        foreach (['/banquet-hall', '/rooms', '/decoration', '/catering', '/combined-enquiry'] as $path) {
            $this->get($path)->assertOk()->assertSee('name="whatsapp_consent"', false)->assertSee('Reply STOP to opt out.');
        }
    }

    private function enquiry(): Enquiry
    {
        return Enquiry::create([
            'customer_name' => 'Test Guest', 'phone' => '9876543210', 'service' => 'Decoration',
            'whatsapp_consented_at' => now(), 'whatsapp_consent_source' => 'website_form_v1',
        ]);
    }

    private function message(): WhatsAppMessage
    {
        $enquiry = $this->enquiry();
        app(BookingNotifications::class)->enquiryReceived($enquiry);

        return WhatsAppMessage::where('enquiry_id', $enquiry->id)->where('audience', 'customer')->firstOrFail();
    }

    private function metaMode(): void
    {
        config([
            'whatsapp.driver' => 'meta', 'whatsapp.access_token' => 'test-token',
            'whatsapp.api_version' => 'v25.0', 'whatsapp.test_recipients' => ['+919876543210'],
        ]);
    }

    private function bookingPayload(): array
    {
        return ['services' => ['decoration'], 'status' => 'Confirmed', 'total_amount' => 10000, 'advance_amount' => 2500, 'payment_status' => 'Advance Received'];
    }

    private function webhook(array $value): void
    {
        $body = json_encode(['object' => 'whatsapp_business_account', 'entry' => [[
            'changes' => [['field' => 'messages', 'value' => array_replace(['metadata' => ['phone_number_id' => '123456789']], $value)]],
        ]]], JSON_THROW_ON_ERROR);
        $signature = 'sha256='.hash_hmac('sha256', $body, 'test-app-secret');
        $this->call('POST', '/webhooks/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => $signature,
        ], $body)->assertOk();
    }
}
