<?php

namespace App\Exports;

use App\Models\HistorialPago;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;

/** Totales por moneda (nunca se suman soles con dólares) y por método de pago */
class PagosResumenSheet implements FromArray, WithTitle, WithEvents, ShouldAutoSize, WithStrictNullComparison
{
    /** Filas en negrita y formato numérico por fila: [fila => [columna => formato]] */
    private array $titulos = [];
    private array $formatos = [];

    private const CANTIDAD = '#,##0';
    private const MONTO = '#,##0.00';

    public function __construct(private Collection $pagos, private array $filtros)
    {
    }

    public function title(): string
    {
        return 'Resumen';
    }

    public function array(): array
    {
        $filas = [];
        // Las filas vacías se escriben como [''] porque el paquete descarta las vacías
        // y desplazaría los formatos.
        $agregar = function (array $fila, bool $titulo = false, array $formato = []) use (&$filas) {
            $filas[] = $fila ?: [''];
            if ($titulo) $this->titulos[] = count($filas);
            if ($formato) $this->formatos[count($filas)] = $formato;
        };

        $agregar(['Reporte de pagos'], titulo: true);
        $agregar(['Generado el', now()->format('d/m/Y H:i')]);
        foreach ($this->filtros as $nombre => $valor) {
            $agregar([$nombre, $valor]);
        }
        $agregar([]);

        $vigentes = $this->pagos->reject->estaAnulado();
        $anulados = $this->pagos->filter->estaAnulado();

        $agregar(['Moneda', 'Pagos vigentes', 'Total vigente', 'Pagos anulados', 'Total anulado'], titulo: true);
        foreach ($this->pagos->pluck('moneda')->unique()->sort() as $moneda) {
            $v = $vigentes->where('moneda', $moneda);
            $a = $anulados->where('moneda', $moneda);
            $agregar([
                $moneda === 'USD' ? 'US$ Dólares' : 'S/ Soles',
                $v->count(), (float) $v->sum('monto_pagado'),
                $a->count(), (float) $a->sum('monto_pagado'),
            ], formato: ['B' => self::CANTIDAD, 'C' => self::MONTO, 'D' => self::CANTIDAD, 'E' => self::MONTO]);
        }
        $agregar([]);

        $agregar(['Por método de pago (vigentes)', 'Moneda', 'Pagos', 'Total'], titulo: true);
        $porMetodo = $vigentes->groupBy(fn ($p) => ($p->metodo_pago ?: 'sin método') . '|' . $p->moneda)->sortKeys();
        foreach ($porMetodo as $clave => $grupo) {
            [$metodo, $moneda] = explode('|', $clave);
            $agregar([ucfirst($metodo), HistorialPago::simbolo($moneda), $grupo->count(), (float) $grupo->sum('monto_pagado')],
                formato: ['C' => self::CANTIDAD, 'D' => self::MONTO]);
        }

        return $filas;
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $hoja = $event->sheet->getDelegate();
                foreach ($this->titulos as $fila) {
                    $hoja->getStyle("A{$fila}:E{$fila}")->getFont()->setBold(true);
                }
                foreach ($this->formatos as $fila => $columnas) {
                    foreach ($columnas as $columna => $formato) {
                        $hoja->getStyle("{$columna}{$fila}")->getNumberFormat()->setFormatCode($formato);
                    }
                }
            },
        ];
    }
}
