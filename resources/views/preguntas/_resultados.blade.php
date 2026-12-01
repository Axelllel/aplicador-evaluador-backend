{{--
    Archivo: _resultados.blade.php
    Módulo: resources/views/preguntas
    Descripción: Resultados paginados del banco compartido para búsqueda dinámica y navegación sin JavaScript.
    Autor: Axel Rebollo Zeferino
    Creado: 30/11/2026
    Modificado: 30/11/2026 · Axel Rebollo Zeferino · Extracción de la lista existente para actualización parcial
--}}
@php($tipos = (array) __('preguntas.tipos'))
        @if ($preguntas->total() === 0)
            <x-tarjeta class="tp-empty-state"><span class="tp-empty-icon"><x-icon name="magnifying-glass" /></span><h3>{{ $busqueda !== '' || $tipoFiltrado !== null ? __('workspace.bank.no_matches') : __('workspace.bank.empty_title') }}</h3><p>{{ __('workspace.bank.empty_hint') }}</p><a class="tp-text-link" href="#nueva-pregunta" data-open-editor>{{ __('preguntas.nueva.encabezado') }}</a></x-tarjeta>
        @else
            <div class="tp-question-grid">
                @foreach ($preguntas as $pregunta)
                    <article class="tp-question-card">
                        <div class="tp-question-meta"><span class="tp-type-label"><x-icon name="document-text" />{{ $tipos[$pregunta['tipo']] ?? $pregunta['tipo'] }}</span><span class="tp-question-id">#{{ $pregunta['id'] }}</span></div>
                        <h3>{{ $pregunta['enunciado'] }}</h3>
                        <div class="tp-question-footer"><span>{{ is_array($pregunta['opciones']) ? trans_choice('workspace.bank.options_count', count($pregunta['opciones']), ['count' => count($pregunta['opciones'])]) : __('workspace.bank.reference_answer') }}@if (! empty($pregunta['lenguaje'])) · {{ $pregunta['lenguaje'] }}@endif</span>
                            <details class="tp-question-detail"><summary>{{ __('workspace.bank.view') }}</summary><div class="tp-question-answer">
                                @if (is_array($pregunta['opciones']))<ul>@foreach ($pregunta['opciones'] as $opcion)<li>{{ is_array($opcion) ? ($opcion['izquierda'] ?? '').' → '.($opcion['derecha'] ?? '') : $opcion }}</li>@endforeach</ul>@endif
                                <p class="tp-detail-label">{{ __('preguntas.nueva.respuesta_modelo') }}</p><p class="tp-reference-answer">{{ $pregunta['respuesta_modelo'] ?? __('workspace.bank.no_reference') }}</p>
                            </div></details>
                        </div>
                        <div class="tp-row-actions">
                            @if (($pregunta['propia'] ?? true) === false)
                                <x-insignia tono="neutro">Compartida · solo consulta</x-insignia>
                            @elseif (($pregunta['en_uso'] ?? false) === true)
                                <x-insignia tono="neutro">{{ __('preguntas.editar.en_uso') }}</x-insignia>
                            @else
                                <x-accion-tabla accion="editar" :href="route('panel.banco-de-preguntas.editar', ['pregunta' => $pregunta['id']])" :contexto="'#'.$pregunta['id']" />
                                <x-accion-tabla accion="eliminar" :contexto="'#'.$pregunta['id']" data-modal-abrir="confirmar-eliminar-pregunta-{{ $pregunta['id'] }}" />
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
            {{ $preguntas->links('pagination.panel') }}
            @foreach ($preguntas as $pregunta)
                @unless (($pregunta['en_uso'] ?? false) === true || ($pregunta['propia'] ?? true) === false)
                    <x-confirmar
                        :id="'confirmar-eliminar-pregunta-'.$pregunta['id']"
                        :titulo="__('preguntas.confirmar_eliminar.titulo')"
                        :mensaje="__('preguntas.confirmar_eliminar.mensaje', ['id' => $pregunta['id']])"
                        :destino="route('panel.banco-de-preguntas.eliminar', ['pregunta' => $pregunta['id']])"
                        metodo="DELETE"
                        accion="eliminar"
                        :peligro="true"
                    />
                @endunless
            @endforeach
        @endif
