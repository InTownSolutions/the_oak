<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_write_locks', function (Blueprint $table): void {
            $table->unsignedInteger('id')->primary();
        });
        DB::table('booking_write_locks')->insert(['id' => 1]);

        Schema::table('bookings', function (Blueprint $table): void {
            $table->dropUnique(['banquet_event_date', 'banquet_hall']);
            $table->index(['banquet_event_date', 'banquet_hall', 'status'], 'bookings_availability_index');
        });
    }

    public function down(): void
    {
        // Restoring the old constraint is unsafe once multiple drafts share a date.
        if (DB::table('bookings')->whereNotNull('banquet_event_date')->whereNotNull('banquet_hall')
            ->groupBy('banquet_event_date', 'banquet_hall')->havingRaw('COUNT(*) > 1')->exists()) {
            throw new RuntimeException('Cannot roll back while bookings share a hall and date. Keep the current schema to preserve these bookings.');
        }

        Schema::table('bookings', function (Blueprint $table): void {
            $table->unique(['banquet_event_date', 'banquet_hall']);
            $table->dropIndex('bookings_availability_index');
        });
        Schema::dropIfExists('booking_write_locks');
    }
};
