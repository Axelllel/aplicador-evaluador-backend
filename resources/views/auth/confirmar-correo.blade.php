{{--
    Archivo: confirmar-correo.blade.php
    Módulo: resources/views/auth
    Descripción: Verifica el correo de registro con el código enviado al docente.
    Autor: Equipo BigBitByte
    Creado: 07/12/2026
    Modificado: 07/12/2026 · Versión inicial
--}}
@php
    $buzon = app()->environment('local') ? config('services.supabase.local_mailbox_url') : null;
    $navegadorLocal = in_array(request()->getHost(), ['localhost', '127.0.0.1', '[::1]'], true);
@endphp
<x-layouts.invitado :titulo="__('registro.confirmacion.titulo')" :subtitulo="__('registro.confirmacion.instrucciones')" :compacto="true">
    <x-tarjeta class="tp-registration-card tp-confirm-card">
        @if ($buzon || session('registro_reenvio') || session('registro_estado.correo_solicitado'))
            <div class="tp-confirm-notice" role="status" @if (session('registro_reenvio') || session('registro_estado.correo_solicitado')) tabindex="-1" data-focus-notice @endif>
                @if (session('registro_reenvio'))
                    <p>{{ __('registro.confirmacion.reenvio_recibido') }}</p>
                @endif
                @if ($buzon)
                    <p>{{ __('registro.confirmacion.buzon_local') }}
                        @if ($navegadorLocal)
                            <a href="{{ $buzon }}" target="_blank" rel="noopener noreferrer">{{ __('registro.confirmacion.abrir_buzon') }}</a>
                        @endif
                    </p>
                @elseif (session('registro_estado.correo_solicitado'))
                    <p>{{ __('registro.confirmacion.solicitado') }}</p>
                @endif
            </div>
        @endif
        <form method="POST" action="{{ route('registro.verificar') }}" class="tp-confirm-form">
            @csrf
            <x-campo-texto nombre="email" tipo="email" :etiqueta="__('registro.campos.email')" autocomplete="email" maxlength="150" required />
            <x-campo-texto nombre="codigo" :etiqueta="__('registro.confirmacion.codigo')" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required />
            <div class="tp-confirm-actions">
                <x-boton type="submit">{{ __('registro.confirmacion.verificar') }}</x-boton>
                <x-boton type="submit" variante="secundario" formnovalidate formaction="{{ route('registro.reenviar') }}">{{ __('registro.confirmacion.reenviar') }}</x-boton>
            </div>
        </form>
        <div class="tp-confirm-login">
            <span>{{ __('registro.confirmacion.ya_confirmado') }}</span>
            <a href="{{ route('login') }}">{{ __('registro.ir_a_iniciar_sesion') }}</a>
        </div>
    </x-tarjeta>
</x-layouts.invitado>
