{{--
    Archivo: invitado.blade.php
    Módulo: resources/views/components/layouts
    Descripción: Diseño de las pantallas sin sesión: logotipo de 96 px centrado sobre un bloque
                 de color primario (Manual COD-WEB, secciones 6.14 y 6.16).
    Autor: Leonardo Ballestero López
    Creado: 27/10/2026
    Modificado: 27/10/2026 · Leonardo Ballestero López · Logotipo sobre bloque primario con margen de 48 px
--}}
@props(['titulo', 'compacto' => false, 'subtitulo' => null])
<x-layouts.base :titulo="$titulo">
    <a href="#contenido" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:inline-flex focus:min-h-11 focus:items-center focus:rounded-lg focus:border focus:border-primario focus:bg-white focus:px-4 focus:font-semibold focus:text-primario focus:underline">
        {{ __('panel.saltar_al_contenido') }}
    </a>

    <div @class(['tp-shell' => $compacto]) @if($compacto) data-guest-theme @endif>
    <main id="contenido" tabindex="-1" class="mx-auto flex min-h-screen w-full max-w-md flex-col justify-center gap-6 p-6 focus:outline-hidden {{ $compacto ? 'tp-guest-workspace' : '' }}">
        <x-alertas-sesion />

        @if ($compacto)
            <a href="{{ route('acceso') }}" class="tp-guest-brand"><x-logo :alto="48" /><span>BigBitByte.</span></a>
            <div class="tp-guest-heading">
                @if ($subtitulo === null)<p class="tp-section-label">{{ __('registro.encabezado') }}</p>@endif
                <h1>{{ $titulo }}</h1>
                <p>{{ $subtitulo ?? __('registro.subtitulo') }}</p>
            </div>
        @else
        {{-- Margen libre del logotipo: la mitad de su alto, 48 px a 96 px (p-12). --}}
        <div class="mx-auto flex h-48 w-48 items-center justify-center rounded-xl bg-primario p-12">
            <x-logo :alto="96" />
        </div>

        <h1 class="text-center text-2xl font-semibold text-primario">{{ $titulo }}</h1>

        @endif

        {{ $slot }}
    </main>
    </div>
</x-layouts.base>
