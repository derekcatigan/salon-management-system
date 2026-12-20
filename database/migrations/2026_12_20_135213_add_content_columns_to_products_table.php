<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->decimal('stock', 12, 3)->default(0)->change();
            $table->decimal('content_amount', 12, 3)->nullable()->after('unit');
            $table->string('content_unit', 30)->nullable()->after('content_amount');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['content_amount', 'content_unit']);
            $table->integer('stock')->default(0)->change();
        });
    }
};
