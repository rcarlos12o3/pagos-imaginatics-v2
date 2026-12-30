<?php

namespace Tests\Feature;

use App\Models\ColaEnvio;
use App\Models\ServicioContratado;
use App\Models\Usuario;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
}
