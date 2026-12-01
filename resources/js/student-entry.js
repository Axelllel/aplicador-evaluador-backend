/**
 * Archivo: student-entry.js
 * Módulo: resources/js
 * Descripción: Nombre primero, inscripción inicial y reingreso independiente con PIN.
 * La identidad y las inscripciones siempre se validan en el servidor.
 */
import { createStudentQrScanner } from './student-qr';

const portal = document.getElementById('student-entry');
if (portal) {
    const $ = id => document.getElementById(id);
    const screens = {name: $('entry-step-one'), pin: $('entry-step-pin'), group: $('entry-step-two'), success: $('entry-step-success')};
    let screen = 'name';
    let enrolled = portal.dataset.enrolled === '1';
    let nombre = $('student-name').value;
    let busy = false;
    const feedback = {name: ['name-feedback', 'name-wrap', 'student-name'], pin: ['pin-feedback', 'code-wrap', 'student-code'], group: ['folio-feedback', 'folio-wrap', 'folio']};
    const message = text => {
        for (const [key, [alertId, wrapId, inputId]] of Object.entries(feedback)) {
            const active = key === screen && !!text;
            $(alertId).textContent = active ? text : '';
            $(alertId).hidden = !active;
            $(wrapId).classList.toggle('has-error', active);
            $(inputId).setAttribute('aria-invalid', String(active));
        }
    };
    const show = next => {
        screen = next;
        Object.entries(screens).forEach(([key, element]) => { element.hidden = key !== next; });
        const second = next === 'group' || next === 'success';
        $('step-indicator-1').classList.toggle('complete', second);
        $('step-indicator-1').classList.toggle('active', !second);
        $('step-indicator-2').classList.toggle('active', second);
        $('step-indicator-line').classList.toggle('complete', second);
        $('profile-name').textContent = nombre;
        $('group-title').textContent = enrolled ? 'Agrega un grupo' : 'Agrega tu primer grupo';
        $('back-button').hidden = enrolled;
        $('entry-leave-form').hidden = !enrolled;
        $('join-button').textContent = enrolled ? 'Unirme al grupo →' : 'Crear perfil y unirme →';
        $('folio-hint').textContent = enrolled
            ? 'Tu PIN sigue siendo el mismo. Usa el folio o QR que te compartió tu docente.'
            : 'Necesitas un grupo para empezar. Confirmaremos tu perfil y te mostraremos tu PIN al unirte.';
        message('');
        const target = {name: 'student-name', pin: 'student-code', group: 'folio', success: 'success-title'}[next];
        $(target).setAttribute('tabindex', next === 'success' ? '-1' : '0');
        $(target).focus();
    };
    const setBusy = value => {
        busy = value;
        ['profile-continue', 'mode-returning', 'pin-button', 'pin-back', 'join-button', 'back-button', 'scan-qr'].forEach(id => { $(id).disabled = value; });
    };
    const post = async (url, payload) => {
        const response = await fetch(url, {
            method: 'POST',
            headers: {'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content},
            body: JSON.stringify(payload),
        });
        const json = await response.json().catch(() => ({}));
        if (!response.ok || !json.data) {
            const errors = {
                401: 'El PIN no es válido. Revisa el código que guardaste.',
                402: 'El grupo alcanzó su límite de alumnos. Consulta a tu docente.',
                404: 'No encontramos un grupo disponible con ese folio. Verifica el código con tu docente.',
                409: 'Ya tienes una sesión abierta. Entra a tu portal o cierra sesión para cambiar de perfil.',
                419: 'Tu sesión expiró. Actualiza la página e inténtalo nuevamente.',
                422: 'Revisa los datos e inténtalo de nuevo.',
                429: 'Demasiados intentos. Espera un minuto antes de volver a intentar.',
                503: 'El servicio no está disponible. Intenta más tarde.',
            };
            throw new Error(errors[response.status] || 'No fue posible completar el ingreso. Inténtalo nuevamente.');
        }
        return json.data;
    };
    const explain = error => message(error instanceof TypeError
        ? 'No se pudo conectar con el servidor. Revisa tu conexión e inténtalo nuevamente.'
        : error.message);
    const saveTheme = dark => {
        portal.classList.toggle('dark', dark);
        $('toggle-theme').textContent = dark ? '☀' : '☾';
        $('toggle-theme').setAttribute('aria-label', dark ? 'Activar modo claro' : 'Activar modo oscuro');
        try { localStorage.setItem('bbb-theme', dark ? 'dark' : 'light'); } catch (_) { /* Opcional. */ }
    };
    try { saveTheme(localStorage.getItem('bbb-theme') === 'dark'); } catch (_) { saveTheme(false); }
    $('toggle-theme').addEventListener('click', () => saveTheme(!portal.classList.contains('dark')));
    $('student-form').addEventListener('submit', event => {
        event.preventDefault();
        if (busy) return;
        nombre = $('student-name').value.trim().replace(/\s+/g, ' ');
        if (nombre.length < 2 || nombre.length > 150) {
            message('Escribe un nombre válido de 2 a 150 caracteres.');
            return;
        }
        show('group');
    });
    $('mode-returning').addEventListener('click', () => { if (!busy) show('pin'); });
    $('pin-back').addEventListener('click', () => { if (!busy) { $('student-code').value = ''; show('name'); } });
    $('back-button').addEventListener('click', () => { if (!busy && !enrolled) show('name'); });
    const pinInput = $('student-code');
    pinInput.addEventListener('input', () => {
        const uppercase = pinInput.value.toUpperCase();
        if (pinInput.value !== uppercase) {
            const {selectionStart, selectionEnd} = pinInput;
            pinInput.value = uppercase;
            pinInput.setSelectionRange(selectionStart, selectionEnd);
        }
    });
    $('pin-form').addEventListener('submit', async event => {
        event.preventDefault();
        if (busy) return;
        const pin = $('student-code').value.trim().toUpperCase();
        if (!/^[A-Z]{4}[0-9]{2}$/.test(pin)) {
            message('Escribe tu PIN con 4 letras y 2 números.');
            return;
        }
        setBusy(true);
        $('pin-button').textContent = 'Verificando PIN…';
        message('');
        try {
            const data = await post(portal.dataset.loginUrl, {codigo_acceso: pin});
            $('student-code').value = '';
            enrolled = true;
            nombre = data.nombre;
            if (data.requiere_grupo) show('group');
            else location.assign(data.home_url || portal.dataset.homeUrl);
        } catch (error) { explain(error); }
        finally { setBusy(false); $('pin-button').textContent = 'Entrar a mis grupos →'; }
    });
    const join = async value => {
        if (busy) return;
        const folio = value.trim().toUpperCase();
        if (!/^[A-Z0-9]{4,20}$/.test(folio)) {
            message('El folio debe tener entre 4 y 20 letras o números, sin guiones.');
            return;
        }
        setBusy(true);
        $('join-button').textContent = 'Uniéndote al grupo…';
        message('');
        try {
            const payload = {folio_codigo: folio};
            if (!enrolled) payload.nombre = nombre;
            const data = await post(portal.dataset.joinUrl, payload);
            enrolled = true;
            $('success-title').textContent = `¡Todo listo, ${(data.nombre || nombre).split(' ')[0]}!`;
            $('success-description').textContent = 'Tu perfil está vinculado al grupo.';
            $('success-subject').textContent = data.materia || 'Grupo registrado';
            $('success-code-box').hidden = !data.codigo_acceso;
            $('success-code').textContent = data.codigo_acceso || '';
            $('success-home').href = data.home_url || portal.dataset.homeUrl;
            show('success');
        } catch (error) { explain(error); }
        finally { setBusy(false); $('join-button').textContent = enrolled ? 'Unirme al grupo →' : 'Crear perfil y unirme →'; }
    };
    $('folio-form').addEventListener('submit', event => { event.preventDefault(); void join($('folio').value); });
    $('copy-code').addEventListener('click', async () => {
        try { await navigator.clipboard.writeText($('success-code').textContent); $('copy-code').textContent = 'Copiado'; }
        catch (_) { $('copy-code').textContent = 'Selecciona y copia tu PIN'; }
    });
    $('help-button').addEventListener('click', () => $('help-dialog').showModal());
    $('close-help').addEventListener('click', () => $('help-dialog').close());
    $('help-ok').addEventListener('click', () => $('help-dialog').close());
    const scanner = createStudentQrScanner($('qr-video'));
    const closeQr = () => $('qr-dialog').close();
    $('close-qr').addEventListener('click', closeQr);
    $('qr-cancel').addEventListener('click', closeQr);
    $('qr-dialog').addEventListener('close', scanner.stop);
    $('scan-qr').addEventListener('click', () => {
        if (busy) return;
        $('qr-dialog').showModal();
        void scanner.start({onStatus: text => { $('scanner-message').textContent = text; }, onCode: code => {
            closeQr(); $('folio').value = code; void join(code);
        }});
    });
    show(enrolled ? 'group' : 'name');
}
