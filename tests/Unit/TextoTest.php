<?php

namespace Tests\Unit;

use App\Support\Texto;
use PHPUnit\Framework\TestCase;

class TextoTest extends TestCase
{
    public function test_repara_utf8_leido_como_cp850(): void
    {
        $this->assertSame('SOCIEDAD ANÓNIMA CERRADA', Texto::reparar('SOCIEDAD AN├ôNIMA CERRADA'));
        $this->assertSame('SERVICIOS MÚLTIPLES', Texto::reparar('SERVICIOS M├ÜLTIPLES'));
        $this->assertSame('GRUPO RIAL´S S.A.C.', Texto::reparar('GRUPO RIAL┬┤S S.A.C.'));
        $this->assertSame('Estando próximo a cumplir un año', Texto::reparar('Estando pr├│ximo a cumplir un a├▒o'));
        $this->assertSame('⏰ ÚLTIMO DÍA', Texto::reparar('ÔÅ░ ├ÜLTIMO D├ìA'));
    }

    public function test_repara_utf8_leido_como_windows_1252(): void
    {
        $this->assertSame('Máximo de recordatorios', Texto::reparar('MÃ¡ximo de recordatorios'));
        $this->assertSame('Configuración y sesión', Texto::reparar('ConfiguraciÃ³n y sesiÃ³n'));
    }

    public function test_no_produce_caracteres_inesperados(): void
    {
        // "MÃ¡ximo" revertido como CP850 daría "Mǭximo": nunca debe salir algo así
        $this->assertDoesNotMatchRegularExpression('/ǭ/u', Texto::reparar('MÃ¡ximo'));
    }

    public function test_decodifica_entidades_html(): void
    {
        $this->assertSame('A & J NEGOCIACIONES', Texto::reparar('A &amp; J NEGOCIACIONES'));
        $this->assertSame('A & B', Texto::reparar('A &amp;amp; B'));
        $this->assertSame("D'ANGELO", Texto::reparar('D&#039;ANGELO'));
    }

    public function test_no_modifica_texto_correcto(): void
    {
        foreach (['PERÚ', 'José Ñandú', 'CONSTRUCTORA ALME´Z E.I.R.L.', 'Año 2025 ñ', 'J&E S.A.C.', 'texto normal', '', null] as $texto) {
            $this->assertSame($texto, Texto::reparar($texto));
        }
    }

    public function test_detecta_caracteres_perdidos(): void
    {
        $this->assertTrue(Texto::tieneCaracteresPerdidos('TRAVEZA´┐¢O'));
        $this->assertFalse(Texto::tieneCaracteresPerdidos('TRAVEZAÑO'));
    }
}
