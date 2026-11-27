<?php

namespace App\Services\WhatsApp;

use App\Models\Booking;
use App\Models\WhatsAppMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class MessageSender
{
    public function send(WhatsAppMessage $message): void
    {
        if (config('whatsapp.driver') === 'disabled') {
            return;
        }
        // Claim atomically; concurrent workers must never submit the same row.
        $claimed = WhatsAppMessage::whereKey($message->id)->where('status', 'pending')
            ->where('available_at', '<=', now())
            ->update(['status' => 'processing', 'attempts' => DB::raw('attempts + 1'), 'updated_at' => now()]);
        if (! $claimed) {
            return;
        }
        $message->refresh();
        if ($message->booking_id && ! Booking::whereKey($message->booking_id)->where('status', 'Confirmed')->exists()) {
            $this->finish($message, 'cancelled', 'Booking is no longer confirmed.');

            return;
        }
        if ($message->created_at->lt(now()->subDay())) {
            $this->finish($message, 'expired', 'Notification is over 24 hours old. Contact the recipient directly.');

            return;
        }
        if (DB::table('whatsapp_opt_outs')->where('phone', $message->recipient)->exists()) {
            $this->finish($message, 'cancelled', 'Recipient opted out.');

            return;
        }
        if ($message->audience === 'owner' && (! config('whatsapp.owners_opted_in') || ! in_array($message->recipient, $this->normalized(config('whatsapp.owner_numbers', [])), true))) {
            $this->finish($message, 'cancelled', 'Owner notifications are no longer authorised.');

            return;
        }
        // Never turn queued simulations into real messages after a config change.
        if ($message->driver === 'log') {
            $this->finish($message, 'simulated');
            Log::info('WhatsApp notification simulated (not sent).', ['message_id' => $message->id, 'event' => $message->event]);

            return;
        }
        if ($message->driver !== 'meta' || config('whatsapp.driver') !== 'meta') {
            $this->finish($message, 'blocked', 'Meta delivery is not enabled.');

            return;
        }
        if (! config('whatsapp.live') && ! in_array($message->recipient, $this->normalized(config('whatsapp.test_recipients', [])), true)) {
            $this->finish($message, 'blocked', 'Recipient is not on the test allowlist.');

            return;
        }
        $version = config('whatsapp.api_version', '');
        $phoneId = config('whatsapp.phone_number_id', '');
        if (! config('whatsapp.access_token') || ! config('whatsapp.app_secret') || ! preg_match('/^v[0-9]+\.0$/', $version ?? '') || ! ctype_digit((string) $phoneId)) {
            $this->finish($message, 'blocked', 'Meta credentials or API version are missing/invalid.');

            return;
        }

        $caBundle = config('whatsapp.ca_bundle');
        if ($caBundle && (! is_string($caBundle) || ! is_file($caBundle) || ! is_readable($caBundle))) {
            $this->finish($message, 'blocked', 'Configured TLS certificate bundle is not readable.');

            return;
        }

        try {
            $response = Http::withToken(config('whatsapp.access_token'))->acceptJson()->connectTimeout(5)->timeout(20)
                ->withOptions(['allow_redirects' => false, 'verify' => $caBundle ?: true])
                ->post("https://graph.facebook.com/{$version}/{$phoneId}/messages", [
                    'messaging_product' => 'whatsapp',
                    'to' => $message->recipient,
                    'type' => 'template',
                    'biz_opaque_callback_data' => $message->deduplication_key,
                    'template' => [
                        'name' => $message->template,
                        'language' => ['code' => $message->language],
                        'components' => [[
                            'type' => 'body',
                            'parameters' => array_map(fn ($text) => ['type' => 'text', 'text' => $text], $message->parameters),
                        ]],
                    ],
                ]);

            $providerId = $response->json('messages.0.id');
            if ($response->successful() && is_string($providerId) && $providerId !== '') {
                $message->provider_message_id = $providerId;
                $this->finish($message, 'accepted');
            } elseif ($response->status() === 429 && $message->attempts < 3) {
                $delay = max(60 * $message->attempts, min(86400, (int) $response->header('Retry-After')));
                WhatsAppMessage::whereKey($message->id)->where('status', 'processing')->update([
                    'status' => 'pending', 'last_error' => 'Rate limited; retry scheduled.', 'available_at' => now()->addSeconds($delay),
                ]);
            } else {
                $code = $response->json('error.code');
                $error = 'Meta HTTP '.$response->status().(is_numeric($code) ? '; code '.$code : '').'.';
                $this->finish($message, $response->clientError() && $response->status() !== 408 ? 'failed' : 'unknown', $error);
            }
        } catch (Throwable $exception) {
            for ($cause = $exception; $cause; $cause = $cause->getPrevious()) {
                if (method_exists($cause, 'getHandlerContext')) {
                    $context = $cause->getHandlerContext();
                    if (in_array($context['errno'] ?? null, [60, 77], true)) {
                        $this->finish($message, 'failed', 'TLS certificate verification failed before sending. Configure a trusted CA bundle.');

                        return;
                    }
                }
            }
            // A timeout may occur after Meta accepted a message. Do not auto-resend.
            $this->finish($message, 'unknown', 'Delivery outcome uncertain. Check Meta before resending.');
        }
    }

    private function finish(WhatsAppMessage $message, string $status, ?string $error = null): void
    {
        // A signed webhook can arrive before the send response. Never downgrade it.
        WhatsAppMessage::whereKey($message->id)->where('status', 'processing')->update([
            'status' => $status, 'last_error' => $error, 'processed_at' => now(),
            'provider_message_id' => $message->provider_message_id,
        ]);
    }

    private function normalized(array $phones): array
    {
        return array_filter(array_map([PhoneNumber::class, 'normalize'], $phones));
    }
}
