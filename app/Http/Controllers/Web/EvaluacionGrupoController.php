<?php

/**
 * Archivo: EvaluacionGrupoController.php
 * Módulo: app/Http/Controllers/Web
 * Descripción: Configura evaluaciones de grupo y captura calificaciones por rubro.
 * Autor: Equipo BigBitByte
 * Creado: 07/12/2026
 * Modificado: 07/12/2026 · Equipo BigBitByte · Versión inicial
 */

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\Concerns\RespondeConApi;
use App\Services\ConsultasPanelService;
use App\Services\PanelApiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EvaluacionGrupoController extends Controller
{
    use RespondeConApi;

    public function __construct(
        private readonly PanelApiService $api,
        private readonly ConsultasPanelService $consultas,
    ) {}

    public function index(Request $request, int $grupo): View
    {
        $datosGrupo = $this->consultas->grupos()->firstWhere('id', $grupo);
        abort_if($datosGrupo === null, 404);

        $base = '/teacher/groups/'.$grupo.'/evaluations';
        $lista = $this->api->get($base);
        abort_if($lista->esNoEncontrada(), 404);
        abort_unless($lista->exitosa(), 503);

        $evaluaciones = $lista->datos();
        $seleccion = $request->query('evaluacion', $evaluaciones[0]['id'] ?? null);
        $detalle = null;
        if ($seleccion !== null) {
            abort_unless(is_scalar($seleccion) && ctype_digit((string) $seleccion), 404);
            $respuesta = $this->api->get($base.'/'.$seleccion);
            abort_if($respuesta->esNoEncontrada(), 404);
            abort_unless($respuesta->exitosa(), 503);
            $detalle = $respuesta->datos();
        }

        return view('grupos.evaluaciones', [
            'grupo' => $datosGrupo,
            'evaluaciones' => $evaluaciones,
            'detalle' => $detalle,
        ]);
    }

    public function store(Request $request, int $grupo): RedirectResponse
    {
        $respuesta = $this->api->post('/teacher/groups/'.$grupo.'/evaluations', $request->only('nombre', 'rubros'));
        $destino = $respuesta->exitosa()
            ? ['grupo' => $grupo, 'evaluacion' => $respuesta->dato('id')]
            : ['grupo' => $grupo];

        return $this->redirigirSegunRespuesta(
            $respuesta, redirect()->route('panel.grupos.evaluaciones', $destino), 'Escala de evaluación guardada.',
        );
    }

    public function grades(Request $request, int $grupo, int $evaluacion, int $alumno): RedirectResponse
    {
        $respuesta = $this->api->patch("/teacher/groups/{$grupo}/evaluations/{$evaluacion}/students/{$alumno}/grades", $request->only('notas'));
        abort_if($respuesta->esNoEncontrada(), 404);

        return $this->redirigirSegunRespuesta(
            $respuesta,
            redirect()->route('panel.grupos.evaluaciones', ['grupo' => $grupo, 'evaluacion' => $evaluacion]),
            'Calificaciones guardadas.',
        );
    }
}
