<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Cada paso comprueba si ya existe: en MySQL los cambios de estructura no son
        // transaccionales, así que si la migración falla a medias se puede volver a ejecutar.
        Schema::table('historial_pagos', function (Blueprint $table) {
            // Los pagos ya no se eliminan: se anulan dejando rastro
            if (!Schema::hasColumn('historial_pagos', 'estado')) {
                $table->string('estado', 20)->default('registrado')->index();
            }
            if (!Schema::hasColumn('historial_pagos', 'anulado_por')) {
                $table->string('anulado_por', 255)->nullable();
            }
            if (!Schema::hasColumn('historial_pagos', 'anulado_en')) {
                $table->timestamp('anulado_en')->nullable();
            }
            if (!Schema::hasColumn('historial_pagos', 'motivo_anulacion')) {
                $table->text('motivo_anulacion')->nullable();
            }

            // Evita registrar dos veces el mismo envío del formulario
            if (!Schema::hasColumn('historial_pagos', 'idempotency_key')) {
                $table->string('idempotency_key', 36)->nullable()->unique();
            }
        });

        // Detalle de cuánto de cada pago se aplicó a cada servicio, con el estado
        // del servicio antes y después, para poder revertir una anulación con exactitud.
        // Una tabla a medio crear (falló al agregar las FK) se recrea, solo si está vacía
        if (Schema::hasTable('pago_aplicaciones')) {
            if (DB::table('pago_aplicaciones')->exists()) {
                throw new RuntimeException('pago_aplicaciones ya existe y tiene datos: revisar manualmente antes de migrar.');
            }
            Schema::drop('pago_aplicaciones');
        }

        Schema::create('pago_aplicaciones', function (Blueprint $table) {
            $table->id();
            // Mismo tipo que el id referenciado: en producción las tablas heredadas usan INT
            $this->columnaId($table, 'pago_id', 'historial_pagos');
            $this->columnaId($table, 'servicio_contratado_id', 'servicios_contratados');
            $table->decimal('monto', 10, 2);
            $table->decimal('monto_abonado_anterior', 10, 2);
            $table->decimal('monto_abonado_nuevo', 10, 2);
            $table->date('fecha_vencimiento_anterior')->nullable();
            $table->date('fecha_vencimiento_nueva')->nullable();
            $table->date('fecha_ultima_factura_anterior')->nullable();
            $table->unsignedSmallInteger('periodos_renovados')->default(0);
            $table->timestamp('creado_en')->useCurrent();

            $table->foreign('pago_id')->references('id')->on('historial_pagos');
            $table->foreign('servicio_contratado_id')->references('id')->on('servicios_contratados');
            $table->index(['servicio_contratado_id', 'id']);
        });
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
        Schema::dropIfExists('pago_aplicaciones');

        Schema::table('historial_pagos', function (Blueprint $table) {
            $table->dropUnique(['idempotency_key']);
            $table->dropIndex(['estado']);
            $table->dropColumn(['estado', 'anulado_por', 'anulado_en', 'motivo_anulacion', 'idempotency_key']);
        });
    }
};
