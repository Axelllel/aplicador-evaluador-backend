{{--
    Archivo: grades.blade.php
    Módulo: resources/views/student
    Descripción: Vista del módulo student de BigBitByte.
    Autor: Axel Rebollo Zeferino
    Creado: 22/11/2026
    Modificado: 22/11/2026 · Equipo BigBitByte · Integración y revisión
--}}
@extends('student.layout')
@section('title', 'Calificaciones')
@section('screen', 'grades')
@section('body')
@include('student.navigation', ['activePage' => 'grades'])

<main class="sh-main pb-8">
    <div class="sh-content student-grades">
        <a class="sg-back-link" href="{{ route('student.grades', ['grupo' => $groupFilter ?? null, 'estado' => $status]) }}">← Mis evaluaciones</a>
        <div class="sh-page-heading sg-detail-heading">
            <div>
                <p class="sh-welcome-label">{{ $resultGroup['materia'] }}</p>
                <h1 id="bbb-result-exam-name">{{ $attempt ? ($attempt['nombre'] ?? 'Examen #'.$attempt['examen_id']) : 'Mis calificaciones' }}</h1>
                <p>Grupo #{{ $resultGroup['grupo_id'] }} <span id="bbb-result-date" hidden></span></p>
            </div>
            @if ($attempt && $attempt['finished'])
                <span class="sg-review-chip" id="bbb-result-status">Consultando</span>
            @endif
        </div>
        @if ($attempt && $attempt['finished'])
            <section class="sg-result-panel" aria-live="polite">
                <div class="sg-result-main">
                    <div class="sg-result-icon"><x-icon name="clipboard-document-check" /></div>
                    <div>
                        <p>Resultado del examen</p>
                        <h2 id="bbb-result-title">Consultando el resultado…</h2>
                        <div class="sg-large-score" id="bbb-result-score" hidden>
                            <strong id="bbb-result-score-val"></strong><span id="bbb-score-scale"></span>
                        </div>
                        <span class="sg-score-explanation" id="bbb-result-description"></span>
                    </div>
                </div>
                <div class="sg-review-progress" id="bbb-review-progress" hidden>
                    <span id="bbb-graded-count"></span>
                    <div><span id="bbb-graded-progress" style="width:0"></span></div>
                    <p id="bbb-graded-pending"></p>
                </div>
            </section>
            <p id="bbb-result-detail-note" class="sg-empty-category" hidden>La calificación está disponible, pero todavía no se pudo cargar el desglose de tus respuestas. Vuelve a intentarlo más tarde.</p>
            <div class="sg-question-columns" id="bbb-result-questions" hidden>
                <section>
                    <div class="sg-category-heading">
                        <span class="sg-category-icon"><x-icon name="chart-bar" /></span>
                        <div><h2>Opción múltiple y relación de columnas <span id="bbb-objective-count">0</span></h2><p>Preguntas con una clave de respuestas definida.</p></div>
                    </div>
                    <div id="bbb-result-objective"></div>
                </section>
                <section>
                    <div class="sg-category-heading">
                        <span class="sg-category-icon"><x-icon name="document-text" /></span>
                        <div><h2>Abiertas y programación <span id="bbb-manual-count">0</span></h2><p>El puntaje puede ser provisional hasta que el docente confirme la revisión.</p></div>
                    </div>
                    <div id="bbb-result-manual"></div>
                </section>
            </div>
        @elseif ($attempt)
            <div class="bbb-empty">Tu examen está en curso. <a href="{{ route('student.exam') }}">Continuar examen →</a></div>
        @else
            <div class="bbb-empty">Aún no hay exámenes entregados en esta sesión. <a href="{{ route('student.home') }}">Ir al inicio →</a></div>
        @endif
    </div>
</main>
@endsection
