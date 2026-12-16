<?php

namespace Tests\Feature;

use App\Models\Bitacora;
use App\Models\Configuracion;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PerfilYConfiguracionTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $usuario;

    protected function setUp(): void
    {
        parent::setUp();

        $this->usuario = Usuario::create([
            'celular' => '900000001',
            'password_hash' => Hash::make('secreta123'),
            'nombre' => 'Usuario Admin 1',
            'activo' => true,
            'primera_vez' => false,
        ]);
        $this->actingAs($this->usuario);

        Configuracion::guardar(Configuracion::WHATSAPP_URL, 'http://evolution.test');
        Configuracion::guardar(Configuracion::WHATSAPP_INSTANCIA, 'gerencia');
        Configuracion::guardar(Configuracion::WHATSAPP_TOKEN, 'clave-secreta-abcd');
    }

    public function test_cambia_nombre_y_celular_sin_cerrar_la_sesion(): void
    {
        $this->put(route('perfil.update'), ['nombre' => 'Raúl Carlos', 'celular' => '987654321'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('perfil.index'));

        $this->usuario->refresh();
        $this->assertSame('Raúl Carlos', $this->usuario->nombre);
        $this->assertSame('987654321', $this->usuario->celular);
        $this->assertSame('RC', $this->usuario->iniciales);
        $this->assertSame('987654321', Auth::id());

        $this->get(route('perfil.index'))->assertOk()->assertSee('Raúl Carlos');
        $this->assertTrue(Bitacora::where('entidad', 'usuario')->exists());
    }

    public function test_el_celular_debe_ser_numerico_y_unico(): void
    {
        Usuario::create(['celular' => '911111111', 'password_hash' => Hash::make('x'), 'nombre' => 'Otro', 'activo' => true]);

        $this->put(route('perfil.update'), ['nombre' => 'A', 'celular' => '911111111'])->assertSessionHasErrors('celular');
        $this->put(route('perfil.update'), ['nombre' => 'A', 'celular' => '98-765'])->assertSessionHasErrors('celular');
    }

    public function test_cambia_la_contrasena_con_la_actual_y_no_la_guarda_en_la_bitacora(): void
    {
        $this->put(route('perfil.clave'), [
            'clave_actual' => 'incorrecta',
            'nueva_clave' => 'nueva-clave-1',
            'nueva_clave_confirmation' => 'nueva-clave-1',
        ])->assertSessionHasErrors('clave_actual');

        $this->put(route('perfil.clave'), [
            'clave_actual' => 'secreta123',
            'nueva_clave' => 'nueva-clave-1',
            'nueva_clave_confirmation' => 'nueva-clave-1',
        ])->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('nueva-clave-1', $this->usuario->refresh()->password_hash));
        $registro = Bitacora::where('entidad', 'usuario')->latest('id')->first();
        $this->assertSame(['contraseña' => ['—', 'cambiada']], $registro->cambios);
        $this->assertStringNotContainsString('nueva-clave-1', json_encode(Bitacora::all()));
    }

    public function test_configuracion_pide_confirmar_la_contrasena(): void
    {
        $this->get(route('configuracion.index'))->assertRedirect(route('password.confirm'));

        $this->session(['auth.password_confirmed_at' => time()])
            ->get(route('configuracion.index'))
            ->assertOk()
            ->assertSee('gerencia')
            ->assertSee('••••abcd')
            ->assertDontSee('clave-secreta-abcd');
    }

    public function test_guarda_la_instancia_y_mantiene_la_api_key_si_se_deja_vacia(): void
    {
        $this->session(['auth.password_confirmed_at' => time()])
            ->put(route('configuracion.update'), [
                'api_url_whatsapp' => 'https://nuevo-evolution.test/',
                'instancia_whatsapp' => 'cobranzas',
                'token_whatsapp' => '',
                'token_ruc' => '',
            ])->assertSessionHasNoErrors();

        $this->assertSame('https://nuevo-evolution.test', Configuracion::valor(Configuracion::WHATSAPP_URL));
        $this->assertSame('cobranzas', Configuracion::valor(Configuracion::WHATSAPP_INSTANCIA));
        $this->assertSame('clave-secreta-abcd', Configuracion::valor(Configuracion::WHATSAPP_TOKEN));

        // Una API key nueva se guarda, y en la bitácora solo queda enmascarada
        $this->session(['auth.password_confirmed_at' => time()])
            ->put(route('configuracion.update'), [
                'api_url_whatsapp' => 'https://nuevo-evolution.test',
                'instancia_whatsapp' => 'cobranzas',
                'token_whatsapp' => 'otra-clave-wxyz',
            ])->assertSessionHasNoErrors();

        $this->assertSame('otra-clave-wxyz', Configuracion::valor(Configuracion::WHATSAPP_TOKEN));
        $bitacora = json_encode(Bitacora::where('entidad', 'configuracion')->get());
        $this->assertStringNotContainsString('otra-clave-wxyz', $bitacora);
        $this->assertStringNotContainsString('clave-secreta-abcd', $bitacora);
        $this->assertStringContainsString('wxyz', $bitacora);
    }

    public function test_guarda_con_la_tabla_heredada_sin_created_at_ni_updated_at(): void
    {
        // En producción la tabla viene del sistema anterior: solo tiene fecha_actualizacion
        \Illuminate\Support\Facades\Schema::table('configuracion', function ($tabla) {
            $tabla->dropColumn(['created_at', 'updated_at']);
        });

        $this->session(['auth.password_confirmed_at' => time()])
            ->put(route('configuracion.update'), [
                'api_url_whatsapp' => 'http://evolution.test',
                'instancia_whatsapp' => 'cobranza-imaginatics',
            ])->assertSessionHasNoErrors()->assertRedirect(route('configuracion.index'));

        $this->assertSame('cobranza-imaginatics', Configuracion::valor(Configuracion::WHATSAPP_INSTANCIA));
    }

    public function test_probar_conexion_usa_los_datos_escritos_y_la_api_key_guardada(): void
    {
        Http::fake([
            'nuevo.test/instance/connectionState/cobranzas' => Http::response(['instance' => ['state' => 'open']]),
            'nuevo.test/instance/connectionState/otra' => Http::response([], 404),
        ]);

        $this->session(['auth.password_confirmed_at' => time()])
            ->postJson(route('configuracion.probar-whatsapp'), [
                'api_url_whatsapp' => 'https://nuevo.test',
                'instancia_whatsapp' => 'cobranzas',
            ])->assertOk()->assertJson(['conectado' => true]);

        Http::assertSent(fn ($r) => $r->hasHeader('apikey', 'clave-secreta-abcd'));

        $this->session(['auth.password_confirmed_at' => time()])
            ->postJson(route('configuracion.probar-whatsapp'), [
                'api_url_whatsapp' => 'https://nuevo.test',
                'instancia_whatsapp' => 'otra',
            ])->assertOk()->assertJson(['conectado' => false]);

        // Probar no guarda nada
        $this->assertSame('gerencia', Configuracion::valor(Configuracion::WHATSAPP_INSTANCIA));
    }
}
