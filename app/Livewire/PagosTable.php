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
     * Estadísticas del periodo filtrado (mes/año), solo pagos vigentes y separadas por moneda:
     * nunca se suman soles con dólares.
     */
    #[Computed]
    public function estadisticas(): array
    {
        $query = HistorialPago::vigentes();
        $this->aplicarFiltroFecha($query, 'fecha_pago');

        if ($this->moneda) {
            $query->where('moneda', $this->moneda);
        }

        $porMoneda = $query
            ->selectRaw('
                moneda,
                COALESCE(SUM(monto_pagado), 0) as total_recaudado,
                COUNT(*) as cantidad_pagos,
                COALESCE(AVG(monto_pagado), 0) as pago_promedio,
                COALESCE(MAX(monto_pagado), 0) as mayor_pago
            ')
            ->groupBy('moneda')
            ->get()
            ->keyBy('moneda');

        return [
            'por_moneda' => $porMoneda,
            'cantidad_pagos' => (int) $porMoneda->sum('cantidad_pagos'),
            'periodo' => $this->etiquetaPeriodo(),
        ];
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
    private function consultaPagos()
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
        $this->aplicarFiltroFecha($query, 'historial_pagos.fecha_pago');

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
