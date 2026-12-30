<?php

namespace Tests\Feature;

use App\Jobs\EnviarOrdenPago;
use App\Models\ColaEnvio;
use App\Models\ServicioContratado;
use App\Models\SesionEnvio;
use App\Models\Usuario;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class MensajeOrdenPagoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-15 10:00:00', 'America/Lima'));
        Queue::fake();

        $usuario = new Usuario(['nombre' => 'Tester']);
        $usuario->id = 1;
        $this->actingAs($usuario);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function mensajeEnviado(array $attrs = []): string
    {
        $clienteId = DB::table('clientes')->insertGetId([
            'ruc' => '20100000001', 'razon_social' => 'FERRETERIA LOPEZ S.A.C.', 'whatsapp' => '51999999999', 'activo' => true,
        ]);
        $servicio = ServicioContratado::create(array_merge([
            'cliente_id' => $clienteId,
            'servicio_id' => DB::table('catalogo_servicios')->insertGetId(['nombre' => 'Hosting', 'activo' => true]),
            'precio' => '100.00',
            'monto_abonado' => '30.00',
            'moneda' => 'PEN',
            'periodo_facturacion' => 'anual',
            'fecha_inicio' => '2025-12-20',
            'fecha_vencimiento' => '2026-12-20',
            'estado' => 'activo',
        ], $attrs));

        $this->postJson(route('envios.enviar'), ['servicios' => [[
            'contrato_id' => $servicio->id,
            'cliente_id' => $clienteId,
            'whatsapp' => '51999999999',
            'imagen_base64' => 'abc',
        ]]])->assertOk()->assertJsonPath('data.trabajos_agregados', 1);

        return ColaEnvio::sole()->mensaje_texto;
    }

    public function test_el_mensaje_lleva_los_datos_del_cliente(): void
    {
        $mensaje = $this->mensajeEnviado();

        $this->assertStringStartsWith("Hola FERRETERIA LOPEZ S.A.C.,\n\nEstando próximo a cumplir un año más trabajando juntos", $mensaje);
        $this->assertStringContainsString('una orden de pago por *S/ 70.00*', $mensaje);
        $this->assertStringNotContainsString('Hosting', $mensaje);
        $this->assertStringContainsString('que vence el 20/12/2026.', $mensaje);
        $this->assertStringNotContainsString('👋', $mensaje);
    }

    public function test_una_orden_vencida_no_dice_que_esta_por_vencer(): void
    {
        $mensaje = $this->mensajeEnviado(['fecha_vencimiento' => '2026-12-01', 'moneda' => 'USD']);

        $this->assertStringContainsString('por *USD 70.00* con Imaginatics Perú, que venció el 01/12/2026.', $mensaje);
        $this->assertStringNotContainsString('próximo', $mensaje);
    }

    public function test_la_orden_que_vence_hoy_lo_dice(): void
    {
        $this->assertStringContainsString('que vence hoy 15/12/2026.', $this->mensajeEnviado(['fecha_vencimiento' => '2026-12-15']));
    }

    public function test_las_cuentas_van_en_el_texto_y_en_la_pantalla(): void
    {
        $mensaje = $this->mensajeEnviado();

        $this->assertStringContainsString("Cuentas para su pago:\nBCP: 19393234096052\nINTERBANK: 5623108838683\nBBVA: 0011-0057-0294807188\nYape / Plin: 989613295\n\nPD:", $mensaje);
        $this->get(route('envios.index'))->assertOk()->assertSee('window.CUENTAS_PAGO', false)->assertSee('5623108838683');
    }

    public function test_la_vista_previa_muestra_el_mismo_mensaje_que_se_envia(): void
    {
        $enviado = $this->mensajeEnviado();

        $this->getJson(route('envios.analizar'))->assertOk()
            ->assertJsonPath('data.servicios.0.mensaje', $enviado)
            ->assertJsonPath('data.servicios.0.monto_texto', 'S/ 70.00');
    }

    public function test_las_tandas_continuan_la_misma_sesion_y_las_pausas(): void
    {
        $catalogoId = DB::table('catalogo_servicios')->insertGetId(['nombre' => 'Hosting', 'activo' => true]);
        $tanda = function (string $ruc, array $extra = []) use ($catalogoId) {
            $clienteId = DB::table('clientes')->insertGetId(['ruc' => $ruc, 'razon_social' => "Cliente {$ruc}", 'whatsapp' => '51999999999', 'activo' => true]);
            $servicio = ServicioContratado::create([
                'cliente_id' => $clienteId, 'servicio_id' => $catalogoId, 'precio' => '100.00', 'monto_abonado' => '0.00', 'moneda' => 'PEN',
                'periodo_facturacion' => 'mensual', 'fecha_inicio' => '2026-11-18', 'fecha_vencimiento' => '2026-12-18', 'estado' => 'activo',
            ]);

            return $this->postJson(route('envios.enviar'), $extra + ['servicios' => [[
                'contrato_id' => $servicio->id, 'cliente_id' => $clienteId, 'whatsapp' => '51999999999', 'imagen_base64' => 'abc',
            ]]])->assertOk()->json('data');
        };

        $primera = $tanda('20100000001', ['sesion_id' => null, 'delay_inicial' => 0]);
        $segunda = $tanda('20100000002', ['sesion_id' => $primera['sesion_id'], 'delay_inicial' => $primera['delay_acumulado']]);

        $this->assertSame($primera['sesion_id'], $segunda['sesion_id']);
        $this->assertSame(2, (int) SesionEnvio::sole()->total_clientes);
        $pausa = $segunda['delay_acumulado'] - $primera['delay_acumulado'];
        $this->assertTrue($pausa >= 30 && $pausa <= 90);
    }

    /** Un cliente con un servicio por cada vencimiento dado */
    private function serviciosDeUnCliente(array $vencimientos): array
    {
        $clienteId = DB::table('clientes')->insertGetId(['ruc' => '20100000009', 'razon_social' => 'VARIOS S.A.C.', 'whatsapp' => '51999999999', 'activo' => true]);
        $catalogoId = DB::table('catalogo_servicios')->insertGetId(['nombre' => 'Hosting', 'activo' => true]);

        return array_map(fn ($vencimiento) => ServicioContratado::create([
            'cliente_id' => $clienteId, 'servicio_id' => $catalogoId, 'precio' => '100.00', 'monto_abonado' => '0.00', 'moneda' => 'PEN',
            'periodo_facturacion' => 'mensual', 'fecha_inicio' => '2026-01-01', 'fecha_vencimiento' => $vencimiento, 'estado' => 'activo',
        ]), $vencimientos);
    }

    private function enviar(array $servicios): array
    {
        return $this->postJson(route('envios.enviar'), ['servicios' => array_map(fn ($s) => [
            'contrato_id' => $s->id, 'cliente_id' => $s->cliente_id, 'whatsapp' => '51999999999', 'imagen_base64' => 'abc',
        ], $servicios)])->assertOk()->json('data');
    }

    public function test_dos_servicios_que_vencen_el_mismo_dia_son_dos_ordenes(): void
    {
        $servicios = $this->serviciosDeUnCliente(['2026-12-16', '2026-12-16']);

        $this->assertSame(2, $this->enviar($servicios)['trabajos_agregados']);
        $this->assertEqualsCanonicalizing(array_column($servicios, 'id'), ColaEnvio::pluck('servicio_contratado_id')->all());

        // Repetir el envío no duplica ninguna
        $this->assertSame(0, $this->enviar($servicios)['trabajos_agregados']);
        $this->assertSame(2, ColaEnvio::count());
    }

    public function test_el_servicio_al_que_le_falta_nunca_se_envia_aunque_lo_pidan(): void
    {
        [$vence, $falta] = $this->serviciosDeUnCliente(['2026-12-16', '2027-03-20']);

        $data = $this->enviar([$vence, $falta]);

        $this->assertSame([$vence->id], ColaEnvio::pluck('servicio_contratado_id')->all());
        $this->assertStringContainsString('aún no toca, vence el 20/03/2027', $data['omitidos'][0]);
        $this->assertSame(1, (int) SesionEnvio::sole()->total_clientes);
    }

    public function test_si_paga_mientras_espera_en_la_cola_no_se_le_cobra(): void
    {
        Http::fake();
        [$renovado, $abonado] = $servicios = $this->serviciosDeUnCliente(['2026-12-16', '2026-12-16']);
        $this->enviar($servicios);
        $renovado->update(['fecha_vencimiento' => '2027-01-16']);
        $abonado->update(['monto_abonado' => '40.00']);

        ColaEnvio::pluck('id')->each(fn ($id) => (new EnviarOrdenPago($id))->handle());

        Http::assertNothingSent();
        $this->assertSame(['cancelado', 'cancelado'], ColaEnvio::pluck('estado')->all());
    }

    public function test_una_orden_vigente_si_sale_y_una_sola_vez(): void
    {
        foreach (['token_whatsapp' => 't', 'instancia_whatsapp' => 'i', 'api_url_whatsapp' => 'http://wa.test'] as $clave => $valor) {
            DB::table('configuracion')->updateOrInsert(['clave' => $clave], ['valor' => $valor]);
        }
        Http::fake(['*/connectionState/*' => Http::response(['instance' => ['state' => 'open']]), '*' => Http::response(['ok' => true])]);
        $this->enviar($this->serviciosDeUnCliente(['2026-12-16']));
        $id = ColaEnvio::sole()->id;

        (new EnviarOrdenPago($id))->handle();
        (new EnviarOrdenPago($id))->handle();

        $this->assertSame('enviado', ColaEnvio::sole()->estado);
        $this->assertCount(1, Http::recorded(fn ($r) => str_contains($r->url(), 'sendMedia')));
    }

    public function test_los_cobros_en_dolares_llevan_las_cuentas_en_dolares(): void
    {
        $mensaje = $this->mensajeEnviado(['moneda' => 'USD']);

        $this->assertStringContainsString("BCP dólares: 19393234114171\nCCI (otros bancos): 00219319323411417114\n\nPD:", $mensaje);
        $this->assertStringNotContainsString('19393234096052', $mensaje);
        $this->assertStringNotContainsString('Yape', $mensaje);
    }
}
