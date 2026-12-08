<?php

/**
 * Archivo: RegistroController.php
 * Módulo: app/Http/Controllers/Web
 * Descripción: Registro de docentes con POST /api/v1/auth/register. La cuenta queda inactiva hasta que se
 *              asigne un plan (Manual COD-WEB, secciones 6.16 y 8.3).
 * Autor: Leonardo Ballestero López
 * Creado: 06/11/2026
 * Modificado: 06/11/2026 · Leonardo Ballestero López · Versión inicial
 */

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\RegistroRequest;
use App\Services\PanelApiService;
use App\Services\SesionPanelService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Controla el alta de cuentas de docente.
 */
class RegistroController extends Controller
{
    public function __construct(
        private readonly PanelApiService $api,
        private readonly SesionPanelService $sesion,
    ) {}

    /**
     * Muestra el formulario de registro.
     */
    public function create(): View|RedirectResponse
    {
        if ($this->sesion->activa()) {
            return redirect()->route('panel.inicio');
        }

        return view('auth.registro');
    }

    /**
     * Envía el alta a la API; al terminar avisa que la cuenta espera un plan.
     */
    public function store(RegistroRequest $solicitud): RedirectResponse
    {
        $respuesta = $this->api->publico('/auth/register', $solicitud->datosParaLaApi());

        if ($respuesta->estado === 201 || $respuesta->estado === 202) {
            $estado = $respuesta->dato('registration_status');
            if (! in_array($estado, ['confirmation_required', 'profile_pending', 'ready', 'pending'], true)) {
                $estado = 'pending';
            }

            return redirect()->route($estado === 'confirmation_required' ? 'registro.confirmar' : 'login')->with('registro_estado', [
                'estado' => $estado,
                'correo_solicitado' => $respuesta->dato('confirmation_email_requested') === true,
            ])->withInput(['email' => $solicitud->validated('email')]);
        }

        $vuelta = redirect()->route('registro')->withInput($solicitud->only(['nombre', 'email', 'telefono']));

        return match (true) {
            ($respuesta->cuerpo['code'] ?? '') === 'EMAIL_ALREADY_REGISTERED' =>
                $vuelta->withErrors(['email' => __('registro.validacion.correo_registrado')])->with('registro_duplicado', true),
            $respuesta->esDeValidacion() && $respuesta->errores() !== [] => $vuelta->withErrors($respuesta->errores()),
            $respuesta->esDeValidacion() => $vuelta->with('error', __('registro.no_posible')),
            $respuesta->esDemasiadasPeticiones() => $vuelta->with('aviso', __('mensajes.aviso.demasiados_intentos')),
            default => $vuelta->with('error', __('mensajes.error.servicio')),
        };
    }

    public function confirmar(Request $solicitud): RedirectResponse
    {
        $datos = $solicitud->validate([
            'email' => ['required', 'email', 'max:150'],
            'codigo' => ['required', 'string', 'regex:/^[0-9]{6}$/D'],
        ], ['codigo.regex' => __('registro.confirmacion.formato')]);
        $respuesta = $this->api->publico('/auth/confirm', $datos);
        if ($respuesta->exitosa()) {
            return redirect()->route('login')->onlyInput('email')->with('exito', __('registro.confirmacion.confirmado'));
        }

        $vuelta = redirect()->route('registro.confirmar')->onlyInput('email');

        return match (true) {
            $respuesta->esDemasiadasPeticiones() => $vuelta->with('aviso', __('mensajes.aviso.demasiados_intentos')),
            $respuesta->esDeValidacion() => $vuelta->withErrors(['codigo' => __('registro.confirmacion.invalido')]),
            default => $vuelta->with('error', __('mensajes.error.servicio')),
        };
    }

    public function reenviar(Request $solicitud): RedirectResponse
    {
        $datos = $solicitud->validate(['email' => ['required', 'email', 'max:150']]);
        $respuesta = $this->api->publico('/auth/resend', $datos);
        $vuelta = redirect()->route('registro.confirmar')->onlyInput('email');

        return match (true) {
            $respuesta->exitosa() => $vuelta->with('registro_reenvio', true),
            $respuesta->esDemasiadasPeticiones() => $vuelta->with('aviso', __('mensajes.aviso.demasiados_intentos')),
            default => $vuelta->with('error', __('mensajes.error.servicio')),
        };
    }
}
