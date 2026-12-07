<?php

namespace App\Livewire;

use Livewire\Component;
use Livewire\WithPagination;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Debounce;
use App\Exports\PagosExport;
use App\Models\HistorialPago;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Carbon\Carbon;

class PagosTable extends Component
{
    use WithPagination;

    #[Debounce(500)]
    public $search = '';

    #[Debounce(300)]
    public $mes = '';

    #[Debounce(300)]
    public $anio = '';

    #[Debounce(300)]
    public $metodo = '';

    #[Debounce(300)]
    public $banco = '';

    #[Debounce(300)]
    public $moneda = '';

    protected $queryString = [];

    public function mount()
    {
        // Inicializar con mes y año actual
        $this->mes = now()->month;
        $this->anio = now()->year;
    }

    public function updatingSearch()
    {
        $this->resetPage();
    }

    public function updatingMes()
    {
        $this->resetPage();
    }

    public function updatingAnio()
    {
        $this->resetPage();
    }

    public function updatingMetodo()
    {
        $this->resetPage();
    }

    public function updatingBanco()
    {
        $this->resetPage();
    }

    public function updatingMoneda()
    {
        $this->resetPage();
    }

    /**
     * Indicadores de los pagos que se ven en la tabla: mismos filtros (periodo, búsqueda, moneda,
     * método, banco), solo pagos vigentes y separados por moneda (nunca se suman soles con dólares).
     * Se comparan con el periodo anterior equivalente (si es el mes en curso, hasta el mismo día).
     */
    #[Computed]
    public function estadisticas(): array
    {
        $porMoneda = $this->agregadosPorMoneda($this->consultaPagos()->vigentes());

        // Mayor pago de cada moneda, con cliente y fecha
        $mayores = [];
        foreach ($porMoneda->keys() as $m) {
            $mayores[$m] = $this->consultaPagos()->vigentes()
                ->where('historial_pagos.moneda', $m)
                ->reorder('historial_pagos.monto_pagado', 'desc')
                ->addSelect('clientes.razon_social as cliente_nombre')
                ->first();
        }

        $anterior = $this->periodoAnterior();
        $porMonedaAnterior = $anterior
            ? $this->agregadosPorMoneda($this->consultaPagos($anterior['rango'])->vigentes())
            : collect();

        $variacion = [];
        foreach ($porMoneda as $m => $fila) {
            $antes = (float) ($porMonedaAnterior[$m]->total_recaudado ?? 0);
            $variacion[$m] = $antes > 0 ? round(((float) $fila->total_recaudado - $antes) / $antes * 100, 1) : null;
        }

        return [
            'por_moneda' => $porMoneda,
            'anterior' => $porMonedaAnterior,
            'variacion' => $variacion,
            'etiqueta_anterior' => $anterior['etiqueta'] ?? null,
            'mayores' => $mayores,
            'cantidad_pagos' => (int) $porMoneda->sum('cantidad_pagos'),
            'clientes' => (int) $this->consultaPagos()->vigentes()->distinct()->count('historial_pagos.cliente_id'),
            'anulados' => (int) $this->consultaPagos()->where('historial_pagos.estado', HistorialPago::ESTADO_ANULADO)->count(),
            'periodo' => $this->etiquetaPeriodo(),
        ];
    }

    private function agregadosPorMoneda($query)
    {
        // select() reemplaza el "historial_pagos.*" de la consulta base (MySQL no lo admite con GROUP BY)
        return $query
            ->reorder()
            ->select(DB::raw('
                historial_pagos.moneda as moneda,
                COALESCE(SUM(historial_pagos.monto_pagado), 0) as total_recaudado,
                COUNT(*) as cantidad_pagos,
                COALESCE(AVG(historial_pagos.monto_pagado), 0) as pago_promedio
            '))
            ->groupBy('historial_pagos.moneda')
            ->get()
            ->keyBy('moneda');
    }

    /**
     * Periodo con el que se compara: el mes (o año) anterior. Si el periodo filtrado está en curso,
     * el anterior se corta en el mismo día para comparar avances iguales.
     *
     * @return array{rango: array{0: string, 1: string}, etiqueta: string}|null
     */
    private function periodoAnterior(): ?array
    {
        if (!$this->anio) {
            return null;
        }

        $hoy = now()->startOfDay();

        if ($this->mes) {
            $inicio = Carbon::create((int) $this->anio, (int) $this->mes, 1)->subMonthNoOverflow()->startOfMonth();
            $fin = $inicio->copy()->endOfMonth();
            $enCurso = (int) $this->anio === $hoy->year && (int) $this->mes === $hoy->month;
            $etiqueta = $inicio->locale('es')->isoFormat('MMMM YYYY');

            if ($enCurso) {
                $fin = $inicio->copy()->day(min($hoy->day, $inicio->daysInMonth));
                $etiqueta = 'mismo avance de ' . $etiqueta;
            }
        } else {
            $inicio = Carbon::create((int) $this->anio - 1, 1, 1);
            $fin = $inicio->copy()->endOfYear();
            $etiqueta = (string) ($this->anio - 1);

            if ((int) $this->anio === $hoy->year) {
                $fin = $hoy->copy()->subYearNoOverflow();
                $etiqueta = 'mismo periodo de ' . $etiqueta;
            }
        }

        return ['rango' => [$inicio->format('Y-m-d'), $fin->format('Y-m-d')], 'etiqueta' => $etiqueta];
    }

    private function aplicarFiltroFecha($query, string $columna): void
    {
        if ($this->anio) {
            $query->whereYear($columna, $this->anio);
        }

        if ($this->mes) {
            $query->whereMonth($columna, $this->mes);
        }
    }

    private function etiquetaPeriodo(): string
    {
        if (!$this->anio) {
            return 'Todo el historial';
        }

        if (!$this->mes) {
            return "Año {$this->anio}";
        }

        return Carbon::create((int) $this->anio, (int) $this->mes, 1)->locale('es')->isoFormat('MMMM YYYY');
    }

    #[Computed]
    public function bancos()
    {
        return Cache::remember('bancos_lista', 3600, function() {
            return HistorialPago::whereNotNull('banco')
                ->distinct()
                ->pluck('banco')
                ->filter()
                ->sort()
                ->values();
        });
    }

    public function render()
    {
        $pagos = $this->getPagos();

        return view('livewire.pagos-table', [
            'pagos' => $pagos,
        ]);
    }

    private function getPagos()
    {
        return $this->consultaPagos()
            ->with('cliente')
            ->orderBy('historial_pagos.fecha_pago', 'desc')
            ->orderBy('historial_pagos.id', 'desc')
            ->paginate(15);
    }

    /**
     * Pagos con los filtros de la pantalla. La usan la tabla y la exportación a Excel,
     * así el archivo contiene exactamente lo que se ve filtrado.
     */
    /**
     * Pagos con los filtros de la pantalla. Con $rango [desde, hasta] se usa ese rango de fechas
     * en lugar del mes/año filtrado (para comparar con el periodo anterior).
     */
    private function consultaPagos(?array $rango = null)
    {
        $query = HistorialPago::query()
            ->join('clientes', 'historial_pagos.cliente_id', '=', 'clientes.id')
            ->select('historial_pagos.*');

        // Búsqueda instantánea
        if ($this->search) {
            $query->where(function ($q) {
                $q->where('clientes.ruc', 'like', "%{$this->search}%")
                  ->orWhere('clientes.razon_social', 'like', "%{$this->search}%")
                  ->orWhere('clientes.nombre_comercial', 'like', "%{$this->search}%");
            });
        }

        // Filtro por mes y año (sin mes: todo el año)
        if ($rango) {
            $query->whereBetween('historial_pagos.fecha_pago', $rango);
        } else {
            $this->aplicarFiltroFecha($query, 'historial_pagos.fecha_pago');
        }

        if ($this->moneda) {
            $query->where('historial_pagos.moneda', $this->moneda);
        }

        if ($this->metodo) {
            $query->where('historial_pagos.metodo_pago', $this->metodo);
        }

        if ($this->banco) {
            $query->where('historial_pagos.banco', $this->banco);
        }

        return $query;
    }

    /** Descarga en Excel los pagos con los filtros actuales */
    public function exportar()
    {
        $filtros = ['Periodo' => $this->etiquetaPeriodo()];
        if ($this->moneda) $filtros['Moneda'] = $this->moneda === 'USD' ? 'Dólares' : 'Soles';
        if ($this->metodo) $filtros['Método'] = ucfirst($this->metodo);
        if ($this->banco) $filtros['Banco'] = $this->banco;
        if ($this->search) $filtros['Búsqueda'] = $this->search;

        $archivo = 'pagos-' . Str::slug($this->etiquetaPeriodo()) . '.xlsx';

        return Excel::download(new PagosExport($this->consultaPagos(), $filtros), $archivo);
    }
}
