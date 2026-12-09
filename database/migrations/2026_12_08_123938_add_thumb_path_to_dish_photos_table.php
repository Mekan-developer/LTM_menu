<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Превью фото блюда 400×400 для списков и карточек. Для старых фото превью делает
 * php artisan crm:dish-thumbs; пока его нет, вместо превью показывается большое фото.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dish_photos', function (Blueprint $table) {
            $table->string('thumb_path')->nullable()->after('path');
        });
    }

    public function down(): void
    {
        Schema::table('dish_photos', function (Blueprint $table) {
            $table->dropColumn('thumb_path');
        });
    }
};
