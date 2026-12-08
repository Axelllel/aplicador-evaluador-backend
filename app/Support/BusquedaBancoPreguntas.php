<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use voku\helper\ASCII;

final class BusquedaBancoPreguntas
{
    /** Busca todos los términos en el enunciado y el lenguaje, en cualquier orden. */
    public static function filtrar(Collection $preguntas, string $busqueda): Collection
    {
        if ($busqueda === '') {
            return $preguntas;
        }

        $terminos = preg_split('/\s+/u', self::normalizar($busqueda), -1, PREG_SPLIT_NO_EMPTY);

        return $preguntas->filter(fn (array $pregunta): bool => Str::containsAll(
            self::normalizar($pregunta['enunciado'].' '.($pregunta['lenguaje'] ?? '')),
            $terminos,
        ));
    }

    /**
     * Palabras de los enunciados y lenguajes reales, en orden de frecuencia por pregunta.
     * El banco no guarda una taxonomía de temas.
     *
     * @return list<string>
     */
    public static function sugerencias(Collection $preguntas): array
    {
        $comunes = array_flip([
            'como', 'con', 'cual', 'cuales', 'cuando', 'cuanto', 'del', 'desde', 'donde', 'entre',
            'esta', 'este', 'estos', 'las', 'los', 'para', 'por', 'que', 'segun', 'sin', 'son', 'sus',
            'una', 'uno', 'unas', 'unos', 'define', 'describe', 'elige', 'explica', 'identifica',
            'indica', 'opcion', 'pregunta', 'relaciona', 'respuesta', 'selecciona', 'siguiente', 'siguientes',
        ]);
        $frecuencias = [];
        $etiquetas = [];

        foreach ($preguntas as $pregunta) {
            preg_match_all('/\b\p{L}[\p{L}\p{M}\p{N}]{2,39}\b/u', $pregunta['enunciado'], $palabras);
            $candidatas = $palabras[0];
            if (! empty($pregunta['lenguaje'])) {
                $candidatas[] = $pregunta['lenguaje'];
            }

            $vistas = [];
            foreach ($candidatas as $palabra) {
                $clave = self::normalizar($palabra);
                if (isset($comunes[$clave]) || isset($vistas[$clave])) {
                    continue;
                }

                $vistas[$clave] = true;
                $etiquetas[$clave] ??= $palabra;
                $frecuencias[$clave] = ($frecuencias[$clave] ?? 0) + 1;
            }
        }

        arsort($frecuencias);

        $masFrecuentes = array_slice(array_keys($frecuencias), 0, 30);

        return array_map(fn ($clave): string => $etiquetas[$clave], $masFrecuentes);
    }

    private static function normalizar(string $texto): string
    {
        return Str::lower(ASCII::to_ascii($texto, remove_unsupported_chars: false));
    }
}
