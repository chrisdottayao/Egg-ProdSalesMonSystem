<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('egg_sales', function (Blueprint $table) {
            $table->dropUnique('egg_sales_date_egg_size_unique');
            $table->index(['date', 'egg_size'], 'egg_sales_date_egg_size_index');
        });
    }

    public function down(): void
    {
        Schema::table('egg_sales', function (Blueprint $table) {
            $table->dropIndex('egg_sales_date_egg_size_index');
            $table->unique(['date', 'egg_size'], 'egg_sales_date_egg_size_unique');
        });
    }
};

