<?php

namespace Tests\Feature;

use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ClientesListadoTest extends TestCase
{
    use RefreshDatabase;

    private int $conDeuda;
    private int $alDia;
    private int $sinServicios;
    private int $desactivado;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-16 10:00:00');

        $usuario = new Usuario(['nombre' => 'Tester']);
        $usuario->id = 1;
        $this->actingAs($usuario);

        $catalogo = DB::table('catalogo_servicios')->insertGetId(['nombre' => 'Hosting', 'activo' => true]);
        $cliente = fn (string $ruc, string $nombre, bool $activo = true, array $extra = []) => DB::table('clientes')->insertGetId(array_merge(
            ['ruc' => $ruc, 'razon_social' => $nombre, 'activo' => $activo, 'whatsapp' => '51987654321'], $extra));
        $servicio = fn (int $clienteId, string $vence, string $estado = 'activo') => DB::table('servicios_contratados')->insertGetId([
            'cliente_id' => $clienteId, 'servicio_id' => $catalogo, 'precio' => 100, 'monto_abonado' => 0, 'moneda' => 'PEN',
            'periodo_facturacion' => 'mensual', 'fecha_inicio' => '2026-01-01', 'fecha_vencimiento' => $vence, 'estado' => $estado,
        ]);

        $this->conDeuda = $cliente('20100000001', 'Ferretería Deudora', true, ['nombre_comercial' => 'La Llave']);
        $servicio($this->conDeuda, '2026-12-01');
        $this->alDia = $cliente('20100000002', 'Bodega Al Día');
        $servicio($this->alDia, '2027-01-10');
        $this->sinServicios = $cliente('20100000003', 'Prospecto Nuevo');
        $this->desactivado = $cliente('20100000004', 'Antiguo Cliente', false);
        $servicio($this->desactivado, '2026-06-01', 'cancelado');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_muestra_indicadores_y_la_situacion_de_cada_cliente(): void
    {
        $respuesta = $this->get(route('clientes.index'))->assertOk();

        $e = $respuesta->viewData('estadisticas');
        $this->assertSame(3, $e['activos']);
        $this->assertSame(1, $e['inactivos']);
        $this->assertSame(2, $e['con_servicios']);
        $this->assertSame(1, $e['con_vencidos']);
        $this->assertEquals(['PEN' => 100.0], $e['monto_vencido']);

        $respuesta->assertSee('1 con cobro vencido')->assertSee('Vencido hace 15 días');
    }

    public function test_filtra_por_situacion_y_busca_por_nombre_comercial(): void
    {
        $nombres = fn ($url) => collect($this->get($url)->assertOk()->viewData('clientes')->items())->pluck('razon_social')->all();

        $this->assertSame(['Ferretería Deudora'], $nombres(route('clientes.index', ['situacion' => 'con_vencidos'])));
        $this->assertSame(['Prospecto Nuevo'], $nombres(route('clientes.index', ['situacion' => 'sin_servicios', 'activo' => '1'])));
        $this->assertSame(['Ferretería Deudora'], $nombres(route('clientes.index', ['search' => 'llave'])));
        // Activos primero
        $this->assertSame('Antiguo Cliente', last($nombres(route('clientes.index'))));
    }

    public function test_no_elimina_un_cliente_con_servicios_o_pagos(): void
    {
        $this->from(route('clientes.index'))
            ->delete(route('clientes.destroy', $this->desactivado))
            ->assertRedirect(route('clientes.index'))
            ->assertSessionHasErrors('cliente');
        $this->assertDatabaseHas('clientes', ['id' => $this->desactivado]);
        $this->assertDatabaseCount('servicios_contratados', 3);

        $this->delete(route('clientes.destroy', $this->sinServicios))->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('clientes', ['id' => $this->sinServicios]);
    }

    public function test_el_menu_solo_ofrece_eliminar_a_clientes_sin_historial(): void
    {
        $html = $this->get(route('clientes.index'))->assertOk()->getContent();

        $boton = fn (int $id) => 'data-url="' . route('clientes.destroy', $id) . '"';
        $this->assertStringContainsString($boton($this->sinServicios), $html);
        $this->assertStringNotContainsString($boton($this->conDeuda), $html);
        $this->assertStringNotContainsString($boton($this->desactivado), $html);
    }
}
