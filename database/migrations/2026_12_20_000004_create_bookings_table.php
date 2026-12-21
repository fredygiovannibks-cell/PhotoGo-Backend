<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->string('booking_code')->unique();
            $table->foreignId('client_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('photographer_profile_id')->constrained('photographer_profiles')->cascadeOnDelete();
            $table->foreignId('package_id')->constrained('packages')->restrictOnDelete();
            $table->dateTime('scheduled_at');
            $table->dateTime('end_at');
            $table->text('location_address')->nullable();
            $table->unsignedBigInteger('total_amount');
            $table->string('status')->default('pending_payment');
            $table->timestamps();

            $table->index(['photographer_profile_id', 'scheduled_at', 'end_at'], 'bookings_profile_schedule_idx');
            $table->index(['client_id', 'status'], 'bookings_client_status_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bookings');
    }
};
