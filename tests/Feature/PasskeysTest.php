<?php

namespace Tests\Feature;

use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Passkeys\Passkey;
use Laravel\Passkeys\Passkeys;
use Tests\TestCase;

class PasskeysTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(array $attrs = []): Usuario
    {
        return Usuario::create(array_merge([
            'celular' => '900000001',
            'password_hash' => Hash::make('secreta'),
            'nombre' => 'Tester',
            'activo' => true,
            'primera_vez' => false,
        ], $attrs));
    }

    public function test_la_configuracion_de_face_id_pide_confirmar_la_contrasena(): void
    {
        $this->actingAs($this->usuario());

        $this->get(route('seguridad.index'))->assertRedirect(route('password.confirm'));

        $this->post('/confirmar-clave', ['password' => 'otra'])->assertSessionHasErrors('password');

        $this->post('/confirmar-clave', ['password' => 'secreta'])->assertRedirect(route('seguridad.index'));

        $this->get(route('seguridad.index'))
            ->assertOk()
            ->assertSee('Entrar con Face ID o huella')
            ->assertSee('Aún no hay dispositivos activados.');
    }

    public function test_el_login_muestra_la_opcion_y_entrega_las_opciones_de_la_llave(): void
    {
        $this->get(route('auth.login'))->assertOk()->assertSee('Entrar con Face ID o huella', false);

        $this->getJson(route('passkey.login-options'))
            ->assertOk()
            ->assertJsonPath('options.rpId', parse_url(config('app.url'), PHP_URL_HOST));
    }

    public function test_con_sesion_iniciada_el_login_lleva_al_dashboard(): void
    {
        $this->actingAs($this->usuario());

        $this->get(route('auth.login'))->assertRedirect(route('dashboard'));
    }

    public function test_un_usuario_desactivado_o_bloqueado_no_entra_con_face_id(): void
    {
        $activo = $this->usuario(['intentos_fallidos' => 2]);
        $passkey = (new Passkey)->setRelation('user', $activo);

        $this->assertTrue(Passkeys::allowsLogin(Request::create('/'), $passkey));
        $this->assertSame(0, $activo->fresh()->intentos_fallidos); // como en el login con contraseña

        foreach ([['activo' => false], ['bloqueado_hasta' => now()->addMinutes(10)]] as $i => $attrs) {
            $usuario = $this->usuario(['celular' => '90000001' . $i] + $attrs);
            $passkey = (new Passkey)->setRelation('user', $usuario);

            try {
                Passkeys::allowsLogin(Request::create('/'), $passkey);
                $this->fail('Debió rechazar el inicio de sesión');
            } catch (ValidationException $e) {
                $this->assertStringContainsString('desactivado o bloqueado', $e->getMessage());
            }
        }
    }
}
