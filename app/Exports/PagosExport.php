<?php

namespace App\Exports;

use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * Excel de pagos para el contador: hoja "Pagos" (detalle, incluidos los anulados
 * marcados como tales) y hoja "Resumen" (totales por moneda, solo vigentes).
 */
class PagosExport implements WithMultipleSheets
{
    use Exportable;

    /**
     * @param Builder $consulta Pagos ya filtrados (los mismos filtros de la pantalla)
     * @param array<string, string> $filtros Descripción legible de los filtros aplicados
     */
    public function __construct(
        private Builder $consulta,
        private array $filtros,
    ) {
    }

    public function sheets(): array
    {
        $pagos = (clone $this->consulta)
            ->with(['cliente', 'aplicaciones.servicio.catalogoServicio'])
            ->orderBy('historial_pagos.fecha_pago')
            ->orderBy('historial_pagos.id')
            ->get();

        return [
            new PagosDetalleSheet($pagos),
            new PagosResumenSheet($pagos, $this->filtros),
        ];
    }
}
