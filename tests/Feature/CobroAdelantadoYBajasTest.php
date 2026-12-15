<?php

namespace Tests\Feature;

use App\Models\BajaServicio;
use App\Models\HistorialPago;
use App\Models\ServicioContratado;
use App\Models\Usuario;
use App\Services\BajaService;
use App\Services\PagoService;
use App\Services\ReporteFinancieroService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class CobroAdelantadoYBajasTest extends TestCase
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

        $usuario = new Usuario(['nombre' => 'Tester']);
        $usuario->id = 1;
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
            'precio' => '100.00',
            'monto_abonado' => '0.00',
            'moneda' => 'PEN',
            'periodo_facturacion' => 'mensual',
            'fecha_inicio' => '2026-01-01',
            'fecha_vencimiento' => '2026-10-01',
            'estado' => 'activo',
            'auto_renovacion' => true,
        ], $attrs))->refresh();
    }

    private function pagar(ServicioContratado $servicio, string $monto, string $fecha = '2026-12-12'): void
    {
        $this->post(route('pagos.store'), [
            'cliente_id' => $this->clienteId,
            'fecha_pago' => $fecha,
            'metodo_pago' => 'transferencia',
            'idempotency_key' => (string) Str::uuid(),
            'monto_pagado' => $monto,
            'servicios_pagados' => [$servicio->id],
            'asignaciones' => [$servicio->id => $monto],
        ])->assertSessionHasNoErrors();
    }

    public function test_adelantado_cobra_al_iniciar_y_al_pagar_queda_cubierto_el_primer_periodo(): void
    {
        $this->post(route('servicios.store'), [
            'cliente_id' => $this->clienteId,
            'servicio_id' => $this->catalogoId,
            'precio' => '100.00',
            'moneda' => 'PEN',
            'periodo_facturacion' => 'mensual',
            'modalidad_cobro' => 'adelantado',
            'fecha_inicio' => '2026-12-12',
            'auto_renovacion' => '1',
        ])->assertSessionHasNoErrors();

        $servicio = ServicioContratado::firstOrFail();
        $this->assertTrue($servicio->esAdelantado());
        $this->assertSame('2026-12-12', $servicio->fecha_vencimiento->format('Y-m-d'));

        // Primer pago: cubierto del 12/12 al 11/01 (no un mes de más)
        $this->pagar($servicio, '100.00');
        $this->assertSame('2027-01-11', $servicio->refresh()->fecha_vencimiento->format('Y-m-d'));

        // Renovación: misma regla que al vencer, se paga hasta el último día cubierto
        $this->pagar($servicio, '100.00', '2026-12-15');
        $this->assertSame('2027-02-11', $servicio->refresh()->fecha_vencimiento->format('Y-m-d'));

        // Anular devuelve cada pago a su fecha anterior
        $pagos = HistorialPago::orderByDesc('id')->get();
        foreach ($pagos as $pago) {
            $this->post(route('pagos.anular', $pago), ['motivo_anulacion' => 'Prueba'])->assertSessionHasNoErrors();
        }
        $this->assertSame('2026-12-12', $servicio->refresh()->fecha_vencimiento->format('Y-m-d'));
    }

    public function test_pago_adelantado_de_dos_periodos_desde_el_inicio(): void
    {
        $servicio = $this->servicio([
            'modalidad_cobro' => 'adelantado',
            'fecha_inicio' => '2026-12-12',
            'fecha_vencimiento' => '2026-12-12',
        ]);

        $this->pagar($servicio, '200.00');

        $this->assertSame('2027-02-11', $servicio->refresh()->fecha_vencimiento->format('Y-m-d'));
    }

    public function test_al_vencer_sigue_igual_y_el_formulario_respeta_su_vencimiento(): void
    {
        $this->post(route('servicios.store'), [
            'cliente_id' => $this->clienteId,
            'servicio_id' => $this->catalogoId,
            'precio' => '100.00',
            'moneda' => 'PEN',
            'periodo_facturacion' => 'mensual',
            'fecha_inicio' => '2026-01-10',
            'fecha_vencimiento' => '2026-02-09',
            'auto_renovacion' => '1',
        ])->assertSessionHasNoErrors();

        $servicio = ServicioContratado::firstOrFail();
        $this->assertSame('vencido', $servicio->modalidad_cobro);

        $this->pagar($servicio, '100.00', '2026-02-09');
        $this->assertSame('2026-03-09', $servicio->refresh()->fecha_vencimiento->format('Y-m-d'));
    }

    public function test_fin_del_primer_periodo_igual_que_el_formulario(): void
    {
        $this->assertSame('2027-01-11', PagoService::finPrimerPeriodo('2026-12-12', 'mensual'));
        $this->assertSame('2026-02-28', PagoService::finPrimerPeriodo('2026-01-31', 'mensual'));
        $this->assertSame('2026-03-31', PagoService::finPrimerPeriodo('2026-03-01', 'mensual'));
        $this->assertSame('2027-03-11', PagoService::finPrimerPeriodo('2026-12-12', 'trimestral'));
        $this->assertSame('2027-12-11', PagoService::finPrimerPeriodo('2026-12-12', 'anual'));
        $this->assertSame('2029-12-11', PagoService::finPrimerPeriodo('2026-12-12', 'trienal'));
    }

    public function test_baja_al_vencer_todo_lo_impago_es_perdida(): void
    {
        // Debe 10/10 (con S/30 abonados), 01/11 y 01/12: tres periodos usados sin pagar
        $servicio = $this->servicio(['monto_abonado' => '30.00']);

        $calculo = app(BajaService::class)->calcular($servicio, '2026-12-15');

        $this->assertSame(3, $calculo['periodos_perdida']);
        $this->assertSame('270.00', $calculo['monto_perdida']);
        $this->assertSame(0, $calculo['periodos_no_renovados']);
        $this->assertSame('2026-10-01', $calculo['debe_desde']);
    }

    public function test_baja_adelantado_el_ultimo_periodo_no_renovo_y_los_usados_son_perdida(): void
    {
        $servicio = $this->servicio(['modalidad_cobro' => 'adelantado', 'monto_abonado' => '30.00']);

        $calculo = app(BajaService::class)->calcular($servicio, '2026-12-15');

        // Usó completos los periodos de octubre y noviembre sin pagar; el de diciembre está en curso
        $this->assertSame(2, $calculo['periodos_perdida']);
        $this->assertSame('170.00', $calculo['monto_perdida']);
        $this->assertSame(1, $calculo['periodos_no_renovados']);
        $this->assertSame('100.00', $calculo['monto_no_renovado']);
    }

    public function test_baja_adelantado_que_solo_no_renovo_no_tiene_perdida(): void
    {
        $servicio = $this->servicio(['modalidad_cobro' => 'adelantado', 'fecha_vencimiento' => '2026-12-11']);

        $calculo = app(BajaService::class)->calcular($servicio, '2026-12-15');

        $this->assertSame(0, $calculo['periodos_perdida']);
        $this->assertSame('0.00', $calculo['monto_perdida']);
        $this->assertSame(1, $calculo['periodos_no_renovados']);
        $this->assertSame('100.00', $calculo['monto_no_renovado']);
    }

    public function test_baja_al_dia_no_deja_pendientes(): void
    {
        $servicio = $this->servicio(['fecha_vencimiento' => '2026-12-20']);

        $calculo = app(BajaService::class)->calcular($servicio, '2026-12-15');

        $this->assertSame(0, $calculo['periodos_perdida'] + $calculo['periodos_no_renovados']);
        $this->assertNull($calculo['debe_desde']);
    }

    public function test_dar_de_baja_cancela_y_registra_una_sola_vez(): void
    {
        $servicio = $this->servicio(['fecha_vencimiento' => '2026-12-01']);

        $this->delete(route('servicios.destroy', $servicio), ['motivo' => 'Se fue'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Servicio dado de baja: se fue debiendo S/ 100.00.');

        $this->assertSame('cancelado', $servicio->refresh()->estado);
        $baja = BajaServicio::firstOrFail();
        $this->assertSame('2026-12-15', $baja->fecha_baja->format('Y-m-d'));
        $this->assertSame('100.00', $baja->monto_perdida);

        $this->delete(route('servicios.destroy', $servicio))->assertSessionHas('error');
        $this->assertSame(1, BajaServicio::count());

        $this->get(route('servicios.show', $servicio))->assertOk()->assertSee('Registrar pago recuperado');
    }

    public function test_un_servicio_migrado_no_se_da_de_baja(): void
    {
        $servicio = $this->servicio(['estado' => 'suspendido', 'motivo_suspension' => 'Migrado a: Hosting Anual (01/12/2026)']);

        $this->delete(route('servicios.destroy', $servicio))->assertSessionHas('error');
        $this->assertSame(0, BajaServicio::count());
    }

    public function test_reporte_separa_perdidas_no_renovaciones_y_recuperado(): void
    {
        $alVencer = $this->servicio(['fecha_vencimiento' => '2026-11-01']);
        $adelantado = $this->servicio(['modalidad_cobro' => 'adelantado', 'fecha_vencimiento' => '2026-12-11']);

        $bajas = app(BajaService::class);
        $bajas->darDeBaja($alVencer, 'Se fue', 'Tester', '2026-12-02');
        $bajas->darDeBaja($adelantado, 'No renovó', 'Tester', '2026-12-14');

        // El que se fue debiendo paga una parte después de la baja
        $this->pagar($alVencer->refresh(), '50.00', '2026-12-14');

        $reporte = (new ReporteFinancieroService(Carbon::parse('2026-12-15')))->bajas('PEN');

        $this->assertSame(200.0, $reporte['perdida']); // noviembre y diciembre usados sin pagar
        $this->assertSame(1, $reporte['con_perdida']);
        $this->assertSame(100.0, $reporte['no_renovado']);
        $this->assertSame(1, $reporte['no_renovaron']);
        $this->assertSame(50.0, $reporte['recuperado']);

        $diciembre = collect($reporte['meses'])->firstWhere('mes', '2026-12');
        $this->assertSame(200.0, $diciembre['perdida']);
        $this->assertSame(50.0, $diciembre['recuperado']);
        $this->assertCount(2, $reporte['detalle']);

        $this->get(route('reportes.index'))->assertOk()->assertSee('Bajas de los últimos 12 meses');
    }
}
