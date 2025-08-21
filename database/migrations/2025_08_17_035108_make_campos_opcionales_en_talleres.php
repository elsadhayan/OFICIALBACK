<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('talleres', function (Blueprint $table) {
            $table->date('fecha_inicio')->nullable()->change();
            $table->date('fecha_final')->nullable()->change();
            $table->string('horario', 255)->nullable()->change();
            $table->unsignedBigInteger('maestro_id')->nullable()->change();
            $table->unsignedBigInteger('salon_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('talleres', function (Blueprint $table) {
            $table->date('fecha_inicio')->nullable(false)->change();
            $table->date('fecha_final')->nullable(false)->change();
            $table->string('horario', 255)->nullable(false)->change();
            $table->unsignedBigInteger('maestro_id')->nullable(false)->change();
            $table->unsignedBigInteger('salon_id')->nullable(false)->change();
        });
    }
};
