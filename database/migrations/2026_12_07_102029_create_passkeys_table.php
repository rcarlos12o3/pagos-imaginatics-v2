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
        // La tabla usuarios existe desde el sistema anterior; solo se crea en bases nuevas (p. ej. tests)
        if (!Schema::hasTable('usuarios')) {
            Schema::create('usuarios', function (Blueprint $table) {
                $table->integer('id', true);
                $table->string('celular', 15)->unique();
                $table->string('password_hash');
                $table->string('nombre', 100);
                $table->boolean('activo')->default(true);
                $table->boolean('primera_vez')->default(true);
                $table->timestamp('ultimo_acceso')->nullable();
                $table->integer('intentos_fallidos')->default(0);
                $table->timestamp('bloqueado_hasta')->nullable();
                $table->timestamp('fecha_creacion')->nullable()->useCurrent();
                $table->timestamp('fecha_actualizacion')->nullable()->useCurrent();
            });
        }

        Schema::create('passkeys', function (Blueprint $table) {
            $table->id();
            // usuarios.id es INT (tabla heredada), no BIGINT: la clave foránea debe ser del mismo tipo
            $table->integer('user_id');
            $table->foreign('user_id')->references('id')->on('usuarios')->cascadeOnDelete();
            $table->string('name');
            $table->string('credential_id')->unique();
            $table->json('credential');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('passkeys');
    }
};
