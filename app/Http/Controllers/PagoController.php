<?php

namespace App\Http\Controllers;

use App\Models\HistorialPago;
use App\Models\ServicioContratado;
use App\Models\Cliente;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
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
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'cliente_id' => 'required|exists:clientes,id',
            'servicios_pagados' => 'nullable|array',
            'servicios_pagados.*' => 'exists:servicios_contratados,id',
            'monto_pagado' => 'required|numeric|min:0',
            'fecha_pago' => 'required|date',
            'metodo_pago' => 'required|in:transferencia,deposito,yape,plin,efectivo,otro',
            'numero_operacion' => 'nullable|string|max:50',
            'banco' => 'nullable|string|max:100',
            'observaciones' => 'nullable|string'
        ]);

        // Verificar si ya existe un pago con el mismo método y número de operación
        $numeroOperacion = trim((string) ($validated['numero_operacion'] ?? ''));
        if ($numeroOperacion !== '' && !$request->boolean('confirmar_duplicado')) {
            $duplicado = HistorialPago::with('cliente')
                ->where('metodo_pago', $validated['metodo_pago'])
                ->where('numero_operacion', $numeroOperacion)
                ->latest('fecha_pago')
                ->first();

            if ($duplicado) {
                return back()
                    ->withInput()
                    ->with('pago_duplicado', [
                        'id' => $duplicado->id,
                        'cliente' => $duplicado->cliente->razon_social ?? '—',
                        'fecha_pago' => Carbon::parse($duplicado->fecha_pago)->format('d/m/Y'),
                        'monto_pagado' => number_format((float) $duplicado->monto_pagado, 2),
                        'metodo_pago' => ucfirst($duplicado->metodo_pago),
                        'numero_operacion' => $duplicado->numero_operacion,
                    ]);
            }
        }

        try {
            DB::beginTransaction();

            // Crear el registro de pago
            $pago = HistorialPago::create([
                'cliente_id' => $validated['cliente_id'],
                'monto_pagado' => $validated['monto_pagado'],
                'fecha_pago' => $validated['fecha_pago'],
                'metodo_pago' => $validated['metodo_pago'],
                'numero_operacion' => $validated['numero_operacion'] ?? null,
                'banco' => $validated['banco'] ?? null,
                'observaciones' => $validated['observaciones'] ?? null,
                'registrado_por' => Auth::user()->nombre,
                'servicios_pagados' => $validated['servicios_pagados'] ?? []
            ]);

            // Si hay servicios asociados, acumular abono y renovar solo si se cubre el precio completo
            if (!empty($validated['servicios_pagados'])) {
                foreach ($validated['servicios_pagados'] as $servicioId) {
                    $servicio = ServicioContratado::find($servicioId);

                    if ($servicio) {
                        $nuevoAbono = (float) $servicio->monto_abonado + (float) $validated['monto_pagado'];
                        $servicio->fecha_ultima_factura = $validated['fecha_pago'];

                        if ($nuevoAbono >= (float) $servicio->precio) {
                            // Pago completo: renovar vencimiento y resetear abono
                            if ($servicio->auto_renovacion) {
                                $servicio->fecha_vencimiento = $this->calcularNuevaFechaVencimiento(
                                    $servicio->fecha_vencimiento,
                                    $servicio->periodo_facturacion
                                );
                            }
                            $servicio->monto_abonado = 0;
                        } else {
                            // Pago parcial: acumular sin renovar
                            $servicio->monto_abonado = $nuevoAbono;
                        }

                        $servicio->save();
                    }
                }
            }

            DB::commit();

            return redirect()
                ->route('pagos-pendientes.index')
                ->with('success', 'Pago registrado correctamente');

        } catch (\Exception $e) {
            DB::rollBack();

            return back()
                ->withInput()
                ->withErrors(['error' => 'Error al registrar el pago: ' . $e->getMessage()]);
        }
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
     * Actualizar pago
     */
    public function update(Request $request, HistorialPago $pago): RedirectResponse
    {
        $validated = $request->validate([
            'monto_pagado' => 'required|numeric|min:0',
            'fecha_pago' => 'required|date',
            'metodo_pago' => 'required|in:transferencia,deposito,yape,plin,efectivo,otro',
            'numero_operacion' => 'nullable|string|max:50',
            'banco' => 'nullable|string|max:100',
            'observaciones' => 'nullable|string'
        ]);

        $pago->update($validated);

        return redirect()->route('pagos.index')
            ->with('success', 'Pago actualizado exitosamente');
    }

    /**
     * Eliminar pago
     */
    public function destroy(HistorialPago $pago): RedirectResponse
    {
        try {
            $pago->delete();

            return redirect()->route('pagos.index')
                ->with('success', 'Pago eliminado exitosamente');
        } catch (\Exception $e) {
            return back()->withErrors(['error' => 'Error al eliminar el pago: ' . $e->getMessage()]);
        }
    }

    /**
     * Calcular nueva fecha de vencimiento según el periodo
     */
    private function calcularNuevaFechaVencimiento($fechaActual, $periodo)
    {
        $fecha = Carbon::parse($fechaActual);

        switch ($periodo) {
            case 'mensual':
                return $fecha->addMonth()->format('Y-m-d');
            case 'trimestral':
                return $fecha->addMonths(3)->format('Y-m-d');
            case 'semestral':
                return $fecha->addMonths(6)->format('Y-m-d');
            case 'anual':
                return $fecha->addYear()->format('Y-m-d');
            default:
                return $fecha->addMonth()->format('Y-m-d');
        }
    }
}
