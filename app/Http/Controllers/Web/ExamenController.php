<?php

/**
 * Archivo: ExamenController.php
 * Módulo: app/Http/Controllers/Web
 * Descripción: Exámenes del docente: lista paginada, alta como borrador y publicación
 *              (Manual COD-WEB, secciones 6.16, 6.17 y 8.3).
 * Autor: Leonardo Ballestero López
 * Creado: 06/11/2026
 * Modificado: 06/11/2026 · Leonardo Ballestero López · Versión inicial
 */

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\Concerns\RespondeConApi;
use App\Http\Requests\ExamenRequest;
use App\Services\ConsultasPanelService;
use App\Services\ExamenesPanelService;
use App\Services\PaginadorPanel;
use App\Services\PanelApiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Controla la lista, el alta y la publicación de exámenes.
 */
class ExamenController extends Controller
{
    use RespondeConApi;

    public function __construct(
        private readonly PanelApiService $api,
        private readonly ConsultasPanelService $consultas,
        private readonly ExamenesPanelService $examenes,
        private readonly PaginadorPanel $paginador,
    ) {}

    /**
     * Muestra la tabla de exámenes (15 filas por página) y el formulario de nuevo examen.
     */
    public function index(Request $solicitud): View
    {
        $grupos = $this->consultas->grupos();

        return view('examenes.index', [
            'examenes' => $this->paginador->paginar(
                $this->examenes->filas($this->consultas->examenes(), $grupos),
                $solicitud->integer('page', 1),
            ),
            'gruposActivos' => $grupos->where('activo', true)->sortBy('materia')->pluck('materia', 'id')->all(),
        ]);
    }

    /**
     * Crea el examen como borrador y abre su pantalla de apartados.
     */
    public function store(ExamenRequest $solicitud): RedirectResponse
    {
        $respuesta = $this->api->post('/teacher/exams', $solicitud->datosParaLaApi());

        $destino = $respuesta->exitosa()
            ? redirect()->route($respuesta->dato('generacion_ia') ? 'panel.examenes.generacion' : 'panel.examenes.apartados', ['examen' => (int) $respuesta->dato('id')])
            : redirect()->route('panel.examenes');

        $redireccion = $this->redirigirSegunRespuesta(
            $respuesta,
            $destino,
            $respuesta->dato('generacion_ia') ? 'Borrador creado. Prepararemos las preguntas con IA antes de revisarlo y publicarlo.' : __('mensajes.exito.examen_creado'),
            null,
            __('mensajes.error.examen_no_guardado'),
        );

        if (! $respuesta->exitosa() && ($solicitud->validated('modo') === 'ia')) {
            $redireccion->with('error', $respuesta->mensajeDeApi() ?? __('mensajes.error.examen_no_guardado'));
        }

        // Con error se regresa al formulario, no al inicio de la página.
        // «alta_fallida» marca que el aviso pertenece al formulario de alta y no a Publicar o Eliminar.
        return $respuesta->exitosa() ? $redireccion : $redireccion->withFragment('nuevo-examen')->with('alta_fallida', true);
    }

    /**
     * Publica el examen; la API revisa que esté completo y devuelve el motivo si no lo está.
     */
    public function publicar(int $examen): RedirectResponse
    {
        $respuesta = $this->api->post('/teacher/exams/'.$examen.'/publish', ['composicion_automatica' => true]);

        return $this->redirigirSegunRespuesta(
            $respuesta,
            redirect()->back(302, [], route('panel.examenes')),
            __('mensajes.exito.examen_publicado'),
            null,
            __('mensajes.error.examen_no_publicado'),
        );
    }

    public function generacion(int $examen): View|RedirectResponse
    {
        $respuesta = $this->api->get('/teacher/exams/'.$examen.'/generation');
        if (! $respuesta->exitosa()) {
            return redirect()->route('panel.examenes')->with('error', $respuesta->mensajeDeApi() ?? 'No se pudo consultar el progreso.');
        }

        return view('examenes.generacion', ['examen' => $examen, 'progreso' => $respuesta->datos()]);
    }

    public function generarSiguiente(int $examen): JsonResponse
    {
        $respuesta = $this->api->post('/teacher/exams/'.$examen.'/generation/next');

        return response()->json($respuesta->cuerpo, $respuesta->estado ?: 503)->header('Cache-Control', 'no-store');
    }

    public function continuarManual(int $examen): RedirectResponse
    {
        $respuesta = $this->api->post('/teacher/exams/'.$examen.'/generation/cancel');

        return $respuesta->exitosa()
            ? redirect()->route('panel.examenes.apartados', ['examen' => $examen])->with('exito', 'Puedes continuar con las preguntas guardadas en tu borrador.')
            : redirect()->route('panel.examenes.generacion', ['examen' => $examen])->with('error', $respuesta->mensajeDeApi() ?? 'No se pudo detener la generación.');
    }

    public function eliminar(int $examen): RedirectResponse
    {
        return $this->redirigirSegunRespuesta(
            $this->api->solicitar('DELETE', '/teacher/exams/'.$examen),
            redirect()->route('panel.examenes'),
            __('mensajes.exito.examen_eliminado'),
            null,
            __('mensajes.error.examen_no_eliminado'),
        );
    }
}
