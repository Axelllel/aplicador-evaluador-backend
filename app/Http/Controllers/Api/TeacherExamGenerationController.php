<?php

/**
 * Archivo: TeacherExamGenerationController.php
 * Módulo: app/Http/Controllers/Api
 * Descripción: Expone progreso y generación de borradores con IA para web y móvil.
 * Autor: Axel Rebollo Zeferino
 * Creado: 30/11/2026
 * Modificado: 30/11/2026 · Equipo BigBitByte · Exámenes con IA
 */

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Exceptions\IaException;
use App\Http\Controllers\Controller;
use App\Services\GeneracionExamenIaService;
use Illuminate\Http\JsonResponse;

class TeacherExamGenerationController extends Controller
{
    public function __construct(private readonly GeneracionExamenIaService $generacion) {}

    public function show(int $examenId): JsonResponse
    {
        return $this->responder(fn (): array => $this->generacion->estado($examenId));
    }

    public function next(int $examenId): JsonResponse
    {
        return $this->responder(fn (): array => $this->generacion->siguiente($examenId));
    }

    public function cancel(int $examenId): JsonResponse
    {
        return $this->responder(fn (): array => $this->generacion->cancelar($examenId));
    }

    private function responder(callable $accion): JsonResponse
    {
        try {
            return response()->json(['data' => $accion()])->header('Cache-Control', 'no-store');
        } catch (IaException $exception) {
            return response()->json(['message' => $exception->getMessage()], $exception->httpStatus)->header('Cache-Control', 'no-store');
        }
    }
}
