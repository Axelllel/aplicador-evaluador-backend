{{--
    Archivo: evaluaciones.blade.php
    Módulo: resources/views/grupos
    Descripción: Configuración de pesos y consulta de calificaciones ponderadas.
    Autor: Equipo BigBitByte
    Creado: 07/12/2026
    Modificado: 07/12/2026 · Equipo BigBitByte · Versión inicial
--}}
<x-layouts.panel titulo="Evaluación del grupo" :descripcion="$grupo['materia']">
    <div class="space-y-6">
        <div class="flex flex-wrap gap-3">
            <x-boton variante="secundario" :href="route('panel.grupos')">Volver a grupos</x-boton>
            <x-boton variante="secundario" :href="route('panel.grupos.alumnos', $grupo['id'])">Ver alumnos</x-boton>
        </div>

        @if ($errors->any())
            <x-alerta tipo="error">{{ $errors->first() }}</x-alerta>
        @endif

        <x-tarjeta>
            <details @if ($detalle === null || $errors->has('rubros') || old('nombre')) open @endif>
                <summary class="cursor-pointer font-semibold text-primario">{{ $detalle === null ? 'Configura la escala de evaluación' : 'Agregar otra evaluación' }}</summary>
                <form method="POST" action="{{ route('panel.grupos.evaluaciones.store', $grupo['id']) }}"
                    class="mt-4 max-w-2xl space-y-4" data-evaluation-form>
                    @csrf
                    <x-campo-texto nombre="nombre" etiqueta="Nombre de la evaluación" maxlength="100" placeholder="Ej. Calificación final del curso" required />
                    <fieldset class="space-y-3">
                        <legend class="text-sm font-semibold text-primario">Rubros de evaluación</legend>
                        <p class="text-sm text-texto-suave">Los porcentajes deben sumar 100 %.</p>
                        @php
                            $rubrosAnteriores = array_values(array_filter((array) old('rubros', []), 'is_array'));
                        @endphp
                        <div data-rubric-rows class="space-y-3">
                            @foreach ($rubrosAnteriores ?: [[]] as $indice => $rubro)
                                <div data-rubric-row class="grid gap-2 sm:grid-cols-[1fr_9rem_auto] sm:items-end">
                                    <label class="space-y-1 text-sm text-texto-suave">
                                        <span>Rubro</span>
                                        <input name="rubros[{{ $indice }}][tipo]" value="{{ is_scalar($rubro['tipo'] ?? null) ? $rubro['tipo'] : '' }}" required maxlength="50"
                                            placeholder="Ej. Exámenes" class="h-11 bg-superficie focus:outline-hidden focus:ring-2 focus:ring-acento w-full rounded-lg border border-borde px-3 text-primario">
                                    </label>
                                    <label class="space-y-1 text-sm text-texto-suave">
                                        <span>Porcentaje</span>
                                        <input name="rubros[{{ $indice }}][porcentaje]" value="{{ is_scalar($rubro['porcentaje'] ?? null) ? $rubro['porcentaje'] : '' }}" required type="number"
                                            min="0.01" max="100" step="0.01" data-rubric-weight class="h-11 bg-superficie focus:outline-hidden focus:ring-2 focus:ring-acento w-full rounded-lg border border-borde px-3 text-primario">
                                    </label>
                                    <x-boton type="button" variante="secundario" data-remove-rubric>Quitar rubro</x-boton>
                                </div>
                            @endforeach
                        </div>
                        <div class="flex flex-wrap items-center gap-3">
                            <x-boton type="button" variante="secundario" data-add-rubric>Agregar rubro</x-boton>
                            <output data-rubric-total aria-live="polite" class="text-sm text-primario"></output>
                        </div>
                    </fieldset>
                    <x-boton type="submit">Guardar evaluación</x-boton>
                </form>
            </details>
        </x-tarjeta>

        @if ($detalle !== null)
            @if (count($evaluaciones) > 1)
                <nav aria-label="Evaluaciones del grupo" class="flex flex-wrap gap-2">
                    @foreach ($evaluaciones as $evaluacion)
                        <x-boton :variante="$evaluacion['id'] === $detalle['evaluacion']['id'] ? 'principal' : 'secundario'"
                            :href="route('panel.grupos.evaluaciones', ['grupo' => $grupo['id'], 'evaluacion' => $evaluacion['id']])">
                            {{ $evaluacion['nombre'] }}
                        </x-boton>
                    @endforeach
                </nav>
            @endif
            <section aria-labelledby="titulo-notas" class="space-y-3">
                <h2 id="titulo-notas" class="text-xl font-semibold text-primario">{{ $detalle['evaluacion']['nombre'] }}</h2>
                <p class="text-sm text-texto-suave">Captura cada nota de 0 a 100. La calificación ponderada aparece cuando todos los rubros tienen nota.</p>
                @forelse ($detalle['alumnos'] as $alumno)
                    <x-tarjeta>
                        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                            <h3 class="font-semibold text-primario">{{ $alumno['nombre'] }}</h3>
                            <x-insignia :tono="$alumno['total'] === null ? 'neutro' : 'exito'">
                                {{ $alumno['total'] === null ? 'Pendiente' : number_format($alumno['total'], 2).'/100' }}
                            </x-insignia>
                        </div>
                        <form method="POST" action="{{ route('panel.grupos.evaluaciones.notas', [$grupo['id'], $detalle['evaluacion']['id'], $alumno['id']]) }}" class="space-y-3">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="alumno_formulario" value="{{ $alumno['id'] }}">
                            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                                @foreach ($detalle['rubros'] as $rubro)
                                    <label class="space-y-1 text-sm text-texto-suave">
                                        <span>{{ $rubro['tipo'] }} · {{ $rubro['porcentaje'] }} %</span>
                                        <input class="h-11 bg-superficie focus:outline-hidden focus:ring-2 focus:ring-acento w-full rounded-lg border border-borde px-3 text-primario"
                                            type="number" min="0" max="100" step="0.01" name="notas[{{ $rubro['id'] }}]"
                                            value="{{ (string) old('alumno_formulario') === (string) $alumno['id'] ? old('notas.'.$rubro['id']) : ($alumno['notas'][$rubro['id']] ?? '') }}">
                                    </label>
                                @endforeach
                            </div>
                            <x-boton type="submit" variante="secundario">Guardar notas</x-boton>
                        </form>
                    </x-tarjeta>
                @empty
                    <x-tarjeta><p class="text-texto-suave">Aún no hay alumnos inscritos en este grupo.</p></x-tarjeta>
                @endforelse
            </section>
        @endif
    </div>
</x-layouts.panel>
