<?php

namespace Tests\Feature;

use App\Models\HistorialPago;
use App\Models\ServicioContratado;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_el_dashboard_usa_los_servicios_y_pagos_reales(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-20 10:00'));

        $usuario = new Usuario(['nombre' => 'Tester']);
        $usuario->id = 1;
        $this->actingAs($usuario);

        $activo = DB::table('clientes')->insertGetId(['ruc' => '20100000001', 'razon_social' => 'Cliente Activo SAC', 'activo' => true]);
        $inactivo = DB::table('clientes')->insertGetId(['ruc' => '20100000002', 'razon_social' => 'Cliente Inactivo SAC', 'activo' => false]);
        $catalogo = DB::table('catalogo_servicios')->insertGetId(['nombre' => 'Hosting', 'activo' => true]);

        $servicio = fn (int $cliente, string $vence, string $precio = '100.00') => ServicioContratado::create([
            'cliente_id' => $cliente, 'servicio_id' => $catalogo, 'precio' => $precio, 'monto_abonado' => '0.00',
            'moneda' => 'PEN', 'periodo_facturacion' => 'mensual', 'fecha_vencimiento' => $vence,
            'estado' => 'activo', 'auto_renovacion' => true,
        ]);

        $servicio($activo, '2026-12-10', '120.00');   // atrasado 10 días: en la lista
        $servicio($activo, '2026-12-23', '80.00');    // vence en 3 días: en la lista
        $servicio($activo, '2026-10-01', '999.00');   // atrasado 80 días: solo en Pagos Pendientes
        $servicio($inactivo, '2026-12-15', '555.00'); // cliente desactivado: no aparece

        HistorialPago::create(['cliente_id' => $activo, 'monto_pagado' => '250.00', 'moneda' => 'PEN',
            'fecha_pago' => '2026-12-05', 'metodo_pago' => 'yape', 'banco' => 'BCP', 'registrado_por' => 'test']);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Cobrado en diciembre 2026')
            ->assertSee('S/ 250.00')
            ->assertSee('Atrasado 10 días')
            ->assertSee('Vence en 3 días')
            ->assertSee('S/ 120.00')
            ->assertDontSee('S/ 999.00 ')
            ->assertDontSee('Cliente Inactivo SAC')
            ->assertSee('Últimos pagos')
            ->assertSee('Yape · BCP');
    }
}
