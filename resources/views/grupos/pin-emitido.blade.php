{{--
    Archivo: pin-emitido.blade.php
    Módulo: resources/views/grupos
    Descripción: Entrega única del PIN renovado sin almacenamiento en sesión ni caché.
    Autor: Axel Rebollo Zeferino
    Creado: 01/12/2026
    Modificado: 01/12/2026 · Axel Rebollo Zeferino · Recuperación controlada
--}}
<x-layouts.panel titulo="PIN renovado" descripcion="Entrega presencial al alumno.">
    <div class="mx-auto max-w-xl">
        <x-tarjeta class="space-y-5 text-center">
            <h2 class="text-2xl font-bold text-primario">Nuevo acceso · Alumno #{{ $alumnoId }}</h2>
            <p class="text-sm text-secundario">Entrega este PIN al alumno de forma privada. Es válido para todos sus grupos y solo se muestra en esta respuesta.</p>
            <p class="rounded-xl border border-linea p-6 font-mono text-4xl font-bold tracking-widest text-primario" aria-label="Nuevo PIN">{{ $codigo }}</p>
            <p class="text-sm text-secundario">Su PIN anterior y sus sesiones fueron revocados. Sus grupos, respuestas y calificaciones se conservan.</p>
            <x-boton :href="isset($grupoId) ? route('panel.grupos.alumnos', $grupoId) : route('panel.pin.index')">Terminar entrega</x-boton>
        </x-tarjeta>
    </div>
</x-layouts.panel>
