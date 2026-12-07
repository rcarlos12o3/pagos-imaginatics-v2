<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Período de facturación "trienal" (cada 3 años).
 * En MySQL la columna es un ENUM; en otras bases (tests) es texto y no hace falta cambiarla.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE servicios_contratados MODIFY periodo_facturacion ENUM('mensual','trimestral','semestral','anual','trienal') NOT NULL");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE servicios_contratados MODIFY periodo_facturacion ENUM('mensual','trimestral','semestral','anual') NOT NULL");
        }
    }
};
