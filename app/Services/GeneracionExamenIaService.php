<?php

/**
 * Archivo: GeneracionExamenIaService.php
 * Módulo: app/Services
 * Descripción: Genera borradores por lotes reanudables, sin mantener transacciones durante llamadas de IA.
 * Autor: Axel Rebollo Zeferino
 * Creado: 30/11/2026
 * Modificado: 30/11/2026 · Equipo BigBitByte · Banco común y generación de exámenes
 */

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\IaException;
use App\Support\PonderacionExamen;
use App\Support\ReglasGeneracionExamen;
use App\Support\ReglasPregunta;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class GeneracionExamenIaService
{
    public function __construct(
        private readonly DatabaseUserContext $context,
        private readonly AsistenciaIaService $ai,
        private readonly GroqClient $groq,
    ) {}

    /** Dentro de la transacción que crea el borrador; nunca consulta al proveedor. */
    public function preparar(int $examen, array $datos): void
    {
        if (! Schema::hasTable('generacion_examen_ia')) {
            throw new IaException('Falta aplicar la migración del banco compartido y de generación de exámenes.', 503);
        }
        ReglasGeneracionExamen::validarTotal($datos);
        if (! $this->groq->available()) {
            throw new IaException('La generación con IA no está disponible. Puedes crear un borrador manual.', 503);
        }
        $this->capacidad(array_sum($datos['composicion']));
        $lotes = [];
        foreach (ReglasGeneracionExamen::TIPOS as $tipo) {
            $restantes = (int) $datos['composicion'][$tipo];
            while ($restantes > 0) {
                $cantidad = min(20, $restantes);
                $lotes[] = ['tipo' => $tipo, 'cantidad' => $cantidad, 'operacion_id' => (string) Str::uuid()];
                $restantes -= $cantidad;
            }
        }
        DB::table('generacion_examen_ia')->insert([
            'examen_id' => $examen, 'docente_id' => Auth::id(),
            'especificacion' => json_encode(array_intersect_key($datos, array_flip(['tema', 'nivel', 'instrucciones', 'composicion', 'tiempo_segundos'])), JSON_THROW_ON_ERROR),
            'lotes' => json_encode($lotes, JSON_THROW_ON_ERROR),
        ]);
    }

    public function estado(int $examen): array
    {
        return $this->context->ejecutarComoDocente(fn (): array => $this->resumen($this->fila($examen)));
    }

    public function siguiente(int $examen): array
    {
        $reserva = (string) Str::uuid();
        $tarea = $this->context->ejecutarComoDocente(function () use ($examen, $reserva): array {
            $this->candado($examen);
            $fila = $this->fila($examen);
            if ($fila->estado === 'completo') {
                return ['completo' => true, 'resumen' => $this->resumen($fila)];
            }
            $this->editable($examen);
            if ($fila->estado === 'cancelado') {
                throw new IaException('La generación se detuvo para continuar manualmente.', 409);
            }
            if ($fila->reserva && $fila->reservado_en && CarbonImmutable::parse($fila->reservado_en)->gt(now()->subMinutes(3))) {
                throw new IaException('La generación ya está en proceso. Espera antes de continuar.', 409);
            }
            $anteriores = $this->preguntas($examen)->orderBy('ep.id')->get(['ep.id', 'ep.ponderacion', 'p.enunciado', 'p.tipo']);
            if ($anteriores->count() !== (int) $fila->creadas) {
                throw new IaException('El borrador cambió. Revisa sus preguntas antes de seguir generando.', 409);
            }
            $spec = json_decode($fila->especificacion, true, flags: JSON_THROW_ON_ERROR);
            $lotes = json_decode($fila->lotes, true, flags: JSON_THROW_ON_ERROR);
            $lote = $lotes[$fila->paso];
            $this->capacidad(array_sum($spec['composicion']) - (int) $fila->creadas);
            $contexto = (string) ($spec['instrucciones'] ?? '');
            $previas = $anteriores->where('tipo', $lote['tipo'])->pluck('enunciado')->all();
            if ($previas !== []) {
                $contexto .= "\nPreguntas ya incluidas: ".mb_strcut(implode(' | ', $previas), 0, 6000, 'UTF-8')."\nGenera otras preguntas, sin repetir las anteriores.";
            }
            DB::table('generacion_examen_ia')->where('examen_id', $examen)->update([
                'estado' => 'procesando', 'reserva' => $reserva, 'reservado_en' => now(), 'actualizado_en' => now(),
            ]);

            return ['lote' => $lote, 'paso' => (int) $fila->paso, 'spec' => $spec, 'contexto' => $contexto,
                'ponderaciones' => $anteriores->pluck('ponderacion', 'id')->all(),
                'previas' => $anteriores->pluck('enunciado')->map(fn ($p): string => ReglasPregunta::normalizar($p))->all()];
        });
        if ($tarea['completo'] ?? false) {
            return $tarea['resumen'];
        }
        try {
            $resultado = $this->ai->questions($tarea['lote'] + [
                'tema' => $tarea['spec']['tema'], 'nivel' => $tarea['spec']['nivel'], 'contexto' => $tarea['contexto'],
            ], function (array $result) use ($tarea): array {
                $vistos = $tarea['previas'];
                foreach ($result['preguntas'] as $pregunta) {
                    $texto = ReglasPregunta::normalizar($pregunta['enunciado']);
                    if (in_array($texto, $vistos, true)) {
                        throw new IaException('La IA repitió una pregunta. Conservamos el avance; vuelve a intentar este bloque.', 422);
                    }
                    $vistos[] = $texto;
                }

                return $result;
            });

            return $this->context->ejecutarComoDocente(function () use ($examen, $reserva, $tarea, $resultado): array {
                $this->candado($examen);
                $fila = $this->fila($examen);
                if ($fila->reserva !== $reserva || (int) $fila->paso !== $tarea['paso']) {
                    throw new IaException('Otra solicitud está guardando este bloque. Actualiza el progreso.', 409);
                }
                $this->editable($examen);
                $anteriores = $this->preguntas($examen)->orderBy('ep.id')->get(['ep.id', 'ep.ponderacion']);
                if ($anteriores->pluck('ponderacion', 'id')->all() !== $tarea['ponderaciones']) {
                    throw new IaException('El borrador cambió. Revisa sus preguntas antes de seguir generando.', 409);
                }
                DB::selectOne('SELECT pg_advisory_xact_lock(hashtextextended(CAST(? AS text), 0))', [Auth::id()]);
                $cantidad = count($resultado['preguntas']);
                $this->capacidad($cantidad);
                $pesos = $this->repartirPonderacion($anteriores, $cantidad);
                PonderacionExamen::validarDisponible($examen, array_sum($pesos));
                $tipo = $tarea['lote']['tipo'];
                $apartado = DB::table('apartado')->where('examen_id', $examen)->where('tipo', $tipo)->value('id');
                if (! $apartado) {
                    $apartado = DB::table('apartado')->insertGetId(['examen_id' => $examen, 'tipo' => $tipo, 'cantidad_preguntas' => $cantidad]);
                }
                foreach ($resultado['preguntas'] as $indice => $pregunta) {
                    $id = DB::table('pregunta')->insertGetId([
                        'docente_id' => Auth::id(), 'tipo' => $tipo, 'enunciado' => $pregunta['enunciado'],
                        'respuesta_modelo' => $pregunta['respuesta_modelo'],
                        'opciones' => isset($pregunta['opciones']) ? json_encode($pregunta['opciones'], JSON_THROW_ON_ERROR) : null,
                    ]);
                    DB::table('examen_pregunta')->insert([
                        'apartado_id' => $apartado, 'pregunta_id' => $id,
                        'tiempo_segundos' => (int) $tarea['spec']['tiempo_segundos'], 'ponderacion' => PonderacionExamen::porcentaje($pesos[$indice]),
                        'respuesta_modelo_snapshot' => $pregunta['respuesta_modelo'],
                    ]);
                }
                DB::table('apartado')->where('id', $apartado)->update(['cantidad_preguntas' => DB::table('examen_pregunta')->where('apartado_id', $apartado)->count()]);
                $creadas = $anteriores->count() + $cantidad;
                $completo = $creadas === array_sum($tarea['spec']['composicion']);
                DB::table('generacion_examen_ia')->where('examen_id', $examen)->update([
                    'paso' => $tarea['paso'] + 1, 'creadas' => $creadas, 'estado' => $completo ? 'completo' : 'pendiente',
                    'reserva' => null, 'reservado_en' => null, 'actualizado_en' => now(),
                ]);

                return $this->resumen($this->fila($examen));
            });
        } catch (Throwable $exception) {
            $this->context->ejecutarComoDocente(fn () => DB::table('generacion_examen_ia')->where('examen_id', $examen)->where('reserva', $reserva)
                ->update(['estado' => 'fallido', 'reserva' => null, 'reservado_en' => null, 'actualizado_en' => now()]));
            if ($exception instanceof IaException || $exception instanceof ValidationException) {
                throw $exception;
            }
            report($exception);
            throw new IaException('No se pudo guardar este bloque. El avance anterior se conserva; puedes reintentar.');
        }
    }

    /** Reparte el 100 % por orden de asignación y devuelve las centésimas de las preguntas nuevas. */
    private function repartirPonderacion(Collection $anteriores, int $cantidad): array
    {
        $total = $anteriores->count() + $cantidad;
        $base = intdiv(PonderacionExamen::TOTAL_CENTESIMAS, $total);
        $resto = PonderacionExamen::TOTAL_CENTESIMAS % $total;
        $pesos = array_merge(array_fill(0, $resto, $base + 1), array_fill(0, $total - $resto, $base));

        // Liberar los porcentajes que bajan antes de subir otros o insertar el lote.
        $cambios = $anteriores->sortBy(fn (object $p, int $i): int => $pesos[$i] - PonderacionExamen::centesimas($p->ponderacion));
        foreach ($cambios as $indice => $anterior) {
            if ($pesos[$indice] !== PonderacionExamen::centesimas($anterior->ponderacion)) {
                DB::table('examen_pregunta')->where('id', $anterior->id)
                    ->update(['ponderacion' => PonderacionExamen::porcentaje($pesos[$indice])]);
            }
        }

        return array_slice($pesos, $anteriores->count());
    }

    public function cancelar(int $examen): array
    {
        return $this->context->ejecutarComoDocente(function () use ($examen): array {
            $this->candado($examen);
            $this->fila($examen);
            $this->editable($examen);
            DB::table('generacion_examen_ia')->where('examen_id', $examen)
                ->update(['estado' => 'cancelado', 'reserva' => null, 'reservado_en' => null, 'actualizado_en' => now()]);

            return $this->resumen($this->fila($examen));
        });
    }

    private function fila(int $examen): object
    {
        if (! Schema::hasTable('generacion_examen_ia')) {
            throw new IaException('Falta aplicar la migración del banco compartido y de generación de exámenes.', 503);
        }
        $fila = DB::table('generacion_examen_ia as gi')->join('examen as e', 'e.id', '=', 'gi.examen_id')
            ->join('grupo as g', 'g.id', '=', 'e.grupo_id')->where('gi.examen_id', $examen)
            ->where('gi.docente_id', Auth::id())->where('g.docente_id', Auth::id())->first(['gi.*', 'e.nombre']);
        if (! $fila) {
            throw new IaException('Generación no disponible.', 404);
        }

        return $fila;
    }

    private function resumen(object $fila): array
    {
        $spec = json_decode($fila->especificacion, true, flags: JSON_THROW_ON_ERROR);

        return ['examen_id' => (int) $fila->examen_id, 'nombre' => $fila->nombre, 'estado' => $fila->estado,
            'creadas' => (int) $fila->creadas, 'total' => array_sum($spec['composicion']), 'composicion' => $spec['composicion']];
    }

    private function candado(int $examen): void
    {
        DB::selectOne('SELECT pg_advisory_xact_lock(hashtextextended(CAST(? AS text), 0))', ['bbb-exam-'.$examen]);
    }

    private function preguntas(int $examen): Builder
    {
        return DB::table('examen_pregunta as ep')->join('apartado as a', 'a.id', '=', 'ep.apartado_id')
            ->join('pregunta as p', 'p.id', '=', 'ep.pregunta_id')->where('a.examen_id', $examen);
    }

    private function editable(int $examen): void
    {
        $e = DB::table('examen as e')->join('grupo_con_vigencia as g', 'g.id', '=', 'e.grupo_id')
            ->where('e.id', $examen)->where('g.docente_id', Auth::id())->first(['e.publicado', 'g.activo']);
        if (! $e || ! $e->activo || $e->publicado || DB::table('intento_examen')->where('examen_id', $examen)->exists()) {
            throw new IaException('Solo puedes generar preguntas en un borrador de un grupo activo y sin intentos.', 409);
        }
    }

    private function capacidad(int $cantidad): void
    {
        $plan = DB::table('docente as d')->join('paquete as p', 'p.id', '=', 'd.paquete_id')
            ->join('pago as pg', fn ($join) => $join->on('pg.docente_id', '=', 'd.id')->on('pg.paquete_id', '=', 'd.paquete_id'))
            ->where('d.id', Auth::id())->where('d.estado_pago', 'activo')->where('pg.estado', 'confirmado')
            ->whereRaw('pg.fecha_inicio_vigencia <= CURRENT_TIMESTAMP')->whereRaw('pg.fecha_fin_vigencia > CURRENT_TIMESTAMP')
            ->first(['p.max_preguntas']);
        if (! $plan) {
            throw new IaException('Necesitas un plan activo para generar el examen.', 403);
        }
        if ($cantidad > (int) $plan->max_preguntas || DB::table('pregunta')->where('docente_id', Auth::id())->count() + $cantidad > (int) $plan->max_preguntas) {
            throw new IaException('La cantidad solicitada supera las preguntas disponibles de tu plan. Reduce la cantidad o reutiliza preguntas del banco.', 402);
        }
    }
}
