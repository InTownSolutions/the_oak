<?php

namespace App\Http\Controllers;

use App\Models\WhatsAppMessage;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class WhatsAppWebhookController extends Controller
{
    public function verify(Request $request): Response
    {
        $token = (string) config('whatsapp.verify_token');
        abort_unless($token !== '' && $request->query('hub_mode') === 'subscribe'
            && is_string($request->query('hub_verify_token'))
            && hash_equals($token, $request->query('hub_verify_token')), 403);
        $challenge = $request->query('hub_challenge');
        abort_unless(is_string($challenge) && preg_match('/^[0-9]+$/', $challenge), 400);

        return response($challenge, 200)->header('Content-Type', 'text/plain');
    }

    public function receive(Request $request): Response
    {
        $secret = (string) config('whatsapp.app_secret');
        abort_unless($secret !== '' && hash_equals(
            'sha256='.hash_hmac('sha256', $request->getContent(), $secret),
            (string) $request->header('X-Hub-Signature-256')
        ), 403);
        abort_unless($request->input('object') === 'whatsapp_business_account', 400);

        foreach ($request->input('entry', []) as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                $value = $change['value'] ?? [];
                if (($change['field'] ?? '') !== 'messages' || ! config('whatsapp.phone_number_id')
                    || (string) ($value['metadata']['phone_number_id'] ?? '') !== (string) config('whatsapp.phone_number_id')) {
                    continue;
                }
                foreach ($value['statuses'] ?? [] as $status) {
                    $this->updateStatus($status);
                }
                foreach ($value['messages'] ?? [] as $incoming) {
                    $phone = $incoming['from'] ?? '';
                    $text = $incoming['text']['body'] ?? '';
                    if (is_string($phone) && preg_match('/^[1-9][0-9]{7,14}$/', $phone)
                        && is_string($text) && in_array(strtoupper(trim($text)), ['STOP', 'UNSUBSCRIBE'], true)) {
                        DB::transaction(function () use ($phone): void {
                            DB::table('whatsapp_opt_outs')->insertOrIgnore(['phone' => $phone, 'created_at' => now()]);
                            WhatsAppMessage::where('recipient', $phone)->whereIn('status', ['pending', 'blocked'])
                                ->update(['status' => 'cancelled', 'last_error' => 'Recipient opted out.']);
                        });
                    }
                }
            }
        }

        return response('EVENT_RECEIVED');
    }

    private function updateStatus(array $status): void
    {
        $state = $status['status'] ?? '';
        $providerId = $status['id'] ?? null;
        $recipient = $status['recipient_id'] ?? null;
        if (! in_array($state, ['sent', 'delivered', 'read', 'failed'], true)
            || ! is_string($providerId) || $providerId === '' || ! is_string($recipient)) {
            return;
        }

        DB::transaction(function () use ($status, $state, $providerId, $recipient): void {
            $message = WhatsAppMessage::where('driver', 'meta')->where('recipient', $recipient)
                ->where(function ($query) use ($status, $providerId): void {
                    $query->where('provider_message_id', $providerId);
                    // Correlate callbacks even if the HTTP send response was lost.
                    if (is_string($status['biz_opaque_callback_data'] ?? null)) {
                        $query->orWhere('deduplication_key', $status['biz_opaque_callback_data']);
                    }
                })->lockForUpdate()->first();
            if (! $message || ($message->provider_message_id && $message->provider_message_id !== $providerId)) {
                return;
            }
            $rank = ['processing' => 0, 'unknown' => 0, 'accepted' => 1, 'sent' => 2, 'failed' => 2, 'delivered' => 3, 'read' => 4];
            if (! isset($rank[$message->status]) || $rank[$state] < $rank[$message->status]
                || ($message->status === 'failed' && $state === 'sent')) {
                return;
            }
            $code = $status['errors'][0]['code'] ?? null;
            $message->update([
                'provider_message_id' => $providerId,
                'status' => $state,
                'processed_at' => now(),
                'last_error' => $state === 'failed' ? 'Meta reported delivery failure'.(is_numeric($code) ? ' (code '.$code.')' : '').'.' : null,
            ]);
        });
    }
}
