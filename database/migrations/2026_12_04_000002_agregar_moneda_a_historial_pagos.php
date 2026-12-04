<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Re-ejecutable: si falló a medias, se puede volver a correr
        if (!Schema::hasColumn('historial_pagos', 'moneda')) {
            Schema::table('historial_pagos', function (Blueprint $table) {
                $table->string('moneda', 3)->default('PEN')->after('monto_pagado')->index();
            });
        }

        // Rellenar pagos existentes con la moneda de los servicios a los que se aplicaron.
        // Los pagos sin servicios vinculados quedan en PEN (valor por defecto).
        $monedaPorServicio = DB::table('servicios_contratados')->pluck('moneda', 'id');

        DB::table('historial_pagos')
            ->whereNotNull('servicios_pagados')
            ->orderBy('id')
            ->select('id', 'servicios_pagados')
            ->each(function ($pago) use ($monedaPorServicio) {
                $ids = json_decode($pago->servicios_pagados, true) ?: [];
                $monedas = collect($ids)
                    ->map(fn ($id) => $monedaPorServicio[$id] ?? null)
                    ->filter()
                    ->unique()
                    ->values();

                if ($monedas->count() === 1) {
                    DB::table('historial_pagos')->where('id', $pago->id)->update(['moneda' => $monedas[0]]);
                } elseif ($monedas->count() > 1) {
                    Log::warning('Pago con servicios en monedas distintas; se deja en PEN', [
                        'pago_id' => $pago->id,
                        'monedas' => $monedas->all(),
                    ]);
                }
            });
    }

    public function down(): void
    {
        if (Schema::hasColumn('historial_pagos', 'moneda')) {
            Schema::table('historial_pagos', function (Blueprint $table) {
                $table->dropIndex(['moneda']);
                $table->dropColumn('moneda');
            });
        }
    }
};
