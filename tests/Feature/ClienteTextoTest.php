<?php

namespace Tests\Feature;

use App\Models\Cliente;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClienteTextoTest extends TestCase
{
    use RefreshDatabase;

    public function test_el_cliente_repara_sus_textos_al_guardar(): void
    {
        $cliente = Cliente::create([
            'ruc' => '20100000009',
            'razon_social' => 'A &amp; J SOCIEDAD AN├ôNIMA CERRADA',
            'direccion' => 'JR. LIMA M├ÜLTIPLE',
            'activo' => true,
        ]);

        $this->assertSame('A & J SOCIEDAD ANÓNIMA CERRADA', $cliente->fresh()->razon_social);
        $this->assertSame('JR. LIMA MÚLTIPLE', $cliente->fresh()->direccion);
    }
}
