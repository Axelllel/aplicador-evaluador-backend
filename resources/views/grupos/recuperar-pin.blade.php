{{--
    Archivo: recuperar-pin.blade.php
    Módulo: resources/views/grupos
    Descripción: Confirmación del nombre para restablecer directamente el PIN desde el docente.
    Autor: Axel Rebollo Zeferino
    Creado: 01/12/2026
    Modificado: 01/12/2026 · Axel Rebollo Zeferino · Recuperación por nombre
--}}
<x-layouts.panel titulo="Recuperar PIN del alumno" descripcion="Confirma el alumno y genera su nuevo acceso.">
    <div class="mx-auto max-w-2xl space-y-6">
        <x-boton variante="secundario" :href="route('panel.grupos.alumnos', $grupo['id'])">Volver a alumnos</x-boton>
        <x-tarjeta class="space-y-5">
            <div>
                <p class="text-sm text-secundario">{{ $grupo['materia'] }} · Registro #{{ $alumno['id'] }}</p>
                <h2 class="text-2xl font-bold text-primario">{{ $alumno['nombre'] }}</h2>
            </div>
            <p class="text-sm text-secundario">Escribe el nombre completo con el que se registró el alumno. Si coincide, se generará un nuevo PIN para entregárselo de forma privada.</p>
            <p class="text-sm text-secundario">El PIN anterior y sus sesiones dejarán de funcionar en todos sus grupos. Sus respuestas y calificaciones se conservarán.</p>
            <form method="POST" action="{{ route('panel.pin.store', ['grupo' => $grupo['id'], 'alumno' => $alumno['id']]) }}" class="space-y-5" data-submit-message="Generando PIN…">
                @csrf
                <x-campo-texto nombre="nombre_confirmacion" etiqueta="Confirma el nombre completo del alumno"
                    ayuda="Debe coincidir con el nombre registrado; se ignoran mayúsculas y espacios adicionales."
                    autocomplete="off" minlength="2" maxlength="150" required />
                <x-boton type="submit">Generar nuevo PIN</x-boton>
            </form>
        </x-tarjeta>
    </div>
</x-layouts.panel>
