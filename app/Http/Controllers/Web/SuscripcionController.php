<?php

/**
 * Archivo: SuscripcionController.php
 * Módulo: app/Http/Controllers/Web
 * Descripción: Muestra la suscripción del docente en solo lectura: plan vigente, planes disponibles y
 *              pagos registrados (Manual COD-WEB, secciones 6.16 y 8.3).
 * Autor: Leonardo Ballestero López
 * Creado: 06/11/2026
 * Modificado: 06/11/2026 · Leonardo Ballestero López · Versión inicial
 */

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\CotizacionPlanRequest;
use App\Http\Requests\SimularPagoRequest;
use App\Services\ConsultasPanelService;
use App\Services\CotizacionPlanService;
use App\Services\PaginadorPanel;
use App\Services\PanelApiService;
use App\Services\PlanDocenteService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Controla la página de suscripción.
 */
class SuscripcionController extends Controller
{
    public function __construct(
        private readonly ConsultasPanelService $consultas,
        private readonly PlanDocenteService $planes,
        private readonly PaginadorPanel $paginador,
    ) {}

    /**
     * Muestra el plan vigente y la tabla de pagos (15 por página).
     */
    public function index(Request $solicitud): View
    {
        $planes = $this->consultas->planes();
        $pagos = $this->consultas->pagos();
        $vigente = $this->planes->planVigente($planes, $pagos);

        return view('suscripcion.index', [
            'vigente' => $vigente,
            'finVigencia' => $this->finVigencia($vigente),
            'nombresDePlanes' => $planes->pluck('nombre', 'id'),
            'pagos' => $this->paginador->paginar($pagos, $solicitud->integer('page', 1)),
        ]);
    }

    /**
     * Muestra la cotización por capacidad y los paquetes registrados.
     */
    public function catalogo(CotizacionPlanRequest $solicitud, CotizacionPlanService $cotizador): View|RedirectResponse
    {
        $planes = $this->consultas->planes()->sortBy('precio')->values();
        $vigente = $this->planes->planVigente($planes, $this->consultas->pagos());

        $opciones = $cotizador->opcionesPara($vigente['plan'] ?? null);
        $cotizacion = $this->cotizacion($solicitud, $cotizador, $opciones);
        if ($cotizacion === null && $solicitud->hasAny(array_keys($opciones))) {
            return $this->reduccionBloqueada();
        }

        return view('suscripcion.planes', [
            'planes' => $planes,
            'idDelPlanVigente' => $vigente !== null ? (int) $vigente['plan']['id'] : null,
            'finVigencia' => $this->finVigencia($vigente),
            'opciones' => $opciones,
            'cotizacionDisponible' => $cotizacion !== null,
            'tarifasCentavos' => CotizacionPlanService::TARIFAS_CENTAVOS,
        ] + ($cotizacion ?? []));
    }

    public function resumenDePago(CotizacionPlanRequest $solicitud, CotizacionPlanService $cotizador): View|RedirectResponse
    {
        $vigente = $this->planes->planVigente($this->consultas->planes(), $this->consultas->pagos());
        $opciones = $cotizador->opcionesPara($vigente['plan'] ?? null);
        $cotizacion = $this->cotizacion($solicitud, $cotizador, $opciones);
        if ($cotizacion === null) {
            return $this->reduccionBloqueada();
        }

        return view('suscripcion.pago', $cotizacion + ['operacionId' => (string) Str::uuid(), 'planVigente' => $vigente !== null]);
    }

    public function revisarDatosDePago(CotizacionPlanRequest $solicitud, CotizacionPlanService $cotizador): View|RedirectResponse
    {
        $datos = $solicitud->validate([
            'titular' => ['required', 'string', 'min:2', 'max:150'],
            'correo_facturacion' => ['required', 'string', 'email', 'max:254'],
        ], attributes: [
            'titular' => __('suscripcion.resumen_pago.tarjeta.titular'),
            'correo_facturacion' => __('suscripcion.resumen_pago.tarjeta.correo'),
        ]);

        $resumen = $this->resumenDePago($solicitud, $cotizador);

        return $resumen instanceof View ? $resumen->with('datosRevisados', $datos) : $resumen;
    }

    public function simularPago(SimularPagoRequest $solicitud, PanelApiService $api): RedirectResponse
    {
        $respuesta = $api->post('/teacher/payments/simulate', $solicitud->validated());
        if (in_array($respuesta->estado, [200, 201], true) && $respuesta->dato('simulado') === true && $respuesta->dato('pago_id')) {
            return redirect()->route('panel.suscripcion')->with('pago_confirmado', $respuesta->datos());
        }
        if (($respuesta->cuerpo['code'] ?? null) === 'PLAN_REDUCTION_LOCKED') {
            return $this->reduccionBloqueada();
        }
        $seleccion = $solicitud->only(['grupos', 'alumnos', 'preguntas']);
        $mensaje = $respuesta->cuerpo['message'] ?? __('suscripcion.simulacion.error');

        return redirect()->route('panel.suscripcion.planes.pago', $seleccion)
            ->withInput($solicitud->except(['numero_tarjeta', 'cvv', 'clabe', '_token']))
            ->withErrors($respuesta->errores())->with('error', $mensaje);
    }

    private function reduccionBloqueada(): RedirectResponse
    {
        return redirect()->route('panel.suscripcion.planes')->with('aviso', __('suscripcion.cotizacion.reduccion_bloqueada'));
    }

    private function finVigencia(?array $vigente): ?string
    {
        if ($vigente === null) {
            return null;
        }
        $fecha = CarbonImmutable::parse($vigente['pago']['fecha_fin_vigencia'])
            ->setTimezone(config('app.timezone_docente', 'America/Mexico_City'));

        return $fecha->format('d/m/Y H:i:s').' (UTC'.$fecha->format('P').')';
    }

    /** @return array{grupos: int, alumnos: int, preguntas: int, precioCentavos: int}|null */
    private function cotizacion(CotizacionPlanRequest $solicitud, CotizacionPlanService $cotizador, array $opciones): ?array
    {
        $seleccion = [];
        foreach ($opciones as $campo => $valores) {
            $valor = $solicitud->integer($campo, $valores[0] ?? 0);
            if (! in_array($valor, $valores, true)) {
                return null;
            }
            $seleccion[$campo] = $valor;
        }

        $seleccion['precioCentavos'] = $cotizador->centavos($seleccion['grupos'], $seleccion['alumnos'], $seleccion['preguntas']);

        return $seleccion;
    }
}
