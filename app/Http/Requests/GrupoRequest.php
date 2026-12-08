<?php

/**
 * Archivo: GrupoRequest.php
 * Módulo: app/Http/Requests
 * Descripción: Valida la materia y la fecha opcional de cierre al crear o actualizar un curso
 *              (Manual COD-WEB, secciones 6.10 y 6.18).
 * Autor: Leonardo Ballestero López
 * Creado: 06/11/2026
 * Modificado: 06/11/2026 · Leonardo Ballestero López · Versión inicial
 */

declare(strict_types=1);

namespace App\Http\Requests;

use App\Support\VigenciaGrupo;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Valida el alta y los cambios de vigencia de un grupo.
 */
class GrupoRequest extends FormRequest
{
    /**
     * La sesión ya la exige el middleware panel.sesion.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Define las reglas de validación; los mensajes salen de lang/es/validation.php.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        $fecha = ['bail', 'nullable', 'date_format:Y-m-d', 'after_or_equal:'.VigenciaGrupo::hoy()];
        if ($this->isMethod('PATCH')) {
            return ['fecha_fin' => ['present', ...$fecha]];
        }

        return [
            'materia' => ['required', 'string', 'min:2', 'max:150'],
            'fecha_fin' => $fecha,
            'configurar_evaluacion' => ['sometimes', 'boolean'],
        ];
    }
}
