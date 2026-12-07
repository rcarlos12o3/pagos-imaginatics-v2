<?php

namespace Tests\Feature;

use App\Models\Bitacora;
use App\Models\HistorialPago;
use App\Models\ServicioContratado;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class PagosTest extends TestCase
{
    use RefreshDatabase;

    private int $clienteId;
    private int $otroClienteId;
    private int $catalogoId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clienteId = DB::table('clientes')->insertGetId(['ruc' => '20100000001', 'razon_social' => 'Cliente A', 'activo' => true]);
        $this->otroClienteId = DB::table('clientes')->insertGetId(['ruc' => '20100000002', 'razon_social' => 'Cliente B', 'activo' => true]);
        $this->catalogoId = DB::table('catalogo_servicios')->insertGetId(['nombre' => 'Hosting', 'activo' => true]);

        $usuario = new Usuario(['nombre' => 'Tester']);
        $usuario->id = 1;
        $this->actingAs($usuario);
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
            'fecha_vencimiento' => '2026-12-01',
            'estado' => 'activo',
            'auto_renovacion' => true,
        ], $attrs))->refresh();
    }

    private function pagar(array $datos): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('pagos.store'), array_merge([
            'cliente_id' => $this->clienteId,
            'fecha_pago' => '2026-12-01',
            'metodo_pago' => 'transferencia',
            'idempotency_key' => (string) Str::uuid(),
        ], $datos));
    }

    public function test_pago_a_varios_servicios_se_reparte_y_no_se_duplica(): void
    {
        $a = $this->servicio();
        $b = $this->servicio();

        // S/150 para dos servicios de S/100: 100 a A (renueva) y 50 a B (abono parcial)
        $this->pagar([
            'monto_pagado' => '150.00',
            'servicios_pagados' => [$a->id, $b->id],
            'asignaciones' => [$a->id => '100.00', $b->id => '50.00'],
        ])->assertSessionHasNoErrors()->assertRedirect(route('pagos-pendientes.index'));

        $a->refresh();
        $b->refresh();
        $this->assertSame('2027-01-01', $a->fecha_vencimiento->format('Y-m-d'));
        $this->assertSame('0.00', $a->monto_abonado);
        $this->assertSame('2026-12-01', $b->fecha_vencimiento->format('Y-m-d'));
        $this->assertSame('50.00', $b->monto_abonado);
        $this->assertSame(15000, (int) round(DB::table('pago_aplicaciones')->sum('monto') * 100));
    }

    public function test_servicio_trienal_avanza_tres_anos_al_pagarse(): void
    {
        $s = $this->servicio(['periodo_facturacion' => 'trienal', 'precio' => '900.00', 'fecha_vencimiento' => '2026-12-15']);

        $this->pagar([
            'monto_pagado' => '900.00',
            'servicios_pagados' => [$s->id],
        ])->assertSessionHasNoErrors();

        $this->assertSame('2029-12-15', $s->refresh()->fecha_vencimiento->format('Y-m-d'));
        $this->assertSame('2026-12-15', \App\Services\PagoService::vencimientoAnterior('2029-12-15', 'trienal'));
    }

    public function test_crear_servicio_trienal(): void
    {
        $this->post(route('servicios.store'), [
            'cliente_id' => $this->clienteId,
            'servicio_id' => $this->catalogoId,
            'precio' => '900',
            'moneda' => 'PEN',
            'periodo_facturacion' => 'trienal',
            'fecha_inicio' => '2026-12-07',
            'fecha_vencimiento' => '2029-12-07',
            'auto_renovacion' => '1',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('servicios_contratados', ['periodo_facturacion' => 'trienal', 'cliente_id' => $this->clienteId]);
    }

    public function test_indicadores_de_gestion_de_pagos_siguen_los_filtros(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-20 10:00'));

        $pago = fn (int $cliente, string $monto, string $fecha, array $extra = []) => \App\Models\HistorialPago::create(array_merge([
            'cliente_id' => $cliente, 'monto_pagado' => $monto, 'moneda' => 'PEN', 'fecha_pago' => $fecha,
            'metodo_pago' => 'yape', 'registrado_por' => 'test',
        ], $extra));

        $pago($this->clienteId, '100.00', '2026-12-05');
        $pago($this->otroClienteId, '300.00', '2026-12-10', ['metodo_pago' => 'transferencia']);
        $pago($this->clienteId, '50.00', '2026-12-11', ['estado' => HistorialPago::ESTADO_ANULADO]);
        $pago($this->clienteId, '40.00', '2026-12-12', ['moneda' => 'USD']);
        $pago($this->clienteId, '200.00', '2026-11-10'); // mismo avance de noviembre (hasta el 20)
        $pago($this->clienteId, '999.00', '2026-11-25'); // después del 20: no entra en la comparación

        $c = \Livewire\Livewire::test(\App\Livewire\PagosTable::class);
        $s = $c->instance()->estadisticas();

        $this->assertSame(400.0, (float) $s['por_moneda']['PEN']->total_recaudado);
        $this->assertSame(40.0, (float) $s['por_moneda']['USD']->total_recaudado);
        $this->assertSame(3, $s['cantidad_pagos']);
        $this->assertSame(2, $s['clientes']);
        $this->assertSame(1, $s['anulados']);
        $this->assertSame(100.0, $s['variacion']['PEN']); // 400 vs 200
        $this->assertNull($s['variacion']['USD']);         // sin dólares el mes anterior
        $this->assertSame('300.00', $s['mayores']['PEN']->monto_pagado);
        $this->assertSame('Cliente B', $s['mayores']['PEN']->cliente_nombre);
        $c->assertSee('Cobrado en diciembre 2026')->assertSee('mismo avance de noviembre 2026');

        // Con búsqueda o método, los indicadores cuadran con la tabla
        $c->set('search', 'Cliente A');
        $s = $c->instance()->estadisticas();
        $this->assertSame(100.0, (float) $s['por_moneda']['PEN']->total_recaudado);
        $this->assertSame(1, $s['clientes']);

        $c->set('search', '')->set('metodo', 'transferencia');
        $s = $c->instance()->estadisticas();
        $this->assertSame(300.0, (float) $s['por_moneda']['PEN']->total_recaudado);
        $this->assertArrayNotHasKey('USD', $s['por_moneda']->all());
    }

    public function test_reparto_que_no_suma_el_monto_pagado_se_rechaza(): void
    {
        $a = $this->servicio();
        $b = $this->servicio();

        $this->pagar([
            'monto_pagado' => '150.00',
            'servicios_pagados' => [$a->id, $b->id],
            'asignaciones' => [$a->id => '150.00', $b->id => '150.00'],
        ])->assertSessionHasErrors('asignaciones');

        $this->assertSame(0, HistorialPago::count());
        $this->assertSame('0.00', $a->refresh()->monto_abonado);
    }

    public function test_servicio_de_otro_cliente_se_rechaza(): void
    {
        $ajeno = $this->servicio(['cliente_id' => $this->otroClienteId]);

        $this->pagar([
            'monto_pagado' => '100.00',
            'servicios_pagados' => [$ajeno->id],
        ])->assertSessionHasErrors('servicios_pagados.0');

        $this->assertSame(0, HistorialPago::count());
    }

    public function test_monto_cero_y_fecha_futura_se_rechazan(): void
    {
        $a = $this->servicio();

        $this->pagar(['monto_pagado' => '0', 'servicios_pagados' => [$a->id], 'fecha_pago' => now()->addDay()->format('Y-m-d')])
            ->assertSessionHasErrors(['monto_pagado', 'fecha_pago']);
    }

    public function test_sobrepago_adelanta_periodos_y_conserva_el_resto(): void
    {
        $a = $this->servicio(['monto_abonado' => '30.00']);

        // 30 abonado + 250 = 280 → 2 periodos (200) y quedan 80 de abono
        $this->pagar(['monto_pagado' => '250.00', 'servicios_pagados' => [$a->id]])
            ->assertSessionHasNoErrors();

        $a->refresh();
        $this->assertSame('2027-02-01', $a->fecha_vencimiento->format('Y-m-d'));
        $this->assertSame('80.00', $a->monto_abonado);
    }

    public function test_sin_renovacion_automatica_no_acepta_mas_que_el_saldo(): void
    {
        $a = $this->servicio(['auto_renovacion' => false, 'monto_abonado' => '40.00']);

        $this->pagar(['monto_pagado' => '61.00', 'servicios_pagados' => [$a->id]])
            ->assertSessionHasErrors('asignaciones');

        $this->pagar(['monto_pagado' => '60.00', 'servicios_pagados' => [$a->id]])
            ->assertSessionHasNoErrors();

        $this->assertSame('0.00', $a->refresh()->monto_abonado);
    }

    public function test_reenvio_con_la_misma_clave_no_duplica_el_pago(): void
    {
        $a = $this->servicio();
        $clave = (string) Str::uuid();

        $this->pagar(['monto_pagado' => '100.00', 'servicios_pagados' => [$a->id], 'idempotency_key' => $clave]);
        $this->pagar(['monto_pagado' => '100.00', 'servicios_pagados' => [$a->id], 'idempotency_key' => $clave])
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'ya había sido registrado'));

        $this->assertSame(1, HistorialPago::count());
        $this->assertSame('2027-01-01', $a->refresh()->fecha_vencimiento->format('Y-m-d'));
    }

    public function test_anular_revierte_saldo_y_vencimiento_y_conserva_el_registro(): void
    {
        $a = $this->servicio(['monto_abonado' => '30.00']);
        $this->pagar(['monto_pagado' => '120.00', 'servicios_pagados' => [$a->id]]);
        $pago = HistorialPago::first();

        $this->assertSame('2027-01-01', $a->refresh()->fecha_vencimiento->format('Y-m-d'));
        $this->assertSame('50.00', $a->monto_abonado);

        $this->post(route('pagos.anular', $pago), ['motivo_anulacion' => 'Depósito rebotado'])
            ->assertSessionHasNoErrors();

        $a->refresh();
        $pago->refresh();
        $this->assertSame('2026-12-01', $a->fecha_vencimiento->format('Y-m-d'));
        $this->assertSame('30.00', $a->monto_abonado);
        $this->assertTrue($pago->estaAnulado());
        $this->assertSame('Tester', $pago->anulado_por);
        $this->assertSame(0, HistorialPago::vigentes()->count());

        // No se puede anular dos veces
        $this->post(route('pagos.anular', $pago), ['motivo_anulacion' => 'Otra vez'])
            ->assertSessionHasErrors('pago');
    }

    public function test_no_se_anula_si_hay_un_pago_posterior_en_el_servicio(): void
    {
        $a = $this->servicio();
        $this->pagar(['monto_pagado' => '40.00', 'servicios_pagados' => [$a->id]]);
        $this->pagar(['monto_pagado' => '30.00', 'servicios_pagados' => [$a->id]]);
        [$primero, $segundo] = HistorialPago::orderBy('id')->get();

        $this->post(route('pagos.anular', $primero), ['motivo_anulacion' => 'Error de registro'])
            ->assertSessionHasErrors('pago');
        $this->assertSame('70.00', $a->refresh()->monto_abonado);

        // Anulando en orden inverso sí se revierte todo
        $this->post(route('pagos.anular', $segundo), ['motivo_anulacion' => 'Error de registro'])->assertSessionHasNoErrors();
        $this->post(route('pagos.anular', $primero), ['motivo_anulacion' => 'Error de registro'])->assertSessionHasNoErrors();
        $this->assertSame('0.00', $a->refresh()->monto_abonado);
    }

    public function test_no_se_anula_si_el_servicio_fue_editado_despues(): void
    {
        $a = $this->servicio();
        $this->pagar(['monto_pagado' => '100.00', 'servicios_pagados' => [$a->id]]);
        $a->refresh()->update(['fecha_vencimiento' => '2027-06-01']);

        $this->post(route('pagos.anular', HistorialPago::first()), ['motivo_anulacion' => 'Error de registro'])
            ->assertSessionHasErrors('pago');
        $this->assertSame('2027-06-01', $a->refresh()->fecha_vencimiento->format('Y-m-d'));
    }

    public function test_editar_no_cambia_el_monto(): void
    {
        $a = $this->servicio();
        $this->pagar(['monto_pagado' => '100.00', 'servicios_pagados' => [$a->id]]);
        $pago = HistorialPago::first();

        $this->put(route('pagos.update', $pago), [
            'monto_pagado' => '1.00',
            'fecha_pago' => '2026-12-01',
            'metodo_pago' => 'yape',
            'numero_operacion' => '  999  ',
        ])->assertSessionHasNoErrors();

        $pago->refresh();
        $this->assertSame('100.00', $pago->monto_pagado);
        $this->assertSame('yape', $pago->metodo_pago);
        $this->assertSame('999', $pago->numero_operacion);
    }

    public function test_duplicado_de_operacion_ignora_pagos_anulados(): void
    {
        $a = $this->servicio();
        $this->pagar(['monto_pagado' => '10.00', 'servicios_pagados' => [$a->id], 'numero_operacion' => 'OP1']);

        $this->pagar(['monto_pagado' => '10.00', 'servicios_pagados' => [$a->id], 'numero_operacion' => 'OP1'])
            ->assertSessionHas('pago_duplicado');

        $this->post(route('pagos.anular', HistorialPago::first()), ['motivo_anulacion' => 'Registrado por error']);

        $this->pagar(['monto_pagado' => '10.00', 'servicios_pagados' => [$a->id], 'numero_operacion' => 'OP1'])
            ->assertSessionMissing('pago_duplicado')
            ->assertSessionHasNoErrors();
    }

    public function test_vistas_de_pagos_renderizan(): void
    {
        $a = $this->servicio(['monto_abonado' => '25.00']);
        $this->pagar(['monto_pagado' => '10.00', 'servicios_pagados' => [$a->id]]);
        $pago = HistorialPago::first();

        $this->get(route('pagos.create', ['cliente_id' => $this->clienteId]))
            ->assertOk()
            ->assertSee('name="idempotency_key"', false)
            ->assertSee('Saldo: 65.00');

        $this->get(route('pagos.edit', $pago))
            ->assertOk()
            ->assertSee('El monto no se puede editar');

        $this->post(route('pagos.anular', $pago), ['motivo_anulacion' => 'Prueba de vista']);
        $this->pagar(['monto_pagado' => '5.00', 'servicios_pagados' => [$a->id], 'fecha_pago' => now()->format('Y-m-d')]);

        $this->get(route('pagos.index'))
            ->assertOk()
            ->assertSee('Anulado')
            ->assertSee('Anular pago #', false)
            // Directivas Blade dentro de atributos de componentes no se compilan: no deben llegar al HTML
            ->assertDontSee('@js(', false);

        $this->get(route('pagos.create', ['cliente_id' => $this->clienteId]))->assertDontSee('@js(', false);
    }

    public function test_moneda_del_pago_sale_del_servicio_o_del_formulario(): void
    {
        $usd = $this->servicio(['moneda' => 'USD']);

        // Aunque el formulario diga PEN, manda la moneda del servicio
        $this->pagar(['monto_pagado' => '100.00', 'moneda' => 'PEN', 'servicios_pagados' => [$usd->id]])
            ->assertSessionHasNoErrors();
        $this->assertSame('USD', HistorialPago::latest('id')->first()->moneda);

        // Sin servicios: la moneda elegida
        $this->pagar(['monto_pagado' => '20.00', 'moneda' => 'USD'])->assertSessionHasNoErrors();
        $this->assertSame('USD', HistorialPago::latest('id')->first()->moneda);

        $this->pagar(['monto_pagado' => '20.00'])->assertSessionHasNoErrors();
        $this->assertSame('PEN', HistorialPago::latest('id')->first()->moneda);

        $this->pagar(['monto_pagado' => '20.00', 'moneda' => 'EUR'])->assertSessionHasErrors('moneda');
    }

    public function test_no_se_mezclan_monedas_en_un_pago(): void
    {
        $pen = $this->servicio();
        $usd = $this->servicio(['moneda' => 'USD']);

        $this->pagar([
            'monto_pagado' => '200.00',
            'servicios_pagados' => [$pen->id, $usd->id],
            'asignaciones' => [$pen->id => '100.00', $usd->id => '100.00'],
        ])->assertSessionHasErrors('asignaciones');
    }

    public function test_estadisticas_separan_soles_y_dolares_y_excluyen_anulados(): void
    {
        $pen = $this->servicio();
        $usd = $this->servicio(['moneda' => 'USD']);
        $hoy = now()->format('Y-m-d');

        $this->pagar(['monto_pagado' => '100.00', 'servicios_pagados' => [$pen->id], 'fecha_pago' => $hoy]);
        $this->pagar(['monto_pagado' => '40.00', 'servicios_pagados' => [$usd->id], 'fecha_pago' => $hoy]);
        $this->pagar(['monto_pagado' => '10.00', 'servicios_pagados' => [$usd->id], 'fecha_pago' => $hoy]);
        $this->post(route('pagos.anular', HistorialPago::latest('id')->first()), ['motivo_anulacion' => 'Prueba anulado']);

        $stats = \Livewire\Livewire::test(\App\Livewire\PagosTable::class)->instance()->estadisticas;

        $this->assertSame(100.0, (float) $stats['por_moneda']['PEN']->total_recaudado);
        $this->assertSame(40.0, (float) $stats['por_moneda']['USD']->total_recaudado);
        $this->assertSame(2, $stats['cantidad_pagos']);

        \Livewire\Livewire::test(\App\Livewire\PagosTable::class)
            ->assertSee('US$ 40.00')
            ->assertSee('S/ 100.00')
            ->set('moneda', 'USD')
            ->assertDontSee('S/ 100.00');
    }

    public function test_bitacora_registra_pago_y_cambios_del_servicio_con_contexto(): void
    {
        $servicio = $this->servicio();

        $this->pagar(['monto_pagado' => '100.00', 'servicios_pagados' => [$servicio->id]])->assertSessionHasNoErrors();
        $pago = HistorialPago::firstOrFail();

        $alta = Bitacora::where('entidad', 'pago')->where('accion', 'creado')->firstOrFail();
        $this->assertSame($pago->id, (int) $alta->entidad_id);
        $this->assertSame('Registrar pago', $alta->origen);
        $this->assertSame('Tester', $alta->usuario);
        $this->assertSame([null, '100.00'], $alta->cambios['monto_pagado']);

        // El vencimiento que adelantó el pago queda registrado y vinculado al pago
        $cambioServicio = Bitacora::where('entidad', 'servicio')->where('accion', 'modificado')->firstOrFail();
        $this->assertSame("Por el pago #{$pago->id}", $cambioServicio->contexto);
        $this->assertSame(['2026-12-01', '2027-01-01'], $cambioServicio->cambios['fecha_vencimiento']);
        $this->assertStringContainsString('Hosting de Cliente A', $cambioServicio->descripcion);
    }

    public function test_bitacora_registra_la_anulacion_con_motivo(): void
    {
        $servicio = $this->servicio();
        $this->pagar(['monto_pagado' => '100.00', 'servicios_pagados' => [$servicio->id]]);
        $pago = HistorialPago::firstOrFail();

        $this->post(route('pagos.anular', $pago), ['motivo_anulacion' => 'Depósito rebotado'])->assertSessionHasNoErrors();

        $anulacion = Bitacora::where('entidad', 'pago')->where('accion', 'anulado')->firstOrFail();
        $this->assertSame('Anular pago', $anulacion->origen);
        $this->assertSame([null, 'Depósito rebotado'], $anulacion->cambios['motivo_anulacion']);

        $reversion = Bitacora::where('entidad', 'servicio')->where('contexto', "Por la anulación del pago #{$pago->id}")->firstOrFail();
        $this->assertSame(['2027-01-01', '2026-12-01'], $reversion->cambios['fecha_vencimiento']);
    }

    public function test_bitacora_no_registra_si_nada_cambio_y_se_ve_en_pantalla(): void
    {
        $servicio = $this->servicio();
        $antes = Bitacora::count();

        $servicio->update(['precio' => '100.00']); // mismo valor
        $this->assertSame($antes, Bitacora::count());

        $servicio->update(['precio' => '120.00']);
        $this->assertSame(['100.00', '120.00'], Bitacora::latest('id')->first()->cambios['precio']);

        $this->get(route('bitacora.index'))->assertOk()->assertSee('Hosting de Cliente A')->assertSee('120.00');
        $this->get(route('bitacora.index', ['entidad' => 'servicio', 'id' => $servicio->id]))->assertOk()->assertSee('120.00');
    }

    public function test_exportar_a_excel_respeta_filtros_y_marca_anulados(): void
    {
        $servicio = $this->servicio();
        $this->pagar(['monto_pagado' => '100.00', 'servicios_pagados' => [$servicio->id], 'numero_operacion' => '000123']);
        $this->pagar(['monto_pagado' => '40.00', 'servicios_pagados' => [], 'fecha_pago' => '2026-11-15']);
        $anulado = HistorialPago::where('monto_pagado', 40)->firstOrFail();
        $this->post(route('pagos.anular', $anulado), ['motivo_anulacion' => 'Duplicado'])->assertSessionHasNoErrors();
        $this->pagar(['monto_pagado' => '999.00', 'servicios_pagados' => [], 'fecha_pago' => '2025-01-10']); // fuera del filtro

        \Livewire\Livewire::test(\App\Livewire\PagosTable::class)
            ->set('anio', 2026)->set('mes', '')
            ->call('exportar')
            ->assertFileDownloaded('pagos-ano-2026.xlsx');

        // Contenido: mismo filtro (año 2026) leído del archivo real
        $consulta = HistorialPago::query()->select('historial_pagos.*')->whereYear('fecha_pago', 2026);
        $binario = \Maatwebsite\Excel\Facades\Excel::raw(new \App\Exports\PagosExport($consulta, ['Periodo' => 'Año 2026']), \Maatwebsite\Excel\Excel::XLSX);
        $ruta = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($ruta, $binario);
        $libro = \PhpOffice\PhpSpreadsheet\IOFactory::load($ruta);
        unlink($ruta);

        $pagos = $libro->getSheetByName('Pagos')->toArray(null, false, false);
        $this->assertSame('Monto', $pagos[0][5]);
        $this->assertCount(3, $pagos); // encabezado + 2 pagos de 2026

        [$noviembre, $diciembre] = [$pagos[1], $pagos[2]]; // orden por fecha
        $this->assertSame('Anulado', $noviembre[10]);
        $this->assertSame('Duplicado', $noviembre[12]);
        $this->assertSame('Vigente', $diciembre[10]);
        $this->assertEquals(100.0, $diciembre[5]);           // número, no texto
        $this->assertSame('000123', $diciembre[8]);         // conserva ceros a la izquierda
        $this->assertSame('Hosting: 100.00', $diciembre[9]);

        // Resumen: total vigente sin el anulado
        $resumen = collect($libro->getSheetByName('Resumen')->toArray(null, false, false));
        $soles = $resumen->first(fn ($fila) => $fila[0] === 'S/ Soles');
        $this->assertEquals([1, 100.0, 1, 40.0], array_slice($soles, 1, 4));
    }
}
