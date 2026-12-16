<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Imports\ClientesImport;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Http\RedirectResponse;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Session;

class ClienteController extends Controller
{
    public function index(Request $request): View
    {
        $hoy = now('America/Lima')->toDateString();
        $query = Cliente::query()
            ->withCount([
                'serviciosContratados as servicios_activos' => fn ($q) => $q->where('estado', 'activo'),
                'serviciosContratados as servicios_vencidos' => fn ($q) => $q->where('estado', 'activo')->where('fecha_vencimiento', '<', $hoy),
                'serviciosContratados as servicios_total',
                'historialPagos as pagos_total',
            ])
            ->withMin(['serviciosContratados as proximo_vencimiento' => fn ($q) => $q->where('estado', 'activo')], 'fecha_vencimiento');

        // Búsqueda (RUC, razón social, nombre comercial o WhatsApp)
        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('razon_social', 'like', "%{$search}%")
                  ->orWhere('nombre_comercial', 'like', "%{$search}%")
                  ->orWhere('ruc', 'like', "%{$search}%")
                  ->orWhere('whatsapp', 'like', "%{$search}%");
            });
        }

        if ($request->filled('activo')) {
            $query->where('activo', $request->input('activo'));
        }

        // Situación de cobro
        match ($request->input('situacion')) {
            'con_vencidos' => $query->whereHas('serviciosContratados', fn ($q) => $q->where('estado', 'activo')->where('fecha_vencimiento', '<', $hoy)),
            'con_servicios' => $query->whereHas('serviciosContratados', fn ($q) => $q->where('estado', 'activo')),
            'sin_servicios' => $query->whereDoesntHave('serviciosContratados', fn ($q) => $q->where('estado', 'activo')),
            default => null,
        };

        // Activos primero; dentro, por razón social
        $clientes = $query->orderByDesc('activo')->orderBy('razon_social')->paginate(15)->withQueryString();

        return view('clientes.index', [
            'clientes' => $clientes,
            'estadisticas' => $this->getEstadisticas($hoy),
        ]);
    }

    /** Indicadores de la cabecera (solo cuentan clientes activos, salvo el total de desactivados) */
    private function getEstadisticas(string $hoy): array
    {
        $vencidos = \App\Models\ServicioContratado::query()
            ->join('clientes', 'clientes.id', '=', 'servicios_contratados.cliente_id')
            ->where('clientes.activo', true)
            ->where('servicios_contratados.estado', 'activo')
            ->where('servicios_contratados.fecha_vencimiento', '<', $hoy)
            ->selectRaw('servicios_contratados.moneda, count(distinct servicios_contratados.cliente_id) as clientes, sum(servicios_contratados.precio - servicios_contratados.monto_abonado) as monto')
            ->groupBy('servicios_contratados.moneda')
            ->get();

        $activos = Cliente::where('activo', true);

        return [
            'total' => Cliente::count(),
            'activos' => (clone $activos)->count(),
            'inactivos' => Cliente::where('activo', false)->count(),
            'con_servicios' => (clone $activos)->whereHas('serviciosContratados', fn ($q) => $q->where('estado', 'activo'))->count(),
            'sin_servicios' => (clone $activos)->whereDoesntHave('serviciosContratados', fn ($q) => $q->where('estado', 'activo'))->count(),
            'con_vencidos' => (clone $activos)->whereHas('serviciosContratados', fn ($q) => $q->where('estado', 'activo')->where('fecha_vencimiento', '<', $hoy))->count(),
            'monto_vencido' => $vencidos->filter(fn ($f) => (float) $f->monto > 0)
                ->mapWithKeys(fn ($f) => [$f->moneda => round((float) $f->monto, 2)])->sortKeys()->all(),
            'nuevos_mes' => Cliente::where('fecha_creacion', '>=', now('America/Lima')->startOfMonth())->count(),
        ];
    }

    public function create(): View
    {
        return view('clientes.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'ruc' => 'required|string|max:11|unique:clientes,ruc',
            'tipo_documento' => 'required|in:RUC,DNI,CE,PASAPORTE',
            'razon_social' => 'required|string|max:255',
            'nombre_comercial' => 'nullable|string|max:255',
            'whatsapp' => 'required|string|max:15',
            'email' => 'nullable|email|max:255',
            'contacto_nombre' => 'nullable|string|max:255',
            'contacto_cargo' => 'nullable|string|max:100',
            'direccion' => 'nullable|string',
            'estado_sunat' => 'nullable|string|max:50',
            'activo' => 'required|boolean',
        ]);

        Cliente::create($validated);

        return redirect()->route('clientes.index')
            ->with('success', 'Cliente creado exitosamente');
    }

    public function show(Cliente $cliente): View
    {
        $cliente->load(['serviciosContratados', 'enviosWhatsapp']);

        return view('clientes.show', compact('cliente'));
    }

    public function edit(Cliente $cliente): View
    {
        return view('clientes.edit', compact('cliente'));
    }

    public function update(Request $request, Cliente $cliente): RedirectResponse
    {
        $validated = $request->validate([
            'ruc' => 'required|string|max:11|unique:clientes,ruc,' . $cliente->id,
            'tipo_documento' => 'required|in:RUC,DNI,CE,PASAPORTE',
            'razon_social' => 'required|string|max:255',
            'nombre_comercial' => 'nullable|string|max:255',
            'whatsapp' => 'required|string|max:15',
            'email' => 'nullable|email|max:255',
            'contacto_nombre' => 'nullable|string|max:255',
            'contacto_cargo' => 'nullable|string|max:100',
            'direccion' => 'nullable|string',
            'estado_sunat' => 'nullable|string|max:50',
            'activo' => 'required|boolean',
        ]);

        $cliente->update($validated);

        return redirect()->route('clientes.index')
            ->with('success', 'Cliente actualizado exitosamente');
    }

    public function destroy(Cliente $cliente): RedirectResponse
    {
        // Borrar un cliente borra en cascada sus servicios, pagos, envíos y facturas:
        // solo se permite si nunca tuvo nada; si no, se desactiva.
        if ($cliente->serviciosContratados()->exists() || $cliente->historialPagos()->exists()) {
            return redirect()->back()
                ->withErrors(['cliente' => 'No se puede eliminar a ' . $cliente->razon_social . ' porque tiene servicios o pagos registrados. Desactívalo desde Editar para que deje de aparecer en los cobros.']);
        }

        $cliente->delete();

        return redirect()->route('clientes.index')
            ->with('success', 'Cliente eliminado exitosamente');
    }

    /**
     * Descargar plantilla CSV
     */
    public function descargarPlantilla()
    {
        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="plantilla_clientes.csv"',
        ];

        $callback = function() {
            $file = fopen('php://output', 'w');

            // Escribir BOM para UTF-8
            fprintf($file, chr(0xEF).chr(0xBB).chr(0xBF));

            // Cabeceras
            fputcsv($file, ['RUC', 'RAZON_SOCIAL', 'WHATSAPP', 'ESTADO']);

            // Datos de ejemplo
            fputcsv($file, ['20123456789', 'Empresa Ejemplo SAC', '987654321', 'activo']);
            fputcsv($file, ['20987654321', 'Comercializadora ABC EIRL', '912345678', 'inactivo']);

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Validar archivo cargado
     */
    public function validarCarga(Request $request)
    {
        try {
            $request->validate([
                'archivo' => 'required|file|mimes:csv,xlsx,xls|max:2048'
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Archivo no válido. Debe ser CSV, XLSX o XLS (máximo 2MB)'
            ], 422);
        }

        try {
            $import = new ClientesImport();
            Excel::import($import, $request->file('archivo'));

            $validData = $import->getData();
            $allRows = $import->getAllRows();
            $errors = $import->getErrors();
            $warnings = $import->getWarnings();

            // Guardar solo datos válidos en sesión para el procesamiento
            Session::put('clientes_importacion', $validData);

            return response()->json([
                'success' => true,
                'data' => $validData,
                'allRows' => $allRows,
                'errors' => $errors,
                'warnings' => $warnings,
                'total' => count($validData),
                'totalRows' => count($allRows),
                'message' => count($validData) . ' clientes válidos de ' . count($allRows) . ' procesados'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al procesar archivo: ' . $e->getMessage()
            ], 400);
        }
    }

    /**
     * Procesar la importación confirmada
     */
    public function procesarCarga(Request $request)
    {
        $clientes = Session::get('clientes_importacion');

        if (!$clientes) {
            return response()->json([
                'success' => false,
                'message' => 'No hay datos para procesar'
            ], 400);
        }

        try {
            $creados = 0;

            foreach ($clientes as $clienteData) {
                Cliente::create([
                    'ruc' => $clienteData['ruc'],
                    'tipo_documento' => 'RUC',
                    'razon_social' => $clienteData['razon_social'],
                    'whatsapp' => $clienteData['whatsapp'],
                    'activo' => $clienteData['activo'],
                    'fecha_creacion' => now(),
                ]);

                $creados++;
            }

            // Limpiar sesión
            Session::forget('clientes_importacion');

            return response()->json([
                'success' => true,
                'creados' => $creados,
                'message' => "{$creados} clientes importados exitosamente"
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al guardar clientes: ' . $e->getMessage()
            ], 500);
        }
    }
}
