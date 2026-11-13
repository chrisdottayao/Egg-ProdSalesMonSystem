<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('egg_grading_daily', function (Blueprint $table) {
            $table->decimal('unit_price', 8, 2)->nullable()->after('total_pcs');
            $table->decimal('estimated_revenue', 10, 2)->nullable()->after('unit_price');
        });
    }

    public function down(): void
    {
        Schema::table('egg_grading_daily', function (Blueprint $table) {
            $table->dropColumn(['unit_price', 'estimated_revenue']);
        });
    }
};

