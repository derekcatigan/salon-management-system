<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('promo_targets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('promo_id')->constrained('promos')->cascadeOnDelete();
            $table->uuid('target_id');
            $table->enum('target_type', ['service', 'product']);
            $table->timestamps();
            $table->unique(['promo_id', 'target_id', 'target_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('promo_targets');
    }
};
