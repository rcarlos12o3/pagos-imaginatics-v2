<?php

namespace App\Http\Controllers;

use App\Models\HistorialPago;
use App\Services\ReporteFinancieroService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReporteController extends Controller
{
    /**
     * Reporte financiero: ingresos mes a mes, ingreso recurrente, proyección y cartera vencida.
     */
    public function index(Request $request): View
    {
        $reporte = new ReporteFinancieroService();

        $monedas = $reporte->monedasDisponibles();
        $moneda = in_array($request->query('moneda'), $monedas, true) ? $request->query('moneda') : 'PEN';

        // Lista de cobranza: por defecto el mes anterior (el que se está cerrando)
        $vencimientos = $reporte->vencimientosPorMes($moneda);
        $mesesCobranza = collect($vencimientos)->reject(fn ($m) => $m['sin_datos'])->pluck('etiqueta', 'mes');
        $mesAnterior = now()->subMonthNoOverflow()->format('Y-m');
        $mesCobranza = $request->query('mes_cobranza');
        if (!$mesesCobranza->has($mesCobranza)) {
            $mesCobranza = $mesesCobranza->has($mesAnterior) ? $mesAnterior : $mesesCobranza->keys()->last();
        }

        return view('reportes.index', [
            'moneda' => $moneda,
            'monedas' => $monedas,
            'simbolo' => HistorialPago::simbolo($moneda),
            'resumen' => $reporte->resumen($moneda),
            'vencimientos' => $vencimientos,
            'mesesCobranza' => $mesesCobranza,
            'mesCobranza' => $mesCobranza,
            'porCobrar' => $mesCobranza ? $reporte->porCobrarDelMes($moneda, $mesCobranza) : [],
            'inicioVencimientos' => \Carbon\Carbon::parse(ReporteFinancieroService::INICIO_SEGUIMIENTO_VENCIMIENTOS)->locale('es')->isoFormat('MMMM YYYY'),
            'ingresos' => $reporte->ingresosMensuales($moneda),
            'recurrente' => $reporte->ingresoRecurrente($moneda),
            'proyeccion' => $reporte->proyeccion($moneda),
            'cartera' => $reporte->cartera($moneda),
            'bajas' => $reporte->bajas($moneda),
            'clienteInactivo' => $reporte->serviciosConClienteInactivo($moneda),
        ]);
    }
}
