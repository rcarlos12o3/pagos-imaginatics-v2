<?php

namespace Tests\Feature;

use App\Models\HistorialPago;
use App\Models\ServicioContratado;
use App\Models\Usuario;
use App\Services\ReporteFinancieroService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ReporteFinancieroTest extends TestCase
{
    use RefreshDatabase;

    private int $clienteId;
    private int $catalogoId;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-15 10:00:00');

        $this->clienteId = DB::table('clientes')->insertGetId(['ruc' => '20100000001', 'razon_social' => 'Cliente A', 'activo' => true]);
        $this->catalogoId = DB::table('catalogo_servicios')->insertGetId(['nombre' => 'Hosting', 'activo' => true]);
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
            'precio' => '120.00',
            'monto_abonado' => '0.00',
            'moneda' => 'PEN',
            'periodo_facturacion' => 'mensual',
            'fecha_vencimiento' => '2026-12-20',
            'estado' => 'activo',
            'auto_renovacion' => true,
        ], $attrs));
    }

    private function pago(string $fecha, string $monto, string $moneda = 'PEN', string $estado = 'registrado'): void
    {
        HistorialPago::create([
            'cliente_id' => $this->clienteId,
            'monto_pagado' => $monto,
            'moneda' => $moneda,
            'fecha_pago' => $fecha,
            'metodo_pago' => 'transferencia',
            'estado' => $estado,
        ]);
    }

    public function test_ingresos_mensuales_por_moneda_sin_anulados(): void
    {
        $this->pago('2026-12-02', '100.00');
        $this->pago('2026-12-10', '50.50');
        $this->pago('2026-12-11', '999.00', 'PEN', 'anulado');
        $this->pago('2026-12-05', '30.00', 'USD');
        $this->pago('2026-01-31', '70.00');
        $this->pago('2025-12-31', '500.00'); // fuera de los últimos 12 meses

        $ingresos = (new ReporteFinancieroService())->ingresosMensuales('PEN');

        $this->assertCount(12, $ingresos);
        $this->assertSame('2026-01', $ingresos[0]['mes']);
        $this->assertSame(70.0, $ingresos[0]['total']);
        $this->assertSame('2026-12', $ingresos[11]['mes']);
        $this->assertSame(150.5, $ingresos[11]['total']);
        $this->assertSame(2, $ingresos[11]['cantidad']);
        $this->assertSame(30.0, (new ReporteFinancieroService())->ingresosMensuales('USD')[11]['total']);
    }

    public function test_resumen_compara_con_el_mismo_avance(): void
    {
        $this->pago('2026-12-10', '200.00');
        $this->pago('2026-11-14', '100.00');
        $this->pago('2026-11-20', '900.00'); // después del día 15 del mes anterior: no cuenta
        $this->pago('2025-06-01', '50.00');
        $this->pago('2026-03-01', '100.00');

        $r = (new ReporteFinancieroService())->resumen('PEN');

        $this->assertSame(200.0, $r['cobrado_mes']);
        $this->assertSame(100.0, $r['cobrado_mes_anterior']);
        $this->assertSame(100.0, $r['variacion_mes']);
        $this->assertSame(1300.0, $r['acumulado_anio']);
        $this->assertSame(50.0, $r['acumulado_anio_anterior']);
    }

    public function test_ingreso_recurrente_mensualiza_por_periodo(): void
    {
        $this->servicio(['precio' => '120.00', 'periodo_facturacion' => 'mensual']);
        $this->servicio(['precio' => '1200.00', 'periodo_facturacion' => 'anual']);
        $this->servicio(['precio' => '300.00', 'periodo_facturacion' => 'trimestral']);
        $this->servicio(['precio' => '999.00', 'estado' => 'suspendido']);
        $this->servicio(['precio' => '50.00', 'moneda' => 'USD']);

        $inactivo = DB::table('clientes')->insertGetId(['ruc' => '20100000009', 'razon_social' => 'Inactivo', 'activo' => false]);
        $this->servicio(['precio' => '240.00', 'cliente_id' => $inactivo]);

        $aviso = (new ReporteFinancieroService())->serviciosConClienteInactivo('PEN');
        $this->assertSame(1, $aviso['servicios']);
        $this->assertSame(240.0, $aviso['mensual']);

        $r = (new ReporteFinancieroService())->ingresoRecurrente('PEN');

        $this->assertSame(320.0, $r['mensual']); // 120 + 100 + 100
        $this->assertSame(3840.0, $r['anual']);
        $this->assertSame(3, $r['servicios']);
    }

    public function test_proyeccion_reparte_vencimientos_futuros(): void
    {
        // Mensual que vence el 20/12 con 20 abonados: dic = 100, luego 120 cada mes
        $this->servicio(['monto_abonado' => '20.00']);
        // Anual vencido en marzo: su próximo vencimiento futuro es marzo 2027 (la deuda actual va a cartera)
        $this->servicio(['precio' => '600.00', 'periodo_facturacion' => 'anual', 'fecha_vencimiento' => '2026-03-01']);
        // Sin renovación automática: solo su vencimiento actual
        $this->servicio(['precio' => '80.00', 'auto_renovacion' => false, 'fecha_vencimiento' => '2027-01-10']);
        // Sin renovación y vencido: no proyecta nada
        $this->servicio(['precio' => '45.00', 'auto_renovacion' => false, 'fecha_vencimiento' => '2026-12-01']);

        $p = collect((new ReporteFinancieroService())->proyeccion('PEN'))->keyBy('mes');

        $this->assertCount(12, $p);
        $this->assertSame(100.0, $p['2026-12']['total']);
        $this->assertSame(200.0, $p['2027-01']['total']); // 120 + 80
        $this->assertSame(720.0, $p['2027-03']['total']); // 120 + 600
        $this->assertSame(120.0, $p['2027-11']['total']);
        // 12 vencimientos del mensual + 1 del anual + 1 del que no renueva
        $this->assertSame(14, collect($p)->sum('cantidad'));
    }

    public function test_cartera_por_antiguedad_y_cliente(): void
    {
        $this->servicio(['fecha_vencimiento' => '2026-12-10', 'monto_abonado' => '20.00']); // 5 días, saldo 100
        $this->servicio(['fecha_vencimiento' => '2026-10-16']);                              // 60 días, 120
        $this->servicio(['fecha_vencimiento' => '2026-09-01', 'precio' => '300.00']);         // 105 días, 300
        $this->servicio(['fecha_vencimiento' => '2026-12-20']);                              // no vencido
        $this->servicio(['fecha_vencimiento' => '2026-01-01', 'moneda' => 'USD']);            // otra moneda

        $c = (new ReporteFinancieroService())->cartera('PEN');
        $tramos = collect($c['tramos'])->keyBy('clave');

        $this->assertSame(520.0, $c['total']);
        $this->assertSame(3, $c['servicios']);
        $this->assertSame(100.0, $tramos['1-30']['total']);
        $this->assertSame(120.0, $tramos['31-60']['total']);
        $this->assertSame(0.0, $tramos['61-90']['total']);
        $this->assertSame(300.0, $tramos['90+']['total']);
        $this->assertSame(105, $c['top_clientes'][0]['dias_max']);
    }

    public function test_pagina_de_reportes_renderiza(): void
    {
        $usuario = new Usuario(['nombre' => 'Tester']);
        $usuario->id = 1;
        $this->actingAs($usuario);

        $this->servicio(['moneda' => 'USD']);
        $this->pago('2026-12-02', '100.00');

        $this->get(route('reportes.index'))
            ->assertOk()
            ->assertSee('Ingresos por fecha de cobro')
            ->assertSee('Previsto frente a cobrado, por mes de vencimiento')
            ->assertSee('sin datos')
            ->assertDontSee('@js(', false)
            ->assertSee('S/ 100.00')
            ->assertSee('US$ Dólares');

        $this->get(route('reportes.index', ['moneda' => 'USD']))
            ->assertOk()
            ->assertSee('US$ 120.00')
            ->assertSee('Por cobrar de los vencimientos de noviembre 2026'); // por defecto, el mes anterior

        $this->get(route('reportes.index', ['moneda' => 'USD', 'mes_cobranza' => '2026-12']))
            ->assertOk()
            ->assertSee('Por cobrar de los vencimientos de diciembre 2026')
            ->assertSee('Vence en 5 días')
            ->assertSee('Registrar pago');
    }

    private function registrarPago(ServicioContratado $servicio, string $monto, string $fecha): HistorialPago
    {
        return app(\App\Services\PagoService::class)->registrar([
            'cliente_id' => $this->clienteId,
            'monto_pagado' => $monto,
            'fecha_pago' => $fecha,
            'metodo_pago' => 'transferencia',
        ], [$servicio->id => $monto], 'Tester');
    }

    public function test_vencimientos_previsto_frente_a_cobrado_por_mes_de_vencimiento(): void
    {
        // Pago de 2 periodos hecho en diciembre: cubre el vencimiento de noviembre y el de diciembre
        $adelantado = $this->servicio(['precio' => '120.00', 'fecha_vencimiento' => '2026-11-10']);
        $this->registrarPago($adelantado, '240.00', '2026-12-05');

        // Abono parcial al vencimiento de diciembre
        $parcial = $this->servicio(['precio' => '100.00', 'fecha_vencimiento' => '2026-12-20']);
        $this->registrarPago($parcial, '30.00', '2026-12-12');

        // Sin pagar desde noviembre: debe noviembre y diciembre
        $this->servicio(['precio' => '50.00', 'fecha_vencimiento' => '2026-11-25']);

        // Pagado y luego anulado: vuelve a quedar pendiente
        $anulado = $this->servicio(['precio' => '80.00', 'fecha_vencimiento' => '2026-12-01']);
        $pago = $this->registrarPago($anulado, '80.00', '2026-12-02');
        app(\App\Services\PagoService::class)->anular($pago, 'Rebotó', 'Tester');

        $meses = collect((new ReporteFinancieroService(now(), '2026-11-01'))->vencimientosPorMes('PEN'))->keyBy('mes');

        $this->assertTrue($meses['2026-10']['sin_datos']);
        $this->assertSame(0.0, (float) $meses['2026-10']['previsto']);

        $this->assertFalse($meses['2026-11']['sin_datos']);
        $this->assertEquals(170.0, $meses['2026-11']['previsto']); // 120 + 50
        $this->assertEquals(120.0, $meses['2026-11']['cobrado']);  // cobrado en diciembre, cuenta en noviembre
        $this->assertEquals(50.0, $meses['2026-11']['pendiente']);
        $this->assertTrue($meses['2026-11']['cerrado']);

        $this->assertEquals(350.0, $meses['2026-12']['previsto']); // 120 + 100 + 50 + 80
        $this->assertEquals(150.0, $meses['2026-12']['cobrado']);  // 120 + 30
        $this->assertEquals(4, $meses['2026-12']['cantidad']);
        $this->assertFalse($meses['2026-12']['cerrado']);

        // Hoy es 15/12: lo no cobrado se separa en vencido y por vencer
        $this->assertEquals(80.0, $meses['2026-12']['vencido']);     // el anulado, vencía el 01/12
        $this->assertEquals(120.0, $meses['2026-12']['por_vencer']); // 70 del parcial (20/12) + 50 (25/12)
        $this->assertSame(60, $meses['2026-12']['porcentaje_vencido']); // de 200 vencidos se cobraron 120
        $this->assertSame(70, $meses['2026-11']['porcentaje_vencido']); // 120 de 170

        // Lista de cobranza: lo que falta de cada mes, primero lo más atrasado
        $servicio = new ReporteFinancieroService(now(), '2026-11-01');
        $noviembre = $servicio->porCobrarDelMes('PEN', '2026-11');
        $this->assertCount(1, $noviembre);
        $this->assertSame('2026-11-25', $noviembre[0]['fecha']);
        $this->assertEquals(50.0, $noviembre[0]['pendiente']);
        $this->assertSame(20, $noviembre[0]['dias']);
        $this->assertTrue($noviembre[0]['vencido']);

        $diciembre = $servicio->porCobrarDelMes('PEN', '2026-12');
        $this->assertSame(['2026-12-01', '2026-12-20', '2026-12-25'], array_column($diciembre, 'fecha'));
        $this->assertEquals([80.0, 70.0, 50.0], array_column($diciembre, 'pendiente'));
        $this->assertEquals(30.0, $diciembre[1]['abonado']);
        $this->assertSame(-5, $diciembre[1]['dias']); // vence en 5 días
        $this->assertSame('Cliente A', $diciembre[0]['cliente']);
        $this->assertSame('Hosting', $diciembre[0]['servicio']);

        $this->assertSame([], $servicio->porCobrarDelMes('PEN', '2026-10')); // sin datos

        // El de 50 no paga desde noviembre: en diciembre se avisa desde cuándo debe
        $this->assertNull($noviembre[0]['debe_desde']);
        $this->assertSame('2026-11-25', $diciembre[2]['debe_desde']);
    }

    public function test_vencimientos_servicio_sin_renovacion_pagado_no_queda_pendiente(): void
    {
        $unico = $this->servicio(['precio' => '300.00', 'fecha_vencimiento' => '2026-12-05', 'auto_renovacion' => false]);
        $this->registrarPago($unico, '300.00', '2026-12-06');

        $diciembre = collect((new ReporteFinancieroService(now(), '2026-12-01'))->vencimientosPorMes('PEN'))->firstWhere('mes', '2026-12');

        $this->assertEquals(300.0, $diciembre['previsto']);
        $this->assertEquals(300.0, $diciembre['cobrado']);
        $this->assertEquals(0.0, $diciembre['pendiente']);
    }

    /** Pago como lo registraba el sistema anterior: sin aplicaciones */
    private function pagoAntiguo(ServicioContratado $servicio, string $monto, string $fecha, string $vencimientoDespues, string $abonoDespues): HistorialPago
    {
        $pago = HistorialPago::create([
            'cliente_id' => $this->clienteId,
            'monto_pagado' => $monto,
            'fecha_pago' => $fecha,
            'metodo_pago' => 'transferencia',
            'servicios_pagados' => [(string) $servicio->id],
        ]);
        $servicio->update(['fecha_vencimiento' => $vencimientoDespues, 'monto_abonado' => $abonoDespues]);

        return $pago;
    }

    public function test_reconstruir_aplicaciones_de_pagos_del_sistema_anterior(): void
    {
        // Completo: cubrió el vencimiento del 15/11 y lo adelantó al 15/12
        $a = $this->servicio(['precio' => '77.00', 'fecha_vencimiento' => '2026-11-15']);
        $pagoA = $this->pagoAntiguo($a, '77.00', '2026-12-02', '2026-12-15', '0.00');

        // Parcial de 30 y luego 70 que completa el vencimiento del 10/12
        $b = $this->servicio(['precio' => '100.00', 'fecha_vencimiento' => '2026-12-10']);
        $parcial = $this->pagoAntiguo($b, '30.00', '2026-12-01', '2026-12-10', '30.00');
        $completa = $this->pagoAntiguo($b, '70.00', '2026-12-03', '2027-01-10', '0.00');

        // Antiguo y después uno nuevo (con aplicación exacta)
        $c = $this->servicio(['precio' => '50.00', 'fecha_vencimiento' => '2026-11-20']);
        $antiguoC = $this->pagoAntiguo($c, '50.00', '2026-12-02', '2026-12-20', '0.00');
        $this->registrarPago($c->fresh(), '50.00', '2026-12-04');

        // Anterior al rango: no se toca
        $d = $this->servicio(['precio' => '60.00', 'fecha_vencimiento' => '2026-10-05']);
        $viejo = $this->pagoAntiguo($d, '60.00', '2026-11-20', '2026-11-05', '0.00');

        $this->artisan('pagos:reconstruir-aplicaciones')->assertSuccessful();
        $this->assertSame(1, \App\Models\PagoAplicacion::count()); // sin --aplicar solo la del pago nuevo

        $this->artisan('pagos:reconstruir-aplicaciones', ['--aplicar' => true])->assertSuccessful();

        $ap = fn (HistorialPago $p) => \App\Models\PagoAplicacion::where('pago_id', $p->id)->firstOrFail();
        $this->assertSame('2026-11-15', $ap($pagoA)->fecha_vencimiento_anterior->format('Y-m-d'));
        $this->assertSame(1, (int) $ap($pagoA)->periodos_renovados);
        $this->assertTrue($ap($pagoA)->reconstruida);

        $this->assertSame('2026-12-10', $ap($parcial)->fecha_vencimiento_anterior->format('Y-m-d'));
        $this->assertSame('30.00', $ap($parcial)->monto_abonado_nuevo);
        $this->assertSame('2026-12-10', $ap($completa)->fecha_vencimiento_anterior->format('Y-m-d'));
        $this->assertSame('30.00', $ap($completa)->monto_abonado_anterior);

        $this->assertSame('2026-11-20', $ap($antiguoC)->fecha_vencimiento_anterior->format('Y-m-d'));
        $this->assertFalse(\App\Models\PagoAplicacion::where('pago_id', $viejo->id)->exists());

        // Volver a ejecutarlo no duplica nada
        $antes = \App\Models\PagoAplicacion::count();
        $this->artisan('pagos:reconstruir-aplicaciones', ['--aplicar' => true])->assertSuccessful();
        $this->assertSame($antes, \App\Models\PagoAplicacion::count());

        // En el reporte: noviembre 77 + 50 cobrados; diciembre B completo (100) y C del 20/12 (50)
        $meses = collect((new ReporteFinancieroService(now(), '2026-11-01'))->vencimientosPorMes('PEN'))->keyBy('mes');
        $this->assertEquals(127.0, $meses['2026-11']['cobrado']);
        $this->assertEquals(60.0, $meses['2026-11']['pendiente']); // D: vence 05/11, sin pagar
        $this->assertEquals(150.0, $meses['2026-12']['cobrado']);

        // Anular un pago reconstruido no revierte el servicio: avisa para revisarlo a mano
        $advertencias = app(\App\Services\PagoService::class)->anular($pagoA, 'Prueba', 'Tester');
        $this->assertSame('2026-12-15', $a->fresh()->fecha_vencimiento->format('Y-m-d'));
        $this->assertStringContainsString('sistema anterior', $advertencias[0]);
    }
}
