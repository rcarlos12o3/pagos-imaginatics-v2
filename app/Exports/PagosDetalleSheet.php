<?php

namespace App\Exports;

use App\Models\HistorialPago;
use App\Models\ServicioContratado;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class PagosDetalleSheet implements FromCollection, WithHeadings, WithMapping, WithColumnFormatting, WithStyles, WithTitle, WithEvents, ShouldAutoSize, WithStrictNullComparison
{
    /** Nombres de servicios por id, para pagos antiguos sin detalle de aplicación */
    private Collection $nombresServicios;

    public function __construct(private Collection $pagos)
    {
        $ids = $pagos->pluck('servicios_pagados')->flatten()->filter()->unique()->values();

        $this->nombresServicios = ServicioContratado::with('catalogoServicio')
            ->whereIn('id', $ids)
            ->get()
            ->mapWithKeys(fn ($s) => [$s->id => $s->catalogoServicio->nombre ?? "Servicio #{$s->id}"]);
    }

    public function title(): string
    {
        return 'Pagos';
    }

    public function collection(): Collection
    {
        return $this->pagos;
    }

    public function headings(): array
    {
        return [
            'N° pago', 'Fecha de pago', 'RUC / DNI', 'Cliente', 'Moneda', 'Monto',
            'Método', 'Banco', 'N° operación', 'Servicios', 'Estado',
            'Anulado el', 'Motivo de anulación', 'Registrado por', 'Observaciones',
        ];
    }

    /** @param HistorialPago $pago */
    public function map($pago): array
    {
        return [
            $pago->id,
            $pago->fecha_pago ? Date::dateTimeToExcel($pago->fecha_pago) : null,
            $pago->cliente->ruc ?? '',
            $pago->cliente->razon_social ?? "Cliente #{$pago->cliente_id}",
            $pago->moneda,
            (float) $pago->monto_pagado,
            $pago->metodo_pago ? ucfirst($pago->metodo_pago) : '',
            $pago->banco ?? '',
            $pago->numero_operacion ?? '',
            $this->servicios($pago),
            $pago->estaAnulado() ? 'Anulado' : 'Vigente',
            $pago->anulado_en ? Date::dateTimeToExcel($pago->anulado_en) : null,
            $pago->motivo_anulacion ?? '',
            $pago->registrado_por ?? '',
            $pago->observaciones ?? '',
        ];
    }

    /** "Hosting: 100.00; Dominio: 50.00" con el monto aplicado a cada uno, si se conoce */
    private function servicios(HistorialPago $pago): string
    {
        if ($pago->aplicaciones->isNotEmpty()) {
            return $pago->aplicaciones
                ->map(fn ($a) => ($a->servicio?->catalogoServicio->nombre ?? "Servicio #{$a->servicio_contratado_id}")
                    . ': ' . number_format((float) $a->monto, 2))
                ->join('; ');
        }

        return collect($pago->servicios_pagados ?? [])
            ->map(fn ($id) => $this->nombresServicios[$id] ?? "Servicio #{$id}")
            ->join('; ');
    }

    public function columnFormats(): array
    {
        return [
            'B' => NumberFormat::FORMAT_DATE_DDMMYYYY,
            'C' => NumberFormat::FORMAT_TEXT,
            'F' => '#,##0.00',
            'I' => NumberFormat::FORMAT_TEXT,
            'L' => 'dd/mm/yyyy hh:mm',
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [1 => ['font' => ['bold' => true]]];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $hoja = $event->sheet->getDelegate();
                $ultimaFila = $hoja->getHighestRow();

                $hoja->freezePane('A2');
                $hoja->setAutoFilter("A1:O{$ultimaFila}");
                $hoja->getStyle('A1:O1')->getFill()->setFillType('solid')->getStartColor()->setRGB('E5E7EB');

                // Anulados en gris y tachados: siguen visibles para el contador, pero no se confunden
                foreach ($this->pagos->values() as $i => $pago) {
                    if ($pago->estaAnulado()) {
                        $fila = $i + 2;
                        $hoja->getStyle("A{$fila}:O{$fila}")->getFont()->setStrikethrough(true)->getColor()->setRGB('9CA3AF');
                    }
                }
            },
        ];
    }
}
