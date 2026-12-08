// Limpiar fragmentos de enlaces anteriores y mostrar las incidencias de Supabase.
const params = new URLSearchParams(location.hash.slice(1));
if (params.get('type') === 'recovery' || (location.pathname === '/restablecer-contrasena' && params.has('error'))) {
    history.replaceState(null, '', location.pathname + location.search);
    if (location.pathname !== '/restablecer-contrasena') {
        location.replace('/restablecer-contrasena?error=invalid_link');
    } else {
        const invalid = document.querySelector('[data-recovery-error]');
        if (invalid) invalid.hidden = false;
    }
}
const portal = document.querySelector('[data-recovery-root]');
if (portal) {
    const button = portal.querySelector('[data-recovery-theme]');
    let dark = false;
    try { dark = localStorage.getItem('bbb-theme') === 'dark'; } catch { /* El formulario funciona sin almacenamiento local. */ }
    const apply = () => {
        portal.classList.toggle('dark', dark);
        button.querySelector('span').textContent = dark ? '☼' : '☾';
    };
    apply();
    button.addEventListener('click', () => {
        dark = !dark;apply();
        try { localStorage.setItem('bbb-theme', dark ? 'dark' : 'light'); } catch { /* Preferencia opcional. */ }
    });
}
