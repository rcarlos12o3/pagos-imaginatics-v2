<?php

namespace App\Services\Aliados;

use App\Models\ServicioContratado;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Estado de acceso de un servicio conectado a una app aliada, calculado (no guardado):
 * sale de la fecha de vencimiento, la modalidad de cobro, la prórroga y la hora actual.
 *
 *   al_dia      faltan más de 3 días para el vencimiento
 *   por_vencer  desde 3 días antes hasta el mismo día del vencimiento
 *   vencido     después del vencimiento, antes del corte (gracia: 10 días al vencer, 2 adelantado)
 *   cortado     desde las 10:00 (Lima) del día de corte, o servicio suspendido
 *   baja        servicio cancelado o migrado a otro plan
 */
class EstadoAcceso
{
    public const AL_DIA = 'al_dia';
    public const POR_VENCER = 'por_vencer';
    public const VENCIDO = 'vencido';
    public const CORTADO = 'cortado';
    public const BAJA = 'baja';

    public const PERMITIDO = 'permitido';
    public const BLOQUEADO = 'bloqueado';

    public const NOMBRES = [
        self::AL_DIA => 'Al día',
        self::POR_VENCER => 'Por vencer',
        self::VENCIDO => 'Vencido',
        self::CORTADO => 'Cortado',
        self::BAJA => 'Dado de baja',
    ];

    /** Días entre el vencimiento y el corte, según la modalidad de cobro */
    public const GRACIA = [
        ServicioContratado::MODALIDAD_VENCIDO => 10,
        ServicioContratado::MODALIDAD_ADELANTADO => 2,
    ];

    /** Días antes del vencimiento en que se muestra la cinta */
    public const DIAS_AVISO = 3;

    /** Hora (Lima) en que se aplica el corte el día de corte */
    public const HORA_CORTE = 10;

    public const ZONA = 'America/Lima';

    /** Para elegir el estado de la cuenta: manda el servicio más atrasado */
    private const GRAVEDAD = [
        self::CORTADO => 4,
        self::VENCIDO => 3,
        self::POR_VENCER => 2,
        self::AL_DIA => 1,
        self::BAJA => 0,
    ];

    public static function diasGracia(ServicioContratado $servicio): int
    {
        return self::GRACIA[$servicio->modalidad_cobro] ?? self::GRACIA[ServicioContratado::MODALIDAD_VENCIDO];
    }

    /** La prórroga vale solo para el vencimiento para el que se dio (una por periodo) */
    public static function tieneProrroga(ServicioContratado $servicio): bool
    {
        return $servicio->prorroga_hasta !== null
            && $servicio->fecha_vencimiento !== null
            && $servicio->prorroga_vencimiento?->format('Y-m-d') === $servicio->fecha_vencimiento->format('Y-m-d');
    }

    /** Día de corte del vencimiento actual: la prórroga si la hay, si no vencimiento + gracia */
    public static function fechaCorte(ServicioContratado $servicio): ?CarbonImmutable
    {
        if ($servicio->fecha_vencimiento === null) {
            return null;
        }

        if (self::tieneProrroga($servicio)) {
            return CarbonImmutable::parse($servicio->prorroga_hasta->format('Y-m-d'), self::ZONA);
        }

        return CarbonImmutable::parse($servicio->fecha_vencimiento->format('Y-m-d'), self::ZONA)
            ->addDays(self::diasGracia($servicio));
    }

    public static function esBaja(ServicioContratado $servicio): bool
    {
        return $servicio->estado === 'cancelado'
            || ($servicio->estado === 'suspendido' && str_starts_with((string) $servicio->motivo_suspension, 'Migrado a:'));
    }

    /**
     * @return array{estado: string, acceso: string, motivo: ?string, fecha_vencimiento: ?string, fecha_corte: ?string,
     *               dias_para_vencer: ?int, dias_vencido: int, dias_para_corte: ?int, prorroga: bool, servicio: ServicioContratado}
     */
    public static function deServicio(ServicioContratado $servicio, ?CarbonInterface $ahora = null): array
    {
        $ahora = CarbonImmutable::instance($ahora ?? now())->setTimezone(self::ZONA);
        $hoy = $ahora->startOfDay();

        $resultado = [
            'estado' => self::AL_DIA,
            'acceso' => self::PERMITIDO,
            'motivo' => null,
            'fecha_vencimiento' => $servicio->fecha_vencimiento?->format('Y-m-d'),
            'fecha_corte' => null,
            'dias_para_vencer' => null,
            'dias_vencido' => 0,
            'dias_para_corte' => null,
            'prorroga' => false,
            'servicio' => $servicio,
        ];

        if (self::esBaja($servicio)) {
            return array_merge($resultado, ['estado' => self::BAJA, 'acceso' => self::BLOQUEADO, 'motivo' => 'baja']);
        }

        if ($servicio->estado === 'suspendido') {
            return array_merge($resultado, ['estado' => self::CORTADO, 'acceso' => self::BLOQUEADO, 'motivo' => 'suspendido']);
        }

        if ($servicio->fecha_vencimiento === null) {
            return $resultado;
        }

        $vencimiento = CarbonImmutable::parse($servicio->fecha_vencimiento->format('Y-m-d'), self::ZONA);
        $diasParaVencer = (int) $hoy->diffInDays($vencimiento, false);
        $corte = self::fechaCorte($servicio);

        $resultado['dias_para_vencer'] = $diasParaVencer;
        $resultado['dias_vencido'] = max(0, -$diasParaVencer);

        if ($diasParaVencer > self::DIAS_AVISO) {
            return $resultado;
        }

        $resultado['fecha_corte'] = $corte->format('Y-m-d');

        if ($diasParaVencer >= 0) {
            return array_merge($resultado, ['estado' => self::POR_VENCER]);
        }

        $resultado['prorroga'] = self::tieneProrroga($servicio);

        if ($ahora->greaterThanOrEqualTo($corte->setTime(self::HORA_CORTE, 0))) {
            return array_merge($resultado, ['estado' => self::CORTADO, 'acceso' => self::BLOQUEADO, 'motivo' => 'falta_pago']);
        }

        return array_merge($resultado, [
            'estado' => self::VENCIDO,
            'dias_para_corte' => (int) $hoy->diffInDays($corte, false),
        ]);
    }

    /**
     * Estado de una cuenta (un RUC en una app): el del servicio más atrasado.
     * Los servicios dados de baja solo cuentan si no queda ninguno activo.
     *
     * @param  Collection<int, ServicioContratado>  $servicios
     * @return array{principal: array, servicios: array<int, array>}|null
     */
    public static function deCuenta(Collection $servicios, ?CarbonInterface $ahora = null): ?array
    {
        if ($servicios->isEmpty()) {
            return null;
        }

        $resultados = $servicios->map(fn ($s) => self::deServicio($s, $ahora))->values();

        $vigentes = $resultados->reject(fn ($r) => $r['estado'] === self::BAJA);
        $candidatos = $vigentes->isNotEmpty() ? $vigentes : $resultados;

        $principal = $candidatos
            ->sort(function ($a, $b) {
                $gravedad = self::GRAVEDAD[$b['estado']] <=> self::GRAVEDAD[$a['estado']];

                return $gravedad !== 0 ? $gravedad : strcmp($a['fecha_vencimiento'] ?? '9999', $b['fecha_vencimiento'] ?? '9999');
            })
            ->first();

        return ['principal' => $principal, 'servicios' => $resultados->all()];
    }
}
