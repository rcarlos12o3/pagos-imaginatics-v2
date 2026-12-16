<?php

namespace App\Http\Controllers;

use App\Models\CatalogoServicio;
use App\Models\Cliente;
use App\Models\AppAliada;
use App\Models\ServicioContratado;
use App\Services\Aliados\EstadoAcceso;
use App\Services\BajaService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Illuminate\Http\RedirectResponse;
use Carbon\Carbon;

class ServicioContratadoController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): View
    {
        // Primero los activos, luego suspendidos y cancelados; dentro, por vencimiento
        $query = ServicioContratado::with(['cliente', 'catalogoServicio'])
            ->orderByRaw("CASE estado WHEN 'activo' THEN 0 WHEN 'suspendido' THEN 1 ELSE 2 END")
            ->orderBy('fecha_vencimiento', 'asc');

        // Filtro de búsqueda por RUC, razón social o nombre comercial
        if ($request->filled('buscar')) {
            $buscar = $request->buscar;
            $query->whereHas('cliente', function ($q) use ($buscar) {
                $q->where('ruc', 'LIKE', "%{$buscar}%")
                  ->orWhere('razon_social', 'LIKE', "%{$buscar}%")
                  ->orWhere('nombre_comercial', 'LIKE', "%{$buscar}%");
            });
        }

        // Filtros
        if ($request->filled('cliente_id')) {
            $query->where('cliente_id', $request->cliente_id);
        }

        if ($request->filled('estado')) {
            $query->where('estado', $request->estado);
        }

        if ($request->filled('periodo')) {
            $query->where('periodo_facturacion', $request->periodo);
        }

        if ($request->filled('modalidad')) {
            $query->where('modalidad_cobro', $request->modalidad);
        }

        $servicios = $query->paginate(20)->withQueryString();

        // Estadísticas
        $estadisticas = $this->getEstadisticas();

        return view('servicios.index', compact('servicios', 'estadisticas'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Request $request): View
    {
        // Si viene con cliente_id, obtener los datos del cliente
        $cliente = null;
        if ($request->filled('cliente_id')) {
            $cliente = Cliente::findOrFail($request->cliente_id);
        }

        // Obtener catálogo de servicios activos
        $catalogoServicios = CatalogoServicio::activo()
            ->orderBy('orden_visualizacion')
            ->orderBy('nombre')
            ->get();

        $appsAliadas = AppAliada::where('activo', true)->orderBy('nombre')->get(['id', 'nombre']);

        return view('servicios.create', compact('catalogoServicios', 'cliente', 'appsAliadas'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'cliente_id' => 'required|exists:clientes,id',
            'servicio_id' => 'required|exists:catalogo_servicios,id',
            'precio' => 'required|numeric|min:0',
            'moneda' => 'required|in:PEN,USD',
            'periodo_facturacion' => 'required|in:mensual,trimestral,semestral,anual,trienal',
            'modalidad_cobro' => ['nullable', Rule::in(array_keys(ServicioContratado::MODALIDADES))],
            'fecha_inicio' => 'required|date',
            'fecha_vencimiento' => 'required_unless:modalidad_cobro,adelantado|nullable|date|after_or_equal:fecha_inicio',
            'app_aliada_id' => 'nullable|exists:apps_aliadas,id',
            'auto_renovacion' => 'boolean',
            'notas' => 'nullable|string',
        ]);

        $validated['modalidad_cobro'] ??= ServicioContratado::MODALIDAD_VENCIDO;

        // Adelantado: el primer pago se cobra el día que empieza; al registrarlo, el servicio
        // queda cubierto hasta el fin del primer periodo
        if ($validated['modalidad_cobro'] === ServicioContratado::MODALIDAD_ADELANTADO) {
            $validated['fecha_vencimiento'] = $validated['fecha_inicio'];
        }

        try {
            DB::beginTransaction();

            $servicio = ServicioContratado::create([
                'cliente_id' => $validated['cliente_id'],
                'servicio_id' => $validated['servicio_id'],
                'precio' => $validated['precio'],
                'moneda' => $validated['moneda'],
                'periodo_facturacion' => $validated['periodo_facturacion'],
                'modalidad_cobro' => $validated['modalidad_cobro'],
                'app_aliada_id' => $validated['app_aliada_id'] ?? null,
                'fecha_inicio' => $validated['fecha_inicio'],
                'fecha_vencimiento' => $validated['fecha_vencimiento'],
                'fecha_proximo_pago' => $validated['fecha_vencimiento'],
                'estado' => 'activo',
                'auto_renovacion' => $request->boolean('auto_renovacion', true),
                'notas' => $validated['notas'] ?? null,
                'usuario_creacion' => auth()->user()->usuario ?? 'Sistema',
            ]);

            DB::commit();

            Log::info('Servicio contratado', [
                'contrato_id' => $servicio->id,
                'cliente_id' => $validated['cliente_id'],
                'servicio_id' => $validated['servicio_id'],
            ]);

            return redirect()
                ->route('servicios.show', $servicio)
                ->with('success', 'Servicio contratado exitosamente');

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error al contratar servicio', ['error' => $e->getMessage()]);

            return back()
                ->withInput()
                ->with('error', 'Error al contratar servicio: ' . $e->getMessage());
        }
    }

    /**
     * Display the specified resource.
     */
    public function show(ServicioContratado $servicio): View
    {
        $servicio->load(['cliente', 'catalogoServicio', 'envios', 'baja']);

        // Lo que quedaría sin pagar si se da de baja hoy
        $previaBaja = $this->puedeDarseDeBaja($servicio)
            ? app(BajaService::class)->calcular($servicio, Carbon::now('America/Lima')->format('Y-m-d'))
            : null;

        // Pagos recibidos después de la baja (recuperación)
        $recuperado = $servicio->baja
            ? (float) \App\Models\PagoAplicacion::where('servicio_contratado_id', $servicio->id)
                ->whereHas('pago', fn ($q) => $q->vigentes()->whereDate('fecha_pago', '>=', $servicio->baja->fecha_baja))
                ->sum('monto')
            : 0;

        // Últimos pagos aplicados a este servicio
        $pagos = \App\Models\PagoAplicacion::with('pago')
            ->where('servicio_contratado_id', $servicio->id)
            ->orderByDesc('id')
            ->limit(10)
            ->get();

        // Estado de acceso en la app aliada que corta este servicio
        $acceso = $servicio->app_aliada_id
            ? EstadoAcceso::deServicio($servicio) + ['app' => $servicio->appAliada]
            : null;

        return view('servicios.show', compact('servicio', 'previaBaja', 'recuperado', 'pagos', 'acceso'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(ServicioContratado $servicio): View
    {
        $servicio->load(['cliente', 'catalogoServicio']);

        $catalogoServicios = CatalogoServicio::activo()
            ->orderBy('orden_visualizacion')
            ->orderBy('nombre')
            ->get();

        $appsAliadas = AppAliada::where('activo', true)
            ->orWhere('id', $servicio->app_aliada_id)
            ->orderBy('nombre')
            ->get(['id', 'nombre', 'activo']);

        return view('servicios.edit', compact('servicio', 'catalogoServicios', 'appsAliadas'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, ServicioContratado $servicio): RedirectResponse
    {
        $validated = $request->validate([
            'precio' => 'required|numeric|min:0',
            'moneda' => 'required|in:PEN,USD',
            'periodo_facturacion' => 'required|in:mensual,trimestral,semestral,anual,trienal',
            'modalidad_cobro' => ['required', Rule::in(array_keys(ServicioContratado::MODALIDADES))],
            'fecha_vencimiento' => 'required|date',
            'app_aliada_id' => 'nullable|exists:apps_aliadas,id',
            'auto_renovacion' => 'boolean',
            'notas' => 'nullable|string',
        ]);

        try {
            $servicio->update([
                'app_aliada_id' => $validated['app_aliada_id'] ?? null,
                'precio' => $validated['precio'],
                'moneda' => $validated['moneda'],
                'periodo_facturacion' => $validated['periodo_facturacion'],
                'modalidad_cobro' => $validated['modalidad_cobro'],
                'fecha_vencimiento' => $validated['fecha_vencimiento'],
                'auto_renovacion' => $request->boolean('auto_renovacion'),
                'notas' => $validated['notas'] ?? null,
            ]);

            Log::info('Servicio actualizado', [
                'contrato_id' => $servicio->id,
                'campos_actualizados' => array_keys($validated)
            ]);

            return redirect()
                ->route('servicios.show', $servicio)
                ->with('success', 'Servicio actualizado exitosamente');

        } catch (\Exception $e) {
            Log::error('Error al actualizar servicio', ['error' => $e->getMessage()]);

            return back()
                ->withInput()
                ->with('error', 'Error al actualizar servicio: ' . $e->getMessage());
        }
    }

    /**
     * Remove the specified resource from storage (cancelar, no eliminar físicamente).
     */
    public function destroy(Request $request, ServicioContratado $servicio, BajaService $bajas): RedirectResponse
    {
        if (!$this->puedeDarseDeBaja($servicio)) {
            return back()->with('error', 'Este servicio no se puede dar de baja (ya está cancelado o fue migrado a otro plan).');
        }

        $validated = $request->validate([
            'motivo' => 'nullable|string|max:500',
        ]);

        $baja = $bajas->darDeBaja($servicio, $validated['motivo'] ?? null, auth()->user()->nombre ?? 'Sistema');

        Log::info('Servicio dado de baja', ['contrato_id' => $servicio->id, 'baja_id' => $baja->id]);

        $simbolo = \App\Models\HistorialPago::simbolo($baja->moneda);
        $detalle = collect([
            $baja->periodos_perdida ? "se fue debiendo {$simbolo} " . number_format((float) $baja->monto_perdida, 2) : null,
            $baja->periodos_no_renovados ? "no renovó {$simbolo} " . number_format((float) $baja->monto_no_renovado, 2) : null,
        ])->filter()->implode(' y ');

        return redirect()
            ->route('servicios.show', $servicio)
            ->with('success', 'Servicio dado de baja' . ($detalle ? ": {$detalle}." : ', sin pagos pendientes.'));
    }

    /**
     * Se da de baja un servicio activo o suspendido; no uno migrado a otro plan (ya se cerró)
     */
    private function puedeDarseDeBaja(ServicioContratado $servicio): bool
    {
        return in_array($servicio->estado, ['activo', 'suspendido'], true)
            && !str_starts_with((string) $servicio->motivo_suspension, 'Migrado a:');
    }

    /**
     * Suspender un servicio
     */
    public function suspender(Request $request, ServicioContratado $servicio): RedirectResponse
    {
        if ($servicio->estado !== 'activo') {
            return back()->with('error', 'Solo se pueden suspender servicios activos');
        }

        $validated = $request->validate([
            'motivo' => 'required|string|max:500'
        ]);

        try {
            $servicio->update([
                'estado' => 'suspendido',
                'motivo_suspension' => $validated['motivo']
            ]);

            Log::info('Servicio suspendido', [
                'contrato_id' => $servicio->id,
                'motivo' => $validated['motivo']
            ]);

            return redirect()
                ->route('servicios.show', $servicio)
                ->with('success', 'Servicio suspendido exitosamente');

        } catch (\Exception $e) {
            Log::error('Error al suspender servicio', ['error' => $e->getMessage()]);
            return back()->with('error', 'Error al suspender servicio');
        }
    }

    /**
     * Reactivar un servicio
     */
    public function reactivar(Request $request, ServicioContratado $servicio): RedirectResponse
    {
        if ($servicio->estado !== 'suspendido') {
            return back()->with('error', 'Solo se pueden reactivar servicios suspendidos');
        }

        $validated = $request->validate([
            'nueva_fecha_vencimiento' => 'required|date|after:today'
        ]);

        try {
            $servicio->update([
                'estado' => 'activo',
                'motivo_suspension' => null,
                'fecha_vencimiento' => $validated['nueva_fecha_vencimiento']
            ]);

            Log::info('Servicio reactivado', [
                'contrato_id' => $servicio->id,
                'nueva_fecha_vencimiento' => $validated['nueva_fecha_vencimiento']
            ]);

            return redirect()
                ->route('servicios.show', $servicio)
                ->with('success', 'Servicio reactivado exitosamente');

        } catch (\Exception $e) {
            Log::error('Error al reactivar servicio', ['error' => $e->getMessage()]);
            return back()->with('error', 'Error al reactivar servicio');
        }
    }

    /**
     * Prórroga manual: el corte en la app aliada se mueve a la fecha indicada, solo para el
     * vencimiento actual (al pagar el periodo, vuelven las reglas normales). Reactiva un servicio
     * cortado por falta de pago.
     */
    public function prorroga(Request $request, ServicioContratado $servicio): RedirectResponse
    {
        if (!$servicio->app_aliada_id || $servicio->estado !== 'activo') {
            return back()->withErrors(['prorroga_hasta' => 'Solo se da prórroga a servicios activos conectados a una app aliada.']);
        }

        $validated = $request->validate([
            'prorroga_hasta' => 'required|date|after:today|before_or_equal:' . now()->addDays(90)->format('Y-m-d'),
        ], [
            'prorroga_hasta.after' => 'La prórroga debe terminar después de hoy.',
            'prorroga_hasta.before_or_equal' => 'La prórroga no puede pasar de 90 días.',
        ]);

        $servicio->update([
            'prorroga_hasta' => $validated['prorroga_hasta'],
            'prorroga_vencimiento' => $servicio->fecha_vencimiento?->format('Y-m-d'),
            'prorroga_pago_id' => null,
        ]);

        return redirect()->route('servicios.show', $servicio)->with('success',
            'Prórroga registrada: el corte se movió al ' . Carbon::parse($validated['prorroga_hasta'])->format('d/m/Y')
            . ' a las ' . EstadoAcceso::HORA_CORTE . ':00. ' . $servicio->appAliada->nombre . ' recibe el aviso ahora.');
    }

    /**
     * API: Obtener servicios de un cliente
     */
    public function serviciosCliente(Request $request): JsonResponse
    {
        $clienteId = $request->get('cliente_id');

        if (!$clienteId) {
            return response()->json([
                'success' => false,
                'error' => 'ID de cliente requerido'
            ], 400);
        }

        try {
            $servicios = ServicioContratado::with('catalogoServicio')
                ->where('cliente_id', $clienteId)
                ->orderBy('fecha_vencimiento', 'asc')
                ->get();

            // Calcular días restantes
            foreach ($servicios as $servicio) {
                $servicio->dias_restantes = Carbon::now('America/Lima')
                    ->diffInDays($servicio->fecha_vencimiento, false);
            }

            return response()->json([
                'success' => true,
                'data' => $servicios
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Migrar servicio a otro plan
     */
    public function migrarPlan(Request $request, ServicioContratado $servicio): RedirectResponse
    {
        if ($servicio->estado !== 'activo') {
            return back()->with('error', 'Solo se pueden migrar servicios activos');
        }

        $validated = $request->validate([
            'nuevo_servicio_id' => 'required|exists:catalogo_servicios,id',
            'precio' => 'required|numeric|min:0',
            'moneda' => 'required|in:PEN,USD',
            'fecha_vencimiento' => 'required|date', // Permitir cualquier fecha (incluso pasadas)
            'motivo_migracion' => 'nullable|string|max:500',
            'generar_orden_inmediata' => 'nullable|boolean'
        ]);

        try {
            DB::beginTransaction();

            // Obtener información del nuevo servicio
            $nuevoServicioCatalogo = CatalogoServicio::findOrFail($validated['nuevo_servicio_id']);

            // Extraer periodicidad del nombre del nuevo servicio
            $periodoNuevo = $this->extraerPeriodicidad($nuevoServicioCatalogo->nombre);

            // 1. Suspender servicio actual
            $motivo = 'Migrado a: ' . $nuevoServicioCatalogo->nombre;
            if (!empty($validated['motivo_migracion'])) {
                $motivo .= ' - ' . $validated['motivo_migracion'];
            }
            $motivo .= ' (' . now()->format('d/m/Y') . ')';

            $servicio->update([
                'estado' => 'suspendido',
                'motivo_suspension' => $motivo
            ]);

            // 2. Crear nuevo servicio
            $configuracion = [
                'migrado_desde' => [
                    'servicio_contratado_id' => $servicio->id,
                    'servicio_nombre' => $servicio->catalogoServicio->nombre,
                    'fecha_migracion' => now()->format('Y-m-d H:i:s'),
                    'usuario' => auth()->user()->nombre ?? 'Sistema',
                    'motivo' => $validated['motivo_migracion'] ?? 'Cambio de plan'
                ]
            ];

            // Si se marcó generar orden inmediata, agregar flag
            if ($request->boolean('generar_orden_inmediata')) {
                $configuracion['envio_inmediato'] = true;
                $configuracion['fecha_solicitud_envio'] = now()->format('Y-m-d H:i:s');
            }

            $nuevoServicio = ServicioContratado::create([
                'cliente_id' => $servicio->cliente_id,
                'servicio_id' => $validated['nuevo_servicio_id'],
                'precio' => $validated['precio'],
                'moneda' => $validated['moneda'],
                'periodo_facturacion' => $periodoNuevo,
                'modalidad_cobro' => $servicio->modalidad_cobro,
                'app_aliada_id' => $servicio->app_aliada_id,
                'fecha_inicio' => now()->format('Y-m-d'),
                'fecha_vencimiento' => $validated['fecha_vencimiento'],
                'fecha_proximo_pago' => $validated['fecha_vencimiento'],
                'estado' => 'activo',
                'auto_renovacion' => $servicio->auto_renovacion,
                'notas' => 'Migrado desde: ' . $servicio->catalogoServicio->nombre . ' (ID: ' . $servicio->id . ')',
                'usuario_creacion' => auth()->user()->usuario ?? 'Sistema',
                'configuracion' => $configuracion
            ]);

            DB::commit();

            Log::info('Servicio migrado', [
                'servicio_anterior_id' => $servicio->id,
                'servicio_nuevo_id' => $nuevoServicio->id,
                'cliente_id' => $servicio->cliente_id,
            ]);

            return redirect()
                ->route('servicios.show', $nuevoServicio)
                ->with('success', 'Servicio migrado exitosamente al nuevo plan');

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error al migrar servicio', ['error' => $e->getMessage()]);
            return back()->with('error', 'Error al migrar servicio: ' . $e->getMessage());
        }
    }

    /**
     * API: Obtener servicios compatibles para migración
     */
    public function serviciosCompatibles(Request $request): JsonResponse
    {
        $servicioActualId = $request->get('servicio_id');

        if (!$servicioActualId) {
            return response()->json([
                'success' => false,
                'error' => 'ID de servicio requerido'
            ], 400);
        }

        try {
            $servicioActual = ServicioContratado::with('catalogoServicio')->findOrFail($servicioActualId);
            $categoriaActual = $servicioActual->catalogoServicio->categoria;

            // Obtener servicios de la misma categoría, excluyendo el actual
            $serviciosCompatibles = CatalogoServicio::activo()
                ->where('categoria', $categoriaActual)
                ->where('id', '!=', $servicioActual->servicio_id)
                ->orderBy('orden_visualizacion')
                ->orderBy('nombre')
                ->get()
                ->map(function ($servicio) {
                    return [
                        'id' => $servicio->id,
                        'nombre' => $servicio->nombre,
                        'descripcion' => $servicio->descripcion,
                        'precio_base' => $servicio->precio_base,
                        'moneda' => $servicio->moneda,
                        'categoria' => $servicio->categoria
                    ];
                });

            return response()->json([
                'success' => true,
                'data' => $serviciosCompatibles,
                'servicio_actual' => [
                    'nombre' => $servicioActual->catalogoServicio->nombre,
                    'categoria' => $categoriaActual
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Extraer periodicidad del nombre del servicio
     */
    private function extraerPeriodicidad(string $nombreServicio): string
    {
        $nombre = strtolower($nombreServicio);

        // Antes que "anual": "trianual" también contiene "anual"
        if (str_contains($nombre, 'trienal') || str_contains($nombre, 'trianual') || str_contains($nombre, '3 años')) {
            return 'trienal';
        }

        if (str_contains($nombre, 'mensual')) {
            return 'mensual';
        } elseif (str_contains($nombre, 'trimestral')) {
            return 'trimestral';
        } elseif (str_contains($nombre, 'semestral')) {
            return 'semestral';
        } elseif (str_contains($nombre, 'anual')) {
            return 'anual';
        }

        // Por defecto mensual
        return 'mensual';
    }

    /**
     * Obtener estadísticas
     */
    /**
     * Indicadores de la cabecera: servicios por estado, ingreso recurrente y cobros vencidos.
     * Los montos van por moneda (nunca se suman soles con dólares).
     */
    private function getEstadisticas(): array
    {
        $hoy = Carbon::now('America/Lima')->startOfDay();
        $todos = ServicioContratado::with('cliente:id,activo')
            ->get(['id', 'cliente_id', 'estado', 'precio', 'monto_abonado', 'moneda', 'periodo_facturacion', 'modalidad_cobro', 'fecha_vencimiento']);
        // Como en Reportes y Pagos Pendientes: los servicios de clientes desactivados no se cuentan
        $activosTodos = $todos->where('estado', 'activo');
        $activos = $activosTodos->filter(fn ($s) => $s->cliente?->activo);
        $vencidos = $activos->filter(fn ($s) => $s->fecha_vencimiento && $s->fecha_vencimiento->lt($hoy));
        $porVencer = $activos->filter(fn ($s) => $s->fecha_vencimiento
            && $s->fecha_vencimiento->gte($hoy)
            && $s->fecha_vencimiento->lte($hoy->copy()->addDays(7)));

        $porMoneda = fn ($servicios, callable $monto) => $servicios->groupBy('moneda')
            ->map(fn ($grupo) => round($grupo->sum($monto), 2))
            ->sortKeys()
            ->all();

        return [
            'total' => $todos->count(),
            'activos' => $activos->count(),
            'cliente_inactivo' => $activosTodos->count() - $activos->count(),
            'adelantados' => $activos->where('modalidad_cobro', ServicioContratado::MODALIDAD_ADELANTADO)->count(),
            'suspendidos' => $todos->where('estado', 'suspendido')->count(),
            'cancelados' => $todos->where('estado', 'cancelado')->count(),
            'recurrente' => $porMoneda($activos, fn ($s) => (float) $s->precio
                / (\App\Services\ReporteFinancieroService::MESES_POR_PERIODO[$s->periodo_facturacion] ?? 1)),
            'vencidos' => $vencidos->count(),
            'monto_vencido' => $porMoneda($vencidos, fn ($s) => max(0, (float) $s->precio - (float) $s->monto_abonado)),
            'por_vencer' => $porVencer->count(),
        ];
    }
}
