{{--
    Archivo: recuperar-pin.blade.php
    Módulo: resources/views/grupos
    Descripción: Verificación presencial del alumno y solicitud de recuperación.
    Autor: Axel Rebollo Zeferino
    Creado: 01/12/2026
    Modificado: 01/12/2026 · Axel Rebollo Zeferino · Recuperación controlada
--}}
<x-layouts.panel titulo="Recuperar acceso del alumno" descripcion="Conserva su perfil, grupos y resultados.">
    <div class="mx-auto max-w-2xl space-y-6">
        <x-boton variante="secundario" :href="route('panel.grupos.alumnos', $grupo['id'])">Volver a alumnos</x-boton>
        <x-tarjeta class="space-y-5">
            <div>
                <p class="text-sm text-secundario">{{ $grupo['materia'] }} · Registro #{{ $alumno['id'] }}</p>
                <h2 class="text-2xl font-bold text-primario">{{ $alumno['nombre'] }}</h2>
            </div>
            <p class="text-sm text-secundario">Comprueba presencialmente que la persona es este alumno antes de solicitar la recuperación. El nombre por sí solo no comprueba su identidad.</p>
            <p class="text-sm text-secundario">Una persona autorizadora distinta aprobará el caso y entregará el nuevo PIN al alumno presencialmente. El PIN anterior dejará de funcionar en todos sus grupos; se conservarán sus respuestas y calificaciones.</p>
            <form method="POST" action="{{ route('panel.pin.store', ['grupo' => $grupo['id'], 'alumno' => $alumno['id']]) }}" class="space-y-5">
                @csrf
                <div>
                    <label for="motivo" class="block text-sm font-semibold text-primario">Motivo de recuperación</label>
                    <textarea id="motivo" name="motivo" minlength="10" maxlength="1000" required rows="3" class="mt-2 w-full rounded-lg border border-linea bg-superficie p-3 text-primario" aria-describedby="motivo-ayuda">{{ old('motivo') }}</textarea>
                    <p id="motivo-ayuda" class="mt-1 text-sm text-secundario">Describe el caso sin incluir documentos, datos sensibles ni el PIN anterior.</p>
                    @error('motivo')<p role="alert" class="mt-1 text-sm text-error">{{ $message }}</p>@enderror
                </div>
                <label class="flex items-start gap-3 text-sm text-primario">
                    <input type="checkbox" name="identidad_verificada" value="1" required @checked(old('identidad_verificada')) class="mt-1">
                    He verificado presencialmente la identidad del alumno de este grupo.
                </label>
                @error('identidad_verificada')<p role="alert" class="text-sm text-error">{{ $message }}</p>@enderror
                <x-boton type="submit">Solicitar recuperación</x-boton>
            </form>
        </x-tarjeta>
    </div>
</x-layouts.panel>
