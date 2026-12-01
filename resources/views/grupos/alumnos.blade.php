{{--
    Archivo: alumnos.blade.php
    Módulo: resources/views/grupos
    Descripción: Vista del módulo grupos de BigBitByte.
    Autor: Axel Rebollo Zeferino
    Creado: 22/11/2026
    Modificado: 22/11/2026 · Equipo BigBitByte · Integración y revisión
--}}
<x-layouts.panel titulo="Alumnos del grupo" descripcion="Consulta los alumnos inscritos.">
    <div class="space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <p class="text-sm text-secundario">{{ $grupo['materia'] }}</p>
                <h2 class="text-2xl font-bold text-primario">Alumnos del grupo</h2>
            </div>
            <div class="flex flex-wrap gap-3"><x-boton variante="secundario" :href="route('panel.pin.index')">Solicitudes de PIN</x-boton><x-boton variante="secundario" :href="route('panel.grupos')">Volver a grupos</x-boton></div>
        </div>

        @if ($alumnos->isEmpty())
            <x-tarjeta>
                <p class="text-sm text-secundario">Aún no hay alumnos inscritos en este grupo.</p>
            </x-tarjeta>
        @else
            <x-tarjeta class="overflow-x-auto">
                <table class="w-full min-w-[420px] text-left text-sm">
                    <thead class="border-b border-linea text-secundario">
                        <tr>
                            <th class="px-3 py-3 font-semibold">Alumno</th>
                            <th class="px-3 py-3 font-semibold">Registro</th>
                            <th class="px-3 py-3 font-semibold">Intentos registrados</th>
                            <th class="px-3 py-3 font-semibold">{{ __('grupos.eliminacion.acciones') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-linea">
                        @foreach ($alumnos as $alumno)
                            <tr>
                                <td class="px-3 py-4">
                                    <span class="block font-semibold text-primario">{{ $alumno['nombre'] }}</span>
                                    <span class="text-xs text-secundario">Registro #{{ $alumno['id'] }}</span>
                                </td>
                                <td class="px-3 py-4 text-secundario">{{ \Illuminate\Support\Carbon::parse($alumno['fecha_union'])->format('d/m/Y') }}</td>
                                <td class="px-3 py-4 text-secundario">{{ $alumno['intentos_en_grupo'] }}</td>
                                <td class="px-3 py-4"><div class="flex flex-wrap gap-2"><x-boton variante="secundario" :href="route('panel.pin.create', ['grupo' => $grupo['id'], 'alumno' => $alumno['id']])" aria-label="Recuperar acceso de {{ $alumno['nombre'] }}">Recuperar acceso</x-boton><x-boton variante="peligro" icono="trash" :href="route('panel.grupos.alumnos.confirmar-eliminacion', ['grupo' => $grupo['id'], 'alumno' => $alumno['id']])" aria-label="{{ __('grupos.eliminacion.eliminar_nombre', ['nombre' => $alumno['nombre']]) }}">{{ __('grupos.eliminacion.eliminar_alumno') }}</x-boton></div></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </x-tarjeta>
        @endif
    </div>
</x-layouts.panel>
