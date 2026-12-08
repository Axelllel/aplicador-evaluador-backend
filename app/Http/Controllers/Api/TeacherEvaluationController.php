<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TeacherEvaluationController extends Controller
{
    private function ownGroup(Request $request, int $groupId, bool $requireActive = false): bool
    {
        return DB::table('grupo_con_vigencia')->where('id', $groupId)
            ->where('docente_id', $request->user()->getAuthIdentifier())
            ->when($requireActive, fn ($query) => $query->where('activo', true))
            ->exists();
    }

    public function index(Request $request, int $groupId): JsonResponse
    {
        if (! $this->ownGroup($request, $groupId)) {
            return response()->json(['message' => 'Grupo no disponible.'], 404);
        }
        $rows = DB::table('evaluacion')->where('grupo_id', $groupId)->orderBy('numero')->orderBy('id')->get();
        $rubros = DB::table('rubro_evaluacion')->whereIn('evaluacion_id', $rows->pluck('id'))
            ->orderBy('id')->get(['id', 'tipo', 'porcentaje', 'evaluacion_id'])->groupBy('evaluacion_id');
        foreach ($rows as $row) {
            $row->rubros = $rubros->get($row->id, collect())->map(fn (object $rubro): array => [
                'id' => $rubro->id, 'tipo' => $rubro->tipo, 'porcentaje' => $rubro->porcentaje,
            ]);
        }

        return response()->json(['data' => $rows]);
    }

    public function store(Request $request, int $groupId): JsonResponse
    {
        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:100'], 'numero' => ['sometimes', 'required', 'integer', 'min:1', 'max:2147483647'],
            'rubros' => ['required', 'array', 'min:1', 'max:30'],
            'rubros.*.tipo' => ['required', 'string', 'max:50'],
            'rubros.*.porcentaje' => ['required', 'numeric', 'gt:0', 'lte:100', 'decimal:0,2'],
        ]);
        if (! $this->ownGroup($request, $groupId, true)) {
            return response()->json(['message' => 'Grupo no disponible.'], 404);
        }
        $total = array_sum(array_map(fn ($r) => (int) round((float) $r['porcentaje'] * 100), $data['rubros']));
        if ($total !== 10000) {
            throw ValidationException::withMessages(['rubros' => 'Los rubros deben sumar 100 %.']);
        }
        try {
            $id = DB::transaction(function () use ($groupId, $data) {
                abort_unless(DB::table('grupo')->where('id', $groupId)->lockForUpdate()->first(), 404);
                $numero = $data['numero'] ?? ((int) DB::table('evaluacion')->where('grupo_id', $groupId)->max('numero') + 1);

                $id = DB::table('evaluacion')->insertGetId([
                    'grupo_id' => $groupId,
                    'nombre' => $data['nombre'],
                    'numero' => $numero,
                ]);
                foreach ($data['rubros'] as $r) {
                    DB::table('rubro_evaluacion')->insert(['evaluacion_id' => $id,
                        'tipo' => $r['tipo'], 'porcentaje' => $r['porcentaje']]);
                }

                // El trigger diferido comprueba el 100% al confirmar.
                return $id;
            });
        } catch (QueryException $e) {
            return response()->json(['message' => 'No se pudo crear la evaluacion.'], 422);
        }

        return response()->json(['data' => ['id' => $id]], 201);
    }

    public function show(Request $request, int $grupoId, int $evaluacionId): JsonResponse
    {
        $evaluacion = $this->evaluacionDelGrupo($request, $grupoId, $evaluacionId);
        $rubros = DB::table('rubro_evaluacion')->where('evaluacion_id', $evaluacionId)->orderBy('id')->get();
        $alumnos = DB::table('alumno_grupo as ag')->join('alumno as a', 'a.id', '=', 'ag.alumno_id')
            ->where('ag.grupo_id', $grupoId)->orderBy('a.nombre')->orderBy('a.id')->get(['a.id', 'a.nombre']);
        $notas = DB::table('calificacion_rubro as c')
            ->join('rubro_evaluacion as r', 'r.id', '=', 'c.rubro_id')
            ->join('alumno_grupo as ag', 'ag.alumno_id', '=', 'c.alumno_id')
            ->where('r.evaluacion_id', $evaluacionId)->where('ag.grupo_id', $grupoId)
            ->get(['c.alumno_id', 'c.rubro_id', 'c.valor'])->groupBy('alumno_id');

        return response()->json(['data' => [
            'evaluacion' => $evaluacion,
            'rubros' => $rubros,
            'alumnos' => $alumnos->map(function (object $alumno) use ($rubros, $notas): array {
                $porRubro = $notas->get($alumno->id, collect())->pluck('valor', 'rubro_id');
                $completa = $rubros->isNotEmpty() && $porRubro->count() === $rubros->count();
                $total = $completa
                    ? $rubros->sum(fn (object $rubro): float => (float) $porRubro[$rubro->id] * (float) $rubro->porcentaje / 100)
                    : null;

                return [
                    'id' => $alumno->id,
                    'nombre' => $alumno->nombre,
                    'notas' => $porRubro,
                    'total' => $total === null ? null : round($total, 2),
                ];
            }),
        ]])->header('Cache-Control', 'no-store');
    }

    public function gradeStudent(Request $request, int $grupoId, int $evaluacionId, int $alumnoId): JsonResponse
    {
        // Las bajas de grupos y alumnos bloquean esta fila antes de retirar sus notas.
        abort_unless(DB::table('grupo')->where('id', $grupoId)
            ->where('docente_id', $request->user()->getAuthIdentifier())->sharedLock()->first(), 404);
        $this->evaluacionDelGrupo($request, $grupoId, $evaluacionId);
        abort_unless(DB::table('alumno_grupo')->where('grupo_id', $grupoId)->where('alumno_id', $alumnoId)->exists(), 404);

        $datos = $request->validate([
            'notas' => ['required', 'array', 'max:30'],
            'notas.*' => ['nullable', 'numeric', 'between:0,100', 'decimal:0,2'],
        ]);

        $rubros = DB::table('rubro_evaluacion')->where('evaluacion_id', $evaluacionId)->pluck('id');
        if (array_diff(array_keys($datos['notas']), $rubros->all()) !== []) {
            throw ValidationException::withMessages(['notas' => 'Solo puedes calificar los rubros de esta evaluación.']);
        }
        $filas = [];
        foreach ($datos['notas'] as $rubroId => $nota) {
            if ($nota !== null) {
                $filas[] = ['rubro_id' => $rubroId, 'alumno_id' => $alumnoId, 'valor' => $nota];
            }
        }
        if ($filas === []) {
            throw ValidationException::withMessages(['notas' => 'Escribe al menos una calificación.']);
        }
        DB::table('calificacion_rubro')->upsert($filas, ['rubro_id', 'alumno_id'], ['valor']);

        return response()->json(['data' => ['alumno_id' => $alumnoId]]);
    }

    private function evaluacionDelGrupo(Request $request, int $grupoId, int $evaluacionId): object
    {
        abort_unless($this->ownGroup($request, $grupoId), 404);
        $evaluacion = DB::table('evaluacion')->where('grupo_id', $grupoId)->where('id', $evaluacionId)->first();
        abort_if($evaluacion === null, 404);

        return $evaluacion;
    }

    public function gradeRubric(Request $request, int $rubroId): JsonResponse
    {
        $data = $request->validate(['alumno_id' => ['required', 'integer', 'min:1'],
            'valor' => ['required', 'numeric', 'between:0,100']]);
        $rubro = DB::table('rubro_evaluacion as r')->join('evaluacion as e', 'e.id', '=', 'r.evaluacion_id')
            ->join('grupo as g', 'g.id', '=', 'e.grupo_id')
            ->where('r.id', $rubroId)->where('g.docente_id', $request->user()->getAuthIdentifier())
            ->first(['r.id', 'g.id as grupo_id']);
        if (! $rubro || ! DB::table('alumno_grupo')->where('grupo_id', $rubro->grupo_id)
            ->where('alumno_id', $data['alumno_id'])->exists()) {
            return response()->json(['message' => 'Rubro o alumno no disponible.'], 404);
        }
        DB::table('calificacion_rubro')->updateOrInsert(['rubro_id' => $rubroId,
            'alumno_id' => $data['alumno_id']], ['valor' => $data['valor']]);

        return response()->json(['data' => ['rubro_id' => $rubroId, 'alumno_id' => $data['alumno_id'],
            'valor' => $data['valor']]]);
    }
}
