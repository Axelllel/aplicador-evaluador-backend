<?php

/**
 * Archivo: VigenciaGrupo.php
 * Módulo: app/Support
 * Descripción: Convierte el último día de clase del docente en el instante de cierre del grupo.
 * Autor: Equipo BigBitByte
 * Creado: 06/12/2026
 * Modificado: 06/12/2026 · Equipo BigBitByte · Vigencia opcional de cursos
 */

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonImmutable;

final class VigenciaGrupo
{
    public static function hoy(): string
    {
        return CarbonImmutable::today(ReglasExamen::zonaDelDocente())->toDateString();
    }

    public static function venceEn(?string $ultimoDia): ?string
    {
        return $ultimoDia === null ? null : CarbonImmutable::createFromFormat(
            '!Y-m-d', $ultimoDia, ReglasExamen::zonaDelDocente()
        )->addDay()->utc()->toIso8601String();
    }

    public static function permiteApertura(string $apertura, ?string $venceEn): bool
    {
        return $venceEn === null || CarbonImmutable::parse($apertura, 'UTC')->lessThan(CarbonImmutable::parse($venceEn));
    }

    public static function ultimoDia(?string $venceEn): ?string
    {
        return $venceEn === null ? null : CarbonImmutable::parse($venceEn)
            ->setTimezone(ReglasExamen::zonaDelDocente())->subSecond()->toDateString();
    }
}
