<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * - Modalidad de cobro de cada servicio: al vencer (paga el periodo ya usado) o
 *   adelantado (paga el periodo que va a usar). Los servicios existentes son "al vencer".
 * - Bajas de servicios: al cancelar un servicio se guarda lo que quedó sin pagar,
 *   separado en pérdida (servicio usado sin pagar) y no renovación (adelantado que no pagó).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('servicios_contratados', 'modalidad_cobro')) {
            Schema::table('servicios_contratados', function (Blueprint $table) {
                $table->string('modalidad_cobro', 20)->default('vencido')->after('periodo_facturacion');
            });
        }

        if (!Schema::hasTable('bajas_servicio')) {
            Schema::create('bajas_servicio', function (Blueprint $table) {
                $table->id();
                // Mismo tipo que el id referenciado: en producción las tablas heredadas usan INT
                $this->columnaId($table, 'servicio_contratado_id', 'servicios_contratados');
                $this->columnaId($table, 'cliente_id', 'clientes');
                $table->date('fecha_baja')->index();
                $table->string('modalidad_cobro', 20);
                $table->string('moneda', 10);
                $table->text('motivo')->nullable();
                $table->unsignedSmallInteger('periodos_perdida')->default(0);
                $table->decimal('monto_perdida', 10, 2)->default(0);
                $table->unsignedSmallInteger('periodos_no_renovados')->default(0);
                $table->decimal('monto_no_renovado', 10, 2)->default(0);
                $table->date('debe_desde')->nullable();
                $table->string('registrado_por', 255)->nullable();
                $table->timestamp('creado_en')->useCurrent();

                $table->foreign('servicio_contratado_id')->references('id')->on('servicios_contratados');
                $table->foreign('cliente_id')->references('id')->on('clientes');
                $table->unique('servicio_contratado_id');
            });
        }
    }

    private function columnaId(Blueprint $table, string $columna, string $tablaReferenciada): void
    {
        $tipo = 'bigint unsigned';
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'])) {
            $tipo = strtolower(DB::selectOne(
                'SELECT COLUMN_TYPE AS tipo FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                [$tablaReferenciada, 'id']
            )->tipo);
        }

        $unsigned = str_contains($tipo, 'unsigned');
        if (str_starts_with($tipo, 'bigint')) {
            $table->bigInteger($columna, false, $unsigned);
        } else {
            $table->integer($columna, false, $unsigned);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bajas_servicio');

        if (Schema::hasColumn('servicios_contratados', 'modalidad_cobro')) {
            Schema::table('servicios_contratados', function (Blueprint $table) {
                $table->dropColumn('modalidad_cobro');
            });
        }
    }
};
