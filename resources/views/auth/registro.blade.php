{{--
    Archivo: registro.blade.php
    Módulo: resources/views/auth
    Descripción: Pantalla de registro de docentes: formulario de una columna con nombre, correo, contraseña
                 y teléfono opcional; avisa que la cuenta queda inactiva hasta que se asigne un plan
                 (Manual COD-WEB, secciones 6.14, 6.16 y 6.17).
    Autor: Leonardo Ballestero López
    Creado: 06/11/2026
    Modificado: 06/11/2026 · Leonardo Ballestero López · Versión inicial
--}}
<x-layouts.invitado :titulo="__('registro.titulo')" :compacto="true">
    <p class="tp-registration-intro">{{ __('registro.descripcion') }}</p>

    <x-tarjeta class="tp-registration-card">
        <form method="POST" action="{{ route('registro.store') }}" class="space-y-4" data-submit-message="{{ __('registro.estado_creando') }}">
            @csrf

            <x-campo-texto
                nombre="nombre"
                :etiqueta="__('registro.campos.nombre')"
                :ayuda="__('registro.ayudas.nombre')"
                maxlength="150"
                pattern="(?:\p{L}\p{M}*)+(?: (?:\p{L}\p{M}*)+)*"
                data-person-name minlength="2" required
                autocomplete="name"
                autofocus
            />

            <x-campo-texto
                nombre="email"
                tipo="email"
                :etiqueta="__('registro.campos.email')"
                autocomplete="email" maxlength="150" required
            />

            @if (session('registro_duplicado'))
                <div class="tp-duplicate-actions">
                    <a href="{{ route('login') }}">{{ __('registro.ir_a_iniciar_sesion') }}</a>
                    <a href="{{ route('registro.confirmar') }}">{{ __('registro.confirmacion.confirmacion_pendiente') }}</a>
                </div>
            @endif

            <x-campo-texto
                nombre="password"
                tipo="password"
                :etiqueta="__('registro.campos.password')"
                :ayuda="__('registro.ayudas.password')"
                autocomplete="new-password" minlength="10" maxlength="200" required
            />

            <x-campo-texto
                nombre="telefono"
                tipo="tel"
                :etiqueta="__('registro.campos.telefono')"
                inputmode="numeric"
                maxlength="10"
                pattern="[0-9]{10}"
                autocomplete="tel-national"
                :title="__('registro.validacion.telefono')"
                data-telefono-nacional
            />
            <p id="aviso-telefono" role="status" class="empty:hidden text-sm text-error"></p>

            {{-- Botón principal abajo a la derecha (§6.16); ancho completo solo en pantallas pequeñas (§6.17). --}}
            <div class="flex justify-end">
                <x-boton type="submit" ancho="movil">{{ __('acciones.crear_cuenta') }}</x-boton>
            </div>
        </form>
    </x-tarjeta>

    <p class="flex flex-wrap items-center gap-x-2 text-base">
        <span class="text-texto-suave">{{ __('registro.ya_tengo_cuenta') }}</span>
        <a href="{{ route('login') }}" class="inline-flex min-h-11 items-center text-acento underline hover:no-underline">
            {{ __('registro.ir_a_iniciar_sesion') }}
        </a>
    </p>
</x-layouts.invitado>
