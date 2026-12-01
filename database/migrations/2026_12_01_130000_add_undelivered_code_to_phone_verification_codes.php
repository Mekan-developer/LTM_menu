<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Код, который не удалось отправить SMS: его видит сотрудник в «Настройках». Хранится зашифрованным. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('phone_verification_codes', function (Blueprint $table) {
            $table->text('undelivered_code')->nullable()->after('code_hash');
        });
    }

    public function down(): void
    {
        Schema::table('phone_verification_codes', function (Blueprint $table) {
            $table->dropColumn('undelivered_code');
        });
    }
};
