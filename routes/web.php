<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\SeguridadController;
use App\Http\Controllers\BitacoraController;
use App\Http\Controllers\ClienteController;
use App\Http\Controllers\ComunicacionController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EnvioController;
use App\Http\Controllers\PagoController;
use App\Http\Controllers\PagosPendientesController;
use App\Http\Controllers\ReporteController;
use App\Http\Controllers\RucController;
use App\Http\Controllers\ServicioContratadoController;
use App\Http\Controllers\PerfilController;
use App\Http\Controllers\AliadosController;
use App\Http\Controllers\ConfiguracionController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route('auth.login');
});

// Con la sesión ya iniciada, el login lleva directo al dashboard
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('auth.login');
    Route::post('/login', [AuthController::class, 'login']);
});
Route::post('/logout', [AuthController::class, 'logout'])->name('auth.logout');

Route::middleware(['auth'])->group(function () {
    // Face ID / huella (passkeys)
    Route::get('/confirmar-clave', [SeguridadController::class, 'confirmar'])->name('password.confirm');
    Route::post('/confirmar-clave', [SeguridadController::class, 'confirmarClave'])->middleware('throttle:6,1');
    Route::get('/seguridad', [SeguridadController::class, 'index'])->middleware('password.confirm')->name('seguridad.index');

    // Perfil y configuración del sistema
    Route::get('/perfil', [PerfilController::class, 'index'])->name('perfil.index');
    Route::put('/perfil', [PerfilController::class, 'update'])->name('perfil.update');
    Route::put('/perfil/clave', [PerfilController::class, 'clave'])->middleware('throttle:6,1')->name('perfil.clave');
    Route::middleware('password.confirm')->group(function () {
        Route::get('/configuracion', [ConfiguracionController::class, 'index'])->name('configuracion.index');
        Route::put('/configuracion', [ConfiguracionController::class, 'update'])->name('configuracion.update');
        Route::post('/configuracion/probar-whatsapp', [ConfiguracionController::class, 'probarWhatsapp'])
            ->middleware('throttle:10,1')->name('configuracion.probar-whatsapp');

        // Apps aliadas (llaves de API y avisos)
        Route::get('/aliados', [AliadosController::class, 'index'])->name('aliados.index');
        Route::post('/aliados', [AliadosController::class, 'store'])->name('aliados.store');
        Route::put('/aliados/{app}', [AliadosController::class, 'update'])->name('aliados.update');
        Route::post('/aliados/{app}/regenerar', [AliadosController::class, 'regenerar'])->name('aliados.regenerar');
        Route::post('/aliados/avisos/{evento}/reintentar', [AliadosController::class, 'reintentar'])->name('aliados.reintentar');
    });

    Route::get('/primera-vez', [AuthController::class, 'showPrimeraVez'])->name('auth.primera-vez');
    Route::post('/primera-vez', [AuthController::class, 'primeraVez'])->name('auth.primera-vez.submit');

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::resource('clientes', ClienteController::class);

    // Carga masiva de clientes
    Route::get('/clientes-plantilla', [ClienteController::class, 'descargarPlantilla'])->name('clientes.plantilla');
    Route::post('/clientes-validar', [ClienteController::class, 'validarCarga'])->name('clientes.validar');
    Route::post('/clientes-procesar', [ClienteController::class, 'procesarCarga'])->name('clientes.procesar');

    // Historial de Envíos WhatsApp
    Route::get('/historial', [EnvioController::class, 'index'])->name('historial.index');
    Route::put('/historial/{envio}', [EnvioController::class, 'update'])->name('historial.update');
    Route::delete('/historial/{envio}', [EnvioController::class, 'destroy'])->name('historial.destroy');

    // API Historial
    Route::get('/api/historial/stats', [EnvioController::class, 'stats'])->name('historial.stats');
    Route::get('/api/historial/cliente', [EnvioController::class, 'historialCliente'])->name('historial.cliente');

    // Módulo de Órdenes de Pago (Análisis Inteligente)
    Route::get('/op', [EnvioController::class, 'envios'])->name('envios.index');
    Route::get('/api/op/analizar-pendientes', [EnvioController::class, 'analizarEnviosPendientes'])->name('envios.analizar');
    Route::post('/api/op/enviar-ordenes', [EnvioController::class, 'enviarOrdenes'])->name('envios.enviar');
    Route::get('/api/whatsapp/estado', [EnvioController::class, 'estadoWhatsapp'])->name('whatsapp.estado');

    // Consulta RUC
    Route::get('/api/ruc/consultar', [RucController::class, 'consultar'])->name('ruc.consultar');
    Route::delete('/api/ruc/limpiar-cache', [RucController::class, 'limpiarCache'])->name('ruc.limpiar-cache');
    Route::get('/api/ruc/estadisticas', [RucController::class, 'estadisticas'])->name('ruc.estadisticas');

    // Servicios Contratados
    Route::resource('servicios', ServicioContratadoController::class);
    Route::post('/servicios/{servicio}/suspender', [ServicioContratadoController::class, 'suspender'])->name('servicios.suspender');
    Route::post('/servicios/{servicio}/reactivar', [ServicioContratadoController::class, 'reactivar'])->name('servicios.reactivar');
    Route::post('/servicios/{servicio}/migrar-plan', [ServicioContratadoController::class, 'migrarPlan'])->name('servicios.migrar-plan');
    Route::post('/servicios/{servicio}/prorroga', [ServicioContratadoController::class, 'prorroga'])->name('servicios.prorroga');

    // API Servicios
    Route::get('/api/servicios/cliente', [ServicioContratadoController::class, 'serviciosCliente'])->name('servicios.cliente');
    Route::get('/api/servicios/compatibles', [ServicioContratadoController::class, 'serviciosCompatibles'])->name('servicios.compatibles');

    // Pagos Pendientes
    Route::get('/pagos-pendientes', [PagosPendientesController::class, 'index'])->name('pagos-pendientes.index');

    // Gestión de Pagos
    Route::get('/pagos', [PagoController::class, 'index'])->name('pagos.index');
    Route::get('/pagos/create', [PagoController::class, 'create'])->name('pagos.create');
    Route::post('/pagos', [PagoController::class, 'store'])->name('pagos.store');
    Route::get('/pagos/{pago}', [PagoController::class, 'show'])->name('pagos.show');
    Route::get('/pagos/{pago}/edit', [PagoController::class, 'edit'])->name('pagos.edit');
    Route::put('/pagos/{pago}', [PagoController::class, 'update'])->name('pagos.update');
    Route::post('/pagos/{pago}/anular', [PagoController::class, 'anular'])->name('pagos.anular');

    // Reportes financieros
    Route::get('/reportes', [ReporteController::class, 'index'])->name('reportes.index');

    // Bitácora de cambios
    Route::get('/bitacora', [BitacoraController::class, 'index'])->name('bitacora.index');

    // Comunicaciones
    Route::get('/comunicaciones', [ComunicacionController::class, 'index'])->name('comunicaciones.index');
    Route::get('/api/comunicaciones/clientes', [ComunicacionController::class, 'obtenerClientes'])->name('comunicaciones.clientes');
    Route::post('/api/comunicaciones/enviar', [ComunicacionController::class, 'enviar'])->name('comunicaciones.enviar');
});
