<?php

namespace App\Http\Controllers;

use App\Models\AppAliada;
use App\Models\CuentaAliada;
use App\Models\EventoAliado;
use App\Services\Aliados\EntregadorAvisos;
use App\Services\Aliados\EstadoAcceso;
use App\Support\Bitacora;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Apps aliadas: alta, llave de API, URL y secreto de avisos, y el registro de avisos enviados.
 * La llave y el secreto se muestran una sola vez, al crearlos o regenerarlos.
 */
class AliadosController extends Controller
{
    public function index(Request $request): View
    {
        $apps = AppAliada::withCount([
            'servicios as servicios_conectados' => fn ($q) => $q->whereNotIn('estado', ['cancelado']),
            'eventos as avisos_fallidos' => fn ($q) => $q->where('estado', EventoAliado::FALLIDO),
            'eventos as avisos_pendientes' => fn ($q) => $q->where('estado', EventoAliado::PENDIENTE),
        ])->orderBy('nombre')->get();

        $cuentasPorEstado = CuentaAliada::select('app_aliada_id', 'estado', DB::raw('count(*) as total'))
            ->groupBy('app_aliada_id', 'estado')
            ->get()
            ->groupBy('app_aliada_id')
            ->map(fn ($filas) => $filas->pluck('total', 'estado'));

        $eventos = EventoAliado::with(['app:id,nombre', 'cuenta.cliente:id,ruc,razon_social'])
            ->when($request->filled('app'), fn ($q) => $q->where('app_aliada_id', $request->integer('app')))
            ->when($request->input('estado') === 'fallido', fn ($q) => $q->where('estado', EventoAliado::FALLIDO))
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('aliados.index', [
            'apps' => $apps,
            'cuentasPorEstado' => $cuentasPorEstado,
            'eventos' => $eventos,
            'estados' => EstadoAcceso::NOMBRES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $datos = $this->validar($request);

        $app = new AppAliada(['nombre' => $datos['nombre'], 'webhook_url' => $datos['webhook_url'] ?? null, 'activo' => true]);
        $llave = $app->generarLlave();
        $secreto = $app->generarSecreto();
        $app->save();

        return redirect()->route('aliados.index')
            ->with('success', "App {$app->nombre} registrada. Copia la llave y el secreto ahora: no se volverán a mostrar.")
            ->with('credenciales', ['app' => $app->nombre, 'llave' => $llave, 'secreto' => $secreto]);
    }

    public function update(Request $request, AppAliada $app): RedirectResponse
    {
        $datos = $this->validar($request, $app);

        $app->update([
            'nombre' => $datos['nombre'],
            'webhook_url' => $datos['webhook_url'] ?? null,
            'activo' => $request->boolean('activo'),
        ]);

        return redirect()->route('aliados.index')->with('success', "App {$app->nombre} actualizada.");
    }

    /** Llave nueva (la anterior deja de funcionar al instante) o secreto de avisos nuevo */
    public function regenerar(Request $request, AppAliada $app): RedirectResponse
    {
        $que = $request->validate(['que' => 'required|in:llave,secreto'])['que'];

        $credenciales = ['app' => $app->nombre];
        if ($que === 'llave') {
            $credenciales['llave'] = $app->generarLlave();
        } else {
            $credenciales['secreto'] = $app->generarSecreto();
        }
        $app->save();

        Bitacora::registrar($app, AppAliada::ENTIDAD_BITACORA, 'modificado',
            [$que === 'llave' ? 'llave_api' : 'secreto_avisos' => ['—', 'regenerada']], $app->descripcionBitacora());

        return redirect()->route('aliados.index')
            ->with('success', $que === 'llave'
                ? "Llave nueva para {$app->nombre}. La anterior ya no funciona: cámbiala en la app ahora."
                : "Secreto de avisos nuevo para {$app->nombre}. Cámbialo en la app para que acepte los avisos.")
            ->with('credenciales', $credenciales);
    }

    /** Vuelve a poner en cola un aviso fallido y lo intenta en el momento */
    public function reintentar(EventoAliado $evento, EntregadorAvisos $entregador): RedirectResponse
    {
        $evento->update(['estado' => EventoAliado::PENDIENTE, 'intentos' => 0, 'proximo_intento_en' => now(), 'ultimo_error' => null]);
        $resultado = $entregador->entregar($evento->fresh('app'));

        return redirect()->back()->with('success', $resultado === 'entregados'
            ? 'Aviso entregado.'
            : 'La app todavía no lo acepta; se seguirá reintentando.');
    }

    private function validar(Request $request, ?AppAliada $app = null): array
    {
        return $request->validate([
            'nombre' => 'required|string|max:100|unique:apps_aliadas,nombre' . ($app ? ",{$app->id}" : ''),
            'webhook_url' => 'nullable|url:https|max:500',
        ], [
            'webhook_url.url' => 'La URL de avisos debe empezar con https://',
            'nombre.unique' => 'Ya hay una app con ese nombre.',
        ]);
    }
}
