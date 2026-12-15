<?php

namespace App\Services;

use App\Models\BajaServicio;
use App\Models\ServicioContratado;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Baja de un servicio: lo cancela y guarda lo que quedó sin pagar a esa fecha.
 *
 * Cada cobro vencido hasta el día de la baja (el actual y, como el servicio se sigue dando,
 * los siguientes que también pasaron) se clasifica así:
 *  - Al vencer: el cobro es por un periodo ya usado → pérdida (se fue debiendo).
 *  - Adelantado: el cobro es por el periodo que empezaba. El último, que estaba en curso
 *    al darlo de baja, es una no renovación; los anteriores los usó completos sin pagar → pérdida.
 * El periodo en curso de un servicio al vencer no se cobra (sin prorrateo).
 */
class BajaService
{
    /** Tope de cobros a revisar, por si un servicio quedó con una fecha muy antigua */
    private const MAX_COBROS = 120;

    /**
     * @return array{periodos_perdida: int, monto_perdida: string, periodos_no_renovados: int, monto_no_renovado: string, debe_desde: ?string}
     */
    public function calcular(ServicioContratado $servicio, string $fechaBaja): array
    {
        $precio = PagoService::aCentimos($servicio->precio);
        $cobros = [];

        if ($precio > 0 && $servicio->fecha_vencimiento) {
            $fecha = $servicio->fecha_vencimiento->format('Y-m-d');
            $pendiente = max(0, $precio - PagoService::aCentimos($servicio->monto_abonado));

            while ($fecha <= $fechaBaja && count($cobros) < self::MAX_COBROS) {
                if ($pendiente > 0) {
                    $cobros[] = ['fecha' => $fecha, 'monto' => $pendiente];
                }
                if (!$servicio->auto_renovacion) {
                    break;
                }
                $fecha = PagoService::siguienteCobro($servicio, $fecha);
                $pendiente = $precio;
            }
        }

        $noRenovados = $servicio->esAdelantado() && $cobros ? [array_pop($cobros)] : [];
        $debeDesde = $cobros[0]['fecha'] ?? $noRenovados[0]['fecha'] ?? null;

        return [
            'periodos_perdida' => count($cobros),
            'monto_perdida' => PagoService::aDecimal(array_sum(array_column($cobros, 'monto'))),
            'periodos_no_renovados' => count($noRenovados),
            'monto_no_renovado' => PagoService::aDecimal(array_sum(array_column($noRenovados, 'monto'))),
            'debe_desde' => $debeDesde,
        ];
    }

    /**
     * Cancela el servicio y registra la baja.
     */
    public function darDeBaja(ServicioContratado $servicio, ?string $motivo, string $registradoPor, ?string $fechaBaja = null): BajaServicio
    {
        $fechaBaja ??= Carbon::now('America/Lima')->format('Y-m-d');

        return DB::transaction(function () use ($servicio, $motivo, $registradoPor, $fechaBaja) {
            $servicio = ServicioContratado::whereKey($servicio->id)->lockForUpdate()->firstOrFail();

            if ($servicio->estado === 'cancelado') {
                throw ValidationException::withMessages(['servicio' => 'El servicio ya está dado de baja.']);
            }

            $baja = BajaServicio::create([
                'servicio_contratado_id' => $servicio->id,
                'cliente_id' => $servicio->cliente_id,
                'fecha_baja' => $fechaBaja,
                'modalidad_cobro' => $servicio->modalidad_cobro ?? ServicioContratado::MODALIDAD_VENCIDO,
                'moneda' => $servicio->moneda,
                'motivo' => $motivo,
                'registrado_por' => $registradoPor,
            ] + $this->calcular($servicio, $fechaBaja));

            $servicio->update([
                'estado' => 'cancelado',
                'motivo_suspension' => $motivo ?: 'Dado de baja',
            ]);

            return $baja;
        });
    }
}
