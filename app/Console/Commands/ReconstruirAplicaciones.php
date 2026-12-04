<?php

namespace App\Console\Commands;

use App\Models\HistorialPago;
use App\Models\PagoAplicacion;
use App\Models\ServicioContratado;
use App\Services\PagoService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Deduce qué vencimiento cubrió cada pago registrado con el sistema anterior (sin
 * pago_aplicaciones), para que cuente en el reporte "previsto frente a cobrado".
 *
 * El sistema anterior, por cada servicio del pago, sumaba el monto al abono: si cubría
 * el precio adelantaba el vencimiento un periodo y dejaba el abono en 0; si no, solo
 * acumulaba. Partiendo del estado actual de cada servicio se deshace pago por pago,
 * del más nuevo al más antiguo, y así se sabe qué vencimiento cubrió cada uno.
 *
 * No modifica servicios ni pagos: solo crea las aplicaciones, marcadas como reconstruidas.
 */
class ReconstruirAplicaciones extends Command
{
    protected $signature = 'pagos:reconstruir-aplicaciones
                            {--desde=2026-12-01 : Pagos con fecha de pago desde este día}
                            {--aplicar : Guardar (sin esta opción solo se muestra lo deducido)}';

    protected $description = 'Deduce qué vencimiento cubrió cada pago del sistema anterior, para el reporte por vencimiento';

    public function handle(): int
    {
        $desde = Carbon::parse($this->option('desde'))->format('Y-m-d');

        $candidatos = HistorialPago::vigentes()
            ->with('cliente:id,razon_social')
            ->where('fecha_pago', '>=', $desde)
            ->doesntHave('aplicaciones')
            ->orderBy('id')
            ->get()
            ->filter(fn ($p) => !empty($p->servicios_pagados));

        if ($candidatos->isEmpty()) {
            $this->info("No hay pagos desde {$desde} sin el dato de vencimiento.");
            return self::SUCCESS;
        }

        $servicioIds = $candidatos->flatMap(fn ($p) => array_map('intval', $p->servicios_pagados))->unique();
        $servicios = ServicioContratado::with('catalogoServicio')->whereIn('id', $servicioIds)->get()->keyBy('id');

        // Pagos que pueden haber cambiado esos servicios, desde el primer candidato
        $posteriores = HistorialPago::with('aplicaciones')
            ->where('id', '>=', $candidatos->min('id'))
            ->orderByDesc('id')
            ->get();

        $nuevas = [];
        $advertencias = [];

        foreach ($servicioIds as $servicioId) {
            $servicio = $servicios->get($servicioId);
            if (!$servicio) {
                $advertencias[] = "Servicio #{$servicioId}: ya no existe; sus pagos se omiten.";
                continue;
            }

            $nuevas = array_merge($nuevas, $this->deshacer($servicio, $posteriores, $candidatos, $desde, $advertencias));
        }

        $this->mostrar($nuevas, $candidatos, $servicios);

        foreach ($advertencias as $a) {
            $this->warn($a);
        }

        if (!$nuevas) {
            $this->info('No hay nada que guardar.');
            return self::SUCCESS;
        }

        if (!$this->option('aplicar')) {
            $this->newLine();
            $this->comment(count($nuevas) . ' aplicaciones deducidas. Revise y ejecute con --aplicar para guardarlas.');
            return self::SUCCESS;
        }

        DB::transaction(function () use ($nuevas) {
            foreach ($nuevas as $n) {
                PagoAplicacion::create($n['datos']);
            }
        });

        $this->info('Listo: ' . count($nuevas) . ' aplicaciones guardadas (marcadas como reconstruidas).');

        return self::SUCCESS;
    }

    /**
     * Recorre los pagos del servicio del más nuevo al más antiguo, deshaciendo su efecto.
     */
    private function deshacer(ServicioContratado $servicio, Collection $pagos, Collection $candidatos, string $desde, array &$advertencias): array
    {
        $nombre = ($servicio->catalogoServicio->nombre ?? 'Servicio') . " #{$servicio->id}";
        $precio = PagoService::aCentimos($servicio->precio);
        $fecha = $servicio->fecha_vencimiento?->format('Y-m-d');
        $abono = PagoService::aCentimos($servicio->monto_abonado);
        $resultado = [];

        if (!$fecha) {
            $advertencias[] = "{$nombre}: no tiene fecha de vencimiento; sus pagos se omiten.";
            return [];
        }

        foreach ($pagos as $pago) {
            if (!in_array($servicio->id, array_map('intval', $pago->servicios_pagados ?? []), true)) {
                continue;
            }

            $aplicacion = $pago->aplicaciones->firstWhere('servicio_contratado_id', $servicio->id);

            if ($aplicacion) {
                // Pago con dato exacto: un pago nuevo anulado ya se revirtió, no cambia el estado
                if (!$pago->estaAnulado() || $aplicacion->reconstruida) {
                    $fecha = $aplicacion->fecha_vencimiento_anterior?->format('Y-m-d') ?? $fecha;
                    $abono = PagoService::aCentimos($aplicacion->monto_abonado_anterior);
                }
                continue;
            }

            // Pago del sistema anterior (aunque esté anulado, su efecto sigue en el servicio)
            $monto = PagoService::aCentimos($pago->monto_pagado);
            $registrar = $candidatos->contains('id', $pago->id) && $pago->fecha_pago->format('Y-m-d') >= $desde;

            if ($abono > 0) {
                // Después de este pago quedó abono: fue un pago parcial
                $abonoAntes = $abono - $monto;
                if ($abonoAntes < 0) {
                    $advertencias[] = "{$nombre}: el abono actual no cuadra con el pago #{$pago->id} (¿se editó el servicio a mano?). Se omiten este pago y los anteriores de este servicio.";
                    break;
                }
                $datos = $this->datos($pago, $servicio, $monto, $abonoAntes, $abono, $fecha, $fecha, 0);
                $abono = $abonoAntes;
            } else {
                // El abono quedó en 0: el pago completó el periodo y adelantó el vencimiento
                $fechaAntes = $servicio->auto_renovacion ? PagoService::vencimientoAnterior($fecha, $servicio->periodo_facturacion) : $fecha;
                // Lo abonado antes no se conoce: lo mínimo que, sumado al pago, cubre el precio
                $abonoAntes = max(0, $precio - $monto);
                $datos = $this->datos($pago, $servicio, $precio - $abonoAntes, $abonoAntes, 0, $fechaAntes, $fecha, $servicio->auto_renovacion ? 1 : 0);
                $fecha = $fechaAntes;
                $abono = $abonoAntes;
            }

            if ($registrar) {
                $resultado[] = ['servicio' => $nombre, 'precio' => $precio, 'datos' => $datos];
            }
        }

        return $resultado;
    }

    private function datos(HistorialPago $pago, ServicioContratado $servicio, int $monto, int $abonoAntes, int $abonoDespues, string $fechaAntes, string $fechaDespues, int $periodos): array
    {
        return [
            'pago_id' => $pago->id,
            'servicio_contratado_id' => $servicio->id,
            'monto' => PagoService::aDecimal($monto),
            'monto_abonado_anterior' => PagoService::aDecimal($abonoAntes),
            'monto_abonado_nuevo' => PagoService::aDecimal($abonoDespues),
            'fecha_vencimiento_anterior' => $fechaAntes,
            'fecha_vencimiento_nueva' => $fechaDespues,
            'fecha_ultima_factura_anterior' => null,
            'periodos_renovados' => $periodos,
            'reconstruida' => true,
        ];
    }

    private function mostrar(array $nuevas, Collection $candidatos, Collection $servicios): void
    {
        $filas = collect($nuevas)
            ->sortBy(fn ($n) => $n['datos']['pago_id'])
            ->map(function ($n) use ($candidatos) {
                $d = $n['datos'];
                $pago = $candidatos->firstWhere('id', $d['pago_id']);
                $vence = Carbon::parse($d['fecha_vencimiento_anterior'])->format('d/m/Y');
                $completo = $d['monto_abonado_nuevo'] === '0.00';

                return [
                    "#{$pago->id}",
                    $pago->fecha_pago->format('d/m/Y'),
                    mb_strimwidth($pago->cliente->razon_social ?? '', 0, 30, '…'),
                    $n['servicio'],
                    number_format((float) $pago->monto_pagado, 2),
                    $completo ? "Pagó el vencimiento del {$vence}" : "Abono de {$d['monto']} al vencimiento del {$vence}",
                ];
            });

        $this->table(['Pago', 'Fecha', 'Cliente', 'Servicio', 'Monto', 'Deducción'], $filas->all());

        // Pagos de varios servicios: el sistema anterior abonaba el monto completo a cada uno
        foreach ($candidatos as $pago) {
            $ids = array_map('intval', $pago->servicios_pagados);
            if (count($ids) > 1) {
                $suma = collect($ids)->sum(fn ($id) => (float) ($servicios[$id]->precio ?? 0));
                if (abs($suma - (float) $pago->monto_pagado) > 0.009) {
                    $this->warn("Pago #{$pago->id}: cubrió " . count($ids) . " servicios que suman " . number_format($suma, 2)
                        . ' pero el pago fue de ' . number_format((float) $pago->monto_pagado, 2) . '. El sistema anterior abonó el monto completo a cada servicio: revise esos servicios.');
                }
            }
        }
    }
}
