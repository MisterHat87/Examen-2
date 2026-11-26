<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('clientes', function (Blueprint $table) {
            $table->string('nombre');
            $table->string('correo')->unique();
        });

        Schema::table('guias', function (Blueprint $table) {
            $table->string('nombre');
            $table->string('telefono');
        });

        Schema::table('tours', function (Blueprint $table) {
            $table->string('nombre');
            $table->unsignedInteger('duracionHoras');
        });

        Schema::table('salidas', function (Blueprint $table) {
            $table->dateTime('fecha')->useCurrent();
            $table->foreignId('guia_id')->nullable()->constrained('guias')->nullOnDelete();
            $table->dropForeign(['tour_id']);
            $table->unsignedBigInteger('tour_id')->nullable(false)->change();
            $table->foreign('tour_id')->references('id')->on('tours')->cascadeOnDelete();
        });

        Schema::table('reservas', function (Blueprint $table) {
            $table->dateTime('fecha')->useCurrent();
            $table->unsignedBigInteger('cliente_id')->nullable(false)->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('reservas', function (Blueprint $table) {
            $table->dropColumn('fecha');
            $table->unsignedBigInteger('cliente_id')->nullable()->change();
        });

        Schema::table('salidas', function (Blueprint $table) {
            $table->dropConstrainedForeignId('guia_id');
            $table->dropColumn('fecha');
            $table->dropForeign(['tour_id']);
            $table->unsignedBigInteger('tour_id')->nullable()->change();
            $table->foreign('tour_id')->references('id')->on('tours');
        });

        Schema::table('tours', function (Blueprint $table) {
            $table->dropColumn(['nombre', 'duracionHoras']);
        });

        Schema::table('guias', function (Blueprint $table) {
            $table->dropColumn(['nombre', 'telefono']);
        });

        Schema::table('clientes', function (Blueprint $table) {
            $table->dropUnique(['correo']);
            $table->dropColumn(['nombre', 'correo']);
        });
    }
};
