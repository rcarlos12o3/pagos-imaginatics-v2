{{--
    Menú de acciones tipo kebab (⋮) para filas de tablas.
    El menú usa posición fija para no quedar recortado por contenedores con scroll,
    y se abre hacia arriba si no cabe debajo.

    Uso:
        <x-menu-acciones>
            <x-menu-acciones.item href="..." color="text-blue-600" icono="M...">Ver</x-menu-acciones.item>
        </x-menu-acciones>
--}}
<div x-data="{
        open: false,
        top: 0,
        left: 0,
        toggle() {
            if (this.open) { this.open = false; return; }
            const r = this.$refs.btn.getBoundingClientRect();
            this.left = Math.max(8, r.right - 192);
            this.top = r.bottom + 4;
            this.open = true;
            // Si no cabe debajo, abrir hacia arriba (se mide el alto real del menú)
            this.$nextTick(() => {
                const alto = this.$refs.menu.offsetHeight;
                if (r.bottom + 4 + alto > window.innerHeight) {
                    this.top = Math.max(8, r.top - alto - 4);
                }
            });
        }
     }"
     @click.outside="open = false"
     @keydown.escape.window="open = false"
     @scroll.window="open = false"
     @resize.window="open = false"
     class="inline-block text-left">
    <button type="button"
            x-ref="btn"
            @click="toggle()"
            class="p-2 rounded-full text-gray-500 hover:text-gray-700 hover:bg-gray-100 focus:outline-none focus:ring-2 focus:ring-blue-500"
            title="Acciones"
            aria-label="Acciones"
            aria-haspopup="true"
            :aria-expanded="open">
        <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true">
            <path d="M10 6a2 2 0 110-4 2 2 0 010 4zM10 12a2 2 0 110-4 2 2 0 010 4zM10 18a2 2 0 110-4 2 2 0 010 4z"/>
        </svg>
    </button>

    <div x-show="open"
         x-ref="menu"
         x-transition.opacity.duration.100ms
         @click="open = false"
         :style="`top: ${top}px; left: ${left}px;`"
         style="display: none;"
         role="menu"
         class="fixed z-50 w-48 rounded-md bg-white shadow-lg ring-1 ring-black/5 py-1 text-left">
        {{ $slot }}
    </div>
</div>
