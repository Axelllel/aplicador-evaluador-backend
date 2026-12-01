<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\CredencialAlumnoService;
use App\Services\DatabaseUserContext;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PinRecoveryController extends Controller
{
    public function index(DatabaseUserContext $context): JsonResponse
    {
        try {
            $row = $context->ejecutarComoDocente(fn () => DB::selectOne('SELECT public.fn_listar_recuperaciones_pin() AS data'));
        } catch (QueryException $exception) {
            return $this->error($exception);
        }

        return response()->json(['data' => json_decode($row->data, true, flags: JSON_THROW_ON_ERROR)])
            ->header('Cache-Control', 'no-store');
    }

    public function resetByTeacher(Request $request, int $grupoId, int $alumnoId, DatabaseUserContext $context, CredencialAlumnoService $credentials): JsonResponse
    {
        $data = $request->validate(['nombre_confirmacion' => ['required', 'string', 'min:2', 'max:150']]);
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $pin = $credentials->generarCodigo();
            try {
                $row = $context->ejecutarComoDocente(fn () => DB::selectOne(
                    'SELECT public.fn_restablecer_pin_docente(?::bigint,?::bigint,?::text,?::text) AS alumno_id',
                    [$grupoId, $alumnoId, $data['nombre_confirmacion'], $credentials->hashCodigo($pin)],
                ));

                return response()->json(['data' => ['alumno_id' => (int) $row->alumno_id, 'codigo_acceso' => $pin]])
                    ->header('Cache-Control', 'no-store');
            } catch (QueryException $exception) {
                $state = $exception->errorInfo[0] ?? '';
                if ($state === '23505' && $attempt < 4) {
                    continue;
                }
                if ($state === 'P1003') {
                    $message = 'El nombre no coincide con el registrado para este alumno.';

                    return response()->json(['message' => $message, 'errors' => ['nombre_confirmacion' => [$message]]], 422)
                        ->header('Cache-Control', 'no-store');
                }

                return $this->error($exception);
            }
        }

        return response()->json(['message' => 'No fue posible generar el PIN.'], 503)->header('Cache-Control', 'no-store');
    }

    public function teacherRequest(Request $request, int $grupoId, int $alumnoId, DatabaseUserContext $context): JsonResponse
    {
        $data = $request->validate([
            'identidad_verificada' => ['required', 'accepted'],
            'motivo' => ['required', 'string', 'min:10', 'max:1000'],
        ]);
        try {
            $row = $context->ejecutarComoDocente(fn () => DB::selectOne(
                'SELECT public.fn_solicitar_recuperacion_pin_docente(?::bigint,?::bigint,?::text,?::text) AS id',
                [$grupoId, $alumnoId, 'PIN-'.Str::uuid(), $data['motivo']],
            ));
        } catch (QueryException $exception) {
            return $this->error($exception);
        }

        return response()->json(['data' => ['caso_id' => (int) $row->id, 'estado' => 'pendiente_autorizacion']], 201)
            ->header('Cache-Control', 'no-store');
    }

    public function store(Request $request, DatabaseUserContext $context): JsonResponse
    {
        $data = $request->validate([
            'alumno_id' => ['required', 'integer', 'min:1'],
            'folio_caso' => ['required', 'string', 'min:4', 'max:100'],
            'referencia_identidad' => ['required', 'string', 'min:4', 'max:200'],
            'referencia_canal' => ['required', 'string', 'min:4', 'max:200'],
            'motivo' => ['required', 'string', 'min:10', 'max:1000'],
            'identidad_verificada' => ['required', 'accepted'],
        ]);
        try {
            $row = $context->ejecutarComoDocente(fn () => DB::selectOne(
                'SELECT public.fn_solicitar_recuperacion_pin(?::bigint,?::text,?::text,?::text,?::text) AS id',
                [$data['alumno_id'], $data['folio_caso'], $data['referencia_identidad'], $data['referencia_canal'], $data['motivo']]));
        } catch (QueryException $exception) {
            return $this->error($exception);
        }

        return response()->json(['data' => ['caso_id' => (int) $row->id, 'estado' => 'pendiente_autorizacion']], 201)->header('Cache-Control', 'no-store');
    }

    public function authorizeRecovery(Request $request, int $caseId, DatabaseUserContext $context, CredencialAlumnoService $credentials): JsonResponse
    {
        // Ningún campo del cliente elige el PIN ni la identidad del autorizador.
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $pin = $credentials->generarCodigo();
            try {
                $row = $context->ejecutarComoDocente(fn () => DB::selectOne(
                    'SELECT public.fn_autorizar_recuperacion_pin(?::bigint,?::text) AS alumno_id', [$caseId, $credentials->hashCodigo($pin)]));

                return response()->json(['data' => ['alumno_id' => (int) $row->alumno_id, 'codigo_acceso' => $pin],
                    'message' => 'Entrega este código una sola vez mediante el canal validado del caso. Las sesiones anteriores fueron revocadas.'])
                    ->header('Cache-Control', 'no-store');
            } catch (QueryException $exception) {
                if (($exception->errorInfo[0] ?? '') === '23505' && $attempt < 4) {
                    continue;
                }

                return $this->error($exception);
            }
        }

        return response()->json(['message' => 'No fue posible emitir el código.'], 503);
    }

    private function error(QueryException $exception): JsonResponse
    {
        $state = $exception->errorInfo[0] ?? '';

        return response()->json(['message' => 'Operación de recuperación no disponible.'], match ($state) {
            '42501' => 403, 'P1003', '23505' => 409, default => 503,
        })->header('Cache-Control', 'no-store');
    }
}
