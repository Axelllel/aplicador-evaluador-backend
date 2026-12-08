<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PonderacionExamen
{
    public const TOTAL_CENTESIMAS = 10_000;

    public const REGLAS = ['required', 'numeric', 'gt:0', 'lte:100', 'decimal:0,2'];

    /** Porcentaje no negativo, validado o leído de una columna NUMERIC(5,2). */
    public static function centesimas(int|float|string $porcentaje): int
    {
        [$entero, $fraccion] = array_pad(explode('.', (string) $porcentaje, 2), 2, '');

        return (int) $entero * 100 + (int) str_pad($fraccion, 2, '0');
    }

    public static function porcentaje(int $centesimas): string
    {
        return sprintf('%d.%02d', intdiv($centesimas, 100), $centesimas % 100);
    }

    public static function maximoAsignable(int $otrasCentesimas, int $original = 0): int
    {
        if ($original > 0 && $otrasCentesimas + $original > self::TOTAL_CENTESIMAS) {
            // El borrador ya excedía el límite. Puede sanearse en varias reducciones estrictas.
            return $original - 1;
        }

        return max(0, self::TOTAL_CENTESIMAS - $otrasCentesimas);
    }

    /**
     * El llamador ya tiene el candado transaccional del examen.
     *
     * @param  object{id: int, ponderacion: int|float|string}|null  $asignacionSustituida
     */
    public static function validarDisponible(int $examenId, int $nuevasCentesimas, ?object $asignacionSustituida = null): void
    {
        $asignaciones = DB::table('examen_pregunta as ep')
            ->join('apartado as a', 'a.id', '=', 'ep.apartado_id')
            ->where('a.examen_id', $examenId);
        if ($asignacionSustituida !== null) {
            $asignaciones->where('ep.id', '<>', $asignacionSustituida->id);
        }

        $asignadas = (int) $asignaciones->sum(DB::raw('ROUND(ep.ponderacion * 100)'));
        $original = self::centesimas($asignacionSustituida->ponderacion ?? 0);
        $maximo = self::maximoAsignable($asignadas, $original);
        if ($nuevasCentesimas <= $maximo) {
            return;
        }

        $mensaje = $maximo < $original
            ? __($original === 1 ? 'examenes.composicion.ya_minima' : 'examenes.composicion.solo_reduccion', ['valor' => self::porcentaje($original)])
            : __('examenes.errores.tope_ponderacion', ['disponible' => self::porcentaje($maximo)]);

        throw ValidationException::withMessages(['ponderacion' => $mensaje]);
    }
}
