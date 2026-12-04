<?php

namespace App\Http\Controllers;

use App\Models\HistorialPago;
use App\Models\ServicioContratado;
use App\Models\Cliente;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Illuminate\Support\Facades\Auth;
use App\Services\PagoService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Carbon\Carbon;

class PagoController extends Controller
{
    /**
     * Mostrar listado de pagos con estadísticas
     */
    public function index(): View
    {
        // Ahora usa el componente Livewire PagosTable
        return view('pagos.index');
    }

    /**
     * Mostrar formulario para registrar pago
     */
    public function create(Request $request)
    {
        $clienteId = $request->get('cliente_id');
        $servicioId = $request->get('servicio_id');

        $cliente = null;
        $serviciosSeleccionados = [];

        if ($clienteId) {
            $cliente = Cliente::findOrFail($clienteId);

            // Si hay un servicio específico, lo incluimos
            if ($servicioId) {
                $serviciosSeleccionados = ServicioContratado::where('id', $servicioId)
                    ->where('cliente_id', $clienteId)
                    ->with('catalogoServicio')
                    ->get();
            } else {
                // Obtener todos los servicios activos del cliente
                $serviciosSeleccionados = ServicioContratado::where('cliente_id', $clienteId)
                    ->where('estado', 'activo')
                    ->with('catalogoServicio')
                    ->get();
            }
        }

        return view('pagos.create', compact('cliente', 'serviciosSeleccionados'));
    }

    /**
     * Registrar nuevo pago
     */
    public function store(Request $request, PagoService $pagoService): RedirectResponse
    {
        $validated = $request->validate([
            'cliente_id' => 'required|exists:clientes,id',
            'servicios_pagados' => 'nullable|array',
            'servicios_pagados.*' => [
                'integer',
                'distinct',
                // El servicio debe pertenecer al cliente del pago
                Rule::exists('servicios_contratados', 'id')->where('cliente_id', $request->input('cliente_id')),
            ],
            'asignaciones' => 'nullable|array',
            'asignaciones.*' => 'nullable|numeric|min:0|decimal:0,2',
            'monto_pagado' => 'required|numeric|gt:0|decimal:0,2|max:99999999.99',
            'moneda' => 'nullable|in:PEN,USD',
            'fecha_pago' => 'required|date|before_or_equal:today',
            'metodo_pago' => 'required|in:transferencia,deposito,yape,plin,efectivo,otro',
            'numero_operacion' => 'nullable|string|max:50',
            'banco' => 'nullable|string|max:100',
            'observaciones' => 'nullable|string',
            'idempotency_key' => 'nullable|uuid',
        ], [
            'servicios_pagados.*.exists' => 'Uno de los servicios seleccionados no pertenece a este cliente.',
            'fecha_pago.before_or_equal' => 'La fecha de pago no puede ser futura.',
            'monto_pagado.gt' => 'El monto pagado debe ser mayor a 0.',
        ]);

        $validated['numero_operacion'] = trim((string) ($validated['numero_operacion'] ?? '')) ?: null;

        // Idempotencia: si este mismo envío del formulario ya se registró (doble clic,
        // reintento tras un corte de conexión), no se crea un segundo pago.
        if ($yaRegistrado = $this->pagoPorClaveIdempotencia($validated['idempotency_key'] ?? null)) {
            return $this->redirigirPagoYaRegistrado($yaRegistrado);
        }

        // Verificar si ya existe un pago vigente con el mismo método y número de operación
        if ($validated['numero_operacion'] !== null && !$request->boolean('confirmar_duplicado')) {
            $duplicado = HistorialPago::with('cliente')
                ->vigentes()
                ->where('metodo_pago', $validated['metodo_pago'])
                ->where('numero_operacion', $validated['numero_operacion'])
                ->latest('fecha_pago')
                ->first();

            if ($duplicado) {
                return back()
                    ->withInput()
                    ->with('pago_duplicado', [
                        'id' => $duplicado->id,
                        'cliente' => $duplicado->cliente->razon_social ?? '—',
                        'fecha_pago' => Carbon::parse($duplicado->fecha_pago)->format('d/m/Y'),
                        'monto_pagado' => $duplicado->simbolo_moneda . ' ' . number_format((float) $duplicado->monto_pagado, 2),
                        'metodo_pago' => ucfirst($duplicado->metodo_pago),
                        'numero_operacion' => $duplicado->numero_operacion,
                    ]);
            }
        }

        $asignaciones = $this->resolverAsignaciones(
            $validated['servicios_pagados'] ?? [],
            $validated['asignaciones'] ?? [],
            $validated['monto_pagado']
        );

        try {
            $pagoService->registrar($validated, $asignaciones, Auth::user()->nombre);
        } catch (UniqueConstraintViolationException $e) {
            // Dos envíos simultáneos con la misma clave: el otro ya lo registró
            if ($yaRegistrado = $this->pagoPorClaveIdempotencia($validated['idempotency_key'] ?? null)) {
                return $this->redirigirPagoYaRegistrado($yaRegistrado);
            }
            throw $e;
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('Error al registrar pago', ['error' => $e->getMessage(), 'cliente_id' => $validated['cliente_id']]);

            return back()
                ->withInput()
                ->withErrors(['error' => 'No se pudo registrar el pago. Intente nuevamente; si persiste, contacte al administrador.']);
        }

        return redirect()
            ->route('pagos-pendientes.index')
            ->with('success', 'Pago registrado correctamente');
    }

    /**
     * Mostrar detalles de un pago (JSON para modal)
     */
    public function show(HistorialPago $pago)
    {
        $pago->load('cliente');

        // Obtener servicios asociados
        $servicios = [];
        if ($pago->servicios_pagados) {
            $servicios = ServicioContratado::whereIn('id', $pago->servicios_pagados)
                ->with('catalogoServicio')
                ->get();
        }

        return response()->json([
            'success' => true,
            'pago' => $pago,
            'servicios' => $servicios
        ]);
    }

    /**
     * Mostrar formulario de edición
     */
    public function edit(HistorialPago $pago): View
    {
        $pago->load('cliente');

        return view('pagos.edit', compact('pago'));
    }

    /**
     * Actualizar datos informativos del pago.
     *
     * El monto no se edita: afecta saldos y vencimientos. Para corregirlo,
     * se anula el pago y se registra uno nuevo.
     */
    public function update(Request $request, HistorialPago $pago): RedirectResponse
    {
        if ($pago->estaAnulado()) {
            return back()->withErrors(['error' => 'No se puede editar un pago anulado.']);
        }

        $validated = $request->validate([
            'fecha_pago' => 'required|date|before_or_equal:today',
            'metodo_pago' => 'required|in:transferencia,deposito,yape,plin,efectivo,otro',
            'numero_operacion' => 'nullable|string|max:50',
            'banco' => 'nullable|string|max:100',
            'observaciones' => 'nullable|string'
        ], [
            'fecha_pago.before_or_equal' => 'La fecha de pago no puede ser futura.',
        ]);

        $validated['numero_operacion'] = trim((string) ($validated['numero_operacion'] ?? '')) ?: null;

        $pago->update($validated);

        return redirect()->route('pagos.index')
            ->with('success', 'Pago actualizado exitosamente');
    }

    /**
     * Anular pago: no se elimina, se marca como anulado y se revierte su efecto en los servicios.
     */
    public function anular(Request $request, HistorialPago $pago, PagoService $pagoService): RedirectResponse
    {
        $validated = $request->validate([
            'motivo_anulacion' => 'required|string|min:5|max:500',
        ], [
            'motivo_anulacion.required' => 'Indique el motivo de la anulación.',
            'motivo_anulacion.min' => 'El motivo de la anulación debe tener al menos 5 caracteres.',
        ]);

        try {
            $advertencias = $pagoService->anular($pago, $validated['motivo_anulacion'], Auth::user()->nombre);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('Error al anular pago', ['pago_id' => $pago->id, 'error' => $e->getMessage()]);

            return back()->withErrors(['error' => 'No se pudo anular el pago. Intente nuevamente; si persiste, contacte al administrador.']);
        }

        $mensaje = "Pago #{$pago->id} anulado correctamente";
        if ($advertencias) {
            $mensaje .= '. ' . implode(' ', $advertencias);
        }

        return redirect()->route('pagos.index')->with('success', $mensaje);
    }

    /**
     * Convierte la selección del formulario en montos por servicio (servicio_id => monto).
     *
     * - Un servicio: recibe todo el monto pagado.
     * - Varios servicios: cada uno recibe el monto indicado en "asignaciones"; la suma
     *   debe ser igual al monto pagado (se valida en PagoService).
     */
    private function resolverAsignaciones(array $serviciosIds, array $asignaciones, $montoPagado): array
    {
        $serviciosIds = array_values(array_unique(array_map('intval', $serviciosIds)));

        if (count($serviciosIds) === 0) {
            return [];
        }

        if (count($serviciosIds) === 1) {
            return [$serviciosIds[0] => $montoPagado];
        }

        $resultado = [];
        foreach ($serviciosIds as $id) {
            $resultado[$id] = $asignaciones[$id] ?? 0;
        }

        return $resultado;
    }

    private function pagoPorClaveIdempotencia(?string $clave): ?HistorialPago
    {
        return $clave ? HistorialPago::where('idempotency_key', $clave)->first() : null;
    }

    private function redirigirPagoYaRegistrado(HistorialPago $pago): RedirectResponse
    {
        return redirect()
            ->route('pagos-pendientes.index')
            ->with('success', "Este pago ya había sido registrado (#{$pago->id}); no se registró de nuevo.");
    }
}
