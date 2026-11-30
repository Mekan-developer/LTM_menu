<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->string('guest_key', 64)->nullable(); // хеш cookie телефона, с которого гость заказал по QR
            $table->timestamp('guest_edited_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn(['guest_key', 'guest_edited_at']);
        });
    }
};
