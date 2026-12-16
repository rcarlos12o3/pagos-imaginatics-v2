<?php

namespace App\Services\Aliados;

use App\Models\Cliente;
use App\Models\Configuracion;
use App\Models\HistorialPago;
use App\Models\ServicioContratado;
use App\Services\PagoService;
use Carbon\CarbonImmutable;

/**
 * Arma lo que recibe una app aliada (consulta y avisos): estado, fechas ya calculadas y
 * el texto listo para mostrar. Es el contrato "Integración con apps aliadas", versión 1.
 */
class PresentadorCuenta
{
    /**
     * @param  array{principal: array, servicios: array<int, array>}  $cuenta  resultado de EstadoAcceso::deCuenta
     */
    public static function datos(Cliente $cliente, array $cuenta): array
    {
        $p = $cuenta['principal'];
        /** @var ServicioContratado $servicio */
        $servicio = $p['servicio'];

        $saldo = in_array($p['estado'], [EstadoAcceso::AL_DIA, EstadoAcceso::BAJA], true)
            ? null
            : [
                'monto' => PagoService::aDecimal(max(0, PagoService::aCentimos($servicio->precio) - PagoService::aCentimos($servicio->monto_abonado))),
                'moneda' => $servicio->moneda,
            ];

        return [
            'ruc' => $cliente->ruc,
            'razon_social' => $cliente->razon_social,
            'estado' => $p['estado'],
            'acceso' => $p['acceso'],
            'modalidad_cobro' => $servicio->modalidad_cobro,
            'fecha_vencimiento' => $p['fecha_vencimiento'],
            'dias_para_vencer' => $p['dias_para_vencer'],
            'dias_vencido' => $p['dias_vencido'],
            'fecha_corte' => $p['fecha_corte'],
            'dias_para_corte' => $p['dias_para_corte'],
            'saldo_pendiente' => $saldo,
            'mensaje' => self::mensaje($p, $saldo),
            'contacto' => ['whatsapp' => Configuracion::valor(Configuracion::CONTACTO_ALIADOS) ?: null],
            'servicios' => array_map(fn ($r) => [
                'id' => $r['servicio']->id,
                'plan' => $r['servicio']->catalogoServicio?->nombre,
                'periodo' => $r['servicio']->periodo_facturacion,
                'estado' => $r['estado'],
                'fecha_vencimiento' => $r['fecha_vencimiento'],
            ], $cuenta['servicios']),
        ];
    }

    /**
     * Lo que, si cambia, merece una versión nueva y un aviso. Los contadores de días y
     * los textos cambian a diario sin que cambie el estado: no cuentan.
     */
    public static function huella(array $datos): string
    {
        return hash('sha256', json_encode([
            $datos['estado'],
            $datos['acceso'],
            $datos['fecha_vencimiento'],
            $datos['fecha_corte'],
            $datos['saldo_pendiente'],
            array_map(fn ($s) => [$s['id'], $s['estado'], $s['fecha_vencimiento']], $datos['servicios']),
        ]));
    }

    /** @return array{nivel: string, mostrar_cinta: bool, titulo: string, texto: string}|null */
    public static function mensaje(array $p, ?array $saldo): ?array
    {
        $f = fn (?string $fecha) => $fecha ? CarbonImmutable::parse($fecha)->format('d/m/Y') : '';
        $dias = fn (int $n) => $n . ($n === 1 ? ' día' : ' días');
        $servicio = $p['servicio'];

        return match ($p['estado']) {
            EstadoAcceso::AL_DIA => null,

            EstadoAcceso::POR_VENCER => $p['dias_para_vencer'] === 0
                ? self::texto('advertencia', true, 'Tu plan vence hoy',
                    "Tu plan vence hoy, {$f($p['fecha_vencimiento'])}. Renueva hoy para no perder el acceso.")
                : self::texto('info', true, 'Tu plan vence pronto',
                    "Tu plan vence el {$f($p['fecha_vencimiento'])} (en {$dias($p['dias_para_vencer'])}). Renueva a tiempo para no perder el acceso."),

            EstadoAcceso::VENCIDO => match (true) {
                $p['prorroga'] && (float) $servicio->monto_abonado > 0 && $saldo !== null => self::texto('advertencia', true, 'Recibimos tu abono',
                    'Recibimos tu abono. Queda un saldo de ' . HistorialPago::simbolo($saldo['moneda']) . " {$saldo['monto']} con fecha límite {$f($p['fecha_corte'])}."),
                $p['dias_para_corte'] === 0 => self::texto('critico', true, 'Tu servicio se corta hoy',
                    "Lleva {$dias($p['dias_vencido'])} vencido. Hoy, {$f($p['fecha_corte'])}, a las " . EstadoAcceso::HORA_CORTE . ':00 se cortará si no se registra el pago.'),
                $p['dias_para_corte'] === 1 => self::texto('critico', true, 'Tu servicio se corta mañana',
                    "Lleva {$dias($p['dias_vencido'])} vencido. Mañana, {$f($p['fecha_corte'])}, se cortará si no se registra el pago."),
                $servicio->esAdelantado() => self::texto('advertencia', true, 'Falta el pago de tu nuevo periodo',
                    "El pago de tu periodo que empezó el {$f($p['fecha_vencimiento'])} está pendiente. Se cortará el {$f($p['fecha_corte'])} si no se registra el pago."),
                default => self::texto('advertencia', true, 'Tu plan está vencido',
                    "Tu plan venció el {$f($p['fecha_vencimiento'])} y lleva {$dias($p['dias_vencido'])} vencido. Se cortará el {$f($p['fecha_corte'])} si no se registra el pago."),
            },

            EstadoAcceso::CORTADO => $p['motivo'] === 'falta_pago'
                ? self::texto('critico', false, 'Servicio suspendido',
                    "Tu servicio está suspendido por falta de pago desde el {$f($p['fecha_corte'])}. Escríbenos por WhatsApp para reactivarlo.")
                : self::texto('critico', false, 'Servicio suspendido',
                    'Tu servicio está suspendido. Escríbenos por WhatsApp para reactivarlo.'),

            EstadoAcceso::BAJA => self::texto('critico', false, 'Servicio finalizado',
                'Este servicio ya no está activo. Escríbenos por WhatsApp si deseas contratarlo de nuevo.'),
        };
    }

    private static function texto(string $nivel, bool $cinta, string $titulo, string $texto): array
    {
        return ['nivel' => $nivel, 'mostrar_cinta' => $cinta, 'titulo' => $titulo, 'texto' => $texto];
    }
}
