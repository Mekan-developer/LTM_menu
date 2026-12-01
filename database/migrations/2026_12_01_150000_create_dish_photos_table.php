<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Несколько фото у блюда (до 10). Единственное прежнее фото становится главным. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dish_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dish_id')->constrained()->cascadeOnDelete();
            $table->string('path')->nullable(); // пусто, пока очередь конвертирует снимок в WebP
            $table->unsignedSmallInteger('sort')->default(0); // первое по порядку — главное
            $table->timestamps();

            $table->index(['dish_id', 'sort']);
        });

        DB::table('dishes')->whereNotNull('photo_path')->orderBy('id')->each(function (object $dish) {
            DB::table('dish_photos')->insert([
                'dish_id' => $dish->id, 'path' => $dish->photo_path, 'sort' => 0,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        Schema::table('dishes', function (Blueprint $table) {
            $table->dropColumn('photo_path');
        });
    }

    /** Откат оставляет только главное фото: остальные в старой схеме хранить негде. */
    public function down(): void
    {
        Schema::table('dishes', function (Blueprint $table) {
            $table->string('photo_path')->nullable();
        });

        DB::table('dish_photos')->whereNotNull('path')->orderByDesc('sort')->orderByDesc('id')->get()
            ->each(fn (object $photo) => DB::table('dishes')->where('id', $photo->dish_id)->update(['photo_path' => $photo->path]));

        Schema::dropIfExists('dish_photos');
    }
};
