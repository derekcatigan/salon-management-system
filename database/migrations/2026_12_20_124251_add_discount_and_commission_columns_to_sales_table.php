<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->decimal('percentage_discount', 10, 2)->default(0)->after('discount');
            $table->decimal('referral_discount', 10, 2)->default(0)->after('percentage_discount');
            $table->string('referral_name')->nullable()->after('referral_discount');
            $table->decimal('commission', 10, 2)->default(0)->after('referral_name');
            $table->enum('commission_type', ['fixed', 'percentage'])->default('fixed')->after('commission');
            $table->string('commission_note')->nullable()->after('commission_type');
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropColumn([
                'percentage_discount', 'referral_discount', 'referral_name',
                'commission', 'commission_type', 'commission_note',
            ]);
        });
    }
};
