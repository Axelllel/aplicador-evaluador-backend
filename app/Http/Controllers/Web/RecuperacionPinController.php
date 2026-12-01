<?php

/**
 * Archivo: RecuperacionPinController.php
 * Módulo: app/Http/Controllers/Web
 * Descripción: El docente restablece el PIN confirmando el nombre del alumno de su grupo.
 * Autor: Axel Rebollo Zeferino
 * Creado: 01/12/2026
 * Modificado: 01/12/2026 · Axel Rebollo Zeferino · Entrega presencial del código
 */

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\ConsultasPanelService;
use App\Services\PanelApiService;
use App\Services\RespuestaApi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RecuperacionPinController extends Controller
{
    public function __construct(
        private readonly PanelApiService $api,
        private readonly ConsultasPanelService $consultas,
    ) {}

    public function index(Request $request): View
    {
        $data = $request->validate(['grupo' => ['sometimes', 'nullable', 'integer', 'min:1']]);
        $grupos = $this->consultas->grupos();
        $grupo = isset($data['grupo']) ? $grupos->firstWhere('id', (int) $data['grupo']) : $grupos->first();
        abort_if(isset($data['grupo']) && $grupo === null, 404);
        $alumnos = $grupo ? $this->consultas->estudiantesDelGrupo((int) $grupo['id']) : collect();

        return view('grupos.recuperaciones-pin', compact('grupos', 'grupo', 'alumnos'));
    }

    public function create(int $grupo, int $alumno): View
    {
        $actual = $this->consultas->grupos()->firstWhere('id', $grupo);
        abort_if($actual === null, 404);
        $estudiante = $this->consultas->estudiantesDelGrupo($grupo)->firstWhere('id', $alumno);
        abort_if($estudiante === null, 404);

        return view('grupos.recuperar-pin', ['grupo' => $actual, 'alumno' => $estudiante]);
    }

    public function store(Request $request, int $grupo, int $alumno): View|RedirectResponse
    {
        $data = $request->validate(['nombre_confirmacion' => ['required', 'string', 'min:2', 'max:150']]);
        $respuesta = $this->api->post('/teacher/groups/'.$grupo.'/students/'.$alumno.'/pin-reset', $data);
        if (! $respuesta->exitosa()) {
            return $this->error($respuesta);
        }

        return view('grupos.pin-emitido', ['codigo' => $respuesta->dato('codigo_acceso'), 'alumnoId' => $respuesta->dato('alumno_id'), 'grupoId' => $grupo]);
    }

    public function authorizeRecovery(Request $request, int $caso): View|RedirectResponse
    {
        $request->validate(['entrega_presencial' => ['required', 'accepted']]);
        $respuesta = $this->api->post('/support/pin-recovery/'.$caso.'/authorize');
        if (! $respuesta->exitosa()) {
            return $this->error($respuesta);
        }

        // El PIN viaja únicamente en esta respuesta sin caché; nunca se guarda en sesión.
        return view('grupos.pin-emitido', ['codigo' => $respuesta->dato('codigo_acceso'), 'alumnoId' => $respuesta->dato('alumno_id')]);
    }

    private function error(RespuestaApi $respuesta): RedirectResponse
    {
        $vuelta = redirect()->back()->withInput();
        if ($respuesta->esDeValidacion()) {
            return $vuelta->withErrors($respuesta->errores());
        }

        return $vuelta->with('error', match (true) {
            $respuesta->esSinPermiso() => 'No puedes restablecer el PIN de un alumno que no pertenece a tus grupos.',
            $respuesta->esConflicto() => 'No se pudo renovar el PIN en este intento. Vuelve a intentarlo.',
            $respuesta->esDemasiadasPeticiones() => 'Has realizado varios intentos. Espera un minuto antes de continuar.',
            default => 'No fue posible procesar la recuperación. Intenta más tarde.',
        });
    }
}
