<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('alumno_academico', function (Blueprint $table) {
            $table->string('estudio_alumno')->nullable()->change();
            $table->string('grado_estudio')->nullable()->change();
            $table->string('institucion_educativa')->nullable()->change();
            $table->string('estado')->nullable()->change();
        });
    }

    public function down(): void {
        Schema::table('alumno_academico', function (Blueprint $table) {
            $table->string('estudio_alumno')->nullable(false)->change();
            $table->string('grado_estudio')->nullable(false)->change();
            $table->string('institucion_educativa')->nullable(false)->change();
            $table->string('estado')->nullable(false)->change();
        });
    }
};
