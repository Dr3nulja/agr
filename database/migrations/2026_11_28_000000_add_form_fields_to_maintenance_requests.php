<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Hooldus из приложения 1.2: после «вода / тепло + адрес» монтажник заполняет
     * ту же форму, что и при установке (квартира, QR, поля прибора, фото, подпись).
     * Все колонки nullable: старое приложение 1.1 шлёт только kind/address/comment.
     */
    public function up(): void
    {
        Schema::table('maintenance_requests', function (Blueprint $table) {
            $table->string('action_type', 10)->nullable()->after('kind');
            $table->string('apartment', 50)->nullable()->after('address');
            $table->string('qr_id', 100)->nullable()->after('apartment');
            $table->string('last_reading', 50)->nullable()->after('qr_id');
            $table->json('data')->nullable()->after('last_reading');
            $table->string('photo_before')->nullable()->after('data');
            $table->string('photo_after')->nullable()->after('photo_before');
            $table->string('signature')->nullable()->after('photo_after');
        });
    }

    public function down(): void
    {
        Schema::table('maintenance_requests', function (Blueprint $table) {
            $table->dropColumn([
                'action_type', 'apartment', 'qr_id', 'last_reading', 'data',
                'photo_before', 'photo_after', 'signature',
            ]);
        });
    }
};
