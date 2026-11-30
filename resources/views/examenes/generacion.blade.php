{{--
    Archivo: generacion.blade.php
    Módulo: resources/views/examenes
    Descripción: Muestra avance persistente de generación con IA y acceso a revisión o composición manual.
    Autor: Axel Rebollo Zeferino
    Creado: 30/11/2026
    Modificado: 30/11/2026 · Equipo BigBitByte · Exámenes con IA
--}}
<x-layouts.panel titulo="Preparar examen con IA" descripcion="La IA prepara un borrador. Tú conservas la decisión de revisarlo y publicarlo.">
    <div class="tp-workspace-toolbar"><div class="tp-context"><span class="tp-context-icon"><x-icon name="document-text" /></span><span>{{ $progreso['nombre'] }}</span></div><x-boton variante="secundario" :href="route('panel.examenes')">Volver a Exámenes</x-boton></div>
    <x-tarjeta class="space-y-6" data-ai-exam-progress
        data-endpoint="{{ route('panel.examenes.generacion.siguiente', ['examen' => $examen]) }}"
        data-status="{{ $progreso['estado'] }}" data-total="{{ $progreso['total'] }}" data-created="{{ $progreso['creadas'] }}">
        <div class="tp-section-heading"><div><p class="tp-section-label">Tu evaluación, paso a paso</p><h2>Preparando las preguntas</h2><p>Las preguntas se guardan en el banco compartido y se agregan a este borrador.</p></div><span class="tp-count" data-ai-progress-count>{{ $progreso['creadas'] }} / {{ $progreso['total'] }}</span></div>
        <progress class="tp-ai-progress" max="{{ $progreso['total'] }}" value="{{ $progreso['creadas'] }}" aria-label="Preguntas guardadas" data-ai-progress-bar></progress>
        <p data-ai-progress-message role="status" aria-live="polite">{{ $progreso['estado'] === 'completo' ? 'El borrador está listo. Revisa sus preguntas antes de publicarlo.' : 'Continúa la generación para completar tu examen. El avance ya guardado se conserva.' }}</p>
        <div class="flex flex-wrap gap-3">
            <x-boton data-ai-progress-start :disabled="in_array($progreso['estado'], ['completo', 'cancelado'])">Continuar generación</x-boton>
            <x-boton variante="secundario" data-ai-progress-pause hidden>Pausar al terminar este bloque</x-boton>
            <x-boton :variante="$progreso['estado'] === 'completo' ? 'principal' : 'secundario'" :href="route('panel.examenes.apartados', ['examen' => $examen])" data-ai-progress-review :hidden="! in_array($progreso['estado'], ['completo', 'cancelado'])">Revisar borrador</x-boton>
        </div>
        @unless (in_array($progreso['estado'], ['completo', 'cancelado']))
            <form method="POST" action="{{ route('panel.examenes.generacion.manual', ['examen' => $examen]) }}" data-submit-message="Abriendo borrador…">
                @csrf
                <p class="text-sm text-texto-suave mb-3">¿Prefieres terminarlo tú? Conserva las preguntas generadas y completa el examen desde el banco.</p>
                <x-boton type="submit" variante="texto">Detener IA y continuar manualmente</x-boton>
            </form>
        @endunless
        <noscript><p>Activa JavaScript para generar las preguntas o continúa manualmente con el banco.</p></noscript>
    </x-tarjeta>
</x-layouts.panel>
