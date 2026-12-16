<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Integración con apps aliadas (p. ej. Papeat): este sistema decide si cada cliente puede usar
 * su servicio y se lo informa a la app que lo controla.
 *
 * - apps_aliadas: cada app, con su llave de API (solo el hash) y su URL de avisos.
 * - servicios_contratados.app_aliada_id: qué app corta ese servicio (null = ninguna).
 * - servicios_contratados.prorroga_*: fecha límite nueva tras un pago parcial o una prórroga
 *   manual; vale solo para el vencimiento indicado (una por periodo).
 * - cuentas_aliadas: último estado informado por app y RUC, con su número de versión.
 * - eventos_aliados: avisos (webhooks) pendientes, entregados o fallidos.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('apps_aliadas')) {
            Schema::create('apps_aliadas', function (Blueprint $table) {
                $table->id();
                $table->string('nombre', 100);
                $table->char('token_hash', 64)->unique();
                $table->string('token_final', 4);
                $table->string('webhook_url', 500)->nullable();
                $table->text('webhook_secreto')->nullable();
                $table->boolean('activo')->default(true);
                $table->timestamp('creado_en')->nullable();
                $table->timestamp('actualizado_en')->nullable();
            });
        }

        if (!Schema::hasColumn('servicios_contratados', 'app_aliada_id')) {
            Schema::table('servicios_contratados', function (Blueprint $table) {
                $table->foreignId('app_aliada_id')->nullable()->after('modalidad_cobro')
                    ->constrained('apps_aliadas')->nullOnDelete();
                $table->date('prorroga_hasta')->nullable()->after('app_aliada_id');
                $table->date('prorroga_vencimiento')->nullable()->after('prorroga_hasta');
                $table->unsignedBigInteger('prorroga_pago_id')->nullable()->after('prorroga_vencimiento');
            });
        }

        if (!Schema::hasTable('cuentas_aliadas')) {
            Schema::create('cuentas_aliadas', function (Blueprint $table) {
                $table->id();
                $table->foreignId('app_aliada_id')->constrained('apps_aliadas')->cascadeOnDelete();
                // Mismo tipo que clientes.id: en producción las tablas heredadas usan INT
                $this->columnaId($table, 'cliente_id', 'clientes');
                $table->string('estado', 20);
                $table->string('acceso', 20);
                $table->unsignedInteger('version')->default(1);
                $table->char('huella', 64);
                $table->json('datos')->nullable();
                $table->timestamp('actualizado_en')->nullable();

                $table->foreign('cliente_id')->references('id')->on('clientes')->cascadeOnDelete();
                $table->unique(['app_aliada_id', 'cliente_id']);
            });
        }

        if (!Schema::hasTable('eventos_aliados')) {
            Schema::create('eventos_aliados', function (Blueprint $table) {
                $table->id();
                $table->string('uid', 40)->unique();
                $table->foreignId('app_aliada_id')->constrained('apps_aliadas')->cascadeOnDelete();
                $table->foreignId('cuenta_aliada_id')->constrained('cuentas_aliadas')->cascadeOnDelete();
                $table->string('evento', 40);
                $table->json('datos');
                $table->string('estado', 15)->default('pendiente');
                $table->unsignedTinyInteger('intentos')->default(0);
                $table->timestamp('proximo_intento_en')->nullable();
                $table->timestamp('entregado_en')->nullable();
                $table->unsignedSmallInteger('ultima_respuesta')->nullable();
                $table->string('ultimo_error', 500)->nullable();
                $table->timestamp('creado_en')->nullable();

                $table->index(['estado', 'proximo_intento_en']);
            });
        }

        // WhatsApp que las apps muestran al cliente cortado (editable en Configuración)
        if (Schema::hasTable('configuracion') && !DB::table('configuracion')->where('clave', 'contacto_whatsapp_aliados')->exists()) {
            DB::table('configuracion')->insert([
                'clave' => 'contacto_whatsapp_aliados',
                'valor' => '51989613295',
                'descripcion' => 'WhatsApp de contacto que las apps aliadas muestran al cliente',
            ]);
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
        Schema::dropIfExists('eventos_aliados');
        Schema::dropIfExists('cuentas_aliadas');

        if (Schema::hasColumn('servicios_contratados', 'app_aliada_id')) {
            Schema::table('servicios_contratados', function (Blueprint $table) {
                $table->dropConstrainedForeignId('app_aliada_id');
                $table->dropColumn(['prorroga_hasta', 'prorroga_vencimiento', 'prorroga_pago_id']);
            });
        }

        Schema::dropIfExists('apps_aliadas');
        DB::table('configuracion')->where('clave', 'contacto_whatsapp_aliados')->delete();
    }
};
