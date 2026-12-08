<?php

use App\Services\AdministracionVistaService;
use App\Services\PaginadorPanel;
use App\Services\ResultadosPanelService;
use App\Support\BusquedaBancoPreguntas;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ViewErrorBag;

require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
set_exception_handler(static function (Throwable $error): never {
    fwrite(STDERR, $error->getMessage().PHP_EOL);
    exit(1);
});
URL::forceRootUrl('http://127.0.0.1:8899');
$student = ['alumno_id' => 14, 'grupo_id' => 1, 'nombre' => 'Alumno de prueba', 'materia' => 'Curso de historia'];
$attempt = ['intento_id' => 1, 'examen_id' => 1, 'fecha_inicio' => date('c')];
$errors = new ViewErrorBag;
View::share('errors', $errors);
foreach (['student.exam' => 'qa-exam', 'auth.login' => 'qa-login', 'auth.perfiles' => 'qa-perfiles', 'auth.admin-login' => 'qa-admin'] as $view => $file) {
    file_put_contents('public/'.$file.'.html', view($view, compact('student', 'attempt', 'errors'))->render());
}

file_put_contents('public/qa-payment.html', view('suscripcion.pago', [
    'planVigente' => false,
    'grupos' => 3, 'alumnos' => 25, 'preguntas' => 150, 'precioCentavos' => 18100,
    'operacionId' => '11111111-1111-4111-8111-111111111111', 'errors' => $errors,
])->render());

$reviewAnswers = collect([
    ['id' => 201, 'tipo' => 'relacion_columnas', 'enunciado' => 'Relaciona los conceptos.', 'respuesta_texto' => '["Valor fijo","Valor fijo"]',
        'respuesta_modelo_snapshot' => "Variable = Valor modificable\nConstante = Valor fijo", 'opciones' => [['izquierda' => 'Variable', 'derecha' => 'Valor modificable'], ['izquierda' => 'Constante', 'derecha' => 'Valor fijo']],
        'calificacion_final' => 50, 'revisada_manual' => false, 'ponderacion' => 50],
    ['id' => 202, 'tipo' => 'abierta', 'enunciado' => 'Define variable.', 'respuesta_texto' => 'Un valor que cambia.', 'respuesta_modelo_snapshot' => 'Un valor modificable.',
        'calificacion_final' => null, 'revisada_manual' => false, 'ponderacion' => 50, 'puntaje_ia' => 85,
        'retroalimentacion_ia' => ['proveedor' => 'groq', 'modelo' => 'modelo de prueba', 'justificacion' => 'Reconoce el concepto.', 'requiere_revision' => false, 'observaciones' => []]],
]);
$detail = app(ResultadosPanelService::class)->detalle(['escala' => '0-10'], [
    'nombre' => 'Alumno de prueba', 'estado' => 'finalizado', 'completo' => false, 'calificacion' => null, 'calificadas' => 1, 'total_preguntas' => 2,
], [], $reviewAnswers) + ['examen' => 'Conceptos básicos'];
file_put_contents('public/qa-revision.html', view('resultados.intento', [
    'detalle' => $detail, 'examenId' => 1, 'intentoId' => 1,
    'incidencias' => app(PaginadorPanel::class)->paginar(collect(), 1),
])->render());

$pending = $reviewAnswers->map(fn (array $answer): array => $answer['id'] === 202
    ? array_replace($answer, ['retroalimentacion_ia' => null, 'puntaje_ia' => null, 'estado_ia' => 'pendiente', 'estado_automatico' => 'pendiente']) : $answer);
$detail = app(ResultadosPanelService::class)->detalle(['escala' => '0-10'], [
    'nombre' => 'Alumno de prueba', 'estado' => 'finalizado', 'completo' => false, 'calificacion' => null, 'calificadas' => 1, 'total_preguntas' => 2,
], [], $pending) + ['examen' => 'Conceptos básicos'];
file_put_contents('public/qa-pending.html', view('resultados.intento', [
    'detalle' => $detail, 'examenId' => 1, 'intentoId' => 1,
    'incidencias' => app(PaginadorPanel::class)->paginar(collect(), 1),
])->render());

$groupDeletion = ['id' => 1, 'materia' => 'Historia', 'folio_codigo' => 'FOLIO123', 'activo' => true,
    'alumnos' => 3, 'examenes' => 2, 'intentos' => 4, 'evaluaciones' => 1, 'intentos_en_curso' => 0];
file_put_contents('public/qa-delete-group.html', view('grupos.eliminar', ['grupo' => $groupDeletion])->render());
file_put_contents('public/qa-delete-student.html', view('grupos.eliminar-alumno', [
    'grupo' => $groupDeletion, 'alumno' => ['id' => 14, 'nombre' => 'Alumno de prueba', 'intentos_en_grupo' => 2, 'intentos_en_curso' => 0],
])->render());

// Registros sintéticos únicamente para verificar la composición administrativa en navegador.
$adminView = app(AdministracionVistaService::class);
$adminTeachers = $adminView->docentes(array_map(fn (int $n): array => [
    'id' => sprintf('22222222-2222-4222-8222-%012d', $n),
    'nombre' => ['Mariana Torres García', 'Ricardo Mendoza', 'Valeria Hernández', 'Gabriel López', 'Camila Sánchez'][$n % 5],
    'correo' => 'docente'.$n.'@ejemplo.test', 'estado_pago' => $n % 3 ? 'activo' : 'inactivo',
    'suspendido_en' => $n % 4 ? null : '2026-11-23',
], range(1, 18)));
$adminPayments = $adminView->pagos(array_map(fn (int $n): array => [
    'id' => $n, 'nombre' => $adminTeachers[$n % 18]['nombre'], 'monto' => [115, 230, 345, 460][$n % 4],
    'estado' => $n % 5 ? 'confirmado' : 'pendiente',
    'fecha' => CarbonImmutable::now('America/Mexico_City')->subMonths($n % 6)->toIso8601String(),
    'fecha_inicio_vigencia' => '2026-11-24', 'fecha_fin_vigencia' => '2026-12-24',
], range(1, 24)));
file_put_contents('public/qa-admin-dashboard.html', view('admin.dashboard', [
    'resumen' => $adminView->resumen($adminTeachers, $adminPayments), 'serie' => $adminView->serie($adminPayments),
    'docentes' => $adminTeachers->take(5), 'pendientes' => $adminPayments->where('estado', 'pendiente')->take(4),
])->render());
file_put_contents('public/qa-admin-teachers.html', view('admin.docentes', [
    'resumen' => $adminView->resumen($adminTeachers, collect()), 'filtros' => [],
    'docentes' => app(PaginadorPanel::class)->paginar($adminTeachers, 1),
])->render());
file_put_contents('public/qa-admin-payments.html', view('admin.pagos', [
    'resumen' => $adminView->resumen(collect(), $adminPayments), 'filtros' => [],
    'pagos' => app(PaginadorPanel::class)->paginar($adminPayments, 1),
])->render());

$manualReview = $reviewAnswers->map(fn (array $row): array => $row['id'] === 201 ? array_replace($row, ['revisada_manual' => true]) : $row);
$detail = app(ResultadosPanelService::class)->detalle(['escala' => '0-10'], [
    'nombre' => 'Alumno de prueba', 'estado' => 'finalizado', 'completo' => false, 'calificacion' => null, 'calificadas' => 1, 'total_preguntas' => 2,
], [], $manualReview) + ['examen' => 'Conceptos básicos'];
file_put_contents('public/qa-review-manual.html', view('resultados.intento', [
    'detalle' => $detail, 'examenId' => 1, 'intentoId' => 1,
    'incidencias' => app(PaginadorPanel::class)->paginar(collect(), 1),
])->render());

foreach (['correo', 'enviado', 'enlace', 'restablecer'] as $modo) {
    $viewData = ['modo' => $modo];
    if ($modo === 'restablecer') {
        $viewData['pista'] = 'd*****@outlook.com';
    }
    file_put_contents('public/qa-recovery-'.$modo.'.html', view('auth.recuperar-contrasena', $viewData)->render());
}

// Creación de exámenes con IA y orientación inicial sin grupos.
foreach (['ai' => [1 => 'Historia'], 'no-group' => []] as $suffix => $gruposActivos) {
    file_put_contents('public/qa-exams-'.$suffix.'.html', view('examenes.index', [
        'gruposActivos' => $gruposActivos, 'examenes' => app(PaginadorPanel::class)->paginar(collect(), 1),
    ])->render());
}
// Composición manual y saneamiento de un borrador anterior al límite acumulado.
foreach (['draft' => [6666, 3333], 'full' => [6667, 3333], 'legacy' => [8000, 8000, 8000]] as $caso => $pesos) {
    $preguntas = [];
    foreach ($pesos as $indice => $peso) {
        $preguntas[] = ['pregunta_id' => $indice + 1, 'examen_pregunta_id' => $indice + 1,
            'enunciado' => 'Pregunta '.($indice + 1), 'tiempo_segundos' => 60,
            'ponderacion' => \App\Support\PonderacionExamen::porcentaje($peso)];
    }
    file_put_contents("public/qa-exam-composition-$caso.html", view('examenes.apartados', [
        'examen' => ['id' => 1, 'nombre' => 'Historia', 'grupo' => 'Curso', 'estado' => 'borrador'],
        'detalle' => ['fecha_apertura' => '2027-01-01', 'fecha_cierre' => '2027-01-02'],
        'esBorrador' => true, 'totalCentesimas' => array_sum($pesos),
        'apartados' => collect([['tipo' => 'abierta', 'preguntas' => $preguntas]]),
        'preguntasDisponibles' => $caso === 'legacy' ? [] : [9 => 'Otra pregunta'],
        'tiposDePreguntas' => [9 => 'abierta'], 'enunciadosDePreguntas' => [9 => 'Otra pregunta'],
    ])->render());
}

file_put_contents('public/qa-ai-progress.html', view('examenes.generacion', [
    'examen' => 9, 'progreso' => ['nombre' => 'Historia universal', 'creadas' => 0, 'total' => 3, 'estado' => 'fallido'],
])->render());

// Banco y parciales para comprobar búsqueda, paginación y conservación del editor.
$bankRequest = Request::create('http://127.0.0.1:8899/banco-de-preguntas?q=fotosint');
app()->instance('request', $bankRequest);
URL::setRequest($bankRequest);
$bankQuestions = collect(array_map(fn (int $n): array => [
    'id' => $n, 'tipo' => 'abierta', 'enunciado' => 'Fotosíntesis y energía '.$n,
    'opciones' => null, 'lenguaje' => null, 'respuesta_modelo' => 'Energía de la luz',
    'propia' => true, 'en_uso' => false,
], range(1, 18)));
$bankData = ['busqueda' => '', 'tipoFiltrado' => null, 'valores' => [], 'iaOperacion' => 'busqueda-prueba', 'iaBorradores' => []];
file_put_contents('public/qa-bank.html', view('preguntas.index', $bankData + [
    'temasSugeridos' => BusquedaBancoPreguntas::sugerencias($bankQuestions),
    'preguntas' => app(PaginadorPanel::class)->paginar($bankQuestions, 1),
])->render());
foreach (['first' => [$bankQuestions, 1], 'second' => [$bankQuestions, 2], 'empty' => [collect(), 1]] as $name => [$rows, $page]) {
    file_put_contents('public/qa-bank-'.$name.'.html', view('preguntas._resultados', $bankData + [
        'preguntas' => app(PaginadorPanel::class)->paginar($rows, $page),
    ])->render());
}

file_put_contents('public/qa-student-results.html', view('student.grades', [
    'student' => $student, 'groups' => [1 => $student], 'status' => null, 'resultGroup' => $student,
    'attempt' => $attempt + ['finished' => true, 'nombre' => 'Conceptos básicos'],
])->render());

// Una identidad PIN con actividades de dos grupos en la misma vista.
$groups = [1 => $student, 2 => array_replace($student, ['grupo_id' => 2, 'materia' => 'Matemáticas'])];
file_put_contents('public/qa-student-groups.html', view('student.home', [
    'student' => $student, 'groups' => $groups, 'allGroups' => true, 'groupFilter' => null,
    'activeAttempt' => null, 'activeInGroup' => null, 'completedCount' => 0, 'recentResults' => [],
    'pendingExams' => [
        (object) ['examen_id' => 1, 'grupo_id' => 1, 'materia' => 'Historia', 'nombre' => 'Historia universal', 'disponible' => true],
        (object) ['examen_id' => 2, 'grupo_id' => 2, 'materia' => 'Matemáticas', 'nombre' => 'Álgebra', 'disponible' => true],
    ],
])->render());

file_put_contents('public/qa-student-entry.html', view('student.entry', ['enrolledStudent' => null])->render());

file_put_contents('public/qa-pin-recovery.html', view('grupos.recuperar-pin', [
    'grupo' => ['id' => 1, 'materia' => 'Historia'], 'alumno' => ['id' => 14, 'nombre' => 'Ana Pérez'],
])->render());
