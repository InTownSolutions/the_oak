<?php

namespace App\Http\Controllers;

use App\Models\WhatsAppMessage;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class WhatsAppMessageController extends Controller
{
    public function index(): View
    {
        return view('admin-whatsapp', [
            'messages' => WhatsAppMessage::latest('id')->simplePaginate(25),
            'mode' => match (config('whatsapp.driver')) {
                'meta' => config('whatsapp.live') ? 'Live' : 'Test recipients only',
                'disabled' => 'Disabled',
                default => 'Simulation - no messages sent',
            },
        ]);
    }

    public function retry(WhatsAppMessage $message): RedirectResponse
    {
        // Unknown outcomes require investigation rather than a one-click resend.
        $updated = WhatsAppMessage::whereKey($message->id)->whereIn('status', ['failed', 'blocked'])
            ->whereNull('provider_message_id')
            ->update(['status' => 'pending', 'available_at' => now(), 'last_error' => null]);

        return back()->with('success', $updated ? 'Notification queued for another attempt.' : 'This notification cannot be retried here.');
    }
}
