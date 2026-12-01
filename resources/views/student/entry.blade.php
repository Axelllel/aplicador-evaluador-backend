{{--
Archivo: entry.blade.php
Módulo: resources/views/student
Descripción: Nombre o PIN antes de inscribir al alumno en su primer grupo.
Nota: El perfil nuevo se confirma al inscribirse; conserva el PIN existente.
    Autor: Axel Rebollo Zeferino
    Creado: 22/11/2026
    Modificado: 22/11/2026 · Equipo BigBitByte · Revisión de integración
--}}
<!doctype html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="{{ collect(app(\App\Services\PaletaColoresService::class)->colores())->firstWhere('token', 'primario')['hex'] }}"><meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Ingreso del estudiante · BigBitByte</title>
    @vite(['resources/css/student-entry.css', 'resources/js/student-entry.js'])
    @vite('resources/css/ui-standards.css')
</head>
<body>
@php($enrolledStudent = $enrolledStudent ?? null)
<div class="portal" id="student-entry" data-join-url="{{ route('student.join') }}" data-login-url="{{ route('student.login') }}" data-home-url="{{ route('student.home') }}" data-enrolled="{{ $enrolledStudent ? '1' : '0' }}">
    <div class="ambient ambient-one" aria-hidden="true"></div>
    <div class="ambient ambient-two" aria-hidden="true"></div>
    <div class="background-grid" aria-hidden="true"></div>

    <header class="site-header">
        <div class="brand-row">
            <img class="brand-logo" src="{{ asset('images/bigbitbyte-logo.png') }}" alt="Logotipo de BigBitByte">
            <div class="wordmark">BigBit<span>Byte</span><span class="brand-period">.</span></div>
        </div>
        <div class="header-actions">
            <span class="portal-label"><span class="status-dot"></span>Portal del estudiante</span>
            <span class="header-divider" aria-hidden="true"></span>
            <button type="button" class="icon-button theme-button" id="toggle-theme" title="Cambiar tema" aria-label="Activar modo oscuro">☾</button>
        </div>
    </header>

    <main>
        <div class="entry-layout">
            <x-volver-perfiles />
            <div class="eyebrow"><span></span>TU SIGUIENTE GRAN IDEA EMPIEZA AQUÍ</div>
            <section class="entry-card" aria-label="Ingreso al grupo">
                <div class="card-top-line"></div>
                <div class="steps" aria-label="Primero tu perfil y después tus grupos">
                    <div class="step active" id="step-indicator-1"><span class="step-number">1</span><span>Tu perfil</span></div>
                    <div class="step-line" id="step-indicator-line"></div>
                    <div class="step" id="step-indicator-2"><span class="step-number">2</span><span>Tus grupos</span></div>
                </div>
                <div class="card-content" id="entry-step-one">
                    <div class="welcome-icon" aria-hidden="true">♙</div>
                    <div class="heading-block">
                        <h1>Bienvenido a <span>BigBitByte</span></h1>
                        <p>Comienza con tu nombre y conecta con tu clase.</p>
                    </div>
                    <form id="student-form" novalidate>
                        <label for="student-name">Nombre completo</label>
                        <div class="input-wrap name-input" id="name-wrap">
                            <input id="student-name" name="nombre" placeholder="Escribe tu nombre y apellidos" autocomplete="name" maxlength="150" value="{{ $enrolledStudent['nombre'] ?? '' }}" aria-describedby="name-hint name-feedback" required @readonly($enrolledStudent)>
                        </div>
                        <p class="field-hint" id="name-hint">Si es tu primera vez, después agregarás un grupo y recibirás tu PIN personal.</p>
                        <p role="alert" class="entry-message" id="name-feedback" hidden></p>
                        <button class="primary-button" type="submit" id="profile-continue">Continuar →</button>
                    </form>
                    <div class="separator"><span></span>¿Ya tienes un perfil?<span></span></div>
                    <button type="button" class="secondary-button" id="mode-returning">Ya tengo mi PIN</button>
                </div>
                <div class="card-content" id="entry-step-pin" hidden>
                    <div class="welcome-icon" aria-hidden="true">♢</div>
                    <div class="heading-block"><h1>Entra con tu PIN</h1><p>Un solo acceso para todos tus grupos y resultados.</p></div>
                    <form id="pin-form" novalidate>
                        <label for="student-code">PIN personal</label>
                        <div class="input-wrap name-input" id="code-wrap">
                            <input id="student-code" name="codigo_acceso" placeholder="Ej. ABCD27" autocomplete="one-time-code" maxlength="6" autocapitalize="characters" spellcheck="false" aria-describedby="pin-hint pin-feedback" required>
                        </div>
                        <p class="field-hint" id="pin-hint">Escribe las 4 letras y 2 números que guardaste. No necesitas el folio para volver a entrar.</p>
                        <p role="alert" class="entry-message" id="pin-feedback" hidden></p>
                        <button class="primary-button" type="submit" id="pin-button">Entrar a mis grupos →</button>
                    </form>
                    <button type="button" class="back-button" id="pin-back">← Volver</button>
                    <p class="transition-status">Si perdiste tu PIN, solicita a tu docente recuperar tu acceso.</p>
                </div>
                <div class="card-content" id="entry-step-two" hidden>
                    <div class="welcome-icon" aria-hidden="true">▤</div>
                    <div class="heading-block"><h1 id="group-title">Agrega tu primer grupo</h1><p id="group-introduction">Tu docente te compartirá el folio o un código QR.</p></div>
                    <div class="group-info">
                        <div class="group-icon" aria-hidden="true">♙</div>
                        <div><span class="group-kicker">TU PERFIL</span><strong id="profile-name">{{ $enrolledStudent['nombre'] ?? '' }}</strong><span>El mismo perfil para todas tus clases.</span></div>
                    </div>
                    <form id="folio-form" novalidate>
                        <label for="folio">Folio del grupo</label>
                        <div class="input-wrap" id="folio-wrap">
                            <span aria-hidden="true">#</span>
                            <input id="folio" name="folio_codigo" placeholder="Ej. BBB2026" autocomplete="off" maxlength="20" spellcheck="false" aria-describedby="folio-hint folio-feedback" required>
                        </div>
                        <p class="field-hint" id="folio-hint">Necesitas un grupo para empezar. Confirmaremos tu perfil y te mostraremos tu PIN al unirte.</p>
                        <p role="alert" class="entry-message" id="folio-feedback" hidden></p>
                        <button class="primary-button" type="submit" id="join-button">Crear perfil y unirme →</button>
                    </form>
                    <div class="separator"><span></span>o<span></span></div>
                    <button type="button" class="secondary-button" id="scan-qr">▦ Escanear código QR</button>
                    <button type="button" class="back-button" id="back-button">← Editar mi nombre</button>
                    @if ($enrolledStudent && $enrolledStudent['grupo_id'])
                        <a class="back-button" href="{{ route('student.home') }}">Volver a mis grupos →</a>
                    @endif
                    <form method="POST" action="{{ route('student.leave') }}" id="entry-leave-form" hidden>
                        @csrf
                        <button type="submit" class="back-button">Salir de este perfil</button>
                    </form>
                    <form method="POST" action="{{ route('student.leave') }}" id="entry-leave-form" @if (!$enrolledStudent) hidden @endif>
                        @csrf
                        <button class="back-button" type="submit">Salir de este perfil</button>
                    </form>
                </div>
                <div class="card-content" id="entry-step-success" hidden>
                    <div class="welcome-icon success-icon" aria-hidden="true">✓</div>
                    <div class="heading-block success-heading">
                        <span class="success-label">INSCRIPCIÓN COMPLETADA</span>
                        <h1 id="success-title">¡Todo listo!</h1>
                        <p id="success-description">Tu inscripción al grupo fue registrada.</p>
                    </div>
                    <div class="success-box"><span>Materia registrada</span><strong id="success-subject"></strong></div>
                    <div class="success-code" id="success-code-box" hidden>
                        <span>Tu PIN personal</span>
                        <strong id="success-code"></strong>
                        <button type="button" id="copy-code">Copiar PIN</button>
                        <small>Guárdalo ahora. Por seguridad no volveremos a mostrarlo.</small>
                    </div>
                    <p class="prototype-note">Usa este mismo perfil para unirte a otros grupos desde tu portal.</p>
                    <a class="primary-button" id="success-home" href="{{ route('student.home') }}">Ir al portal del estudiante →</a>
                </div>
                <div class="card-footer"><span aria-hidden="true">♢</span><span>Un espacio seguro para aprender y crear.</span></div>
            </section>
            <div class="below-card"><span class="mini-line"></span><p>Pequeños pasos. <strong>Grandes posibilidades.</strong></p><span class="mini-line"></span></div>
        </div>
    </main>
    <footer class="site-footer"><p>© {{ date('Y') }} BigBitByte <span>Aprender. Crear. Crecer.</span></p><button class="help-button" type="button" id="help-button">¿Necesitas ayuda?</button></footer>
    <dialog class="modal" id="qr-dialog" aria-label="Escanear código QR">
        <button type="button" class="icon-button close-button" id="close-qr" aria-label="Cerrar">✕</button>
        <div class="welcome-icon">▦</div>
        <h2>Escanear código QR</h2>
        <p>Apunta la cámara al código compartido por tu docente.</p>
        <video id="qr-video" autoplay playsinline muted hidden></video>
        <p class="scanner-message" id="scanner-message" role="status"></p>
        <button class="primary-button" type="button" id="qr-cancel">Volver al ingreso</button>
    </dialog>
    <dialog class="modal" id="help-dialog" aria-label="Ayuda para ingresar">
        <button type="button" class="icon-button close-button" id="close-help" aria-label="Cerrar">✕</button>
        <div class="welcome-icon">?</div>
        <h2>Vamos paso a paso</h2>
        <p>Primera vez: escribe tu nombre, agrega el folio o QR de tu primer grupo y guarda tu PIN.<br>Si ya tienes perfil: elige «Ya tengo mi PIN» para ver todos tus grupos sin volver a escribir un folio.</p>
        <div class="help-note">Usa el mismo PIN para todos tus grupos. Si lo pierdes, solicita a tu docente recuperar tu acceso; no crees otro perfil.</div>
        <button class="primary-button" type="button" id="help-ok">Entendido</button>
    </dialog>
</div>
</body>
</html>
