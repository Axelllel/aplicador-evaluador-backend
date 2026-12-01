{{--
    Archivo: recuperaciones-pin.blade.php
    Módulo: resources/views/grupos
    Descripción: Selección del alumno para la recuperación directa del PIN por su docente.
    Autor: Axel Rebollo Zeferino
    Creado: 01/12/2026
    Modificado: 01/12/2026 · Axel Rebollo Zeferino · Recuperación por nombre
--}}
<x-layouts.panel titulo="Recuperación de PIN" descripcion="Selecciona al alumno y confirma su nombre para generar un nuevo PIN.">
    <div class="space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="max-w-2xl text-sm text-secundario">Puedes restablecer el PIN de los alumnos inscritos en tus grupos. El nuevo código se muestra una sola vez para entregárselo al alumno.</p>
            <x-boton variante="secundario" :href="route('panel.grupos')">Volver a grupos</x-boton>
        </div>
        @if ($grupos->isEmpty())
            <x-tarjeta><p class="text-sm text-secundario">Todavía no tienes grupos. Crea uno y espera a que tus alumnos se inscriban.</p></x-tarjeta>
        @else
            <x-tarjeta>
                <form method="GET" action="{{ route('panel.pin.index') }}" class="flex flex-wrap items-end gap-3">
                    <div class="min-w-0 flex-1">
                        <label for="grupo-pin" class="mb-2 block text-sm font-semibold text-primario">Grupo</label>
                        <select id="grupo-pin" name="grupo" class="h-11 w-full rounded-lg border border-linea bg-superficie px-3 text-primario">
                            @foreach ($grupos as $item)
                                <option value="{{ $item['id'] }}" @selected($grupo['id'] === $item['id'])>{{ $item['materia'] }} · #{{ $item['id'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <x-boton type="submit" variante="secundario">Ver alumnos</x-boton>
                </form>
            </x-tarjeta>
            <x-tarjeta class="overflow-x-auto">
                @if ($alumnos->isEmpty())
                    <p class="text-sm text-secundario">No hay alumnos inscritos en este grupo.</p>
                @else
                    <table class="w-full text-left text-sm">
                        <thead><tr class="border-b border-linea text-secundario"><th class="px-3 py-3">Alumno</th><th class="px-3 py-3">Registro</th><th class="px-3 py-3">Acción</th></tr></thead>
                        <tbody class="divide-y divide-linea">
                            @foreach ($alumnos as $alumno)
                                <tr>
                                    <td class="px-3 py-4 font-semibold text-primario">{{ $alumno['nombre'] }}</td>
                                    <td class="px-3 py-4 text-secundario">#{{ $alumno['id'] }}</td>
                                    <td class="px-3 py-4"><x-boton variante="secundario" :href="route('panel.pin.create', ['grupo' => $grupo['id'], 'alumno' => $alumno['id']])" aria-label="Recuperar PIN de {{ $alumno['nombre'] }}">Recuperar PIN</x-boton></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </x-tarjeta>
        @endif
    </div>
</x-layouts.panel>
