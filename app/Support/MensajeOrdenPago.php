<?php

namespace App\Support;

use App\Models\ServicioContratado;
use Carbon\Carbon;

/**
 * Texto de WhatsApp que acompaña la imagen de la orden de pago.
 * Siempre lleva los datos del cliente: un texto idéntico para todos parece spam.
 */
class MensajeOrdenPago
{
    private const PERIODOS = [
        'mensual' => 'un mes más trabajando juntos',
        'trimestral' => 'un trimestre más trabajando juntos',
        'semestral' => 'un semestre más trabajando juntos',
        'anual' => 'un año más trabajando juntos',
        'trienal' => 'tres años más trabajando juntos',
    ];

    public static function generar(ServicioContratado $servicio, Carbon $hoy): string
    {
        $razonSocial = trim($servicio->cliente->razon_social);

        $monto = self::monto($servicio);
        $cuentas = collect(config('cobranza.cuentas')[$servicio->moneda ?? 'PEN'])
            ->map(fn (array $cuenta) => "{$cuenta['nombre']}: {$cuenta['numero']}")
            ->implode("\n");

        $vencimiento = Carbon::parse($servicio->fecha_vencimiento);
        $fecha = $vencimiento->format('d/m/Y');
        $comparacion = $vencimiento->format('Y-m-d') <=> $hoy->format('Y-m-d');

        if ($comparacion < 0) {
            $recordatorio = "Queremos recordarte que tiene una orden de pago por *{$monto}* con Imaginatics Perú, que venció el {$fecha}.";
        } else {
            $cuando = $comparacion === 0 ? "vence hoy {$fecha}" : "vence el {$fecha}";
            $periodo = self::PERIODOS[$servicio->periodo_facturacion] ?? null;

            // Quien aún no hace su primer pago no está por cumplir "un periodo más"
            $apertura = $periodo && !$servicio->esperaPrimerPago() ? "Estando próximo a cumplir {$periodo}, queremos" : 'Queremos';
            $recordatorio = "{$apertura} recordarte que tiene una orden de pago por *{$monto}* con Imaginatics Perú, que {$cuando}.";
        }

        return <<<TEXTO
        Hola {$razonSocial},

        {$recordatorio}

        Nada mejor que llevar tus cuentas al día, por eso no olvides realizar el pago y evite los cortes de sistema. ¡Que tengas un feliz día!

        Cuentas para su pago:
        {$cuentas}

        PD: No se olvide confirmar su pago.

        Saludos,
        Equipo de Cobranza de Imaginatics Peru SAC
        TEXTO;
    }

    /** Saldo por cobrar con su símbolo, igual en el texto y en la imagen */
    public static function monto(ServicioContratado $servicio): string
    {
        $simbolo = ($servicio->moneda ?? 'PEN') === 'PEN' ? 'S/' : $servicio->moneda;

        return $simbolo . ' ' . number_format($servicio->precio - $servicio->monto_abonado, 2, '.', '');
    }
}
