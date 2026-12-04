<?php

namespace App\Http\Controllers;

use App\Models\Bitacora;
use Carbon\Carbon;
use Illuminate\Http\Request;

class BitacoraController extends Controller
{
    public function index(Request $request)
    {
        $filtros = $request->validate([
            'entidad' => 'nullable|in:' . implode(',', array_keys(Bitacora::ENTIDADES)),
            'id' => 'nullable|integer|min:1',
            'accion' => 'nullable|in:' . implode(',', array_keys(Bitacora::ACCIONES)),
            'desde' => 'nullable|date',
            'hasta' => 'nullable|date|after_or_equal:desde',
            'buscar' => 'nullable|string|max:100',
        ]);

        $registros = Bitacora::query()
            ->when($filtros['entidad'] ?? null, fn ($q, $v) => $q->where('entidad', $v))
            ->when($filtros['id'] ?? null, fn ($q, $v) => $q->where('entidad_id', $v))
            ->when($filtros['accion'] ?? null, fn ($q, $v) => $q->where('accion', $v))
            ->when($filtros['desde'] ?? null, fn ($q, $v) => $q->where('fecha', '>=', Carbon::parse($v)->startOfDay()))
            ->when($filtros['hasta'] ?? null, fn ($q, $v) => $q->where('fecha', '<=', Carbon::parse($v)->endOfDay()))
            ->when($filtros['buscar'] ?? null, fn ($q, $v) => $q->where(fn ($q) => $q
                ->where('descripcion', 'like', "%{$v}%")
                ->orWhere('contexto', 'like', "%{$v}%")
                ->orWhere('origen', 'like', "%{$v}%")))
            ->orderByDesc('fecha')
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString();

        // Título cuando se mira el historial de un solo registro
        $registroUnico = null;
        if (!empty($filtros['entidad']) && !empty($filtros['id'])) {
            $registroUnico = Bitacora::where('entidad', $filtros['entidad'])
                ->where('entidad_id', $filtros['id'])
                ->latest('id')
                ->value('descripcion');
        }

        return view('bitacora.index', compact('registros', 'filtros', 'registroUnico'));
    }
}
