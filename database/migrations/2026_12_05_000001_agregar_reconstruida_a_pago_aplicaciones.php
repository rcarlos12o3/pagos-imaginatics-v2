<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Aplicaciones deducidas después (pagos registrados con el sistema anterior):
        // sirven para reportes, pero no para revertir automáticamente al anular.
        if (!Schema::hasColumn('pago_aplicaciones', 'reconstruida')) {
            Schema::table('pago_aplicaciones', function (Blueprint $table) {
                $table->boolean('reconstruida')->default(false)->after('periodos_renovados');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('pago_aplicaciones', 'reconstruida')) {
            Schema::table('pago_aplicaciones', function (Blueprint $table) {
                $table->dropColumn('reconstruida');
            });
        }
    }
};
