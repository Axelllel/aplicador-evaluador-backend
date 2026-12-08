{{--
    Archivo: ver-contrasena.blade.php
    Módulo: resources/views/components
    Descripción: Control accesible para mostrar u ocultar la contraseña del campo indicado.
    Autor: Equipo BigBitByte
    Creado: 07/12/2026
    Modificado: 07/12/2026 · Versión inicial
--}}
@props(['campo'])
<button type="button" hidden class="bbb-eye" aria-controls="{{ $campo }}"
        aria-label="{{ __('sesion.mostrar_clave') }}" data-password-toggle
        data-show="{{ __('sesion.mostrar_clave') }}" data-hide="{{ __('sesion.ocultar_clave') }}">
    <svg aria-hidden="true" viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.7">
        <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/>
        <circle cx="12" cy="12" r="3"/>
        <path class="bbb-eye-slash" d="m3 3 18 18"/>
    </svg>
</button>
