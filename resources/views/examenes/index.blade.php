{{--
    Archivo: index.blade.php
    Módulo: resources/views/examenes
    Descripción: Página de exámenes: tabla de exámenes reales (15 filas por página, con publicar y abrir apartados)
                 y formulario de nuevo examen (grupo, nombre, fechas, orden, escala, plataforma y resultado visible)
                 (Manual COD-WEB, secciones 6.16 y 6.17).
    Autor: Leonardo Ballestero López
    Creado: 06/11/2026
    Modificado: 19/11/2026 · Axel Rebollo Zeferino · Mejora de espacios de trabajo y editor estructurado
--}}
<x-layouts.panel :titulo="__('examenes.titulo')" :descripcion="__('examenes.descripcion')">
    <div class="tp-workspace-toolbar"><div class="tp-context"><span class="tp-context-icon"><x-icon name="document-text" /></span><span>{{ __('workspace.exams.context') }}</span></div>@if ($gruposActivos === [])<x-boton disabled icono="plus">{{ __('examenes.nuevo.encabezado') }}</x-boton>@else<x-boton href="#nuevo-examen" icono="plus">{{ __('examenes.nuevo.encabezado') }}</x-boton>@endif</div>
    @if ($gruposActivos === [])
        <section role="alert" aria-labelledby="sin-grupo-titulo" data-no-group-notice class="tp-prerequisite">
            <span class="tp-context-icon"><x-icon name="user-group" /></span>
            <div><h2 id="sin-grupo-titulo">Primero crea un grupo</h2><p>{{ __('examenes.nuevo.sin_grupos') }} Asigna el grupo a tus estudiantes antes de preparar su evaluación.</p></div>
            <x-boton :href="route('panel.grupos').'#titulo-nuevo-grupo'" icono="plus">Crear mi primer grupo</x-boton>
        </section>
    @endif
    <nav class="tp-workflow" aria-label="{{ __('workspace.exams.workflow') }}"><span class="is-current"><b>1</b>{{ __('workspace.exams.step_one') }}</span><span><b>2</b>{{ __('workspace.exams.step_two') }}</span><span><b>3</b>{{ __('workspace.exams.step_three') }}</span></nav>
    <section id="nuevo-examen" aria-labelledby="titulo-nuevo-examen" class="space-y-4">
        <h2 id="titulo-nuevo-examen" class="text-xl font-semibold text-primario">{{ __('examenes.nuevo.encabezado') }}</h2>

        @if ($gruposActivos === [])
            <x-tarjeta class="space-y-3">
                <p>{{ __('examenes.nuevo.sin_grupos') }}</p>
                <x-boton variante="secundario" icono="user-group" :href="route('panel.grupos')">{{ __('examenes.nuevo.ir_a_grupos') }}</x-boton>
            </x-tarjeta>
        @else
            <x-tarjeta class="tp-exam-composer">
                <form method="POST" action="{{ route('panel.examenes.store') }}" class="tp-exam-form space-y-6" data-ai-exam-form data-submit-message="{{ __('examenes.nuevo.creando') }}">
                    @csrf

                    @if ($errors->any() || session('alta_fallida'))
                        <div role="alert" tabindex="-1" data-error-summary class="rounded-lg border border-error bg-error/10 p-3 text-sm text-error">
                            <p class="font-semibold">{{ __('examenes.errores.resumen') }}</p>
                            <ul class="mt-1 list-disc pl-5">
                                @foreach ($errors->all() as $mensajeDeError)
                                    <li>{{ $mensajeDeError }}</li>
                                @endforeach
                                @if (session('alta_fallida') && session('error')) <li>{{ session('error') }}</li> @endif
                                @if (session('alta_fallida') && session('aviso')) <li>{{ session('aviso') }}</li> @endif
                            </ul>
                        </div>
                    @endif

                    <fieldset class="space-y-3">
                        <legend class="font-semibold text-primario">¿Cómo quieres preparar el examen?</legend>
                        <div class="tp-ai-mode-grid">
                            <label class="tp-ai-mode"><input type="radio" name="modo" value="ia" @checked(old('modo', 'ia') === 'ia')><span><strong>Generar con IA</strong><small>Describe el contenido; la IA prepara las preguntas y sus respuestas de referencia.</small></span><x-insignia tono="neutro">Recomendado</x-insignia></label>
                            <label class="tp-ai-mode"><input type="radio" name="modo" value="manual" @checked(old('modo', 'ia') === 'manual')><span><strong>Seleccionar del banco</strong><small>Arma el examen con preguntas compartidas o creadas por ti.</small></span></label>
                        </div>
                    </fieldset>
                    <div class="tp-form-section"><span class="tp-step-number">01</span><div><h3>{{ __('workspace.exams.identify') }}</h3><p>{{ __('workspace.exams.identify_hint') }}</p></div></div>
                    <div class="grid gap-5 md:grid-cols-2">
                    <x-campo-seleccion
                        nombre="grupo_id"
                        :etiqueta="__('examenes.nuevo.grupo')"
                        :vacio="__('examenes.nuevo.grupo_vacio')"
                        :opciones="$gruposActivos"
                    />

                    <x-campo-texto
                        nombre="nombre"
                        :etiqueta="__('examenes.nuevo.nombre')"
                        maxlength="30"
                        :ayuda="__('examenes.nuevo.ayuda_nombre')"
                    />

                    </div>
                    <fieldset data-ai-exam-fields class="space-y-5" @if(old('modo', 'ia') === 'manual') hidden disabled @endif>
                        <legend class="font-semibold text-primario">Dile a la IA qué necesitas</legend>
                        <div class="grid gap-5 md:grid-cols-2">
                            <x-campo-texto nombre="tema" etiqueta="Tema del examen" maxlength="200" minlength="3" required placeholder="Ej. Segunda Guerra Mundial" />
                            <x-campo-seleccion nombre="nivel" etiqueta="Dificultad" :opciones="['basico' => 'Básico', 'intermedio' => 'Intermedio', 'avanzado' => 'Avanzado']" por-defecto="intermedio" />
                        </div>
                        <x-campo-area nombre="instrucciones" etiqueta="Indicaciones y contenido a cubrir" :filas="3" maxlength="6000" placeholder="Subtemas, nivel escolar, competencias o lenguaje de programación. No incluyas datos personales de estudiantes." />
                        <div>
                            <h3 class="text-sm font-semibold text-primario">Cantidad de preguntas por tipo</h3>
                            <p class="text-xs text-texto-suave">Coloca 0 en los tipos que no necesitas. Máximo 200 en total, sujeto al límite de tu plan.</p>
                            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4 mt-3">
                                @foreach (__('preguntas.tipos') as $tipo => $etiqueta)
                                    <x-campo-texto :nombre="'composicion['.$tipo.']'" :id="'cantidad-'.$tipo" :etiqueta="$etiqueta" tipo="number" min="0" max="200" step="1" required data-ai-count :valor="old('composicion.'.$tipo, $tipo === 'opcion_multiple' ? 5 : 0)" :error="$errors->first('composicion.'.$tipo)" />
                                @endforeach
                            </div>
                            @error('composicion')<p role="alert" class="text-sm text-error">{{ $message }}</p>@enderror
                        </div>
                        <div class="grid gap-5 md:grid-cols-2">
                            <x-campo-texto nombre="tiempo_segundos" etiqueta="Tiempo por pregunta (segundos)" tipo="number" min="1" max="7200" step="1" required :valor="old('tiempo_segundos', 60)" ayuda="Podrás ajustar el tiempo y la ponderación al revisar el borrador." />
                            <p class="self-center text-sm text-texto-suave" data-ai-exam-total aria-live="polite">La ponderación se distribuirá para sumar 100 %.</p>
                        </div>
                    </fieldset>
                    <div class="tp-form-section"><span class="tp-step-number">02</span><div><h3>{{ __('workspace.exams.schedule') }}</h3><p>{{ __('workspace.exams.schedule_hint') }}</p></div></div>
                    <div class="grid gap-5 md:grid-cols-2">
                        <x-campo-texto
                            nombre="fecha_apertura"
                            tipo="datetime-local"
                            data-selector-fecha="apertura"
                            :etiqueta="__('examenes.nuevo.fecha_apertura')"
                            :ayuda="__('examenes.nuevo.ayuda_fechas')"
                        />

                        <x-campo-texto
                            nombre="fecha_cierre"
                            tipo="datetime-local"
                            data-selector-fecha="cierre"
                            :etiqueta="__('examenes.nuevo.fecha_cierre')"
                        />
                    </div>

                    <details class="tp-settings" @if($errors->any()) open @endif><summary><span><strong>{{ __('workspace.exams.settings') }}</strong><small>{{ __('workspace.exams.settings_hint') }}</small></span><x-icon name="chevron-down" /></summary>
                    <div class="grid gap-5 md:grid-cols-2">
                        <x-campo-seleccion
                            nombre="orden"
                            :etiqueta="__('examenes.nuevo.orden')"
                            :opciones="__('examenes.opciones.orden')"
                            por-defecto="aleatorio"
                        />

                        <x-campo-seleccion
                            nombre="escala"
                            :etiqueta="__('examenes.nuevo.escala')"
                            :opciones="__('examenes.opciones.escala')"
                            por-defecto="0-10"
                        />

                        <x-campo-seleccion
                            nombre="plataforma_permitida"
                            :etiqueta="__('examenes.nuevo.plataforma')"
                            :opciones="__('examenes.opciones.plataforma')"
                            por-defecto="ambas"
                        />

                        <x-campo-seleccion
                            nombre="resultado_visible"
                            :etiqueta="__('examenes.nuevo.resultado_visible')"
                            :opciones="__('examenes.opciones.resultado_visible')"
                            por-defecto="oculto"
                        />
                    </div>

                    </details>
                    <div class="tp-form-actions"><p><x-icon name="information-circle" />{{ __('workspace.exams.draft_hint') }}</p>
                        <x-boton type="submit" icono="plus" ancho="movil"><span data-ai-exam-submit>{{ old('modo', 'ia') === 'manual' ? __('workspace.exams.create') : 'Generar examen con IA' }}</span></x-boton>
                    </div>
                </form>
            </x-tarjeta>
        @endif
    </section>
    <section aria-labelledby="titulo-lista-de-examenes" class="space-y-4">
        <h2 id="titulo-lista-de-examenes" class="text-xl font-semibold text-primario">{{ __('panel.tabla_examenes.titulo') }}</h2>

        @if ($examenes->total() === 0)
            <x-tarjeta>
                <p>{{ __('panel.inicio.sin_examenes') }}</p>
            </x-tarjeta>
        @else
            <x-examenes.tabla :examenes="$examenes" />
        @endif
    </section>

</x-layouts.panel>
