<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\HistorialPago;
use App\Models\ServicioContratado;
use App\Services\ReporteFinancieroService;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Dashboard: lo que hay que mirar hoy. Usa los servicios contratados y los pagos
 * (los mismos datos y cálculos de Reportes), no las columnas antiguas de clientes.
 */
class DashboardController extends Controller
{
    /** Ventana de la lista "para cobrar": vencidos recientes y los que vencen pronto */
    public const DIAS_ATRAS = 30;
    public const DIAS_ADELANTE = 7;

    public function index(): View
    {
        $reporte = new ReporteFinancieroService();
        $mesActual = now()->format('Y-m');

        // Indicadores por moneda (nunca se suman soles con dólares)
        $indicadores = collect($reporte->monedasDisponibles())->mapWithKeys(function ($moneda) use ($reporte, $mesActual) {
            $vencimientosMes = collect($reporte->vencimientosPorMes($moneda, 1))->firstWhere('mes', $mesActual);

            return [$moneda => [
                'simbolo' => HistorialPago::simbolo($moneda),
                'resumen' => $reporte->resumen($moneda),
                'mes' => $vencimientosMes,
                'cartera' => $reporte->cartera($moneda, 0),
                'recurrente' => $reporte->ingresoRecurrente($moneda),
            ]];
        });

        $hoy = today();
        $paraCobrar = ServicioContratado::with(['cliente:id,razon_social,ruc,whatsapp', 'catalogoServicio:id,nombre'])
            ->where('estado', 'activo')
            ->whereHas('cliente', fn ($q) => $q->where('activo', true))
            ->whereBetween('fecha_vencimiento', [$hoy->copy()->subDays(self::DIAS_ATRAS), $hoy->copy()->addDays(self::DIAS_ADELANTE)])
            ->whereColumn('monto_abonado', '<', 'precio')
            ->orderBy('fecha_vencimiento')
            ->get()
            ->map(function ($s) use ($hoy) {
                $s->saldo = max(0, round((float) $s->precio - (float) $s->monto_abonado, 2));
                $s->dias = (int) $hoy->diffInDays($s->fecha_vencimiento, false); // negativo = atrasado
                return $s;
            });

        $ultimosPagos = HistorialPago::vigentes()
            ->with('cliente:id,razon_social')
            ->orderByDesc('fecha_pago')
            ->orderByDesc('id')
            ->limit(6)
            ->get();

        return view('dashboard.index', [
            'indicadores' => $indicadores,
            'paraCobrar' => $paraCobrar,
            'ultimosPagos' => $ultimosPagos,
            'clientesActivos' => Cliente::activos()->count(),
            'enviosHoy' => DB::table('envios_whatsapp')->whereDate('fecha_envio', $hoy)->count(),
            'enviosMes' => DB::table('envios_whatsapp')->whereYear('fecha_envio', $hoy->year)->whereMonth('fecha_envio', $hoy->month)->count(),
            'diasAtras' => self::DIAS_ATRAS,
            'diasAdelante' => self::DIAS_ADELANTE,
        ]);
    }
}
