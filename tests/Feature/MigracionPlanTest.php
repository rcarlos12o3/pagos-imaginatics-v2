<?php

namespace Tests\Feature;

use App\Models\ServicioContratado;
use App\Models\Usuario;
use App\Services\MigracionPlanService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class MigracionPlanTest extends TestCase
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

    private function migrar(ServicioContratado $servicio, array $datos = [])
    {
        return $this->post(route('servicios.migrar-plan', $servicio), $datos + [
            'nuevo_servicio_id' => $this->catalogoId, 'periodo_facturacion' => 'anual', 'modalidad_cobro' => 'adelantado',
            'precio' => '1000', 'moneda' => 'PEN',
            'fecha_vencimiento' => app(MigracionPlanService::class)->preparar($servicio)['fechas'][$datos['modalidad_cobro'] ?? 'adelantado']['anual'],
        ]);
    }

    private function nuevo(): ServicioContratado
    {
        return ServicioContratado::latest('id')->first();
    }

    public function test_adelantado_pasa_a_anual_sin_perder_dias_aunque_migre_el_dia_del_vencimiento(): void
    {
        foreach (['2027-01-15', '2026-12-15'] as $vence) {
            $servicio = $this->servicio(['modalidad_cobro' => 'adelantado', 'fecha_vencimiento' => $vence]);
            $this->migrar($servicio)->assertSessionHasNoErrors();

            $nuevo = $this->nuevo();
            $this->assertSame('anual', $nuevo->periodo_facturacion);
            $this->assertSame($vence, $nuevo->fecha_vencimiento->format('Y-m-d'));
            $this->pagar($nuevo, '1000.00');
            $this->assertSame(Carbon::parse($vence)->addYear()->format('Y-m-d'), $nuevo->refresh()->fecha_vencimiento->format('Y-m-d'));
        }
    }

    public function test_adelantado_que_no_ha_pagado_su_primer_periodo_conserva_su_inicio(): void
    {
        $servicio = $this->servicio(['modalidad_cobro' => 'adelantado', 'fecha_inicio' => '2026-12-12', 'fecha_vencimiento' => '2026-12-12']);
        $this->migrar($servicio)->assertSessionHasNoErrors();

        $this->pagar($this->nuevo(), '1000.00');
        $this->assertSame('2027-12-11', $this->nuevo()->fecha_vencimiento->format('Y-m-d'));
    }

    public function test_al_vencer_exige_cobrar_el_periodo_en_uso_y_luego_el_anio_empieza_donde_termina(): void
    {
        $servicio = $this->servicio(['fecha_vencimiento' => '2027-01-10']);
        $this->migrar($servicio)->assertSessionHasErrors('migracion');
        $this->assertSame('activo', $servicio->refresh()->estado);

        $this->pagar($servicio, '100.00');
        $this->migrar($servicio->refresh())->assertSessionHasNoErrors();

        $nuevo = $this->nuevo();
        $this->assertSame('adelantado', $nuevo->modalidad_cobro);
        $this->assertSame('2027-01-10', $nuevo->fecha_vencimiento->format('Y-m-d'));
        $this->pagar($nuevo, '1000.00');
        $this->assertSame('2028-01-10', $nuevo->refresh()->fecha_vencimiento->format('Y-m-d'));
    }

    public function test_al_vencer_puede_confirmar_que_no_se_cobra_y_seguir_pagando_al_final(): void
    {
        $servicio = $this->servicio(['fecha_vencimiento' => '2027-01-10']);
        $this->migrar($servicio, ['sin_cobrar_periodo' => '1', 'modalidad_cobro' => 'vencido'])->assertSessionHasNoErrors();

        $this->assertSame('2028-01-10', $this->nuevo()->fecha_vencimiento->format('Y-m-d'));
        $this->assertTrue($this->nuevo()->configuracion['migrado_desde']['periodo_sin_cobrar']);
    }

    public function test_con_cobros_vencidos_no_se_migra(): void
    {
        $servicio = $this->servicio(['fecha_vencimiento' => '2026-12-01']);
        $this->migrar($servicio, ['sin_cobrar_periodo' => '1'])->assertSessionHasErrors('migracion');

        $this->assertSame(1, ServicioContratado::count());
        $this->get(route('servicios.show', $servicio))->assertOk()->assertSee('tiene cobros vencidos desde el 01/12/2026');
    }

    public function test_el_abono_y_su_prorroga_pasan_al_plan_nuevo(): void
    {
        $servicio = $this->servicio(['modalidad_cobro' => 'adelantado', 'fecha_vencimiento' => '2026-12-11']);
        $this->pagar($servicio, '40.00');
        $prorroga = $servicio->refresh()->prorroga_hasta;
        $this->assertNotNull($prorroga);

        $this->migrar($servicio, ['moneda' => 'USD'])->assertSessionHasErrors('migracion');
        $this->migrar($servicio, ['precio' => '40'])->assertSessionHasErrors('migracion');
        $this->migrar($servicio)->assertSessionHasNoErrors();

        $nuevo = $this->nuevo();
        $this->assertSame('40.00', $nuevo->monto_abonado);
        $this->assertEquals($prorroga, $nuevo->prorroga_hasta);
        $this->assertSame('0.00', $servicio->refresh()->monto_abonado);

        $this->pagar($nuevo, '960.00');
        $this->assertSame('2027-12-11', $nuevo->refresh()->fecha_vencimiento->format('Y-m-d'));
        $this->assertSame('0.00', $nuevo->monto_abonado);
    }

    public function test_el_formulario_ofrece_el_plan_actual_periodo_y_modalidad(): void
    {
        $servicio = $this->servicio(['fecha_vencimiento' => '2027-01-10']);

        $this->get(route('servicios.show', $servicio))->assertOk()
            ->assertSee('Modalidad de cobro')->assertSee('no figura pagado');
        $this->getJson(route('servicios.compatibles', ['servicio_id' => $servicio->id]))
            ->assertOk()->assertJsonFragment(['id' => $this->catalogoId]);
    }
}
