{{--
    Archivo: crear.blade.php
    Módulo: resources/views/grupos
    Descripción: Alta del grupo y elección de su escala de evaluación.
    Autor: Equipo BigBitByte
    Creado: 07/12/2026
    Modificado: 07/12/2026 · Equipo BigBitByte · Versión inicial
--}}
<x-layouts.panel :titulo="__('grupos.nuevo.encabezado')">
    <x-tarjeta class="max-w-2xl">
        <form method="POST" action="{{ route('panel.grupos.store') }}" class="space-y-6">
            @csrf
            <x-campo-texto
                nombre="materia"
                :etiqueta="__('grupos.nuevo.materia')"
                :ayuda="__('grupos.nuevo.ayuda')"
                maxlength="150"
                required
            />

            @include('grupos.campo-vigencia')

            <fieldset class="space-y-2" aria-describedby="ayuda-escala">
                <legend class="mb-2 text-sm font-semibold text-primario">{{ __('grupos.nuevo.escala') }}</legend>
                <p id="ayuda-escala" class="text-sm text-texto-suave">{{ __('grupos.nuevo.escala_ayuda') }}</p>
                @php($configurar = in_array(old('configurar_evaluacion'), ['1', 1, true], true))
                <div class="grid gap-3 sm:grid-cols-2">
                    <label class="flex cursor-pointer items-center gap-2 rounded-lg border border-borde px-3 py-3 text-sm text-primario">
                        <input type="radio" name="configurar_evaluacion" value="0" @checked(! $configurar)>
                        {{ __('grupos.nuevo.sin_escala') }}
                    </label>
                    <label class="flex cursor-pointer items-center gap-2 rounded-lg border border-borde px-3 py-3 text-sm text-primario">
                        <input type="radio" name="configurar_evaluacion" value="1" @checked($configurar)>
                        {{ __('grupos.nuevo.con_escala') }}
                    </label>
                </div>
                @error('configurar_evaluacion')
                    <p class="text-sm" role="alert">{{ $message }}</p>
                @enderror
            </fieldset>

            <div class="flex flex-wrap justify-end gap-3">
                <x-boton variante="secundario" :href="route('panel.grupos')">{{ __('grupos.nuevo.cancelar') }}</x-boton>
                <x-boton type="submit" accion="guardar">{{ __('grupos.nuevo.crear') }}</x-boton>
            </div>
        </form>
    </x-tarjeta>
</x-layouts.panel>
