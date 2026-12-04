<?php

namespace App\Livewire;

use Livewire\Component;
use Livewire\WithPagination;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Debounce;
use App\Models\HistorialPago;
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
        $query = HistorialPago::with('cliente')
            ->join('clientes', 'historial_pagos.cliente_id', '=', 'clientes.id');

        // Búsqueda instantánea
        if ($this->search) {
            $query->where(function($q) {
                $q->where('clientes.ruc', 'like', "%{$this->search}%")
                  ->orWhere('clientes.razon_social', 'like', "%{$this->search}%")
                  ->orWhere('clientes.nombre_comercial', 'like', "%{$this->search}%");
            });
        }

        // Filtro por mes y año (sin mes: todo el año)
        $this->aplicarFiltroFecha($query, 'historial_pagos.fecha_pago');

        // Filtro por moneda
        if ($this->moneda) {
            $query->where('historial_pagos.moneda', $this->moneda);
        }

        // Filtro por método
        if ($this->metodo) {
            $query->where('historial_pagos.metodo_pago', $this->metodo);
        }

        // Filtro por banco
        if ($this->banco) {
            $query->where('historial_pagos.banco', $this->banco);
        }

        // Seleccionar columnas específicas para evitar conflictos
        $query->select('historial_pagos.*');

        return $query->orderBy('historial_pagos.fecha_pago', 'desc')
                     ->orderBy('historial_pagos.id', 'desc')
                     ->paginate(15);
    }
}
