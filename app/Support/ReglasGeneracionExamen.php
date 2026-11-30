<?php

/**
 * Archivo: ReglasGeneracionExamen.php
 * Módulo: app/Support
 * Descripción: Comparte la especificación validada de generación de exámenes entre web y API.
 * Autor: Axel Rebollo Zeferino
 * Creado: 30/11/2026
 * Modificado: 30/11/2026 · Equipo BigBitByte · Exámenes con IA
 */

declare(strict_types=1);

namespace App\Support;

use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ReglasGeneracionExamen
{
    public const TIPOS = ['opcion_multiple', 'relacion_columnas', 'abierta', 'programacion'];

    public static function rules(): array
    {
        $rules = [
            'modo' => ['sometimes', Rule::in(['ia', 'manual'])],
            'tema' => ['exclude_unless:modo,ia', 'required', 'string', 'min:3', 'max:200'],
            'nivel' => ['exclude_unless:modo,ia', 'required', Rule::in(['basico', 'intermedio', 'avanzado'])],
            'instrucciones' => ['exclude_unless:modo,ia', 'nullable', 'string', 'max:6000'],
            'tiempo_segundos' => ['exclude_unless:modo,ia', 'required', 'integer', 'between:1,7200'],
            'composicion' => ['exclude_unless:modo,ia', 'required', 'array:'.implode(',', self::TIPOS)],
        ];
        foreach (self::TIPOS as $type) {
            $rules['composicion.'.$type] = ['exclude_unless:modo,ia', 'required', 'integer', 'between:0,200'];
        }

        return $rules;
    }

    public static function validarTotal(array $datos): void
    {
        if (($datos['modo'] ?? 'manual') !== 'ia') {
            return;
        }
        $total = array_sum($datos['composicion']);
        if ($total < 1 || $total > 200) {
            throw ValidationException::withMessages(['composicion' => ['El examen debe tener entre 1 y 200 preguntas en total, dentro del límite de tu plan.']]);
        }
    }
}
