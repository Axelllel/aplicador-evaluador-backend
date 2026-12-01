{{--
    Archivo: group-filter.blade.php
    Módulo: resources/views/student
    Descripción: Filtro opcional por inscripción sin cerrar la sesión del alumno.
    Autor: Axel Rebollo Zeferino
    Creado: 01/12/2026
    Modificado: 01/12/2026 · Axel Rebollo Zeferino · Vista conjunta de grupos
--}}
<label class="sr-only" for="bbb-group-filter">Filtrar por grupo</label>
<select id="bbb-group-filter" name="grupo" data-group-filter>
    <option value="">Todos mis grupos</option>
    @foreach ($groups as $group)
        <option value="{{ $group['grupo_id'] }}" @selected(($groupFilter ?? null) === $group['grupo_id'])>{{ $group['materia'] }} · Grupo #{{ $group['grupo_id'] }}</option>
    @endforeach
</select>
