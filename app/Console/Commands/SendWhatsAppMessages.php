<?php

namespace App\Console\Commands;

use App\Models\WhatsAppMessage;
use App\Services\WhatsApp\MessageSender;
use Illuminate\Console\Command;

class SendWhatsAppMessages extends Command
{
    protected $signature = 'whatsapp:send-pending {--limit=25 : Maximum messages to process}';

    protected $description = 'Process pending WhatsApp notifications (simulated by default)';

    public function handle(MessageSender $sender): int
    {
        if (config('whatsapp.driver') === 'disabled') {
            $this->info('WhatsApp notifications are disabled.');

            return self::SUCCESS;
        }
        // Interrupted sends are uncertain, not automatically retryable.
        WhatsAppMessage::where('status', 'processing')->where('updated_at', '<', now()->subMinutes(10))
            ->update(['status' => 'unknown', 'last_error' => 'Worker interrupted. Check Meta before resending.']);

        $messages = WhatsAppMessage::where('status', 'pending')->where('available_at', '<=', now())
            ->orderBy('id')->limit(max(1, min(100, (int) $this->option('limit'))))->get();
        foreach ($messages as $message) {
            $sender->send($message);
        }
        $this->info('Processed '.$messages->count().' notification(s). Driver: '.config('whatsapp.driver').'.');

        return self::SUCCESS;
    }
}
