<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['enquiries', 'bookings'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->timestamp('whatsapp_consented_at')->nullable();
                $table->string('whatsapp_consent_source')->nullable();
            });
        }

        Schema::create('whatsapp_messages', function (Blueprint $table): void {
            $table->id();
            $table->string('deduplication_key', 64)->unique();
            $table->foreignId('enquiry_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('booking_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('event');
            $table->string('audience');
            $table->string('recipient', 20);
            $table->string('driver', 20);
            $table->string('template');
            $table->string('language', 20);
            $table->json('parameters');
            $table->string('status', 30)->default('pending');
            $table->unsignedInteger('attempts')->default(0);
            $table->string('provider_message_id')->nullable()->unique();
            $table->string('last_error')->nullable();
            $table->timestamp('available_at')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'available_at']);
        });

        Schema::create('whatsapp_opt_outs', function (Blueprint $table): void {
            $table->string('phone', 20)->primary();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_opt_outs');
        Schema::dropIfExists('whatsapp_messages');
        foreach (['enquiries', 'bookings'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn(['whatsapp_consented_at', 'whatsapp_consent_source']));
        }
    }
};
