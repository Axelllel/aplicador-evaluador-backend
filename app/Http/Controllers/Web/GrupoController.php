<?php

/**
 * Archivo: GrupoController.php
 * Módulo: app/Http/Controllers/Web
 * Descripción: Lista los grupos del docente con su folio y su código QR, y crea grupos nuevos;
 *              maneja el límite del plan (402) y la falta de plan activo (403)
 *              (Manual COD-WEB, secciones 6.16, 6.17 y 8.4).
 * Autor: Leonardo Ballestero López
 * Creado: 06/11/2026
 * Modificado: 06/11/2026 · Leonardo Ballestero López · Versión inicial
 */

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\Concerns\RespondeConApi;
use App\Http\Requests\ConfirmarRetiroRequest;
use App\Http\Requests\GrupoRequest;
use App\Services\CodigoQrService;
use App\Services\ConsultasPanelService;
use App\Services\PanelApiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Controla la lista y el alta de grupos.
 */
class GrupoController extends Controller
{
    use RespondeConApi;

    public function __construct(
        private readonly PanelApiService $api,
        private readonly ConsultasPanelService $consultas,
        private readonly CodigoQrService $codigoQr,
    ) {}

    /**
     * Muestra los grupos con su folio y QR.
     */
    public function index(Request $request): View
    {
        $todos = $this->consultas->grupos();
        $finalizados = $request->query('estado') === 'finalizados';
        $grupos = $todos->where('activo', ! $finalizados)->sortByDesc('id')
            ->values()
            ->map(function (array $grupo): array {
                if (! $grupo['activo']) {
                    return $grupo;
                }
                $svg = $this->codigoQr->generarSvg((string) $grupo['folio_codigo']);

                return $grupo + [
                    'qr_svg' => $svg,
                    'qr_descarga' => $this->codigoQr->comoUriDeDescarga($svg),
                ];
            });

        return view('grupos.index', [
            'grupos' => $grupos,
            'finalizados' => $finalizados,
            'hayFinalizados' => $todos->contains('activo', false),
        ]);
    }

    /**
     * Crea el grupo con la API; el folio lo genera el backend.
     */
    public function store(GrupoRequest $solicitud): RedirectResponse
    {
        $respuesta = $this->api->post('/teacher/groups', $solicitud->safe()->only(['materia', 'fecha_fin']));
        $destino = redirect()->route('panel.grupos');

        if ($respuesta->exitosa() && $solicitud->boolean('configurar_evaluacion') && $respuesta->dato('id')) {
            $destino = redirect()->route('panel.grupos.evaluaciones', $respuesta->dato('id'));
        }

        return $this->redirigirSegunRespuesta(
            $respuesta,
            $destino,
            __('mensajes.exito.grupo_creado'),
            'grupos',
        );
    }

    public function editarVigencia(int $grupo): View
    {
        $actual = $this->consultas->grupos()->firstWhere('id', $grupo);
        abort_unless($actual && $actual['activo'], 404);

        return view('grupos.vigencia', ['grupo' => $actual]);
    }

    public function guardarVigencia(GrupoRequest $solicitud, int $grupo): RedirectResponse
    {
        $respuesta = $this->api->solicitar('PATCH', '/teacher/groups/'.$grupo.'/vigencia', $solicitud->validated());

        if ($respuesta->esNoEncontrada()) {
            return redirect()->route('panel.grupos')->with('aviso', __('grupos.vigencia.no_disponible'));
        }

        return $this->redirigirSegunRespuesta($respuesta, redirect()->route('panel.grupos'),
            __('grupos.vigencia.guardada'));
    }

    public function students(int $grupoId): View
    {
        $grupo = $this->consultas->grupos()->firstWhere('id', $grupoId);
        abort_if($grupo === null, 404);

        return view('grupos.alumnos', [
            'grupo' => $grupo,
            'alumnos' => $this->consultas->estudiantesDelGrupo($grupoId),
        ]);
    }

    public function confirmarEliminacion(int $grupo): View
    {
        $respuesta = $this->api->get('/teacher/groups/'.$grupo.'/deletion-preview');
        abort_if($respuesta->esNoEncontrada(), 404);
        abort_unless($respuesta->exitosa(), 503, __('mensajes.error.servicio'));

        return view('grupos.eliminar', ['grupo' => $respuesta->datos()]);
    }

    public function eliminar(ConfirmarRetiroRequest $request, int $grupo): RedirectResponse
    {
        return $this->redirigirSegunRespuesta(
            $this->api->solicitar('DELETE', '/teacher/groups/'.$grupo, $request->validated()),
            redirect()->route('panel.grupos'), __('grupos.eliminacion.grupo_eliminado'),
        );
    }

    public function confirmarEliminacionAlumno(int $grupo, int $alumno): View
    {
        $actual = $this->consultas->grupos()->firstWhere('id', $grupo);
        abort_if($actual === null, 404);
        $estudiante = $this->consultas->estudiantesDelGrupo($grupo)->firstWhere('id', $alumno);
        abort_if($estudiante === null, 404);

        return view('grupos.eliminar-alumno', ['grupo' => $actual, 'alumno' => $estudiante]);
    }

    public function eliminarAlumno(ConfirmarRetiroRequest $request, int $grupo, int $alumno): RedirectResponse
    {
        return $this->redirigirSegunRespuesta(
            $this->api->solicitar('DELETE', '/teacher/groups/'.$grupo.'/students/'.$alumno, $request->validated()),
            redirect()->route('panel.grupos.alumnos', $grupo), __('grupos.eliminacion.alumno_eliminado'),
        );
    }
}
