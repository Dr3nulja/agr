<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Что именно сдали при чеке: сам чек и показания приборов на этот момент.
     * Снятие чека, новые данные и ручные правки эти записи не меняют.
     */
    public function up(): void
    {
        Schema::create('object_checks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('object_id')->index();
            $table->string('step', 10);                 // water | heat
            $table->string('user', 100)->nullable();
            $table->string('sent_to', 500)->nullable(); // адреса, если отчёт ушёл письмом
            $table->timestamps();
        });

        Schema::create('object_check_readings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('check_id')->constrained('object_checks')->cascadeOnDelete();
            $table->unsignedBigInteger('devid');
            $table->string('location', 15)->nullable();
            $table->unsignedTinyInteger('devtype');
            $table->dateTime('reading_date')->nullable();
            $table->bigInteger('value')->nullable();    // как в lastdata_N, без деления на масштаб
            $table->bigInteger('mvalue')->nullable();
            $table->bigInteger('prev_value')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('object_check_readings');
        Schema::dropIfExists('object_checks');
    }
};
