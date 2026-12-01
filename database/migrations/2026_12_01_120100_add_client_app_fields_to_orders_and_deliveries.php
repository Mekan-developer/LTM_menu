<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Заказ из приложения клиента: подробности адреса, сдача для курьера и защита от повторной отправки. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->uuid('client_request_id')->nullable(); // один и тот же запрос приложения — один заказ
            $table->unique(['guest_id', 'client_request_id']);
        });

        Schema::table('deliveries', function (Blueprint $table) {
            $table->string('entrance', 20)->nullable();
            $table->string('floor', 10)->nullable();
            $table->string('apartment', 20)->nullable();
            $table->string('landmark', 200)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->unsignedInteger('change_from')->nullable(); // с какой суммы нужна сдача, в тенге
        });
    }

    public function down(): void
    {
        Schema::table('deliveries', function (Blueprint $table) {
            $table->dropColumn(['entrance', 'floor', 'apartment', 'landmark', 'latitude', 'longitude', 'change_from']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropUnique(['guest_id', 'client_request_id']);
            $table->dropColumn('client_request_id');
        });
    }
};
