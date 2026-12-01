{{--
    Archivo: recuperaciones-pin.blade.php
    Módulo: resources/views/grupos
    Descripción: Seguimiento de solicitudes y bandeja de autorización independiente.
    Autor: Axel Rebollo Zeferino
    Creado: 01/12/2026
    Modificado: 01/12/2026 · Axel Rebollo Zeferino · Recuperación controlada
--}}
<x-layouts.panel titulo="Recuperación de PIN" descripcion="Solicitudes de recuperación del acceso del alumno.">
    <div class="space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="max-w-2xl text-sm text-secundario">El docente solicita la recuperación desde Alumnos del grupo. Otra persona habilitada para autorización aprueba y entrega el nuevo PIN presencialmente.</p>
            <x-boton variante="secundario" :href="route('panel.grupos')">Volver a grupos</x-boton>
        </div>
        @forelse ($casos as $caso)
            <x-tarjeta class="space-y-4">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="text-lg font-semibold text-primario">{{ $caso['nombre'] }} · #{{ $caso['alumno_id'] }}</h2>
                        <p class="text-sm text-secundario">{{ $caso['folio_caso'] }} · {{ \Illuminate\Support\Carbon::parse($caso['solicitado_en'])->format('d/m/Y H:i') }}</p>
                    </div>
                    <x-insignia :tono="$caso['autorizado_en'] ? 'exito' : 'neutro'">{{ $caso['autorizado_en'] ? 'PIN renovado' : 'Pendiente de autorización' }}</x-insignia>
                </div>
                <p class="text-sm text-primario">{{ $caso['motivo'] }}</p>
                @if ($caso['puede_autorizar'])
                    <div class="space-y-2 text-sm text-secundario">
                        <p>{{ $caso['referencia_identidad'] }}</p>
                        <p>{{ $caso['referencia_canal'] }}</p>
                    </div>
                    <form method="POST" action="{{ route('panel.pin.authorize', $caso['id']) }}" class="space-y-3">
                        @csrf
                        <label class="flex items-start gap-3 text-sm text-primario">
                            <input type="checkbox" name="entrega_presencial" value="1" required class="mt-1">
                            He comprobado el caso y entregaré el nuevo PIN presencialmente al alumno. Entiendo que el anterior y sus sesiones serán revocados.
                        </label>
                        @error('entrega_presencial')<p role="alert" class="text-sm text-error">{{ $message }}</p>@enderror
                        <x-boton type="submit">Autorizar y emitir PIN</x-boton>
                    </form>
                @elseif (! $caso['autorizado_en'])
                    <p class="text-sm text-secundario">En espera de una persona autorizadora distinta del solicitante. Esta pantalla no muestra códigos anteriores.</p>
                @endif
            </x-tarjeta>
        @empty
            <x-tarjeta><p class="text-sm text-secundario">No tienes solicitudes de recuperación.</p></x-tarjeta>
        @endforelse
    </div>
</x-layouts.panel>
