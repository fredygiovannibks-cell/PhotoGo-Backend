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
        Schema::table('photographer_profiles', function (Blueprint $table): void {
            $table->unsignedInteger('experience_years')->nullable()->default(0)->after('category');
            $table->boolean('is_available')->default(true)->after('experience_years');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('photographer_profiles', function (Blueprint $table): void {
            $table->dropColumn(['experience_years', 'is_available']);
        });
    }
};
