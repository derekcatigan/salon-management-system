<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->string('service_name')->nullable()->change();
            $table->string('service_category')->nullable()->change();
            $table->decimal('service_price', 10, 2)->default(0)->change();
            $table->unsignedInteger('service_duration')->default(0)->change();
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->string('service_name')->nullable(false)->change();
            $table->string('service_category')->nullable(false)->change();
            $table->decimal('service_price', 10, 2)->default(null)->change();
            $table->unsignedInteger('service_duration')->default(null)->change();
        });
    }
};
