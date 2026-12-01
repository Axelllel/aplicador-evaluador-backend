<?php

/**
 * Archivo: StudentAccessController.php
 * Módulo: app/Http/Controllers/Api
 * Descripción: Autentica el mismo perfil con PIN sin solicitar un folio de grupo.
 * Autor: Axel Rebollo Zeferino
 * Creado: 01/12/2026
 * Modificado: 01/12/2026 · Axel Rebollo Zeferino · Ingreso independiente de inscripción
 */

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\CredencialAlumnoService;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StudentAccessController extends Controller
{
    public function store(Request $request, CredencialAlumnoService $credentials): JsonResponse
    {
        $data = $request->validate(['codigo_acceso' => ['required', 'string', 'regex:/\A[A-Za-z]{4}[0-9]{2}\z/']]);
        try {
            $row = DB::selectOne('SELECT public.fn_autenticar_alumno_pin(?::text) AS data', [
                $credentials->hashCodigo(mb_strtoupper($data['codigo_acceso'])),
            ], false);
        } catch (QueryException $exception) {
            if (($exception->errorInfo[0] ?? '') === 'P1004') {
                return response()->json(['message' => 'El PIN no es válido. Revisa el código que guardaste.'], 401);
            }

            return response()->json(['message' => 'El ingreso con PIN no está disponible. Intenta más tarde.',
                'code' => ($exception->errorInfo[0] ?? '') === '42883' ? 'MIGRATION_REQUIRED' : 'SERVICE_UNAVAILABLE'], 503);
        }

        return response()->json(['data' => json_decode($row->data, true, flags: JSON_THROW_ON_ERROR)]);
    }
}
