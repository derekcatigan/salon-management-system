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
        Schema::table('booking_schedules', function (Blueprint $table) {
            $table->unsignedSmallInteger('max_bookings')->default(1)->after('is_available');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('booking_schedules', function (Blueprint $table) {
            $table->dropColumn('max_bookings');
        });
    }
};
