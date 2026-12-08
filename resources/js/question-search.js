/** Búsqueda del banco completo sin recargar ni perder borradores del editor. */
const bank = document.querySelector('[data-question-bank]');
if (bank) {
    const form = bank.querySelector('[data-question-search]');
    const search = form.elements.q;
    const type = form.elements.tipo;
    const results = bank.querySelector('[data-question-results]');
    const status = bank.querySelector('[data-question-search-status]');
    let timer;
    let controller;
    let revision = 0;

    const filterUrl = () => {
        const url = new URL(form.action);
        if (search.value.trim()) url.searchParams.set('q', search.value.trim());
        if (type.value) url.searchParams.set('tipo', type.value);
        return url;
    };

    let displayedFilters = filterUrl().search;

    const update = (url, { delay = 0, push = false, focus = false } = {}) => {
        clearTimeout(timer);
        controller?.abort();
        const current = ++revision;
        results.setAttribute('aria-busy', 'true');
        status.textContent = form.dataset.loading;
        timer = setTimeout(async () => {
            controller = new AbortController();
            try {
                const response = await fetch(url, {
                    signal: controller.signal,
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json' },
                });
                if (current !== revision) return;
                if (response.redirected && new URL(response.url).origin === location.origin) {
                    location.assign(response.url);
                    return;
                }
                if (!response.ok) throw new Error('search_failed');
                const data = await response.json();
                if (current !== revision) return;
                if (typeof data.html !== 'string' || !Number.isInteger(data.total)) throw new Error('invalid_results');
                // HTML del parcial Blade autenticado; el contenido de las preguntas se escapa en el servidor.
                results.innerHTML = data.html;
                displayedFilters = filterUrl().search;
                document.querySelectorAll('[data-question-count]').forEach(count => { count.textContent = data.total; });
                status.textContent = data.mensaje;
                history[push ? 'pushState' : 'replaceState'](null, '', url);
                if (focus) {
                    const heading = bank.querySelector('h2');
                    heading.setAttribute('tabindex', '-1');
                    heading.focus({ preventScroll: true });
                }
            } catch (error) {
                if (current === revision && error.name !== 'AbortError') status.textContent = form.dataset.error;
            } finally {
                if (current === revision) results.setAttribute('aria-busy', 'false');
            }
        }, delay);
    };

    search.addEventListener('input', event => {
        if (event.isComposing) return;
        const delay = event.inputType === 'insertReplacementText' ? 0 : 350;
        update(filterUrl(), { delay });
    });
    search.addEventListener('compositionstart', () => {
        clearTimeout(timer);
        controller?.abort();
        ++revision;
        results.setAttribute('aria-busy', 'false');
    });
    search.addEventListener('compositionend', () => update(filterUrl(), { delay: 350 }));
    type.addEventListener('change', () => update(filterUrl()));
    form.addEventListener('submit', event => {
        event.preventDefault();
        update(filterUrl());
    });
    bank.querySelector('[data-question-clear]').addEventListener('click', event => {
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        search.value = '';
        type.value = '';
        update(filterUrl());
        search.focus();
    });
    results.addEventListener('click', event => {
        if (event.target.closest('[data-open-editor]')) {
            const composer = document.getElementById('nueva-pregunta');
            if (composer) {
                composer.open = true;
                composer.querySelector('select')?.focus({ preventScroll: true });
            }
            return;
        }
        const link = event.target.closest('nav a[href]');
        if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        const filters = filterUrl();
        // Los enlaces visibles pueden pertenecer al tema anterior mientras llega la respuesta.
        if (filters.search !== displayedFilters) {
            if (results.getAttribute('aria-busy') === 'false') update(filters);
            return;
        }
        update(new URL(link.href), { push: true, focus: true });
    });
    window.addEventListener('popstate', () => {
        const url = new URL(location.href);
        search.value = url.searchParams.get('q') || '';
        type.value = url.searchParams.get('tipo') || '';
        update(url);
    });
}
