{{--
    Archivo: vigencia.blade.php
    Módulo: resources/views/grupos
    Descripción: Permite fijar o quitar la fecha de cierre de un curso activo.
    Autor: Equipo BigBitByte
    Creado: 06/12/2026
    Modificado: 06/12/2026 · Equipo BigBitByte · Vigencia de grupos
--}}
<x-layouts.panel :titulo="__('grupos.vigencia.titulo')" :descripcion="$grupo['materia']">
    <x-tarjeta class="max-w-xl">
        <form method="POST" action="{{ route('panel.grupos.vigencia.guardar', $grupo['id']) }}" class="space-y-4">
            @csrf
            @method('PATCH')
            <h2 class="text-xl font-semibold">{{ $grupo['materia'] }}</h2>
            @include('grupos.campo-vigencia', ['ultimoDia' => $grupo['fecha_fin'] ?? null])
            <div class="flex flex-wrap justify-end gap-3">
                <x-boton variante="secundario" :href="route('panel.grupos')">{{ __('grupos.eliminacion.cancelar') }}</x-boton>
                <x-boton type="submit" accion="guardar" />
            </div>
        </form>
    </x-tarjeta>
</x-layouts.panel>
