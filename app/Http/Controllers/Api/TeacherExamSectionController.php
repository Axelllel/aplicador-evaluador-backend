<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\ModificaExamenBorrador;
use App\Http\Controllers\Controller;
use App\Support\PonderacionExamen;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Gestion docente: apartados y vinculacion de preguntas a examenes en borrador.
 * Todas las operaciones ocurren bajo VerifySupabaseToken + app.docente_id (RLS).
 */
class TeacherExamSectionController extends Controller
{
    use ModificaExamenBorrador;

    public function index(Request $request, int $examenId): JsonResponse
    {
        $docenteId = (string) $request->user()->getAuthIdentifier();
        if (! $this->examenPropio($examenId, $docenteId)) {
            return response()->json(['message' => 'Examen no disponible.'], 404);
        }

        $apartados = DB::table('apartado')
            ->where('examen_id', $examenId)
            ->orderBy('id')
            ->get(['id', 'examen_id', 'tipo', 'cantidad_preguntas']);

        $preguntas = DB::table('examen_pregunta as ep')
            ->join('pregunta as p', 'p.id', '=', 'ep.pregunta_id')
            ->whereIn('ep.apartado_id', $apartados->pluck('id'))->orderBy('ep.id')
            ->get(['ep.id as examen_pregunta_id', 'ep.apartado_id', 'ep.pregunta_id',
                'p.tipo', 'p.enunciado', 'ep.tiempo_segundos', 'ep.ponderacion'])
            ->groupBy('apartado_id');
        foreach ($apartados as $apartado) {
            $apartado->preguntas = ($preguntas[$apartado->id] ?? collect())->map(function (object $pregunta): object {
                unset($pregunta->apartado_id);

                return $pregunta;
            })->values();
        }

        return response()->json(['data' => $apartados]);
    }

    public function store(Request $request, int $examenId): JsonResponse
    {
        $datos = $request->validate([
            'tipo' => ['required', Rule::in([
                'opcion_multiple', 'relacion_columnas', 'abierta', 'programacion',
            ])],
            'cantidad_preguntas' => ['required', 'integer', 'min:1', 'max:200'],
        ]);
        $docenteId = (string) $request->user()->getAuthIdentifier();

        return $this->modificarBorrador($examenId, $docenteId, function () use ($examenId, $datos): JsonResponse {
            $id = DB::table('apartado')->insertGetId([
                'examen_id' => $examenId,
                'tipo' => $datos['tipo'],
                'cantidad_preguntas' => $datos['cantidad_preguntas'],
            ]);

            return response()->json(['data' => [
                'id' => $id,
                'examen_id' => $examenId,
                'tipo' => $datos['tipo'],
                'cantidad_preguntas' => $datos['cantidad_preguntas'],
            ]], 201);
        });
    }

    public function attachQuestion(Request $request, int $examenId, int $apartadoId): JsonResponse
    {
        $datos = $request->validate([
            'pregunta_id' => ['required', 'integer', 'min:1'],
            'tiempo_segundos' => ['required', 'integer', 'min:1', 'max:7200'],
            'ponderacion' => PonderacionExamen::REGLAS,
        ]);
        $docenteId = (string) $request->user()->getAuthIdentifier();

        return $this->modificarBorrador($examenId, $docenteId, function () use ($examenId, $apartadoId, $datos): JsonResponse {
            $apartado = DB::table('apartado')
                ->where('id', $apartadoId)
                ->where('examen_id', $examenId)
                ->first(['id', 'tipo', 'cantidad_preguntas']);
            if (! $apartado) {
                return response()->json(['message' => 'Apartado no disponible.'], 404);
            }

            $pregunta = DB::table('pregunta')
                ->where('id', $datos['pregunta_id'])
                ->first(['id', 'tipo', 'respuesta_modelo']);
            if (! $pregunta) {
                return response()->json(['message' => 'Pregunta no disponible.'], 404);
            }
            if ($pregunta->tipo !== $apartado->tipo) {
                return response()->json(['message' => 'El tipo de pregunta no coincide con el apartado.'], 422);
            }

            $usadas = DB::table('examen_pregunta')->where('apartado_id', $apartadoId)->count();
            if ($usadas >= $apartado->cantidad_preguntas) {
                return response()->json(['message' => 'El apartado ya tiene la cantidad configurada.'], 409);
            }

            $repetida = DB::table('examen_pregunta as ep')
                ->join('apartado as a', 'a.id', '=', 'ep.apartado_id')
                ->where('a.examen_id', $examenId)
                ->where('ep.pregunta_id', $pregunta->id)
                ->exists();
            if ($repetida) {
                return response()->json(['message' => 'La pregunta ya pertenece a este examen.'], 409);
            }

            PonderacionExamen::validarDisponible($examenId, PonderacionExamen::centesimas($datos['ponderacion']));

            // La respuesta modelo se copia del banco a un snapshot inmutable
            // de esta asignacion, y jamas se recibe del cliente.
            $id = $this->insertarPreguntaCompartida([
                'apartado_id' => $apartadoId,
                'pregunta_id' => $pregunta->id,
                'tiempo_segundos' => $datos['tiempo_segundos'],
                'ponderacion' => $datos['ponderacion'],
                'respuesta_modelo_snapshot' => $pregunta->respuesta_modelo,
            ]);

            return response()->json(['data' => [
                'examen_pregunta_id' => $id,
                'apartado_id' => $apartadoId,
                'pregunta_id' => $pregunta->id,
                'tiempo_segundos' => $datos['tiempo_segundos'],
                'ponderacion' => $datos['ponderacion'],
            ]], 201);
        });
    }

    /** La pregunta determina su tipo; no se recibe un apartado elegido por el cliente. */
    public function attachQuestionAutomatically(Request $request, int $examenId): JsonResponse
    {
        $datos = $request->validate([
            'pregunta_id' => ['required', 'integer', 'min:1'],
            'tiempo_segundos' => ['required', 'integer', 'min:1', 'max:7200'],
            'ponderacion' => PonderacionExamen::REGLAS,
        ]);
        $docenteId = (string) $request->user()->getAuthIdentifier();

        return $this->modificarBorrador($examenId, $docenteId, function () use ($examenId, $datos): JsonResponse {
            $pregunta = DB::table('pregunta')
                ->where('id', $datos['pregunta_id'])
                ->first(['id', 'tipo', 'respuesta_modelo']);
            if (! $pregunta) {
                return response()->json(['message' => 'Pregunta no disponible.'], 404);
            }
            $repetida = DB::table('examen_pregunta as ep')
                ->join('apartado as a', 'a.id', '=', 'ep.apartado_id')
                ->where('a.examen_id', $examenId)->where('ep.pregunta_id', $pregunta->id)->exists();
            if ($repetida) {
                return response()->json(['message' => 'La pregunta ya pertenece a este examen.'], 409);
            }

            PonderacionExamen::validarDisponible($examenId, PonderacionExamen::centesimas($datos['ponderacion']));

            $apartadoId = DB::table('apartado')->where('examen_id', $examenId)
                ->where('tipo', $pregunta->tipo)->orderBy('id')->value('id');
            if ($apartadoId === null) {
                $apartadoId = DB::table('apartado')->insertGetId([
                    'examen_id' => $examenId, 'tipo' => $pregunta->tipo, 'cantidad_preguntas' => 1,
                ]);
            }
            $id = $this->insertarPreguntaCompartida([
                'apartado_id' => $apartadoId, 'pregunta_id' => $pregunta->id,
                'tiempo_segundos' => $datos['tiempo_segundos'], 'ponderacion' => $datos['ponderacion'],
                'respuesta_modelo_snapshot' => $pregunta->respuesta_modelo,
            ]);
            $this->sincronizarApartados($examenId);

            return response()->json(['data' => [
                'examen_pregunta_id' => $id, 'apartado_id' => (int) $apartadoId,
                'pregunta_id' => (int) $pregunta->id, 'tipo' => $pregunta->tipo,
                'tiempo_segundos' => (int) $datos['tiempo_segundos'], 'ponderacion' => $datos['ponderacion'],
            ]], 201);
        });
    }

    private function insertarPreguntaCompartida(array $datos): int
    {
        try {
            return DB::table('examen_pregunta')->insertGetId($datos);
        } catch (QueryException $exception) {
            if (($exception->errorInfo[0] ?? '') === 'P2102') {
                throw ValidationException::withMessages(['pregunta_id' => ['El autor cambió el tipo de esta pregunta. Actualiza el banco y vuelve a seleccionarla.']]);
            }

            throw $exception;
        }
    }

    public function updateWeight(Request $request, int $examenId, int $examenPreguntaId): JsonResponse
    {
        $datos = $request->validate([
            'ponderacion' => PonderacionExamen::REGLAS,
        ]);
        $docenteId = (string) $request->user()->getAuthIdentifier();

        return $this->modificarBorrador($examenId, $docenteId, function () use ($examenId, $examenPreguntaId, $datos): JsonResponse {
            $consulta = DB::table('examen_pregunta')
                ->where('id', $examenPreguntaId)
                ->whereIn('apartado_id', DB::table('apartado')->select('id')->where('examen_id', $examenId));
            $asignacion = $consulta->first(['id', 'ponderacion']);
            if (! $asignacion) {
                return response()->json(['message' => 'Pregunta no disponible en este examen.'], 404);
            }

            PonderacionExamen::validarDisponible($examenId, PonderacionExamen::centesimas($datos['ponderacion']), $asignacion);
            $consulta->update(['ponderacion' => $datos['ponderacion']]);

            return response()->json(['data' => [
                'examen_pregunta_id' => $examenPreguntaId,
                'ponderacion' => $datos['ponderacion'],
            ]]);
        });
    }
}
