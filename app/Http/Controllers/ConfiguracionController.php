<?php

namespace App\Http\Controllers;

use App\Models\Configuracion;
use App\Support\Bitacora;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\View\View;
use Throwable;

/**
 * Configuración del sistema: conexión de WhatsApp (Evolution API), token de consulta RUC y
 * WhatsApp de contacto que muestran las apps aliadas.
 * Protegida con confirmación de contraseña. Los secretos nunca se muestran completos:
 * si el campo se deja vacío, se mantiene el valor guardado.
 */
class ConfiguracionController extends Controller
{
    public function index(): View
    {
        return view('configuracion.index', [
            'url' => Configuracion::valor(Configuracion::WHATSAPP_URL),
            'instancia' => Configuracion::valor(Configuracion::WHATSAPP_INSTANCIA),
            'tokenWhatsapp' => Configuracion::enmascarar(Configuracion::valor(Configuracion::WHATSAPP_TOKEN)),
            'tokenRuc' => Configuracion::enmascarar(Configuracion::valor(Configuracion::RUC_TOKEN)),
            'contactoAliados' => Configuracion::valor(Configuracion::CONTACTO_ALIADOS),
            'appsAliadas' => \App\Models\AppAliada::orderBy('nombre')->get(['id', 'nombre', 'activo']),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'api_url_whatsapp' => 'required|url:http,https|max:255',
            'instancia_whatsapp' => 'required|string|max:100',
            'token_whatsapp' => 'nullable|string|max:255',
            'token_ruc' => 'nullable|string|max:255',
            'contacto_whatsapp_aliados' => ['nullable', 'regex:/^\+?[0-9 ]{9,20}$/'],
        ], [
            'api_url_whatsapp.url' => 'La URL debe empezar con http:// o https://',
            'contacto_whatsapp_aliados.regex' => 'Escribe solo el número con su código de país, por ejemplo 51989613295.',
        ]);

        $valores = [
            Configuracion::WHATSAPP_URL => rtrim(trim($datos['api_url_whatsapp']), '/'),
            Configuracion::WHATSAPP_INSTANCIA => trim($datos['instancia_whatsapp']),
        ];
        if (filled($datos['contacto_whatsapp_aliados'] ?? null)) {
            $valores[Configuracion::CONTACTO_ALIADOS] = preg_replace('/\D/', '', $datos['contacto_whatsapp_aliados']);
        }
        // Secretos: solo si se escribió uno nuevo
        foreach ([Configuracion::WHATSAPP_TOKEN, Configuracion::RUC_TOKEN] as $clave) {
            if (filled($datos[$clave] ?? null)) {
                $valores[$clave] = trim($datos[$clave]);
            }
        }

        $cambios = [];
        foreach ($valores as $clave => $valor) {
            $anterior = Configuracion::valor($clave);
            if (Configuracion::guardar($clave, $valor)) {
                $secreta = in_array($clave, Configuracion::SECRETAS, true);
                $cambios[$clave] = $secreta
                    ? [Configuracion::enmascarar($anterior), Configuracion::enmascarar($valor)]
                    : [$anterior, $valor];
            }
        }

        if (!$cambios) {
            return redirect()->route('configuracion.index')->with('success', 'No había cambios que guardar.');
        }

        Bitacora::registrar(
            Configuracion::where('clave', array_key_first($cambios))->first(),
            'configuracion', 'modificado', $cambios, 'Configuración del sistema'
        );

        return redirect()->route('configuracion.index')->with('success', 'Configuración guardada. Los envíos usan los datos nuevos desde ahora.');
    }

    /**
     * Prueba la conexión con Evolution API usando los datos del formulario
     * (sin guardarlos). Si la API key se deja vacía, usa la guardada.
     */
    public function probarWhatsapp(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'api_url_whatsapp' => 'required|url:http,https|max:255',
            'instancia_whatsapp' => 'required|string|max:100',
            'token_whatsapp' => 'nullable|string|max:255',
        ]);

        $token = filled($datos['token_whatsapp'] ?? null)
            ? trim($datos['token_whatsapp'])
            : Configuracion::valor(Configuracion::WHATSAPP_TOKEN);

        if (!$token) {
            return response()->json(['conectado' => false, 'mensaje' => 'Falta la API key.']);
        }

        try {
            $respuesta = Http::timeout(8)
                ->withHeaders(['apikey' => $token])
                ->get(rtrim(trim($datos['api_url_whatsapp']), '/') . '/instance/connectionState/' . rawurlencode(trim($datos['instancia_whatsapp'])));
        } catch (Throwable) {
            return response()->json(['conectado' => false, 'mensaje' => 'No se pudo conectar con el servidor. Revisa la URL.']);
        }

        if ($respuesta->status() === 401 || $respuesta->status() === 403) {
            return response()->json(['conectado' => false, 'mensaje' => 'El servidor respondió, pero rechazó la API key.']);
        }
        if ($respuesta->status() === 404) {
            return response()->json(['conectado' => false, 'mensaje' => 'El servidor respondió, pero no existe esa instancia.']);
        }
        if (!$respuesta->successful()) {
            return response()->json(['conectado' => false, 'mensaje' => "El servidor respondió con un error ({$respuesta->status()})."]);
        }

        $estado = $respuesta->json('instance.state') ?? $respuesta->json('state') ?? 'desconocido';

        return response()->json([
            'conectado' => $estado === 'open',
            'mensaje' => match ($estado) {
                'open' => 'Conectado: la instancia está lista para enviar.',
                'connecting' => 'La instancia existe pero está conectándose. Escanea el QR en Evolution API.',
                'close' => 'La instancia existe pero está desconectada. Escanea el QR en Evolution API.',
                default => "La instancia respondió con estado \"{$estado}\".",
            },
        ]);
    }
}
