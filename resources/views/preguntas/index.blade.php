{{--
    Archivo: index.blade.php
    Módulo: resources/views/preguntas
    Descripción: Banco de preguntas: formulario de alta de los cuatro tipos (opción múltiple, relación de columnas,
                 abierta y programación) y tabla de preguntas con 15 filas por página y filtro por tipo
                 (Manual COD-WEB, secciones 6.16 y 6.17).
    Autor: Leonardo Ballestero López
    Creado: 06/11/2026
    Modificado: 19/11/2026 · Axel Rebollo Zeferino · Mejora de espacios de trabajo y editor estructurado
--}}
@php
    $tipos = (array) __('preguntas.tipos');
    $editorAbierto = $errors->any() || old('enunciado') !== null;
@endphp
<x-layouts.panel :titulo="__('preguntas.titulo')" :descripcion="__('preguntas.descripcion')">
    <div class="tp-workspace-toolbar">
        <div class="tp-context"><span class="tp-context-icon"><x-icon name="question-mark-circle" /></span><span>{{ __('workspace.bank.context') }}</span></div>
        <div class="flex flex-wrap gap-3"><x-boton icono="question-mark-circle" href="#generar-con-ia" data-open-ai>{{ __('ia.titulo') }}</x-boton><x-boton variante="secundario" icono="plus" href="#nueva-pregunta" data-open-editor>{{ __('preguntas.nueva.encabezado') }}</x-boton></div>
    </div>
    <p class="text-sm text-texto-suave">Banco compartido: consulta y utiliza las preguntas de todos los docentes. Solo puedes editar tus propias preguntas que aún no estén en uso.</p>
    <section aria-label="{{ __('workspace.bank.summary') }}" class="tp-metrics">
        <x-tarjeta class="tp-metric"><span class="tp-metric-icon"><x-icon name="clipboard-document" /></span><div><p>{{ __('workspace.bank.total') }}</p><strong data-question-count>{{ $preguntas->total() }}</strong><span>{{ __('workspace.bank.current_view') }}</span></div></x-tarjeta>
        <x-tarjeta class="tp-metric"><span class="tp-metric-icon"><x-icon name="squares-2x2" /></span><div><p>{{ __('workspace.bank.formats') }}</p><strong>4</strong><span>{{ __('workspace.bank.formats_hint') }}</span></div></x-tarjeta>
        <x-tarjeta class="tp-metric tp-metric-note"><span class="tp-metric-icon"><x-icon name="check-circle" /></span><div><p>{{ __('workspace.bank.reusable') }}</p><span>{{ __('workspace.bank.reusable_hint') }}</span></div></x-tarjeta>
    </section>
    @include('preguntas.ia')
    <section aria-labelledby="titulo-lista-de-preguntas" class="tp-library" data-question-bank>
        <div class="tp-section-heading"><div><p class="tp-section-label">{{ __('workspace.bank.library') }}</p><h2 id="titulo-lista-de-preguntas">{{ __('preguntas.tabla.titulo') }}</h2><p>{{ __('workspace.bank.list_hint') }}</p></div><span class="tp-count" data-question-count>{{ $preguntas->total() }}</span></div>
        <form method="GET" action="{{ route('panel.banco-de-preguntas') }}" class="tp-filterbar" role="search" aria-label="{{ __('workspace.bank.topic_filters') }}" data-question-search data-loading="{{ __('workspace.bank.searching') }}" data-error="{{ __('workspace.bank.search_error') }}">
            <div class="tp-search">
                <x-campo-texto nombre="q" id="buscar-preguntas" :etiqueta="__('workspace.bank.search')" :valor="$busqueda" :placeholder="__('workspace.bank.search_hint')" list="temas-del-banco" maxlength="150" autocomplete="off" aria-controls="resultados-preguntas" />
                <datalist id="temas-del-banco">
                    @foreach ($temasSugeridos as $tema)
                        <option value="{{ $tema }}"></option>
                    @endforeach
                </datalist>
            </div>
            <x-campo-seleccion nombre="tipo" id="filtro-tipo" :etiqueta="__('preguntas.filtro.etiqueta')" :vacio="__('preguntas.filtro.todos')" :opciones="$tipos" :valor="(string) $tipoFiltrado" :error="''" />
            <x-boton type="submit" variante="secundario" accion="buscar" />
            <a class="tp-text-link" href="{{ route('panel.banco-de-preguntas') }}" data-question-clear>{{ __('workspace.clear') }}</a>
        </form>
        <p class="text-sm text-texto-suave" role="status" aria-live="polite" aria-atomic="true" data-question-search-status>{{ trans_choice('workspace.bank.results', $preguntas->total(), ['count' => $preguntas->total()]) }}</p>
        <div id="resultados-preguntas" class="space-y-4" data-question-results aria-busy="false">
            @include('preguntas._resultados')
        </div>
    </section>
    <details id="nueva-pregunta" class="tp-composer" @if($editorAbierto) open @endif>
        <summary class="tp-composer-summary"><span class="tp-context-icon"><x-icon name="plus" /></span><span><strong>{{ __('preguntas.nueva.encabezado') }}</strong><small>{{ __('workspace.editor.intro') }}</small></span><x-icon name="chevron-down" /></summary>
        <div class="tp-composer-body">
            @include('preguntas._formulario', ['accion' => route('panel.banco-de-preguntas.store'), 'metodo' => 'POST', 'valores' => $valores])
        </div>
    </details>
</x-layouts.panel>
