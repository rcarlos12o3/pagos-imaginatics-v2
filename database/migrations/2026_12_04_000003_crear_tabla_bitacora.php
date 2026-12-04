<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('bitacora')) {
            return;
        }

        // Sin claves foráneas a propósito: el registro debe sobrevivir aunque se borre la entidad.
        Schema::create('bitacora', function (Blueprint $table) {
            $table->id();
            $table->dateTime('fecha')->index();
            $table->string('accion', 20)->index();          // creado, modificado, eliminado, anulado
            $table->string('entidad', 30);                  // cliente, servicio, pago, catalogo
            $table->unsignedBigInteger('entidad_id');
            $table->string('descripcion', 255);             // a qué registro se refiere, legible
            $table->json('cambios')->nullable();            // {campo: [antes, después]}
            $table->string('origen', 255)->nullable();      // pantalla/ruta o comando que hizo el cambio
            $table->string('contexto', 255)->nullable();    // p. ej. "Por el pago #120"
            $table->string('usuario', 100)->nullable();
            $table->string('ip', 45)->nullable();

            $table->index(['entidad', 'entidad_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bitacora');
    }
};
