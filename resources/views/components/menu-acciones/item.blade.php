@props([
    'href' => null,      // con href es un enlace; sin href, un botón (usar @click o wire:click)
    'icono' => null,     // atributo "d" del path del ícono (heroicons outline)
    'color' => 'text-gray-500',
    'peligro' => false,  // acción destructiva: texto en rojo
])

@php
    $clases = 'flex w-full items-center gap-2 px-4 py-2 text-sm text-left hover:bg-gray-100 '
        . ($peligro ? 'text-red-700' : 'text-gray-700');
@endphp

@if($href)
    <a href="{{ $href }}" role="menuitem" {{ $attributes->merge(['class' => $clases]) }}>
@else
    <button type="button" role="menuitem" {{ $attributes->merge(['class' => $clases]) }}>
@endif
    @if($icono)
        <svg class="w-4 h-4 flex-shrink-0 {{ $peligro ? 'text-red-600' : $color }}" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $icono }}"/>
        </svg>
    @endif
    {{ $slot }}
@if($href)
    </a>
@else
    </button>
@endif
