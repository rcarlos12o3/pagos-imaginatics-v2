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

        return view('reportes.index', [
            'moneda' => $moneda,
            'monedas' => $monedas,
            'simbolo' => HistorialPago::simbolo($moneda),
            'resumen' => $reporte->resumen($moneda),
            'vencimientos' => $reporte->vencimientosPorMes($moneda),
            'inicioVencimientos' => \Carbon\Carbon::parse(ReporteFinancieroService::INICIO_SEGUIMIENTO_VENCIMIENTOS)->locale('es')->isoFormat('MMMM YYYY'),
            'ingresos' => $reporte->ingresosMensuales($moneda),
            'recurrente' => $reporte->ingresoRecurrente($moneda),
            'proyeccion' => $reporte->proyeccion($moneda),
            'cartera' => $reporte->cartera($moneda),
            'clienteInactivo' => $reporte->serviciosConClienteInactivo($moneda),
        ]);
    }
}
