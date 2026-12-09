<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Состав блюда с точностью до 0,1 г (0.0001 кг): специи кладут по 0,5–1,5 г,
 * а при трёх знаках 1,5 г молча превращались в 2 г.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dish_ingredients', function (Blueprint $table) {
            $table->decimal('quantity', 11, 4)->change();
        });
    }

    public function down(): void
    {
        Schema::table('dish_ingredients', function (Blueprint $table) {
            $table->decimal('quantity', 10, 3)->change();
        });
    }
};
