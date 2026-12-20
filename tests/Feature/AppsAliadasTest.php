<?php

namespace Tests\Feature;

use App\Models\AppAliada;
use App\Models\Configuracion;
use App\Models\CuentaAliada;
use App\Models\EventoAliado;
use App\Models\HistorialPago;
use App\Models\ServicioContratado;
use App\Models\Usuario;
use App\Services\Aliados\EntregadorAvisos;
use App\Services\Aliados\EstadoAcceso;
use App\Services\PagoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as PeticionHttp;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class AppsAliadasTest extends TestCase
{
    use RefreshDatabase;

    private const URL_AVISOS = 'https://papeat.test/webhooks/imaginatics';

    private int $clienteId;
    private int $catalogoId;
    private AppAliada $papeat;
    private string $llave;
    private string $secreto;

    /** Lo que responde la URL de avisos de Papeat en cada test */
    private int $codigoApp = 200;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-02-13 09:00:00');
        Http::fake([self::URL_AVISOS => fn () => Http::response(['ok' => $this->codigoApp < 300], $this->codigoApp)]);
        // En la app los avisos salen al terminar la petición; en los tests, en el momento
        app(\Illuminate\Contracts\Bus\Dispatcher::class)->withoutDispatchingAfterResponses();

        $this->clienteId = DB::table('clientes')->insertGetId(['ruc' => '20100000001', 'razon_social' => 'EMPRESA DE EJEMPLO S.A.C.', 'activo' => true]);
        $this->catalogoId = DB::table('catalogo_servicios')->insertGetId(['nombre' => 'Facturación Electrónica - Plan Pro Mensual', 'activo' => true]);
        Configuracion::guardar(Configuracion::CONTACTO_ALIADOS, '51989613295');

        $this->papeat = new AppAliada(['nombre' => 'Papeat', 'webhook_url' => self::URL_AVISOS, 'activo' => true]);
        $this->llave = $this->papeat->generarLlave();
        $this->secreto = $this->papeat->generarSecreto();
        $this->papeat->save();

        $usuario = Usuario::create(['celular' => '900000001', 'password_hash' => Hash::make('secreta123'), 'nombre' => 'Tester', 'activo' => true, 'primera_vez' => false]);
        $this->actingAs($usuario);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function servicio(array $attrs = []): ServicioContratado
    {
        return ServicioContratado::create(array_merge([
            'cliente_id' => $this->clienteId,
            'servicio_id' => $this->catalogoId,
            'precio' => '77.00',
            'monto_abonado' => '0.00',
            'moneda' => 'PEN',
            'periodo_facturacion' => 'mensual',
            'fecha_inicio' => '2026-06-09',
            'fecha_vencimiento' => '2027-02-09',
            'estado' => 'activo',
            'auto_renovacion' => true,
            'app_aliada_id' => $this->papeat->id,
        ], $attrs))->refresh();
    }

    private function consultar(?string $llave = null, string $ruc = '20100000001')
    {
        return $this->withToken($llave ?? $this->llave)->getJson("/api/v1/aliados/cuentas/{$ruc}");
    }

    private function pagar(ServicioContratado $servicio, string $monto, string $fecha): HistorialPago
    {
        return app(PagoService::class)->registrar([
            'cliente_id' => $this->clienteId, 'monto_pagado' => $monto, 'fecha_pago' => $fecha,
            'metodo_pago' => 'transferencia', 'idempotency_key' => (string) Str::uuid(),
        ], [$servicio->id => $monto], 'Tester');
    }

    private function estadoA(ServicioContratado $servicio, string $momento): array
    {
        return EstadoAcceso::deServicio($servicio->fresh(), Carbon::parse($momento));
    }

    public function test_estados_por_fecha_con_gracia_de_10_dias_y_corte_a_las_10(): void
    {
        $s = $this->servicio(['fecha_vencimiento' => '2027-02-09']);

        $this->assertSame('al_dia', $this->estadoA($s, '2027-02-05 12:00')['estado']);
        $this->assertSame('por_vencer', $this->estadoA($s, '2027-02-06 00:00')['estado']);
        $this->assertSame('por_vencer', $this->estadoA($s, '2027-02-09 23:59')['estado']);

        $vencido = $this->estadoA($s, '2027-02-13 09:00');
        $this->assertSame(['vencido', 'permitido', 4, '2027-02-19', 6], [$vencido['estado'], $vencido['acceso'], $vencido['dias_vencido'], $vencido['fecha_corte'], $vencido['dias_para_corte']]);

        $this->assertSame('vencido', $this->estadoA($s, '2027-02-19 09:59')['estado']);
        $cortado = $this->estadoA($s, '2027-02-19 10:00');
        $this->assertSame(['cortado', 'bloqueado', 'falta_pago'], [$cortado['estado'], $cortado['acceso'], $cortado['motivo']]);
    }

    public function test_adelantado_se_corta_a_los_2_dias(): void
    {
        $s = $this->servicio(['modalidad_cobro' => 'adelantado', 'fecha_vencimiento' => '2027-01-12']);

        $this->assertSame('vencido', $this->estadoA($s, '2027-01-14 09:59')['estado']);
        $this->assertSame('2027-01-14', $this->estadoA($s, '2027-01-13 12:00')['fecha_corte']);
        $this->assertSame('cortado', $this->estadoA($s, '2027-01-14 10:00')['estado']);
    }

    public function test_suspendido_es_corte_y_migrado_o_cancelado_es_baja(): void
    {
        $this->assertSame('cortado', $this->estadoA($this->servicio(['estado' => 'suspendido', 'motivo_suspension' => 'Pidió pausa']), '2027-02-13')['estado']);
        $this->assertSame('baja', $this->estadoA($this->servicio(['estado' => 'suspendido', 'motivo_suspension' => 'Migrado a: Plan Pro Anual (01/02/2027)']), '2027-02-13')['estado']);
        $this->assertSame('baja', $this->estadoA($this->servicio(['estado' => 'cancelado']), '2027-02-13')['estado']);
    }

    public function test_la_api_pide_llave_y_solo_muestra_los_ruc_conectados_a_esa_app(): void
    {
        $this->servicio();

        $this->getJson('/api/v1/aliados/cuentas/20100000001')->assertStatus(401)->assertJson(['error' => 'no_autorizado']);
        $this->consultar('imag_llave-inventada')->assertStatus(401);
        $this->consultar(null, '20999999999')->assertStatus(404)->assertJson(['error' => 'cuenta_no_encontrada']);

        $otra = new AppAliada(['nombre' => 'Safebill', 'activo' => true]);
        $llaveOtra = $otra->generarLlave();
        $otra->save();
        $this->consultar($llaveOtra)->assertStatus(404);

        // Desactivada: su llave deja de funcionar
        $this->papeat->update(['activo' => false]);
        $this->consultar()->assertStatus(401);
    }

    public function test_la_consulta_devuelve_el_estado_las_fechas_y_el_texto_listo(): void
    {
        $this->servicio();

        $this->consultar()->assertOk()->assertJson([
            'ruc' => '20100000001',
            'estado' => 'vencido',
            'acceso' => 'permitido',
            'modalidad_cobro' => 'vencido',
            'fecha_vencimiento' => '2027-02-09',
            'dias_para_vencer' => -4,
            'dias_vencido' => 4,
            'fecha_corte' => '2027-02-19',
            'dias_para_corte' => 6,
            'saldo_pendiente' => ['monto' => '77.00', 'moneda' => 'PEN'],
            'mensaje' => [
                'nivel' => 'advertencia',
                'mostrar_cinta' => true,
                'titulo' => 'Tu plan está vencido',
                'texto' => 'Tu plan venció el 09/02/2027 y lleva 4 días vencido. Se cortará el 19/02/2027 si no se registra el pago.',
            ],
            'contacto' => ['whatsapp' => '51989613295'],
            'servicios' => [['plan' => 'Facturación Electrónica - Plan Pro Mensual', 'estado' => 'vencido']],
            'version' => 1,
        ]);

        // Al día siguiente cambia el contador, no el estado: misma versión
        Carbon::setTestNow('2027-02-14 09:00:00');
        $this->consultar()->assertOk()->assertJson(['dias_vencido' => 5, 'version' => 1]);
    }

    public function test_la_cuenta_toma_el_estado_del_servicio_mas_atrasado_e_ignora_los_dados_de_baja(): void
    {
        $this->servicio(['fecha_vencimiento' => '2027-03-30']);
        $this->servicio(['fecha_vencimiento' => '2027-01-01', 'estado' => 'cancelado']);
        $this->consultar()->assertJson(['estado' => 'al_dia', 'acceso' => 'permitido', 'mensaje' => null]);

        $this->servicio(['fecha_vencimiento' => '2027-01-30']);
        $this->consultar()->assertJson(['estado' => 'cortado', 'acceso' => 'bloqueado', 'fecha_corte' => '2027-02-09']);
    }

    public function test_al_cambiar_el_estado_se_envia_un_aviso_firmado(): void
    {
        $servicio = $this->servicio();

        $evento = EventoAliado::sole();
        $this->assertSame(['cuenta.vencida', 'entregado', 1], [$evento->evento, $evento->estado, $evento->intentos]);

        Http::assertSent(function (PeticionHttp $peticion) {
            [$t, $v1] = array_map(fn ($parte) => explode('=', $parte, 2)[1], explode(',', $peticion->header('X-Imaginatics-Firma')[0]));
            $cuerpo = json_decode($peticion->body(), true);

            return $peticion->url() === self::URL_AVISOS
                && hash_equals(hash_hmac('sha256', "{$t}.{$peticion->body()}", $this->secreto), $v1)
                && $cuerpo['evento'] === 'cuenta.vencida'
                && $cuerpo['cuenta']['ruc'] === '20100000001'
                && $cuerpo['cuenta']['version'] === 1
                && str_starts_with($cuerpo['id'], 'evt_');
        });

        // El corte a las 10:00 lo detecta la tarea programada
        Carbon::setTestNow('2027-02-19 10:00:00');
        $this->artisan('aliados:sincronizar')->assertSuccessful();

        $corte = EventoAliado::latest('id')->first();
        $this->assertSame(['cuenta.cortada', 2, 'bloqueado'], [$corte->evento, $corte->datos['version'], $corte->datos['acceso']]);

        // Sin cambios, no hay aviso nuevo
        $this->artisan('aliados:sincronizar')->assertSuccessful();
        $this->assertSame(2, EventoAliado::count());
        $this->assertSame(2, $servicio->fresh() ? CuentaAliada::sole()->version : 0);
    }

    public function test_un_pago_parcial_reactiva_con_una_sola_prorroga_por_periodo(): void
    {
        $servicio = $this->servicio();
        Carbon::setTestNow('2027-02-20 11:00:00');
        $this->artisan('aliados:sincronizar')->assertSuccessful();
        $this->assertSame('cuenta.cortada', EventoAliado::latest('id')->value('evento'));

        $abono = $this->pagar($servicio, '40.00', '2027-02-20');

        $servicio->refresh();
        $this->assertSame('2027-03-02', $servicio->prorroga_hasta->format('Y-m-d'));
        $this->consultar()->assertJson([
            'estado' => 'vencido',
            'acceso' => 'permitido',
            'fecha_corte' => '2027-03-02',
            'saldo_pendiente' => ['monto' => '37.00'],
            'mensaje' => ['titulo' => 'Recibimos tu abono', 'texto' => 'Recibimos tu abono. Queda un saldo de S/ 37.00 con fecha límite 02/03/2027.'],
        ]);
        $this->assertSame('cuenta.reactivada', EventoAliado::latest('id')->value('evento'));

        // Un segundo abono del mismo periodo no mueve la fecha límite
        Carbon::setTestNow('2027-02-25 11:00:00');
        $this->pagar($servicio, '10.00', '2027-02-25');
        $this->assertSame('2027-03-02', $servicio->fresh()->prorroga_hasta->format('Y-m-d'));

        Carbon::setTestNow('2027-03-02 10:00:00');
        $this->consultar()->assertJson(['estado' => 'cortado', 'acceso' => 'bloqueado']);

        // Completar el pago reactiva; el siguiente periodo vence el 09/03 y vuelve a las reglas normales
        $this->pagar($servicio, '27.00', '2027-03-02');
        $this->consultar()->assertJson(['estado' => 'al_dia', 'acceso' => 'permitido', 'fecha_vencimiento' => '2027-03-09', 'fecha_corte' => null]);
        $this->assertSame('cuenta.reactivada', EventoAliado::latest('id')->value('evento'));
        $this->assertSame($abono->id, (int) $servicio->fresh()->prorroga_pago_id);
    }

    public function test_pagar_completo_vuelve_al_dia_y_anular_el_abono_quita_su_prorroga(): void
    {
        $servicio = $this->servicio();
        Carbon::setTestNow('2027-02-20 11:00:00');

        $abono = $this->pagar($servicio, '40.00', '2027-02-20');
        $this->assertNotNull($servicio->fresh()->prorroga_hasta);

        app(PagoService::class)->anular($abono, 'Error de registro', 'Tester');
        $servicio->refresh();
        $this->assertNull($servicio->prorroga_hasta);
        $this->consultar()->assertJson(['estado' => 'cortado']);

        $this->pagar($servicio, '77.00', '2027-02-20');
        $this->consultar()->assertJson(['estado' => 'al_dia', 'acceso' => 'permitido', 'fecha_vencimiento' => '2027-03-09']);
        $this->assertSame('cuenta.reactivada', EventoAliado::latest('id')->value('evento'));
    }

    public function test_un_pago_registrado_tarde_cuenta_la_prorroga_desde_hoy(): void
    {
        $servicio = $this->servicio();
        Carbon::setTestNow('2027-03-05 09:00:00');

        $this->pagar($servicio, '40.00', '2027-02-20');

        $this->assertSame('2027-03-15', $servicio->fresh()->prorroga_hasta->format('Y-m-d'));
    }

    public function test_prorroga_manual_reactiva_un_servicio_cortado(): void
    {
        $servicio = $this->servicio();
        Carbon::setTestNow('2027-02-20 11:00:00');

        $this->post(route('servicios.prorroga', $servicio), ['prorroga_hasta' => '2027-02-27'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('servicios.show', $servicio));

        $this->consultar()->assertJson(['estado' => 'vencido', 'acceso' => 'permitido', 'fecha_corte' => '2027-02-27']);
        $this->get(route('servicios.show', $servicio))->assertOk()->assertSee('Acceso en Papeat')->assertSee('27/02/2027 a las 10:00');

        $this->post(route('servicios.prorroga', $servicio), ['prorroga_hasta' => '2027-02-19'])->assertSessionHasErrors('prorroga_hasta');
    }

    public function test_si_la_app_no_responde_se_reintenta_y_luego_queda_fallido(): void
    {
        $this->codigoApp = 503;
        $this->servicio();

        $evento = EventoAliado::sole();
        $this->assertSame(['pendiente', 1, 503], [$evento->estado, $evento->intentos, $evento->ultima_respuesta]);
        $this->assertEquals(now()->addMinute(), $evento->proximo_intento_en);

        foreach (EntregadorAvisos::ESPERAS as $minutos) {
            Carbon::setTestNow(now()->addMinutes($minutos));
            app(EntregadorAvisos::class)->entregarPendientes();
        }

        $evento->refresh();
        $this->assertSame(['fallido', 7], [$evento->estado, $evento->intentos]);

        // Reintento manual cuando la app vuelve
        $this->codigoApp = 200;
        $this->session(['auth.password_confirmed_at' => now()->timestamp])
            ->post(route('aliados.reintentar', $evento))->assertSessionHas('success', 'Aviso entregado.');
        $this->assertSame('entregado', $evento->fresh()->estado);
    }

    public function test_migrar_de_plan_mantiene_la_app_y_no_corta_por_el_plan_anterior(): void
    {
        $servicio = $this->servicio(['fecha_vencimiento' => '2027-03-30']);
        $nuevoPlan = DB::table('catalogo_servicios')->insertGetId(['nombre' => 'Facturación Electrónica - Plan Pro Anual', 'activo' => true]);

        $this->post(route('servicios.migrar-plan', $servicio), [
            'nuevo_servicio_id' => $nuevoPlan, 'precio' => '700', 'moneda' => 'PEN', 'fecha_vencimiento' => '2028-02-13',
            'periodo_facturacion' => 'anual', 'modalidad_cobro' => 'vencido',
        ])->assertSessionHasNoErrors();

        $nuevo = ServicioContratado::latest('id')->first();
        $this->assertSame($this->papeat->id, $nuevo->app_aliada_id);
        $this->consultar()->assertJson(['estado' => 'al_dia', 'acceso' => 'permitido']);
    }

    public function test_desconectar_el_servicio_deja_de_informarlo(): void
    {
        $servicio = $this->servicio();
        $this->consultar()->assertOk();

        $servicio->update(['app_aliada_id' => null]);
        $this->consultar()->assertStatus(404);
    }

    public function test_registrar_una_app_muestra_la_llave_una_vez_y_regenerarla_invalida_la_anterior(): void
    {
        $this->get(route('aliados.index'))->assertRedirect(route('password.confirm'));
        $confirmado = ['auth.password_confirmed_at' => now()->timestamp];

        $respuesta = $this->session($confirmado)->post(route('aliados.store'), ['nombre' => 'Safebill', 'webhook_url' => 'https://safebill.test/avisos']);
        $respuesta->assertRedirect(route('aliados.index'));
        $credenciales = session('credenciales');
        $this->assertStringStartsWith('imag_', $credenciales['llave']);
        $this->assertStringStartsWith('whsec_', $credenciales['secreto']);

        $safebill = AppAliada::where('nombre', 'Safebill')->sole();
        $this->assertSame(hash('sha256', $credenciales['llave']), $safebill->token_hash);
        $this->assertNotSame($credenciales['secreto'], DB::table('apps_aliadas')->where('id', $safebill->id)->value('webhook_secreto'));

        $this->session($confirmado)->get(route('aliados.index'))->assertOk()->assertSee('Safebill')->assertDontSee($this->llave);

        $this->session($confirmado)->post(route('aliados.regenerar', $safebill), ['que' => 'llave'])->assertRedirect(route('aliados.index'));
        $this->assertNull(AppAliada::porLlave($credenciales['llave']));
        $this->assertNotNull(AppAliada::porLlave(session('credenciales')['llave']));

        $this->session($confirmado)->post(route('aliados.store'), ['nombre' => 'Sin https', 'webhook_url' => 'http://inseguro.test'])
            ->assertSessionHasErrors('webhook_url');
    }

    public function test_el_servicio_se_conecta_a_la_app_desde_su_formulario(): void
    {
        $servicio = $this->servicio(['app_aliada_id' => null, 'fecha_vencimiento' => '2027-03-30']);

        $this->get(route('servicios.edit', $servicio))->assertOk()->assertSee('Corte automático en app aliada')->assertSee('Papeat');

        $this->put(route('servicios.update', $servicio), [
            'precio' => '77.00', 'moneda' => 'PEN', 'periodo_facturacion' => 'mensual', 'modalidad_cobro' => 'vencido',
            'fecha_vencimiento' => '2027-03-30', 'auto_renovacion' => '1', 'app_aliada_id' => $this->papeat->id,
        ])->assertSessionHasNoErrors();

        $this->assertSame($this->papeat->id, $servicio->fresh()->app_aliada_id);
        $this->assertSame('cuenta.al_dia', EventoAliado::latest('id')->value('evento'));
    }
}
