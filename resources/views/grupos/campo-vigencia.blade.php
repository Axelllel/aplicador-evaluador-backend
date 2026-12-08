{{--
    Archivo: campo-vigencia.blade.php
    Módulo: resources/views/grupos
    Descripción: Último día de clase, en el calendario del docente.
    Autor: Equipo BigBitByte
    Creado: 06/12/2026
    Modificado: 06/12/2026 · Equipo BigBitByte · Vigencia de grupos
--}}
<x-campo-texto nombre="fecha_fin" tipo="date" :etiqueta="__('grupos.vigencia.campo')"
    :ayuda="__('grupos.vigencia.ayuda', ['zona' => \App\Support\ReglasExamen::zonaDelDocente()])"
    :min="\App\Support\VigenciaGrupo::hoy()" :valor="old('fecha_fin', $ultimoDia ?? null)" />
<p class="text-sm text-texto-suave">{{ __('grupos.vigencia.efecto') }}</p>
