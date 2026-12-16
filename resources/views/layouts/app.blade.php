<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @include('partials.pwa-head')
    <title>@yield('title', 'Gestión de Clientes') - Imaginatics</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="bg-gray-50 antialiased"
      x-data="{ hovered: false, pinned: false, menuMovil: false, get abierto() { return this.hovered || this.pinned || this.menuMovil } }"
      x-bind:class="{ 'sidebar-pinned': pinned }"
      @keydown.escape.window="menuMovil = false">
    <div class="flex h-screen overflow-hidden">
        <!-- Sidebar -->
        <!-- Fondo oscuro detrás del menú en celular -->
        <div x-show="menuMovil" x-transition.opacity @click="menuMovil = false"
             class="fixed inset-0 z-30 bg-gray-900/40 md:hidden" style="display: none;"></div>

        <aside :class="[abierto ? 'w-64' : 'w-20', menuMovil ? 'translate-x-0' : '-translate-x-full md:translate-x-0']"
               @mouseenter="hovered = true"
               @mouseleave="hovered = false"
               class="fixed inset-y-0 left-0 z-40 md:static md:z-auto bg-white border-r border-gray-200 transition-all duration-300 ease-in-out flex flex-col">

            <!-- Logo & Toggle -->
            <div class="h-16 flex items-center justify-between px-4 border-b border-gray-200">
                <div x-show="abierto"
                     x-transition:enter="transition ease-out duration-200"
                     x-transition:enter-start="opacity-0"
                     x-transition:enter-end="opacity-100"
                     class="flex items-center gap-2">
                    <img src="/img/marca/isotipo.png" alt="Imaginatics" class="h-9 w-auto">
                    <span class="text-sm font-bold text-gray-700 leading-tight">Gestión<br>de pagos</span>
                </div>
                <button @click="menuMovil = false" class="md:hidden p-2 rounded-lg hover:bg-gray-100 text-gray-500" title="Cerrar menú">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
                <button @click="pinned = !pinned"
                        :title="pinned ? 'Desfijar sidebar' : 'Fijar sidebar'"
                        class="hidden md:block p-2 rounded-lg hover:bg-gray-100 transition-colors text-gray-500 hover:text-gray-700"
                        :class="!abierto && 'mx-auto'">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                              :d="pinned ? 'M11 19l-7-7 7-7m8 14l-7-7 7-7' : 'M13 5l7 7-7 7M5 5l7 7-7 7'"/>
                    </svg>
                </button>
            </div>

            <!-- Navigation -->
            <nav class="flex-1 overflow-y-auto py-4 px-3 space-y-1">
                <a href="{{ route('dashboard') }}"
                   class="flex items-center gap-3 px-3 py-2.5 rounded-lg transition-all {{ request()->routeIs('dashboard') ? 'bg-blue-50 text-blue-700' : 'text-gray-700 hover:bg-gray-50' }}">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
                    </svg>
                    <span x-show="abierto"
                          x-transition:enter="transition ease-out duration-200 delay-75"
                          x-transition:enter-start="opacity-0"
                          x-transition:enter-end="opacity-100"
                          class="text-sm font-medium">Dashboard</span>
                </a>

                <a href="{{ route('clientes.index') }}"
                   class="flex items-center gap-3 px-3 py-2.5 rounded-lg transition-all {{ request()->routeIs('clientes.*') ? 'bg-blue-50 text-blue-700' : 'text-gray-700 hover:bg-gray-50' }}">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/>
                    </svg>
                    <span x-show="abierto"
                          x-transition:enter="transition ease-out duration-200 delay-75"
                          x-transition:enter-start="opacity-0"
                          x-transition:enter-end="opacity-100"
                          class="text-sm font-medium">Clientes</span>
                </a>

                <a href="{{ route('servicios.index') }}"
                   class="flex items-center gap-3 px-3 py-2.5 rounded-lg transition-all {{ request()->routeIs('servicios.*') ? 'bg-blue-50 text-blue-700' : 'text-gray-700 hover:bg-gray-50' }}">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/>
                    </svg>
                    <span x-show="abierto"
                          x-transition:enter="transition ease-out duration-200 delay-75"
                          x-transition:enter-start="opacity-0"
                          x-transition:enter-end="opacity-100"
                          class="text-sm font-medium">Servicios</span>
                </a>

                <a href="{{ route('pagos-pendientes.index') }}"
                   class="flex items-center gap-3 px-3 py-2.5 rounded-lg transition-all {{ request()->routeIs('pagos-pendientes.*') ? 'bg-blue-50 text-blue-700' : 'text-gray-700 hover:bg-gray-50' }}">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"/>
                    </svg>
                    <span x-show="abierto"
                          x-transition:enter="transition ease-out duration-200 delay-75"
                          x-transition:enter-start="opacity-0"
                          x-transition:enter-end="opacity-100"
                          class="text-sm font-medium">Pagos Pendientes</span>
                </a>

                <a href="{{ route('pagos.index') }}"
                   class="flex items-center gap-3 px-3 py-2.5 rounded-lg transition-all {{ request()->routeIs('pagos.index') ? 'bg-blue-50 text-blue-700' : 'text-gray-700 hover:bg-gray-50' }}">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                    <span x-show="abierto"
                          x-transition:enter="transition ease-out duration-200 delay-75"
                          x-transition:enter-start="opacity-0"
                          x-transition:enter-end="opacity-100"
                          class="text-sm font-medium">Gestión de Pagos</span>
                </a>

                <a href="{{ route('reportes.index') }}"
                   class="flex items-center gap-3 px-3 py-2.5 rounded-lg transition-all {{ request()->routeIs('reportes.*') ? 'bg-blue-50 text-blue-700' : 'text-gray-700 hover:bg-gray-50' }}">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                    </svg>
                    <span x-show="abierto"
                          x-transition:enter="transition ease-out duration-200 delay-75"
                          x-transition:enter-start="opacity-0"
                          x-transition:enter-end="opacity-100"
                          class="text-sm font-medium">Reportes</span>
                </a>

                <a href="{{ route('bitacora.index') }}"
                   class="flex items-center gap-3 px-3 py-2.5 rounded-lg transition-all {{ request()->routeIs('bitacora.*') ? 'bg-blue-50 text-blue-700' : 'text-gray-700 hover:bg-gray-50' }}">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 21H6a2 2 0 01-2-2V5a2 2 0 012-2h7l5 5v3M8 9h3M8 13h4m6.5 8l-1.8-1.8m.8-2.7a3 3 0 11-6 0 3 3 0 016 0z"/>
                    </svg>
                    <span x-show="abierto"
                          x-transition:enter="transition ease-out duration-200 delay-75"
                          x-transition:enter-start="opacity-0"
                          x-transition:enter-end="opacity-100"
                          class="text-sm font-medium">Bitácora</span>
                </a>

                <a href="{{ route('envios.index') }}"
                   class="flex items-center gap-3 px-3 py-2.5 rounded-lg transition-all {{ request()->routeIs('envios.*') ? 'bg-blue-50 text-blue-700' : 'text-gray-700 hover:bg-gray-50' }}">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                    </svg>
                    <span x-show="abierto"
                          x-transition:enter="transition ease-out duration-200 delay-75"
                          x-transition:enter-start="opacity-0"
                          x-transition:enter-end="opacity-100"
                          class="text-sm font-medium">Órdenes de Pago</span>
                </a>

                <a href="{{ route('comunicaciones.index') }}"
                   class="flex items-center gap-3 px-3 py-2.5 rounded-lg transition-all {{ request()->routeIs('comunicaciones.*') ? 'bg-blue-50 text-blue-700' : 'text-gray-700 hover:bg-gray-50' }}">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z"/>
                    </svg>
                    <span x-show="abierto"
                          x-transition:enter="transition ease-out duration-200 delay-75"
                          x-transition:enter-start="opacity-0"
                          x-transition:enter-end="opacity-100"
                          class="text-sm font-medium">Comunicaciones</span>
                </a>

                <a href="{{ route('historial.index') }}"
                   class="flex items-center gap-3 px-3 py-2.5 rounded-lg transition-all {{ request()->routeIs('historial.*') ? 'bg-blue-50 text-blue-700' : 'text-gray-700 hover:bg-gray-50' }}">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                    <span x-show="abierto"
                          x-transition:enter="transition ease-out duration-200 delay-75"
                          x-transition:enter-start="opacity-0"
                          x-transition:enter-end="opacity-100"
                          class="text-sm font-medium">Historial</span>
                </a>
            </nav>

            <!-- User Menu -->
            <div class="border-t border-gray-200 p-4">
                <div x-show="abierto" class="space-y-1">
                    <a href="{{ route('perfil.index') }}" title="Mi perfil"
                       class="flex items-center gap-3 p-2 -mx-1 mb-2 rounded-lg transition-colors {{ request()->routeIs('perfil.*') ? 'bg-blue-50' : 'hover:bg-gray-50' }}">
                        <div class="w-8 h-8 rounded-full bg-blue-600 flex items-center justify-center text-xs font-bold text-white shrink-0">
                            {{ Auth::user()->iniciales }}
                        </div>
                        <div class="flex-1 min-w-0">
                            <p class="text-sm font-medium text-gray-900 truncate">{{ Auth::user()->nombre }}</p>
                            <p class="text-xs text-gray-500 truncate">Mi perfil · {{ Auth::user()->celular }}</p>
                        </div>
                    </a>
                    <a href="{{ route('seguridad.index') }}"
                       class="w-full flex items-center gap-2 px-3 py-2 rounded-lg text-sm transition-colors {{ request()->routeIs('seguridad.*') ? 'bg-blue-50 text-blue-700' : 'text-gray-700 hover:bg-gray-50' }}">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M7.864 4.243A7.5 7.5 0 0119.5 10.5c0 2.92-.556 5.709-1.568 8.268M5.742 6.364A7.465 7.465 0 004.5 10.5a7.464 7.464 0 01-1.15 3.993m1.989 3.559A11.209 11.209 0 008.25 10.5a3.75 3.75 0 117.5 0c0 .527-.021 1.049-.064 1.565M12 10.5a14.94 14.94 0 01-3.6 9.75m6.633-4.596a18.666 18.666 0 01-2.485 5.33"/>
                        </svg>
                        Face ID y huella
                    </a>
                    <a href="{{ route('configuracion.index') }}"
                       class="w-full flex items-center gap-2 px-3 py-2 rounded-lg text-sm transition-colors {{ request()->routeIs('configuracion.*') ? 'bg-blue-50 text-blue-700' : 'text-gray-700 hover:bg-gray-50' }}">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/>
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                        </svg>
                        Configuración
                    </a>
                    <form method="POST" action="{{ route('auth.logout') }}">
                        @csrf
                        <button type="submit" class="w-full flex items-center gap-2 px-3 py-2 rounded-lg text-sm text-gray-700 hover:bg-gray-50 transition-colors">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
                            </svg>
                            Cerrar Sesión
                        </button>
                    </form>
                </div>
                <div x-show="!abierto" class="flex flex-col items-center gap-2">
                    <a href="{{ route('perfil.index') }}" title="Mi perfil" aria-label="Mi perfil"
                       class="w-8 h-8 rounded-full bg-blue-600 flex items-center justify-center text-xs font-bold text-white hover:ring-2 hover:ring-blue-300">
                        {{ Auth::user()->iniciales }}
                    </a>
                    <form method="POST" action="{{ route('auth.logout') }}">
                        @csrf
                        <button type="submit" class="p-2 rounded-lg text-gray-500 hover:bg-gray-100 hover:text-gray-700 transition-colors">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
                            </svg>
                        </button>
                    </form>
                </div>
            </div>
        </aside>

        <!-- Main Content -->
        <div class="flex-1 flex flex-col overflow-hidden">
            <!-- Top Bar -->
            <header class="h-16 bg-white border-b border-gray-200 px-4 md:px-6 flex items-center justify-between gap-3">
                <div class="flex items-center gap-2 min-w-0">
                    <button @click="menuMovil = true" class="md:hidden -ml-1 p-2 rounded-lg text-gray-600 hover:bg-gray-100" title="Abrir menú" aria-label="Abrir menú">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
                        </svg>
                    </button>
                    <h1 class="text-lg md:text-xl font-semibold text-gray-900 truncate">@yield('title', 'Dashboard')</h1>
                </div>
                <div class="flex items-center gap-2 md:gap-4 shrink-0">
                    @yield('actions')
                    <span class="hidden lg:inline text-sm text-gray-500">{{ now()->format('d M Y') }}</span>

                    <!-- Indicador de estado WhatsApp -->
                    <div x-data="{
                            wa: null,
                            init() {
                                this.verificar();
                                setInterval(() => this.verificar(), 60000);
                            },
                            async verificar() {
                                // Sin conexión no se puede saber el estado de WhatsApp: no se muestra nada
                                if (!navigator.onLine || window.copiaGuardada) { this.wa = null; return; }
                                try {
                                    const r = await fetch('/api/whatsapp/estado');
                                    this.wa = await r.json();
                                } catch(e) {
                                    this.wa = { conectado: false, estado: 'error_conexion' };
                                }
                            }
                         }"
                         x-init="init()">
                        <!-- Conectado -->
                        <span x-show="wa && wa.conectado"
                              title="WhatsApp conectado"
                              class="flex items-center gap-1.5 text-xs font-medium text-green-700 bg-green-50 border border-green-200 px-2.5 py-1 rounded-full">
                            <span class="w-2 h-2 rounded-full bg-green-500 animate-pulse"></span>
                            <span class="hidden sm:inline">WhatsApp</span>
                        </span>
                        <!-- Desconectado -->
                        <span x-show="wa && !wa.conectado"
                              :title="'WhatsApp desconectado (estado: ' + (wa ? wa.estado : '') + ')'"
                              class="flex items-center gap-1.5 text-xs font-medium text-red-700 bg-red-50 border border-red-200 px-2.5 py-1 rounded-full cursor-default">
                            <span class="w-2 h-2 rounded-full bg-red-500"></span>
                            <span class="hidden sm:inline">WhatsApp desconectado</span>
                        </span>
                    </div>
                </div>
            </header>

            <!-- Banner WhatsApp desconectado -->
            <div x-data="{
                    wa: null,
                    cerrado: false,
                    init() {
                        this.verificar();
                        setInterval(() => this.verificar(), 60000);
                    },
                    async verificar() {
                        if (!navigator.onLine || window.copiaGuardada) { this.wa = null; return; }
                        try {
                            const r = await fetch('/api/whatsapp/estado');
                            const data = await r.json();
                            if (data.conectado) this.cerrado = false;
                            this.wa = data;
                        } catch(e) {
                            this.wa = { conectado: false, estado: 'error_conexion' };
                        }
                    }
                 }"
                 x-init="init()"
                 x-show="wa && !wa.conectado && !cerrado"
                 x-transition:enter="transition ease-out duration-300"
                 x-transition:enter-start="opacity-0 -translate-y-2"
                 x-transition:enter-end="opacity-100 translate-y-0"
                 class="bg-red-600 text-white px-4 md:px-6 py-2.5 flex items-center justify-between text-sm">
                <div class="flex items-center gap-2">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>
                    </svg>
                    <span>
                        <strong>WhatsApp desconectado</strong> — Los envíos fallarán hasta que reconectes el QR en Evolution API.
                        <span x-text="wa ? '(estado: ' + wa.estado + ')' : ''" class="opacity-75 ml-1"></span>
                    </span>
                </div>
                <button @click="cerrado = true" class="ml-4 p-1 rounded hover:bg-red-700 transition-colors" title="Cerrar aviso">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>

            <!-- Sin conexión: se está viendo la copia guardada de la página -->
            <div x-data="{ enLinea: navigator.onLine && !window.copiaGuardada, intento: false }"
                 @online.window="if (!window.copiaGuardada) { enLinea = true; intento = false }"
                 @offline.window="enLinea = false"
                 @envio-sin-conexion.window="intento = true"
                 x-show="!enLinea" style="display: none;"
                 role="status"
                 class="px-4 md:px-6 py-2.5 text-sm border-b"
                 :class="intento ? 'bg-red-50 border-red-200 text-red-800' : 'bg-amber-50 border-amber-200 text-amber-900'">
                <div class="flex items-start gap-2">
                    <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3l18 18M8.111 8.111A9.959 9.959 0 003.05 10.5M12 12a6 6 0 00-4.243 1.757M16.24 13.757a6 6 0 00-1.47-1.07M20.95 10.5A9.96 9.96 0 0012.5 7.01M12 18h.01"/>
                    </svg>
                    <p>
                        <strong>Sin conexión.</strong>
                        Estás viendo la copia guardada del {{ now()->format('d/m/Y H:i') }}; los datos pueden no estar al día.
                        <span x-show="intento" class="font-medium">No se puede guardar nada hasta que vuelva internet.</span>
                    </p>
                </div>
            </div>

            <!-- Page Content -->
            <main class="flex-1 overflow-y-auto bg-gray-50 p-4 md:p-6">
                @if (session('success'))
                    <div x-data="{ show: true }"
                         x-show="show"
                         x-init="setTimeout(() => show = false, 3000)"
                         x-transition:enter="transition ease-out duration-300"
                         x-transition:enter-start="opacity-0 transform translate-y-2"
                         x-transition:enter-end="opacity-100 transform translate-y-0"
                         x-transition:leave="transition ease-in duration-200"
                         x-transition:leave-start="opacity-100"
                         x-transition:leave-end="opacity-0"
                         class="mb-6">
                        <div class="bg-green-50 border-l-4 border-green-500 p-4 rounded-r-lg shadow-sm">
                            <div class="flex items-center">
                                <svg class="w-5 h-5 text-green-500 mr-3" fill="currentColor" viewBox="0 0 20 20">
                                    <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
                                </svg>
                                <span class="text-sm font-medium text-green-800">{{ session('success') }}</span>
                            </div>
                        </div>
                    </div>
                @endif

                @if ($errors->any())
                    <div class="mb-6">
                        <div class="bg-red-50 border-l-4 border-red-500 p-4 rounded-r-lg shadow-sm">
                            <div class="flex items-start">
                                <svg class="w-5 h-5 text-red-500 mr-3 mt-0.5" fill="currentColor" viewBox="0 0 20 20">
                                    <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"/>
                                </svg>
                                <div>
                                    <p class="text-sm font-medium text-red-800">Se encontraron los siguientes errores:</p>
                                    <ul class="mt-2 text-sm text-red-700 list-disc list-inside">
                                        @foreach ($errors->all() as $error)
                                            <li>{{ $error }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </div>
                @endif

                @yield('content')
            </main>
        </div>
    </div>

    @stack('scripts')
    @livewireScripts
</body>
</html>
